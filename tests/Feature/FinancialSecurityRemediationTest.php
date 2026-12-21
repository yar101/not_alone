<?php

use App\Enums\OrderStatus;
use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Models\ContentPack;
use App\Models\ContentPackPurchase;
use App\Models\Order;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\OrderService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    config(['services.payments.mock_purchases' => false]);
});

function createSecurityTestOrder(float $orderAmount = 1000.00): array
{
    $customer = User::factory()->create();
    $idol = User::factory()->create(['is_idol' => true]);

    $walletService = app(WalletService::class);
    $walletService->getOrCreateWallet($customer);
    $walletService->getOrCreateWallet($idol);

    $category = ServiceCategory::create(['name' => 'Тест_'.uniqid()]);
    $timeUnit = ServiceTimeUnit::create(['name' => 'Час_'.uniqid()]);

    $service = Service::create([
        'user_id' => $idol->id,
        'category_id' => $category->id,
        'time_unit_id' => $timeUnit->id,
        'name' => 'Услуга для теста',
        'price' => $orderAmount,
        'is_active' => true,
        'status' => 'approved',
    ]);

    $order = Order::create([
        'customer_id' => $customer->id,
        'idol_id' => $idol->id,
        'status' => OrderStatus::Accepted,
    ]);

    $order->items()->create([
        'service_id' => $service->id,
        'quantity' => 1,
        'price' => $orderAmount,
    ]);

    return compact('customer', 'idol', 'order', 'service');
}

it('prevents account deletion when user has active debt', function () {
    $user = User::factory()->create(['is_idol' => true]);
    \App\Models\ChargebackClaim::create([
        'idol_id' => $user->id,
        'amount' => 150.00,
        'recovered_amount' => 0.00,
        'status' => 'pending',
    ]);

    $response = $this->actingAs($user)->delete(route('settings.destroy'), [
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors('password');
    expect($user->fresh())->not->toBeNull();
});

it('prevents account deletion when idol has funds in pink_held_balance', function () {
    $user = User::factory()->create(['is_idol' => true]);
    $wallet = Wallet::firstOrCreate(
        ['user_id' => $user->id],
        ['currency' => 'RUB', 'is_active' => true]
    );
    $wallet->forceFill(['pink_balance' => 500.00, 'pink_held_balance' => 200.00])->save();

    $response = $this->actingAs($user)->delete(route('settings.destroy'), [
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors('password');
    expect($user->fresh())->not->toBeNull();
});

it('prevents account deletion when user has active orders', function () {
    $customer = User::factory()->create();
    $idol = User::factory()->create(['is_idol' => true]);

    $order = Order::create([
        'customer_id' => $customer->id,
        'idol_id' => $idol->id,
        'status' => OrderStatus::Paid,
    ]);

    $response = $this->actingAs($customer)->delete(route('settings.destroy'), [
        'password' => 'password',
    ]);

    $response->assertSessionHasErrors('password');
    expect($customer->fresh())->not->toBeNull();
});

it('prevents customer from cancelling paid order, allows idol cancellation, and blocks admin transition from cancelled back to Paid', function () {
    $data = createSecurityTestOrder(1000.00);
    $customer = $data['customer'];
    $idol = $data['idol'];
    $order = $data['order'];

    $orderService = app(OrderService::class);

    // 1. Pay order via direct gateway webhook
    test()->payOrderViaWebhook($order, $customer);
    expect($order->fresh()->status)->toBe(OrderStatus::Paid);

    // 2. Customer cannot cancel paid order
    expect(fn () => $orderService->cancel($order, $customer, 'Changed mind'))
        ->toThrow(\DomainException::class, 'Отмена оплаченного заказа клиентом не разрешена. Откройте спор, если услуга не была оказана.');

    // 3. Idol can cancel paid order -> 1000 refunded via gateway
    $orderService->cancel($order, $idol, 'Idol refused');
    expect($order->fresh()->status)->toBe(OrderStatus::Cancelled);
    $refundTx = WalletTransaction::where('reference_type', Order::class)
        ->where('reference_id', $order->id)
        ->where('type', WalletTransactionType::OrderRefund)
        ->first();
    expect($refundTx)->not->toBeNull();
    expect((float) $refundTx->amount)->toBe(1000.00);

    // 4. Admin cannot transition from Cancelled to Paid (terminal status)
    $admin = \App\Models\Admin::create([
        'name' => 'Admin',
        'email' => 'admin_sec@test.com',
        'password' => bcrypt('password'),
    ]);
    expect(fn () => $orderService->adminTransition($order, OrderStatus::Paid, $admin->id, 'Reopened'))
        ->toThrow(\DomainException::class, 'Недопустимый переход статуса заказа из cancelled в paid.');

    // Total GatewayPayment transactions remains 1
    $paymentsCount = WalletTransaction::where('reference_type', Order::class)
        ->where('reference_id', $order->id)
        ->where('type', WalletTransactionType::GatewayPayment)
        ->count();
    expect($paymentsCount)->toBe(1);
});

it('releases idol hold payout using forceFill without mass assignment exception', function () {
    $data = createSecurityTestOrder(1000.00);
    $customer = $data['customer'];
    $order = $data['order'];

    $walletService = app(WalletService::class);
    $orderService = app(OrderService::class);

    test()->payOrderViaWebhook($order, $customer);
    $orderService->confirmCompletion($order, $customer);

    $order->refresh();
    expect($order->status)->toBe(OrderStatus::Completed);

    // Call releaseIdolPayout
    $order->forceFill(['completed_at' => now()->subMinutes((int) \App\Models\PlatformSetting::get('order_dispute_window_minutes', 60) + 1)])->save();
    $payoutTx = $walletService->releaseIdolPayout($order);
    expect($payoutTx)->not->toBeNull();
    expect($payoutTx->status)->toBe(WalletTransactionStatus::Completed);
    expect($order->fresh()->payout_released_at)->not->toBeNull();
});

it('prevents double purchase of content packs and enforces transaction locking', function () {
    $seller = User::factory()->create(['is_idol' => true]);
    $buyer = User::factory()->create();
    $walletService = app(WalletService::class);
    $directPaymentService = app(\App\Services\Payments\DirectPaymentService::class);

    $pack = ContentPack::create([
        'user_id' => $seller->id,
        'title' => 'Тестовый пак',
        'price' => 200.00,
        'status' => 'published',
    ]);

    $intent = $directPaymentService->createContentPackIntent($buyer, collect([$pack]));
    test()->settlePaymentIntent($intent);

    // Second purchase attempt must fail with DomainException
    expect(fn () => $directPaymentService->createContentPackIntent($buyer, collect([$pack])))
        ->toThrow(\DomainException::class, 'Один или несколько контент-паков уже приобретены.');

    // Seller received net 92% (184.00) into pink_balance
    expect((float) $seller->wallet->fresh()->pink_balance)->toBe(184.00);
    expect(ContentPackPurchase::where('content_pack_id', $pack->id)->count())->toBe(1);
});
