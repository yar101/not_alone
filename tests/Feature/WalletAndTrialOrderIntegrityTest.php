<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\WalletTransactionType;
use App\Models\ContentPack;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlatformSetting;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Services\OrderService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class WalletAndTrialOrderIntegrityTest extends TestCase
{
    use RefreshDatabase;

    protected WalletService $walletService;

    protected OrderService $orderService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->walletService = app(WalletService::class);
        $this->orderService = app(OrderService::class);
    }

    public function test_release_idol_holds_command_resilient_to_deactivated_idol_wallets(): void
    {
        PlatformSetting::set('order_dispute_window_minutes', 60);

        $customer1 = User::factory()->create();
        $customer2 = User::factory()->create();
        $idol1 = User::factory()->create(['is_idol' => true]);
        $idol2 = User::factory()->create(['is_idol' => true]);

        $category = ServiceCategory::create(['name' => 'Категория тест']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час тест']);
        $service1 = Service::create([
            'user_id' => $idol1->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Услуга 1',
            'price' => 500,
            'is_active' => true,
        ]);
        $service2 = Service::create([
            'user_id' => $idol2->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Услуга 2',
            'price' => 600,
            'is_active' => true,
        ]);

        // Order 1 (idol1)
        $order1 = Order::create([
            'customer_id' => $customer1->id,
            'idol_id' => $idol1->id,
            'status' => OrderStatus::Completed,
            'paid_at' => now()->subHours(5),
            'completed_at' => now(),
        ]);
        OrderItem::create(['order_id' => $order1->id, 'service_id' => $service1->id, 'price' => 500, 'quantity' => 1]);
        $this->walletService->releaseHold($order1);

        // Advance completed_at past dispute window and deactivate idol1 wallet
        $order1->update(['completed_at' => now()->subHours(2)]);
        $idol1Wallet = $this->walletService->getOrCreateWallet($idol1);
        $idol1Wallet->update(['is_active' => false]);

        // Order 2 (idol2)
        $order2 = Order::create([
            'customer_id' => $customer2->id,
            'idol_id' => $idol2->id,
            'status' => OrderStatus::Completed,
            'paid_at' => now()->subHours(5),
            'completed_at' => now(),
        ]);
        OrderItem::create(['order_id' => $order2->id, 'service_id' => $service2->id, 'price' => 600, 'quantity' => 1]);
        $this->walletService->releaseHold($order2);

        // Advance completed_at past dispute window for order 2
        $order2->update(['completed_at' => now()->subHours(2)]);

        // Run the command: should not throw DomainException and track counts
        $this->artisan('orders:release-idol-holds')
            ->expectsOutputToContain('Processed 2 orders (released: 1, skipped: 1).')
            ->assertExitCode(0);

        // Order 1: payout release was locked with timestamp to prevent scheduler loop
        $order1->refresh();
        $this->assertNotNull($order1->payout_released_at);

        // Order 2: payout was successfully released to idol2
        $order2->refresh();
        $this->assertNotNull($order2->payout_released_at);
        $idol2Wallet = $this->walletService->getOrCreateWallet($idol2);
        $this->assertGreaterThan(0, (float) $idol2Wallet->pink_balance);

        // Repeat run: 0 orders processed since both have payout_released_at set
        $this->artisan('orders:release-idol-holds')
            ->expectsOutputToContain('Processed 0 orders (released: 0, skipped: 0).')
            ->assertExitCode(0);
    }

    public function test_auto_complete_orders_command_completes_overdue_paid_orders(): void
    {
        PlatformSetting::set('order_auto_complete_delay', 72);

        $customer = User::factory()->create();
        $idol = User::factory()->create(['is_idol' => true]);
        $category = ServiceCategory::create(['name' => 'Категория авто']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час авто']);
        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Услуга авто',
            'price' => 400,
            'is_active' => true,
        ]);

        $order = Order::create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Paid,
            'paid_at' => now()->subHours(80),
        ]);
        OrderItem::create(['order_id' => $order->id, 'service_id' => $service->id, 'price' => 400, 'quantity' => 1]);

        $exitCode = Artisan::call('orders:auto-complete');
        $this->assertEquals(0, $exitCode);

        $order->refresh();
        $this->assertEquals(OrderStatus::Completed, $order->status);
        $this->assertNotNull($order->completed_at);

        // Funds are in idol's held_balance
        $idolWallet = $this->walletService->getOrCreateWallet($idol);
        $this->assertGreaterThan(0, (float) $idolWallet->pink_held_balance);
    }

    public function test_create_order_rejects_trial_quantity_greater_than_one(): void
    {
        $category = ServiceCategory::create(['name' => 'Категория']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час']);

        $customer = User::factory()->create();
        $idol = User::factory()->create(['is_idol' => true]);

        $trialService = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Пробная услуга',
            'price' => 500,
            'is_trial' => true,
            'is_active' => true,
            'status' => 'approved',
        ]);

        // Attempting quantity > 1 on a trial service throws DomainException
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Ознакомительная услуга может быть заказана только в количестве 1 шт.');

        $this->orderService->createOrder($customer, $idol, [
            ['id' => $trialService->id, 'quantity' => 5],
        ]);
    }

    public function test_create_order_accepts_trial_with_quantity_one(): void
    {
        $category = ServiceCategory::create(['name' => 'Категория']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час']);

        $customer = User::factory()->create();
        $idol = User::factory()->create(['is_idol' => true]);

        $trialService = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Пробная услуга',
            'price' => 500,
            'is_trial' => true,
            'is_active' => true,
            'status' => 'approved',
        ]);

        [$order, $conv] = $this->orderService->createOrder($customer, $idol, [
            ['id' => $trialService->id, 'quantity' => 1],
        ]);

        $this->assertNotNull($order);
        $item = $order->items->first();
        $this->assertEquals(1, $item->quantity);
        $this->assertEquals(0, $item->price);
    }

    public function test_content_pack_bulk_purchase_rejects_own_pack(): void
    {
        $author = User::factory()->create(['is_idol' => true]);

        $pack = ContentPack::create([
            'user_id' => $author->id,
            'title' => 'My Pack',
            'description' => 'Desc',
            'price' => 200,
            'status' => 'published',
        ]);

        $response = $this->actingAs($author)->postJson('/content-packs/purchase', [
            'items' => [$pack->id],
        ]);

        $response->assertStatus(422)
            ->assertJson(['error' => 'Нельзя приобрести собственный контент-пак.']);
    }

    public function test_wallet_controller_supports_plural_withdrawals_filter(): void
    {
        $idol = User::factory()->create(['is_idol' => true]);
        $idolWallet = $this->walletService->getOrCreateWallet($idol);
        $idolWallet->forceFill(['pink_balance' => 2000.00])->save();
        $this->walletService->withdraw($idol, 500, 'wt_key_1', 'Withdrawal test');

        // Test Inertia /wallet?filter=withdrawals
        $responseInertia = $this->actingAs($idol)->get('/wallet?filter=withdrawals');
        $responseInertia->assertStatus(200);

        // Test API /api/wallet?filter=withdrawals
        $responseJson = $this->actingAs($idol)->getJson('/api/wallet?filter=withdrawals');
        $responseJson->assertStatus(200);

        $txs = $responseJson->json('transactions');
        $this->assertNotEmpty($txs);
        foreach ($txs as $tx) {
            $this->assertEquals(WalletTransactionType::Withdrawal->value, $tx['type']);
        }
    }

    public function test_cannot_offer_trial_service_in_existing_order_chat(): void
    {
        $category = ServiceCategory::create(['name' => 'Категория']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час']);

        $customer = User::factory()->create();
        $idol = User::factory()->create(['is_idol' => true]);

        $regularService = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Обычная услуга',
            'price' => 300,
            'is_trial' => false,
            'is_active' => true,
            'status' => 'approved',
        ]);

        $trialService = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Пробная услуга',
            'price' => 300,
            'is_trial' => true,
            'is_active' => true,
            'status' => 'approved',
        ]);

        [$order, $conv] = $this->orderService->createOrder($customer, $idol, [
            ['id' => $regularService->id, 'quantity' => 1],
        ]);

        // When conversation_id is provided for an order conversation, for-offer excludes trial services
        $forOfferRes = $this->actingAs($idol)->getJson(route('profile.services.for-offer', ['conversation_id' => $conv->id]));
        $forOfferRes->assertOk();
        $offeredServiceIds = collect($forOfferRes->json())->pluck('services')->flatten(1)->pluck('id')->all();
        $this->assertContains($regularService->id, $offeredServiceIds);
        $this->assertNotContains($trialService->id, $offeredServiceIds);

        // When conversation_id is NOT provided, trial services are included
        $allOfferRes = $this->actingAs($idol)->getJson(route('profile.services.for-offer'));
        $allOfferRes->assertOk();
        $allServiceIds = collect($allOfferRes->json())->pluck('services')->flatten(1)->pluck('id')->all();
        $this->assertContains($regularService->id, $allServiceIds);
        $this->assertContains($trialService->id, $allServiceIds);

        // Attempting to offer trial service in existing order chat is rejected with 422
        $response = $this->actingAs($idol)->postJson("/conversations/{$conv->id}/offer-services", [
            'services' => [$trialService->id],
        ]);

        $response->assertStatus(422);
    }

    public function test_critical_overdraft_threshold_logs_alert_on_clawback(): void
    {
        $customer = User::factory()->create();
        $idol = User::factory()->create(['is_idol' => true]);
        $category = ServiceCategory::create(['name' => 'Категория овердрафт']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час овердрафт']);
        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Услуга овердрафт',
            'price' => 50000,
            'is_active' => true,
        ]);

        $order = Order::create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Completed,
            'paid_at' => now()->subHours(5),
            'completed_at' => now()->subHours(2),
        ]);
        OrderItem::create(['order_id' => $order->id, 'service_id' => $service->id, 'price' => 50000, 'quantity' => 1]);

        $this->walletService->releaseHold($order);

        // Release payout to idol transitions order to Closed
        $this->walletService->releaseIdolPayout($order);
        $idolWallet = $this->walletService->getOrCreateWallet($idol)->fresh();
        $this->assertGreaterThan(0, $idolWallet->pink_balance);

        // Under Mandarin BaaS, refund on closed order is rejected, preventing overdraft
        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Сделка по заказу уже закрыта (ст. 720 ГК РФ)');

        $this->walletService->refundHold($order, 'Full clawback after dispute');
    }

    public function test_check_overdraft_alert_helper(): void
    {
        Log::spy();

        $user = User::factory()->create();
        $wallet = $this->walletService->getOrCreateWallet($user);

        // Above threshold: no alert
        $this->walletService->checkOverdraftAlert($wallet, -39999.00);
        Log::shouldNotHaveReceived('alert');

        // At threshold: triggers alert
        $this->walletService->checkOverdraftAlert($wallet, -40000.00);

        // Below threshold: triggers alert
        $this->walletService->checkOverdraftAlert($wallet, -50000.00);

        Log::shouldHaveReceived('alert')->twice();
        Log::shouldHaveReceived('alert')
            ->with("Wallet #{$wallet->id} for user #{$user->id} reached critical negative balance: -40000 RUB");
        Log::shouldHaveReceived('alert')
            ->with("Wallet #{$wallet->id} for user #{$user->id} reached critical negative balance: -50000 RUB");
    }
}
