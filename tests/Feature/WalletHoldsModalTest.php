<?php

namespace Tests\Feature;

use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\OrderService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WalletHoldsModalTest extends TestCase
{
    use RefreshDatabase;

    protected WalletService $walletService;

    protected OrderService $orderService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->walletService = app(WalletService::class);
        $this->orderService = app(OrderService::class);

        PlatformSetting::set('order_customer_service_fee_percent', 5.0);
        PlatformSetting::set('platform_fee_percent', 12.0);
        PlatformSetting::set('order_dispute_window_minutes', 60);
    }

    private function createPaidOrder(User $customer, User $idol, float $price = 1000.0, string $serviceName = 'Голосовой чат'): Order
    {
        $category = ServiceCategory::create(['name' => 'Category_'.uniqid()]);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Hour_'.uniqid()]);

        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => $serviceName,
            'price' => $price,
            'is_active' => true,
            'status' => 'approved',
        ]);

        [$order] = $this->orderService->createOrder($customer, $idol, [
            ['id' => $service->id, 'quantity' => 1],
        ]);

        $this->orderService->accept($order, $idol);
        $payRes = $this->orderService->pay($order, $customer);
        if (! empty($payRes['payment_intent_id'])) {
            $intent = \App\Models\PaymentIntent::findOrFail($payRes['payment_intent_id']);
            $payload = [
                'event_id' => 'evt_'.$intent->gateway_operation_id,
                'event' => 'payment.succeeded',
                'data' => ['operation_id' => $intent->gateway_operation_id, 'amount' => (float) $intent->amount, 'payment_method' => 'sbp'],
            ];
            app(\App\Services\Payments\PaymentWebhookService::class)->handleWebhook($payload, json_encode($payload), 'test-signature', (string) now()->timestamp);
        }

        return $order->fresh();
    }

    private function completeOrderIntoHold(Order $order, User $customer, User $idol): Order
    {
        $this->orderService->confirmCompletion($order, $idol);
        $this->orderService->confirmCompletion($order->fresh(), $customer);

        return $order->fresh();
    }

    public function test_non_idol_cannot_access_wallet_holds_endpoint(): void
    {
        $this->getJson(route('wallet.holds'))->assertUnauthorized();

        $customer = User::factory()->create(['is_idol' => false]);
        $this->actingAs($customer)
            ->getJson(route('wallet.holds'))
            ->assertForbidden();
    }

    public function test_idol_receives_held_orders_with_amounts_and_hold_end_timestamps(): void
    {
        $customer = User::factory()->create(['is_idol' => false, 'name' => 'Алексей']);
        $idol = User::factory()->create(['is_idol' => true]);

        $order = $this->createPaidOrder($customer, $idol, 1000.0, 'Игровая сессия');
        $order = $this->completeOrderIntoHold($order, $customer, $idol);

        $response = $this->actingAs($idol)
            ->getJson(route('wallet.holds'))
            ->assertOk();

        $response->assertJsonPath('pink_held_balance', 880)
            ->assertJsonPath('hold_minutes', 60)
            ->assertJsonCount(1, 'orders')
            ->assertJsonCount(0, 'withdrawals')
            ->assertJsonPath('orders.0.id', $order->id)
            ->assertJsonPath('orders.0.customer_name', 'Алексей')
            ->assertJsonPath('orders.0.services.0', 'Игровая сессия')
            ->assertJsonPath('orders.0.net_payout', 880)
            ->assertJsonPath('orders.0.gross_amount', 1000)
            ->assertJsonPath('orders.0.fee_amount', 120)
            ->assertJsonPath('orders.0.is_disputed', false)
            ->assertJsonPath('orders.0.conversation_id', $order->conversation_id);

        $expectedEndsAt = $order->completed_at->copy()->addMinutes(60)->toISOString();
        $this->assertSame($expectedEndsAt, $response->json('orders.0.hold_ends_at'));
    }

    public function test_disputed_order_remains_in_holds_with_is_disputed_flag(): void
    {
        $customer = User::factory()->create(['is_idol' => false]);
        $idol = User::factory()->create(['is_idol' => true]);

        $order = $this->createPaidOrder($customer, $idol, 500.0);
        $order = $this->completeOrderIntoHold($order, $customer, $idol);

        $this->orderService->dispute($order, $customer, 'Заказ не выполнен', 'Проверка спора');

        $response = $this->actingAs($idol)
            ->getJson(route('wallet.holds'))
            ->assertOk();

        $response->assertJsonCount(1, 'orders')
            ->assertJsonPath('orders.0.id', $order->id)
            ->assertJsonPath('orders.0.is_disputed', true)
            ->assertJsonPath('orders.0.net_payout', 440);
    }

    public function test_released_order_is_removed_from_holds_and_pending_bank_withdrawals_are_included(): void
    {
        $customer = User::factory()->create(['is_idol' => false]);
        $idol = User::factory()->create(['is_idol' => true]);

        $order = $this->createPaidOrder($customer, $idol, 1000.0);
        $order = $this->completeOrderIntoHold($order, $customer, $idol);

        // Travel past dispute window and release hold
        $this->travel(65)->minutes();
        $this->walletService->releaseIdolPayout($order->fresh());

        $idolWallet = $this->walletService->getOrCreateWallet($idol);
        $idolWallet->forceFill(['pink_held_balance' => 300.00])->save();

        WalletTransaction::create([
            'wallet_id' => $idolWallet->id,
            'user_id' => $idol->id,
            'type' => WalletTransactionType::Withdrawal,
            'currency' => 'pink',
            'amount' => -300.00,
            'balance_before' => 880.00,
            'balance_after' => 580.00,
            'held_balance_before' => 0.00,
            'held_balance_after' => 300.00,
            'status' => WalletTransactionStatus::PendingBank,
            'idempotency_key' => 'test_pending_bank_1',
            'description' => 'Выплата по СБП',
        ]);

        $response = $this->actingAs($idol)
            ->getJson(route('wallet.holds'))
            ->assertOk();

        $response->assertJsonCount(0, 'orders')
            ->assertJsonCount(1, 'withdrawals')
            ->assertJsonPath('withdrawals.0.amount', 300)
            ->assertJsonPath('pink_held_balance', 300);
    }
}
