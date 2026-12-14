<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Models\ContentPack;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PlatformSetting;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\OrderService;
use App\Services\Payments\DirectPaymentService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Cache::flush();
    PlatformSetting::set('withdrawal_fee_percent', '0.0');
    PlatformSetting::set('platform_fee_percent', '10.0');
    PlatformSetting::set('order_customer_service_fee_percent', '5.0');
});

it('creates a wallet for a user on demand with initial zero balance', function () {
    $user = User::factory()->create();
    $service = app(WalletService::class);

    $wallet = $service->getOrCreateWallet($user);

    expect($wallet)->toBeInstanceOf(Wallet::class);
    expect($wallet->user_id)->toBe($user->id);
    expect((float) $wallet->pink_balance)->toBe(0.00);
    expect((float) $wallet->pink_held_balance)->toBe(0.00);
    expect($wallet->currency)->toBe('RUB');
});

it('holds idol payout in pink_held_balance on completion and releases to pink_balance after dispute window', function () {
    $customer = User::factory()->create();
    $idol = User::factory()->create(['is_idol' => true]);
    $service = app(WalletService::class);

    $category = ServiceCategory::create(['name' => 'Категория тест']);
    $unit = ServiceTimeUnit::create(['name' => 'Час тест']);
    $srv = Service::create([
        'user_id' => $idol->id,
        'category_id' => $category->id,
        'time_unit_id' => $unit->id,
        'name' => 'Услуга',
        'price' => 1000.00,
        'is_active' => true,
        'status' => 'approved',
    ]);

    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'idol_id' => $idol->id,
        'status' => OrderStatus::Paid,
    ]);
    OrderItem::create(['order_id' => $order->id, 'service_id' => $srv->id, 'price' => 1000.00, 'quantity' => 1]);

    // Platform fee 10%: gross 1000 => fee 100, idol gets 900 (held during dispute window)
    $result = $service->releaseHold($order, 10.0);

    expect($result['payout'])->toBeInstanceOf(WalletTransaction::class);
    expect((float) $result['payout']->amount)->toBe(1000.00);
    expect((float) $result['fee']->amount)->toBe(-100.00);
    expect((float) $result['payout']->held_balance_after)->toBe(900.00);

    $idolWallet = $idol->wallet->fresh();
    expect((float) $idolWallet->pink_held_balance)->toBe(900.00);

    // Order completed and dispute window expires -> release payout to idol available balance
    $order->update(['status' => OrderStatus::Completed]);
    $order->forceFill(['completed_at' => now()->subMinutes((int) PlatformSetting::get('order_dispute_window_minutes', 60) + 1)])->save();
    $service->releaseIdolPayout($order);
    expect((float) $idol->wallet->fresh()->pink_balance)->toBe(900.00);
    expect((float) $idol->wallet->fresh()->pink_held_balance)->toBe(0.00);

    // Idempotent check
    $repeat = $service->releaseHold($order, 10.0);
    expect($repeat['payout']->id)->toBe($result['payout']->id);
    expect((float) $idol->wallet->fresh()->pink_balance)->toBe(900.00);
});

it('refunds paid order directly to customer via PaymentGatewayInterface when cancelled', function () {
    $customer = User::factory()->create();
    $idol = User::factory()->create(['is_idol' => true]);
    $service = app(WalletService::class);

    $category = ServiceCategory::create(['name' => 'Категория возврат']);
    $unit = ServiceTimeUnit::create(['name' => 'Час возврат']);
    $srv = Service::create([
        'user_id' => $idol->id,
        'category_id' => $category->id,
        'time_unit_id' => $unit->id,
        'name' => 'Услуга',
        'price' => 1500.00,
        'is_active' => true,
        'status' => 'approved',
    ]);

    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'idol_id' => $idol->id,
        'status' => OrderStatus::Accepted,
    ]);
    OrderItem::create(['order_id' => $order->id, 'service_id' => $srv->id, 'price' => 1500.00, 'quantity' => 1]);

    test()->payOrderViaWebhook($order, $customer);

    $refundTx = $service->refundHold($order, 'Заказ отменён');

    expect($refundTx->type)->toBe(WalletTransactionType::OrderRefund);
    expect((float) $refundTx->amount)->toBe(1500.00);
});

it('integrates direct payment lifecycle into OrderService pay, cancel, and complete transitions', function () {
    Config::set('services.payments.mock_purchases', false);

    $customer = User::factory()->create();
    $idol = User::factory()->create(['is_idol' => true]);
    $walletService = app(WalletService::class);
    $orderService = app(OrderService::class);

    $category = ServiceCategory::create(['name' => 'Разговоры']);
    $unit = ServiceTimeUnit::create(['name' => '30 мин']);
    $srv = Service::create([
        'user_id' => $idol->id,
        'category_id' => $category->id,
        'time_unit_id' => $unit->id,
        'name' => 'Аудиочат',
        'price' => 1000,
        'is_active' => true,
        'status' => 'approved',
    ]);

    // Create order with items
    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'idol_id' => $idol->id,
        'status' => OrderStatus::Accepted,
        'customer_service_fee_percent' => 5.0,
        'customer_service_fee' => 100.00,
    ]);
    OrderItem::create(['order_id' => $order->id, 'service_id' => $srv->id, 'price' => 1000, 'quantity' => 2]);

    expect($order->fresh()->total_price)->toBe(2000.0);

    // 1. Pay order via direct gateway webhook
    test()->payOrderViaWebhook($order, $customer);
    expect($order->fresh()->status)->toBe(OrderStatus::Paid);

    // 2. Complete order -> idol receives payout (10% fee => 2000 - 200 = 1800 held during dispute window)
    $orderService->confirmCompletion($order, $customer);
    expect($order->fresh()->status)->toBe(OrderStatus::Completed);
    expect((float) $idol->wallet->fresh()->pink_held_balance)->toBe(1800.00);

    // After dispute window expires, payout released to available balance
    $order->forceFill(['completed_at' => now()->subMinutes((int) PlatformSetting::get('order_dispute_window_minutes', 60) + 1)])->save();
    $walletService->releaseIdolPayout($order);
    expect((float) $idol->wallet->fresh()->pink_balance)->toBe(1800.00);
    expect((float) $idol->wallet->fresh()->pink_held_balance)->toBe(0.00);
});

it('handles content pack purchase with direct payment intent and instant split', function () {
    Config::set('services.payments.mock_purchases', false);

    $buyer = User::factory()->create();
    $seller = User::factory()->create(['is_idol' => true]);
    $directPaymentService = app(DirectPaymentService::class);

    $pack = ContentPack::create([
        'user_id' => $seller->id,
        'title' => 'Эксклюзивный сет',
        'price' => 500,
        'status' => 'published',
    ]);

    $intent = $directPaymentService->createContentPackIntent($buyer, collect([$pack]));
    test()->settlePaymentIntent($intent);

    // Seller credited 450 (10% platform_fee_percent = 50)
    expect((float) $seller->wallet->fresh()->pink_balance)->toBe(450.00);
});

it('provides wallet data via JSON', function () {
    $idol = User::factory()->create(['is_idol' => true]);
    $walletService = app(WalletService::class);
    $walletService->getOrCreateWallet($idol)->forceFill(['pink_balance' => 1000.00])->save();
    $walletService->withdraw($idol, 200.00);

    $response = $this->actingAs($idol)->getJson(route('wallet.data'));
    $response->assertOk();
    $response->assertJsonPath('wallet.pink_balance', 800);
    $response->assertJsonPath('wallet.currency', 'RUB');
    expect($response->json('transactions'))->toHaveCount(1);
});

it('renders wallet page with inertia', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)->get(route('wallet.show'));
    $response->assertOk();
});

it('forbids regular users from withdrawing funds', function () {
    $regularUser = User::factory()->create(['is_idol' => false]);

    $response = $this->actingAs($regularUser)->postJson(route('wallet.withdraw'), ['amount' => 300]);
    $response->assertStatus(403);
});

it('allows idols to withdraw funds with sufficient balance', function () {
    $idol = User::factory()->create([
        'is_idol' => true,
        'tax_status' => 'self_employed',
        'tax_verified_at' => now(),
        'is_payout_ready' => true,
        'payout_phone' => '+79991234567',
        'sbp_bank_id' => '100000000004',
    ]);
    $walletService = app(WalletService::class);
    $walletService->getOrCreateWallet($idol)->forceFill(['pink_balance' => 2000.00])->save();

    $response = $this->actingAs($idol)->postJson(route('wallet.withdraw'), ['amount' => 1000]);
    $response->assertOk();
    $response->assertJsonPath('success', true);
    $response->assertJsonPath('pink_balance', 1000);

    $wallet = $idol->wallet->fresh();
    expect((float) $wallet->pink_balance)->toBe(1000.00);

    $tx = WalletTransaction::where('wallet_id', $wallet->id)
        ->where('type', WalletTransactionType::Withdrawal)
        ->first();
    expect($tx)->not->toBeNull();
    expect((float) $tx->amount)->toBe(-1000.00);
    expect((float) $tx->metadata['fee_amount'])->toBe(0.0);
    expect((float) $tx->metadata['payout_amount'])->toBe(1000.0);
    expect($tx->status)->toBe(WalletTransactionStatus::Completed);
});

it('prevents idols from withdrawing more than available balance', function () {
    $idol = User::factory()->create(['is_idol' => true]);
    $walletService = app(WalletService::class);
    $walletService->getOrCreateWallet($idol)->forceFill(['pink_balance' => 288.00])->save();

    $response = $this->actingAs($idol)->postJson(route('wallet.withdraw'), ['amount' => 500]);
    $response->assertStatus(422);
    expect((float) $idol->wallet->fresh()->pink_balance)->toBe(288.00);
});

it('blocks financial operations on inactive wallets', function () {
    $user = User::factory()->create(['is_idol' => true]);
    $walletService = app(WalletService::class);
    $wallet = $walletService->getOrCreateWallet($user);
    $wallet->update(['is_active' => false]);

    expect(fn () => $walletService->withdraw($user, 50))
        ->toThrow(\DomainException::class, 'Счёт деактивирован.');
});

it('blocks withdrawals for banned users', function () {
    $user = User::factory()->create([
        'is_idol' => true,
        'is_banned' => true,
        'banned_at' => now(),
        'banned_until' => now()->addDays(7),
    ]);
    $walletService = app(WalletService::class);

    expect(fn () => $walletService->withdraw($user, 50))
        ->toThrow(\DomainException::class, 'Операция недоступна для заблокированного аккаунта.');
});

it('filters transactions on backend and keeps query parameters', function () {
    $user = User::factory()->create(['is_idol' => true]);
    $walletService = app(WalletService::class);

    $walletService->getOrCreateWallet($user)->forceFill(['pink_balance' => 1000.00])->save();
    $walletService->withdraw($user, 200.00);

    $response = $this->actingAs($user)->get(route('wallet.show', ['filter' => 'withdrawal', 'tab' => 'history']));
    $response->assertOk();
    $response->assertInertia(fn ($page) => $page
        ->component('Wallet/Index')
        ->where('activeFilter', 'withdrawal')
        ->has('transactions.data', 1)
        ->where('transactions.data.0.type', 'withdrawal')
    );
});

it('paginates transactions using cursor pagination without count', function () {
    $user = User::factory()->create(['is_idol' => true]);
    $walletService = app(WalletService::class);
    $walletService->getOrCreateWallet($user)->forceFill(['pink_balance' => 5000.00])->save();

    for ($i = 1; $i <= 25; $i++) {
        $walletService->withdraw($user, 100.00);
    }

    $response = $this->actingAs($user)->get(route('wallet.show'));
    $response->assertOk();

    $response->assertInertia(fn ($page) => $page
        ->component('Wallet/Index')
        ->has('transactions.data', 20)
        ->where('transactions.prev_page_url', null)
        ->has('transactions.next_page_url')
        ->where('transactions.next_cursor', fn ($cursor) => ! empty($cursor))
    );

    // Follow next page cursor
    $props = $response->viewData('page')['props'];
    $nextUrl = $props['transactions']['next_page_url'];
    expect($nextUrl)->not->toBeNull();

    $nextResponse = $this->actingAs($user)->get($nextUrl);
    $nextResponse->assertOk();
    $nextResponse->assertInertia(fn ($page) => $page
        ->component('Wallet/Index')
        ->has('transactions.data', 5)
        ->has('transactions.prev_page_url')
    );
});

it('runs TransactionSeeder with domain lifecycle and marks metadata as seeded', function () {
    $customer = User::factory()->create(['email' => 'u1@test.com', 'is_idol' => false]);
    $idol = User::factory()->create(['email' => 'u2@test.com', 'is_idol' => true]);

    $category = ServiceCategory::create(['name' => 'Общение']);
    $unit = ServiceTimeUnit::create(['name' => 'Час']);
    Service::create([
        'user_id' => $idol->id,
        'category_id' => $category->id,
        'time_unit_id' => $unit->id,
        'name' => 'Видеозвонок',
        'price' => 1000,
        'is_active' => true,
        'status' => 'approved',
    ]);

    $this->seed(\Database\Seeders\TransactionSeeder::class);

    $seededTx = WalletTransaction::whereJsonContains('metadata->seeded', true)->get();
    expect($seededTx->count())->toBeGreaterThanOrEqual(5);

    $idolWallet = $idol->wallet->fresh();
    expect((float) $idolWallet->pink_balance)->toBeGreaterThan(0);

    // Check idempotency: second run does not duplicate
    $countBefore = WalletTransaction::count();
    $this->seed(\Database\Seeders\TransactionSeeder::class);
    expect(WalletTransaction::count())->toBe($countBefore);
});

it('dispatches WalletBalanceUpdated broadcast event when pink_balance changes', function () {
    Event::fake([\App\Events\WalletBalanceUpdated::class]);

    $user = User::factory()->create(['is_idol' => true]);
    $service = app(WalletService::class);

    $service->getOrCreateWallet($user)->forceFill(['pink_balance' => 2400.00])->save();
    $service->withdraw($user, 500.00);

    Event::assertDispatched(\App\Events\WalletBalanceUpdated::class, function ($event) use ($user) {
        return $event->userId === $user->id
            && $event->pinkBalance === 1900.00
            && $event->broadcastOn()[0]->name === 'private-App.Models.User.'.$user->id
            && $event->broadcastAs() === 'wallet.updated';
    });
});

it('normalizes money amounts to two decimals at wallet service entry', function () {
    $idol = User::factory()->create(['is_idol' => true]);
    $service = app(WalletService::class);
    $service->getOrCreateWallet($idol)->forceFill(['pink_balance' => 1000.00])->save();

    // 100.005 -> 100.01 withdrawn
    $tx = $service->withdraw($idol, 100.005);

    expect((float) $tx->amount)->toBe(-100.01);
    expect((float) $idol->wallet->fresh()->pink_balance)->toBe(899.99);
});
