<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Exceptions\InsufficientFundsException;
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
    PlatformSetting::set('deposit_fee_percent', '4.0');
    PlatformSetting::set('withdrawal_fee_percent', '4.0');
    PlatformSetting::set('platform_fee_percent', '10.0');
    PlatformSetting::set('order_customer_service_fee_percent', '5.0');
});

it('creates a wallet for a user on demand with initial zero balance', function () {
    $user = User::factory()->create();
    $service = app(WalletService::class);

    $wallet = $service->getOrCreateWallet($user);

    expect($wallet)->toBeInstanceOf(Wallet::class);
    expect($wallet->user_id)->toBe($user->id);
    expect((float) $wallet->balance)->toBe(0.00);
    expect((float) $wallet->held_balance)->toBe(0.00);
    expect($wallet->currency)->toBe('RUB');
    expect($wallet->total_balance)->toBe(0.00);
});

it('deposits funds and records a completed audit transaction', function () {
    $user = User::factory()->create();
    $service = app(WalletService::class);

    $tx = $service->deposit($user, 1500.50, 'Тестовый депозит', 'dep_123');

    // 1500.50 with 4% fee (60.02) => net credited 1440.48
    expect($tx)->toBeInstanceOf(WalletTransaction::class);
    expect($tx->type)->toBe(WalletTransactionType::Deposit);
    expect($tx->status)->toBe(WalletTransactionStatus::Completed);
    expect((float) $tx->amount)->toBe(1440.48);
    expect((float) $tx->balance_before)->toBe(0.00);
    expect((float) $tx->balance_after)->toBe(1440.48);
    expect((float) $tx->metadata['gross_amount'])->toBe(1500.50);
    expect((float) $tx->metadata['fee_percent'])->toBe(4.0);
    expect((float) $tx->metadata['fee_amount'])->toBe(60.02);
    expect((float) $tx->metadata['net_amount'])->toBe(1440.48);

    $wallet = $user->wallet->fresh();
    expect((float) $wallet->balance)->toBe(1440.48);
    expect($wallet->total_balance)->toBe(1440.48);

    // Test idempotency with same idempotency_key
    $tx2 = $service->deposit($user, 1500.50, 'Повторный депозит', 'dep_123');
    expect($tx2->id)->toBe($tx->id);
    expect((float) $user->wallet->fresh()->balance)->toBe(1440.48);
});

it('holds funds in escrow when balance is sufficient and moves balance to held_balance', function () {
    $customer = User::factory()->create();
    $idol = User::factory()->create(['is_idol' => true]);
    $service = app(WalletService::class);

    // Deposit 2000.00 with 4% fee (80.00) => 1920.00 net balance
    $service->deposit($customer, 2000.00);

    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'idol_id' => $idol->id,
        'status' => OrderStatus::Accepted,
        'customer_service_fee_percent' => 5.0,
        'customer_service_fee' => 100.00,
    ]);

    $tx = $service->hold($customer, 1200.00, $order, "Холд по заказу #{$order->id}");

    expect($tx->type)->toBe(WalletTransactionType::OrderHold);
    expect((float) $tx->amount)->toBe(-1200.00);
    expect((float) $tx->balance_before)->toBe(1920.00);
    expect((float) $tx->balance_after)->toBe(720.00);
    expect((float) $tx->held_balance_after)->toBe(1200.00);

    $customerWallet = $customer->wallet->fresh();
    expect((float) $customerWallet->balance)->toBe(720.00);
    expect((float) $customerWallet->held_balance)->toBe(1200.00);
    expect($customerWallet->total_balance)->toBe(1920.00);
});

it('throws InsufficientFundsException when holding more than available balance', function () {
    $customer = User::factory()->create();
    $idol = User::factory()->create(['is_idol' => true]);
    $service = app(WalletService::class);

    $service->deposit($customer, 300.00);

    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'idol_id' => $idol->id,
        'status' => OrderStatus::Accepted,
        'customer_service_fee_percent' => 5.0,
        'customer_service_fee' => 100.00,
    ]);

    expect(fn () => $service->hold($customer, 500.00, $order))
        ->toThrow(InsufficientFundsException::class);
});

it('releases escrow hold to idol with platform fee deduction on order completion', function () {
    $customer = User::factory()->create();
    $idol = User::factory()->create(['is_idol' => true]);
    $service = app(WalletService::class);

    // Deposit 1500.00 with 4% fee (60.00) => 1440.00 net balance (covers 1000 hold)
    $service->deposit($customer, 1500.00);

    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'idol_id' => $idol->id,
        'status' => OrderStatus::Paid,
    ]);

    $service->hold($customer, 1000.00, $order);

    // Platform fee 10%: held 1000 => fee 100, idol gets 900 (held during dispute window)
    $result = $service->releaseHold($order, 10.0);

    expect($result['payout'])->toBeInstanceOf(WalletTransaction::class);
    expect((float) $result['payout']->amount)->toBe(1000.00);
    expect((float) $result['fee']->amount)->toBe(-100.00);
    expect((float) $result['payout']->held_balance_after)->toBe(1000.00);
    expect((float) $result['fee']->held_balance_after)->toBe(900.00);

    $customerWallet = $customer->wallet->fresh();
    $idolWallet = $idol->wallet->fresh();

    expect((float) $customerWallet->balance)->toBe(440.00);
    expect((float) $customerWallet->held_balance)->toBe(0.00);
    expect((float) $idolWallet->pink_held_balance)->toBe(900.00);

    // Order completed and dispute window expires -> release payout to idol available balance
    $order->update(['status' => OrderStatus::Completed]);
    $order->forceFill(['completed_at' => now()->subMinutes((int) \App\Models\PlatformSetting::get('order_dispute_window_minutes', 60) + 1)])->save();
    $service->releaseIdolPayout($order);
    expect((float) $idol->wallet->fresh()->pink_balance)->toBe(900.00);
    expect((float) $idol->wallet->fresh()->pink_held_balance)->toBe(0.00);

    // Idempotent check
    $repeat = $service->releaseHold($order, 10.0);
    expect($repeat['payout']->id)->toBe($result['payout']->id);
    expect((float) $idol->wallet->fresh()->pink_balance)->toBe(900.00);
});

it('refunds escrow hold to customer when order is cancelled or refunded', function () {
    $customer = User::factory()->create();
    $idol = User::factory()->create(['is_idol' => true]);
    $service = app(WalletService::class);

    // Deposit 2000.00 with 4% fee (80.00) => 1920.00 net balance
    $service->deposit($customer, 2000.00);

    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'idol_id' => $idol->id,
        'status' => OrderStatus::Paid,
    ]);

    $service->hold($customer, 1500.00, $order);

    expect((float) $customer->wallet->fresh()->balance)->toBe(420.00);
    expect((float) $customer->wallet->fresh()->held_balance)->toBe(1500.00);

    $refundTx = $service->refundHold($order, 'Заказ отменён');

    expect($refundTx->type)->toBe(WalletTransactionType::OrderRefund);
    expect((float) $refundTx->amount)->toBe(1500.00); // 100% холда, комиссии при возврате нет

    $customerWallet = $customer->wallet->fresh();
    expect((float) $customerWallet->balance)->toBe(1920.00); // 420 + 1500 = 1920
    expect((float) $customerWallet->held_balance)->toBe(0.00);
});

it('integrates escrow lifecycle into OrderService pay, cancel, and complete transitions', function () {
    Config::set('services.payments.mock_purchases', false);

    $customer = User::factory()->create();
    $idol = User::factory()->create(['is_idol' => true]);
    $walletService = app(WalletService::class);
    $orderService = app(OrderService::class);

    $walletService->deposit($customer, 3000.00);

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

    // 1. Pay order -> funds held (2000 service + 100 customer service fee = 2100)
    $orderService->pay($order, $customer);
    expect($order->fresh()->status)->toBe(OrderStatus::Paid);
    expect((float) $customer->wallet->fresh()->balance)->toBe(780.00);
    expect((float) $customer->wallet->fresh()->held_balance)->toBe(2100.00);

    // 2. Complete order -> idol receives payout (10% fee => 2000 - 200 = 1800 held during dispute window)
    $orderService->confirmCompletion($order, $customer);
    expect($order->fresh()->status)->toBe(OrderStatus::Completed);
    expect((float) $customer->wallet->fresh()->held_balance)->toBe(0.00);
    expect((float) $idol->wallet->fresh()->pink_held_balance)->toBe(1800.00);

    // After dispute window expires, payout released to available balance
    $order->forceFill(['completed_at' => now()->subMinutes((int) \App\Models\PlatformSetting::get('order_dispute_window_minutes', 60) + 1)])->save();
    $walletService->releaseIdolPayout($order);
    expect((float) $idol->wallet->fresh()->pink_balance)->toBe(1800.00);
    expect((float) $idol->wallet->fresh()->pink_held_balance)->toBe(0.00);
});

it('handles content pack purchase with live wallet transactions', function () {
    Config::set('services.payments.mock_purchases', false);

    $buyer = User::factory()->create();
    $seller = User::factory()->create(['is_idol' => true]);
    $walletService = app(WalletService::class);

    $walletService->deposit($buyer, 1500.00);

    $pack = ContentPack::create([
        'user_id' => $seller->id,
        'title' => 'Эксклюзивный сет',
        'price' => 500,
        'status' => 'published',
    ]);

    $purchase = $walletService->purchaseContentPack($buyer, $pack, 10.0);

    expect($purchase)->not->toBeNull();
    expect($purchase->price_paid)->toBe(500);

    // Buyer with 4% deposit fee has 1440 balance; deducted 500 => 940.00, seller credited 450 (10% fee = 50)
    expect((float) $buyer->wallet->fresh()->balance)->toBe(940.00);
    expect((float) $seller->wallet->fresh()->pink_balance)->toBe(450.00);
});

it('provides wallet data via JSON', function () {
    $user = User::factory()->create();
    $walletService = app(WalletService::class);
    $walletService->deposit($user, 500.00);
    // 500 with 4% fee => 480.00
    $response = $this->actingAs($user)->getJson(route('wallet.data'));
    $response->assertOk();
    $response->assertJsonPath('wallet.balance', 480);
    $response->assertJsonPath('wallet.currency', 'RUB');
    expect($response->json('transactions'))->toHaveCount(1);
});

it('renders wallet page with inertia', function () {
    $user = User::factory()->create();
    $walletService = app(WalletService::class);
    $walletService->deposit($user, 300.00);

    $response = $this->actingAs($user)->get(route('wallet.show'));
    $response->assertOk();
});

it('supports test deposits via API', function () {
    $user = User::factory()->create();
    $walletService = app(WalletService::class);
    // 500 with 4% fee (20) => 480.00
    $walletService->deposit($user, 500.00);

    // API deposit: 250 with 4% fee (10) => 240.00, total balance: 480 + 240 = 720
    $depResponse = $this->actingAs($user)->postJson(route('wallet.deposit'), ['amount' => 250]);
    $depResponse->assertOk();
    $depResponse->assertJsonPath('success', true);
    $depResponse->assertJsonPath('balance', 720);
    expect((float) $user->wallet->fresh()->balance)->toBe(720.00);
});

it('forbids regular users from withdrawing funds', function () {
    $regularUser = User::factory()->create(['is_idol' => false]);
    $walletService = app(WalletService::class);
    // 1000 with 4% fee (40) => 960.00
    $walletService->deposit($regularUser, 1000.00);

    $response = $this->actingAs($regularUser)->postJson(route('wallet.withdraw'), ['amount' => 300]);
    $response->assertStatus(403);
    expect((float) $regularUser->wallet->fresh()->balance)->toBe(960.00);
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
    // Under dual currency, idols withdraw from pink_balance
    $walletService->getOrCreateWallet($idol)->forceFill(['pink_balance' => 2000.00])->save();

    // Withdraw 1000: pink_balance reduced by 1000 => 1000.00. Fee 0% (0.00), payout 1000.00 via SBP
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
    expect((float) $tx->metadata['fee_amount'])->toBe(40.0);
    expect((float) $tx->metadata['payout_amount'])->toBe(960.0);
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

    expect(fn () => $walletService->deposit($user, 100))
        ->toThrow(\DomainException::class, 'Кошелёк деактивирован.');

    expect(fn () => $walletService->withdraw($user, 50))
        ->toThrow(\DomainException::class, 'Кошелёк деактивирован.');
});

it('blocks deposits and withdrawals for banned users', function () {
    $user = User::factory()->create([
        'is_idol' => true,
        'is_banned' => true,
        'banned_at' => now(),
        'banned_until' => now()->addDays(7),
    ]);
    $walletService = app(WalletService::class);

    expect(fn () => $walletService->deposit($user, 100))
        ->toThrow(\DomainException::class, 'Операция недоступна для заблокированного аккаунта.');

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

it('handles idempotency keys on deposit and withdraw', function () {
    $idol = User::factory()->create(['is_idol' => true]);
    $walletService = app(WalletService::class);
    // 2000 with 4% fee => 1920.00
    $walletService->deposit($idol, 2000.00);

    $key = 'test-idempotency-key-123';
    // 500 with 4% fee => 480.00
    $dep1 = $walletService->deposit($idol, 500.00, 'Test deposit', $key);
    $dep2 = $walletService->deposit($idol, 500.00, 'Test deposit duplicate', $key);

    expect($dep1->id)->toBe($dep2->id);
    expect((float) $idol->wallet->fresh()->balance)->toBe(2400.00);
});

it('paginates transactions using cursor pagination without count', function () {
    $user = User::factory()->create();
    $walletService = app(WalletService::class);

    // Create 25 deposits
    for ($i = 1; $i <= 25; $i++) {
        $walletService->deposit($user, 100.00, "Депозит #{$i}");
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
    // Ensure test users exist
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
    expect($seededTx->count())->toBeGreaterThanOrEqual(25);

    // Check customer 1 has multiple transactions and valid balance
    $c1Wallet = $customer->wallet->fresh();
    expect((float) $c1Wallet->balance)->toBeGreaterThan(0);

    // Check idol 1 has transactions and valid balance
    $idolWallet = $idol->wallet->fresh();
    expect((float) $idolWallet->pink_balance)->toBeGreaterThan(0);

    // Check idempotency: second run does not duplicate
    $countBefore = WalletTransaction::count();
    $this->seed(\Database\Seeders\TransactionSeeder::class);
    expect(WalletTransaction::count())->toBe($countBefore);
});

it('dispatches WalletBalanceUpdated broadcast event when balance or held_balance changes', function () {
    Event::fake([\App\Events\WalletBalanceUpdated::class]);

    $user = User::factory()->create(['is_idol' => true]);
    $service = app(WalletService::class);

    // 1. Deposit: 2500 with 4% fee (100) => 2400.00
    $service->deposit($user, 2500.00, 'Тестовое пополнение');

    Event::assertDispatched(\App\Events\WalletBalanceUpdated::class, function ($event) use ($user) {
        return $event->userId === $user->id
            && $event->balance === 2400.00
            && $event->heldBalance === 0.00
            && $event->totalBalance === 2400.00
            && $event->broadcastOn()[0]->name === 'private-App.Models.User.'.$user->id
            && $event->broadcastAs() === 'wallet.updated';
    });

    // 2. Withdrawal (pink balance decrease by 500 => 1900.00)
    $user->wallet->forceFill(['pink_balance' => 2400.00])->save();
    $service->withdraw($user, 500.00);

    Event::assertDispatched(\App\Events\WalletBalanceUpdated::class, function ($event) use ($user) {
        return $event->userId === $user->id
            && $event->pinkBalance === 1900.00;
    });
});

it('normalizes money amounts to two decimals at wallet service entry', function () {
    $customer = User::factory()->create();
    $idol = User::factory()->create(['is_idol' => true]);
    $service = app(WalletService::class);

    // 1000.005 -> 1000.01; комиссия 4% -> 40.00; зачислено 960.01
    $depositTx = $service->deposit($customer, 1000.005);

    expect((float) $depositTx->metadata['fee_amount'])->toBe(40.00);
    expect((float) $depositTx->amount)->toBe(960.01);
    expect((float) $customer->wallet->fresh()->balance)->toBe(960.01);

    $order = Order::factory()->create([
        'customer_id' => $customer->id,
        'idol_id' => $idol->id,
        'status' => OrderStatus::Accepted,
        'customer_service_fee_percent' => 5.0,
        'customer_service_fee' => 100.00,
    ]);

    // 100.005 -> 100.01 в холд
    $service->hold($customer, 100.005, $order);

    expect((float) $customer->wallet->fresh()->held_balance)->toBe(100.01);
});
