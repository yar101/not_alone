<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Models\AvatarFrame;
use App\Models\ContentPack;
use App\Models\ContentPackPurchase;
use App\Models\Order;
use App\Models\PaymentIntent;
use App\Models\PlatformSetting;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\KudirReportService;
use App\Services\OrderService;
use App\Services\Payments\PaymentWebhookService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DirectPaymentIntentFlowTest extends TestCase
{
    use RefreshDatabase;

    private function createVerifiedIdol(string $inn = '500100732259'): User
    {
        return User::factory()->create([
            'is_idol' => true,
            'email_verified_at' => now(),
            'tax_status' => 'self_employed',
            'inn' => $inn,
            'payout_phone' => '+79991234567',
            'sbp_bank_id' => 'bank100000000111',
            'is_payout_ready' => true,
        ]);
    }

    private function createClient(): User
    {
        return User::factory()->create([
            'is_idol' => false,
            'email_verified_at' => now(),
        ]);
    }

    private function simulatePaymentWebhook(PaymentIntent $intent, string $method = 'sbp'): void
    {
        $payload = [
            'event_id' => 'evt_'.$intent->gateway_operation_id,
            'event' => 'payment.succeeded',
            'idempotency_key' => 'idem_'.$intent->gateway_operation_id,
            'data' => [
                'operation_id' => $intent->gateway_operation_id,
                'amount' => (float) $intent->amount,
                'payment_method' => $method,
                'safe_deal_id' => 'sd_'.$intent->gateway_operation_id,
            ],
        ];

        app(PaymentWebhookService::class)->handleWebhook(
            $payload,
            json_encode($payload),
            'test-signature',
            (string) now()->timestamp
        );
    }

    public function test_paid_order_uses_payment_intent_safe_deal_and_settles_at_closed(): void
    {
        PlatformSetting::set('platform_fee_percent', '5.0');
        PlatformSetting::set('order_customer_service_fee_percent', '2.0');

        $idol = $this->createVerifiedIdol();
        $client = $this->createClient();

        $category = ServiceCategory::create(['name' => ['ru' => 'Игры', 'en' => 'Games']]);
        $unit = ServiceTimeUnit::create(['name' => ['ru' => 'час', 'en' => 'hour']]);
        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $unit->id,
            'name' => 'Совместная игра',
            'price' => 1000.00,
            'is_active' => true,
            'status' => 'approved',
        ]);

        $order = Order::create([
            'customer_id' => $client->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Accepted,
            'customer_service_fee' => 20.00,
            'customer_service_fee_percent' => 2.0,
        ]);
        $order->items()->create([
            'service_id' => $service->id,
            'quantity' => 1,
            'price' => 1000.00,
        ]);

        // 1. Initiate payment -> returns payment_url, order stays Accepted until webhook
        $res = $this->actingAs($client)->patchJson(route('orders.pay', $order));
        $res->assertOk()->assertJsonPath('status', 'pending_payment');
        $this->assertNotEmpty($res->json('payment_url'));

        $order->refresh();
        $this->assertSame(OrderStatus::Accepted, $order->status);

        $intent = PaymentIntent::where('payable_type', PaymentIntent::TYPE_ORDER)
            ->where('payable_id', $order->id)
            ->firstOrFail();
        $this->assertSame(1020.00, (float) $intent->amount);

        // 2. Webhook transitions order Accepted -> Paid and holds Safe Deal
        $this->simulatePaymentWebhook($intent, 'sbp');

        $order->refresh();
        $intent->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(PaymentIntent::STATUS_HELD_SAFE_DEAL, $intent->status);

        $reconciliationPaid = app(KudirReportService::class)->getNominalReconciliation();
        $this->assertSame(1020.00, $reconciliationPaid['active_safe_deal_orders']);

        // 3. Complete order -> 60 min hold in pink_held_balance
        app(OrderService::class)->confirmCompletion($order, $client);
        $order->refresh();
        $this->assertSame(OrderStatus::Completed, $order->status);

        $idolWallet = $idol->getOrCreateWallet()->fresh();
        $this->assertSame(950.00, (float) $idolWallet->pink_held_balance);
        $this->assertSame(0.00, (float) $idolWallet->pink_balance);

        // 4. Advance 61 minutes and release -> Closed & settled
        $order->forceFill(['completed_at' => now()->subMinutes(61)])->save();
        app(WalletService::class)->releaseIdolPayout($order);

        $order->refresh();
        $intent->refresh();
        $idolWallet->refresh();

        $this->assertSame(OrderStatus::Closed, $order->status);
        $this->assertSame(PaymentIntent::STATUS_SETTLED, $intent->status);
        $this->assertSame(950.00, (float) $idolWallet->pink_balance);
        $this->assertSame(0.00, (float) $idolWallet->pink_held_balance);

        $custFeeTx = WalletTransaction::where('reference_type', Order::class)
            ->where('reference_id', $order->id)
            ->where('type', WalletTransactionType::CustomerServiceFee)
            ->firstOrFail();
        $this->assertSame(WalletTransactionStatus::Completed, $custFeeTx->status);
    }

    public function test_trial_order_transitions_immediately_without_gateway(): void
    {
        $idol = $this->createVerifiedIdol();
        $client = $this->createClient();

        $category = ServiceCategory::create(['name' => ['ru' => 'Игры', 'en' => 'Games']]);
        $unit = ServiceTimeUnit::create(['name' => ['ru' => 'час', 'en' => 'hour']]);
        $trialService = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $unit->id,
            'name' => 'Пробный заказ',
            'price' => 0.00,
            'is_trial' => true,
            'is_active' => true,
            'status' => 'approved',
        ]);

        $order = Order::create([
            'customer_id' => $client->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Accepted,
        ]);
        $order->items()->create([
            'service_id' => $trialService->id,
            'quantity' => 1,
            'price' => 0.00,
        ]);

        $res = $this->actingAs($client)->patchJson(route('orders.pay', $order));
        $res->assertOk()->assertJsonPath('status', 'paid');

        $order->refresh();
        $this->assertSame(OrderStatus::Paid, $order->status);
        $this->assertSame(0, PaymentIntent::count());
    }

    public function test_content_pack_checkout_enforces_single_idol_and_settles_via_webhook(): void
    {
        PlatformSetting::set('platform_fee_percent', '5.0');

        $idol1 = $this->createVerifiedIdol('500100732259');
        $idol2 = $this->createVerifiedIdol('500100732266');
        $client = $this->createClient();

        $pack1 = ContentPack::create([
            'user_id' => $idol1->id,
            'title' => 'Пак 1',
            'price' => 500,
            'status' => 'published',
        ]);
        $pack2 = ContentPack::create([
            'user_id' => $idol2->id,
            'title' => 'Пак 2',
            'price' => 500,
            'status' => 'published',
        ]);

        // Mixing packs from different idols is rejected
        $this->actingAs($client)
            ->postJson(route('content-packs.purchase'), ['items' => [$pack1->id, $pack2->id]])
            ->assertStatus(422);

        // Single idol checkout creates PaymentIntent
        $res = $this->actingAs($client)
            ->postJson(route('content-packs.purchase'), ['items' => [$pack1->id]]);
        $res->assertOk()->assertJsonPath('status', 'pending_payment');

        $intent = PaymentIntent::where('payable_type', PaymentIntent::TYPE_CONTENT_PACK)->firstOrFail();
        $this->simulatePaymentWebhook($intent);

        $this->assertTrue(
            ContentPackPurchase::where('user_id', $client->id)
                ->where('content_pack_id', $pack1->id)
                ->exists()
        );
        $this->assertSame(475.00, (float) $idol1->getOrCreateWallet()->fresh()->pink_balance);
    }

    public function test_donation_enforces_min_100_rubles_and_settles_via_webhook(): void
    {
        config(['features.donations' => true]);
        PlatformSetting::set('platform_fee_percent', '5.0');
        PlatformSetting::set('donation_min_amount', '100');

        $idol = $this->createVerifiedIdol();
        $client = $this->createClient();

        // Below 100 RUB is rejected
        $this->actingAs($client)
            ->postJson(route('users.donate', $idol), ['amount' => 50])
            ->assertStatus(422);

        // 200 RUB creates PaymentIntent
        $res = $this->actingAs($client)
            ->postJson(route('users.donate', $idol), ['amount' => 200]);
        $res->assertOk()->assertJsonPath('status', 'pending_payment');

        $intent = PaymentIntent::where('payable_type', PaymentIntent::TYPE_DONATION)->firstOrFail();
        $this->simulatePaymentWebhook($intent);

        $this->assertDatabaseHas('donations', [
            'donor_id' => $client->id,
            'idol_id' => $idol->id,
            'amount' => 190.00,
            'amount_charged' => 200.00,
        ]);
        $this->assertSame(190.00, (float) $idol->getOrCreateWallet()->fresh()->pink_balance);
    }

    public function test_paid_avatar_frame_purchase_settles_100_percent_platform_revenue(): void
    {
        $client = $this->createClient();
        $frame = AvatarFrame::create([
            'name' => 'Золотая рамка',
            'image_path' => 'frames/gold.png',
            'type' => 'paid',
            'price' => 299.00,
            'is_active' => true,
        ]);

        $res = $this->actingAs($client)->postJson(route('avatar-frames.purchase', $frame));
        $res->assertOk()->assertJsonPath('status', 'pending_payment');

        $intent = PaymentIntent::where('payable_type', PaymentIntent::TYPE_AVATAR_FRAME)->firstOrFail();
        $this->simulatePaymentWebhook($intent);

        $this->assertTrue($client->fresh()->avatarFrames()->where('avatar_frame_id', $frame->id)->exists());

        $summary = app(KudirReportService::class)->getPlatformRevenueSummary();
        $this->assertSame(299.00, $summary['frame_revenue']);
        $this->assertSame(299.00, $summary['total']);
    }
}
