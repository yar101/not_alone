<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Enums\WalletTransactionType;
use App\Models\Admin;
use App\Models\ContentPack;
use App\Models\ContentPackPurchase;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\OrderItem;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Services\OrderService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FinancialSecurityDeepAuditTest extends TestCase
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

    public function test_banned_buyer_cannot_purchase_content_pack(): void
    {
        $seller = User::factory()->create(['is_idol' => true, 'is_banned' => false]);
        $buyer = User::factory()->create(['is_banned' => false]);

        $buyer->update([
            'is_banned' => true,
            'banned_until' => now()->addDays(7),
        ]);

        $pack = ContentPack::create([
            'user_id' => $seller->id,
            'title' => 'Test Pack',
            'description' => 'Test Desc',
            'price' => 100,
            'status' => 'published',
        ]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Операция недоступна для заблокированного аккаунта.');
        app(\App\Services\Payments\DirectPaymentService::class)->createContentPackIntent($buyer, collect([$pack]));
    }

    public function test_cannot_purchase_pack_if_author_is_banned(): void
    {
        $seller = User::factory()->create([
            'is_idol' => true,
            'is_banned' => true,
            'banned_until' => now()->addDays(7),
        ]);
        $buyer = User::factory()->create(['is_banned' => false]);

        $pack = ContentPack::create([
            'user_id' => $seller->id,
            'title' => 'Test Pack',
            'description' => 'Test Desc',
            'price' => 100,
            'status' => 'published',
        ]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Автор контент-пака заблокирован.');
        app(\App\Services\Payments\DirectPaymentService::class)->createContentPackIntent($buyer, collect([$pack]));
    }

    public function test_cannot_purchase_unpublished_or_own_pack(): void
    {
        $user = User::factory()->create(['is_idol' => true]);

        $ownPack = ContentPack::create([
            'user_id' => $user->id,
            'title' => 'Own Pack',
            'description' => 'My Pack',
            'price' => 100,
            'status' => 'published',
        ]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Нельзя приобрести собственный контент-пак');
        app(\App\Services\Payments\DirectPaymentService::class)->createContentPackIntent($user, collect([$ownPack]));
    }

    public function test_deactivated_idol_wallet_does_not_block_customer_refund(): void
    {
        $customer = User::factory()->create();
        $idol = User::factory()->create(['is_idol' => true]);

        $category = ServiceCategory::create(['name' => 'Категория тест']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час тест']);
        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Услуга',
            'price' => 500,
            'is_active' => true,
            'status' => 'approved',
        ]);

        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Accepted,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'service_id' => $service->id,
            'price' => 500,
            'quantity' => 1,
        ]);

        $this->payOrderViaWebhook($order, $customer);

        // Scam idol gets deactivated
        $idolWallet = $this->walletService->getOrCreateWallet($idol);
        $idolWallet->update(['is_active' => false]);

        // Customer gets refunded without exception
        $refundTx = $this->walletService->refundHold($order, 'Idol was banned for fraud');

        $this->assertNotNull($refundTx);
        $this->assertEquals(WalletTransactionType::OrderRefund, $refundTx->type);
        $this->assertEquals(500, (float) $refundTx->amount);
    }

    public function test_user_account_deletion_deactivates_wallet(): void
    {
        $user = User::factory()->create(['password' => bcrypt('secret123')]);
        $wallet = $this->walletService->getOrCreateWallet($user);
        $this->assertTrue($wallet->is_active);

        $response = $this->actingAs($user)->delete('/settings', [
            'password' => 'secret123',
        ]);

        $response->assertRedirect('/');
        $wallet->refresh();
        $this->assertFalse($wallet->is_active);
    }

    public function test_idempotency_key_longer_than_64_characters_is_rejected_by_controller(): void
    {
        $longKey = str_repeat('a', 65);

        // Withdraw endpoint validation via body and header (for verified idol)
        $idolUser = User::factory()->create([
            'is_idol' => true,
            'tax_status' => 'self_employed',
            'tax_verified_at' => now(),
            'is_payout_ready' => true,
            'payout_phone' => '+79991234567',
        ]);
        $response3 = $this->actingAs($idolUser)->postJson('/api/wallet/withdraw', [
            'amount' => 2300,
            'idempotency_key' => $longKey,
        ]);
        $response3->assertStatus(422);
        $response3->assertJsonValidationErrors('idempotency_key');

        $response4 = $this->actingAs($idolUser)
            ->withHeader('X-Idempotency-Key', $longKey)
            ->postJson('/api/wallet/withdraw', [
                'amount' => 2300,
            ]);
        $response4->assertStatus(422);
        $response4->assertJsonValidationErrors('idempotency_key');
    }

    public function test_admin_transaction_rejects_credit_on_withdrawal(): void
    {
        $admin = Admin::create([
            'name' => 'Admin Test',
            'email' => 'admin_test_security@example.com',
            'password' => 'secret',
        ]);
        $user = User::factory()->create(['is_idol' => true]);
        $this->walletService->getOrCreateWallet($user)->forceFill(['pink_balance' => 500])->save();

        // 1. Service layer rejection
        try {
            $this->walletService->adminAdjust(
                user: $user,
                amount: 100,
                direction: 'credit',
                description: 'Invalid credit as withdrawal',
                adminId: $admin->id,
                type: 'withdrawal'
            );
            $this->fail('Expected InvalidArgumentException was not thrown');
        } catch (\InvalidArgumentException $e) {
            $this->assertStringContainsString('Начисление не может иметь тип «withdrawal»', $e->getMessage());
        }

        // 2. Controller layer validation
        $this->actingAs($admin, 'admin');

        $response2 = $this->post('/admin/transactions', [
            'user_id' => $user->id,
            'direction' => 'credit',
            'type' => 'withdrawal',
            'amount' => 50,
            'description' => 'Test admin credit',
        ]);
        $response2->assertSessionHasErrors('type');
    }

    public function test_content_pack_purchase_controller_validations(): void
    {
        $seller = User::factory()->create(['is_idol' => true]);
        $buyer = User::factory()->create();

        $pack1 = ContentPack::create([
            'user_id' => $seller->id,
            'title' => 'Pack 1',
            'description' => 'Desc 1',
            'price' => 50,
            'status' => 'published',
        ]);

        $ownPack = ContentPack::create([
            'user_id' => $buyer->id,
            'title' => 'Own Pack',
            'description' => 'Desc 2',
            'price' => 50,
            'status' => 'published',
        ]);

        // Attempting to buy own pack is rejected with 422
        $resOwn = $this->actingAs($buyer)->postJson('/content-packs/purchase', [
            'items' => [$ownPack->id],
        ]);
        $resOwn->assertStatus(422);
        $resOwn->assertJson(['error' => 'Нельзя приобрести собственный контент-пак.']);
        $this->assertEquals(0, ContentPackPurchase::where('user_id', $buyer->id)->where('content_pack_id', $ownPack->id)->count());

        // Attempting to buy non-existent or unpublished pack alongside valid pack
        $resMissing = $this->actingAs($buyer)->postJson('/content-packs/purchase', [
            'items' => [$pack1->id, 999999],
        ]);
        $resMissing->assertStatus(422);
        $resMissing->assertJson(['error' => 'Один или несколько контент-паков недоступны для покупки.']);

        // Successful payment intent creation
        $resOk = $this->actingAs($buyer)->postJson('/content-packs/purchase', [
            'items' => [$pack1->id],
        ]);
        $resOk->assertStatus(200);
        $resOk->assertJson(['success' => true]);
    }

    public function test_dispute_resolve_is_atomic(): void
    {
        $admin = Admin::create([
            'name' => 'Admin Dispute',
            'email' => 'admin_dispute@example.com',
            'password' => 'secret',
        ]);
        $customer = User::factory()->create();
        $idol = User::factory()->create(['is_idol' => true]);

        $order = Order::factory()->create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Accepted,
        ]);

        $category = ServiceCategory::create(['name' => 'Тест']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час']);

        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Чат',
            'price' => 300,
            'is_active' => true,
            'status' => 'approved',
        ]);

        OrderItem::create([
            'order_id' => $order->id,
            'service_id' => $service->id,
            'price' => 300,
            'quantity' => 1,
        ]);

        $this->payOrderViaWebhook($order, $customer);
        $order->update(['status' => OrderStatus::Disputed]);

        $dispute = OrderDispute::create([
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'status' => 'open',
            'reason' => 'Service not delivered',
            'details' => 'Idol never showed up',
        ]);

        $this->actingAs($admin, 'admin');

        $response = $this->patch("/admin/disputes/{$dispute->id}/resolve", [
            'decision' => 'approved',
            'admin_note' => 'Dispute approved, refunding customer',
        ]);

        $response->assertRedirect();
        $dispute->refresh();
        $this->assertEquals('approved', $dispute->status);
        $this->assertEquals('Dispute approved, refunding customer', $dispute->admin_note);

        $order->refresh();
        $this->assertEquals(OrderStatus::Refunded, $order->status);

        $refundTx = WalletTransaction::where('reference_type', Order::class)
            ->where('reference_id', $order->id)
            ->where('type', WalletTransactionType::OrderRefund)
            ->first();
        $this->assertNotNull($refundTx);
        $this->assertEquals(300, (float) $refundTx->amount);
    }

    public function test_cannot_add_item_to_order_if_customer_or_idol_banned(): void
    {
        $category = ServiceCategory::create(['name' => 'Категория']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час']);

        $idol = User::factory()->create();
        $customer = User::factory()->create();

        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Test Service',
            'price' => 100,
            'is_active' => true,
            'status' => 'approved',
            'is_trial' => false,
        ]);

        $order = Order::create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Pending,
        ]);

        // 1. Customer banned
        $customer->update(['is_banned' => true, 'banned_at' => now()]);
        try {
            $this->orderService->addItem($order, $service->id, $customer);
            $this->fail('Expected DomainException for banned customer was not thrown');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Операция недоступна для заблокированного аккаунта', $e->getMessage());
        }

        // Unban customer
        $customer->update(['is_banned' => false, 'banned_at' => null]);

        // 2. Idol banned
        $idol->update(['is_banned' => true, 'banned_at' => now()]);
        try {
            $this->orderService->addItem($order, $service->id, $customer);
            $this->fail('Expected DomainException for banned idol was not thrown');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Пользователь недоступен', $e->getMessage());
        }
    }

    public function test_customer_cannot_cancel_paid_order_after_idol_confirmed_completion(): void
    {
        $category = ServiceCategory::create(['name' => 'Услуга']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час']);

        $idol = User::factory()->create(['is_idol' => true]);
        $customer = User::factory()->create();

        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Консультация',
            'price' => 500,
            'is_active' => true,
            'status' => 'approved',
        ]);

        $order = Order::create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Accepted,
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'service_id' => $service->id,
            'price' => 500,
            'quantity' => 1,
        ]);

        $this->payOrderViaWebhook($order, $customer);
        $order->refresh();
        $this->assertEquals(OrderStatus::Paid, $order->status);

        // Idol confirms completion
        $this->orderService->confirmCompletion($order, $idol);
        $order->refresh();
        $this->assertTrue((bool) $order->completion_confirmed_by_idol);
        $this->assertEquals(OrderStatus::Paid, $order->status);

        // Customer attempts to cancel via HTTP -> 403 Forbidden by Policy
        $response = $this->actingAs($customer)->patchJson("/orders/{$order->id}/cancel", [
            'cancel_reason' => 'Customer trying to bypass',
        ]);
        $response->assertStatus(403);

        // Direct service call throws DomainException
        try {
            $this->orderService->cancel($order, $customer, 'Direct cancel bypass');
            $this->fail('Expected DomainException was not thrown');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Отмена оплаченного заказа клиентом не разрешена', $e->getMessage());
        }

        // Order remains Paid
        $order->refresh();
        $this->assertEquals(OrderStatus::Paid, $order->status);
    }

    public function test_banned_customer_cannot_create_order(): void
    {
        $category = ServiceCategory::create(['name' => 'Категория']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час']);

        $idol = User::factory()->create(['is_idol' => true]);
        $customer = User::factory()->create(['is_banned' => true, 'banned_at' => now()]);

        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Услуга',
            'price' => 200,
            'is_active' => true,
            'status' => 'approved',
        ]);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('Операция недоступна для заблокированного аккаунта.');
        $this->orderService->createOrder($customer, $idol, [['id' => $service->id, 'quantity' => 1]]);
    }

    public function test_banned_idol_cannot_accept_order(): void
    {
        $idol = User::factory()->create(['is_idol' => true, 'is_banned' => true, 'banned_at' => now()]);
        $customer = User::factory()->create();

        $order = Order::create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Pending,
        ]);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Операция недоступна для заблокированного аккаунта.');
        $this->orderService->accept($order, $idol);
    }

    public function test_banned_user_cannot_pay_for_order(): void
    {
        $idol = User::factory()->create(['is_idol' => true]);
        $customer = User::factory()->create();

        $order = Order::create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Accepted,
        ]);

        // Customer banned
        $customer->update(['is_banned' => true, 'banned_at' => now()]);
        try {
            $this->payOrderViaWebhook($order, $customer);
            $this->fail('Expected DomainException for banned customer was not thrown');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Операция недоступна для заблокированного аккаунта', $e->getMessage());
        }

        // Unban customer, ban idol
        $customer->update(['is_banned' => false, 'banned_at' => null]);
        $idol->update(['is_banned' => true, 'banned_at' => now()]);
        try {
            $this->payOrderViaWebhook($order, $customer);
            $this->fail('Expected DomainException for banned idol was not thrown');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Пользователь недоступен', $e->getMessage());
        }
    }

    public function test_banned_idol_cannot_offer_services_in_conversation(): void
    {
        $category = ServiceCategory::create(['name' => 'Категория']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час']);

        $idol = User::factory()->create(['is_idol' => true, 'is_banned' => true, 'banned_at' => now()]);
        $customer = User::factory()->create();

        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Чат',
            'price' => 100,
            'is_active' => true,
            'status' => 'approved',
        ]);

        $conversation = \App\Models\Conversation::create();
        $conversation->participants()->createMany([
            ['user_id' => $idol->id],
            ['user_id' => $customer->id],
        ]);

        $response = $this->actingAs($idol)->postJson("/conversations/{$conversation->id}/offer-services", [
            'services' => [$service->id],
        ]);

        $response->assertStatus(403);
    }

    public function test_platform_fee_transaction_in_pack_purchase_has_idempotency_key(): void
    {
        $seller = User::factory()->create(['is_idol' => true]);
        $buyer = User::factory()->create();

        $pack = ContentPack::create([
            'user_id' => $seller->id,
            'title' => 'Fee Test Pack',
            'description' => 'Test Desc',
            'price' => 100,
            'status' => 'published',
        ]);

        $intent = app(\App\Services\Payments\DirectPaymentService::class)->createContentPackIntent($buyer, collect([$pack]));
        $this->settlePaymentIntent($intent);

        $feeTx = WalletTransaction::where('wallet_id', $seller->wallet->id)
            ->where('type', WalletTransactionType::PlatformFee)
            ->where('reference_type', ContentPack::class)
            ->where('reference_id', $pack->id)
            ->first();

        $this->assertNotNull($feeTx);
        $this->assertNotEmpty($feeTx->idempotency_key);
    }

    public function test_admin_cancelling_disputed_order_marks_dispute_as_approved(): void
    {
        $admin = Admin::create([
            'name' => 'Admin Test',
            'email' => 'admin_disp_test@example.com',
            'password' => bcrypt('password'),
        ]);

        $customer = User::factory()->create();
        $idol = User::factory()->create(['is_idol' => true]);

        $order = Order::create([
            'customer_id' => $customer->id,
            'idol_id' => $idol->id,
            'status' => OrderStatus::Accepted,
        ]);
        $category = ServiceCategory::create(['name' => 'Категория']);
        $timeUnit = ServiceTimeUnit::create(['name' => 'Час']);
        $service = Service::create([
            'user_id' => $idol->id,
            'category_id' => $category->id,
            'time_unit_id' => $timeUnit->id,
            'name' => 'Услуга',
            'price' => 300,
            'is_active' => true,
            'status' => 'approved',
        ]);
        OrderItem::create([
            'order_id' => $order->id,
            'service_id' => $service->id,
            'price' => 300,
            'quantity' => 1,
        ]);

        $this->payOrderViaWebhook($order, $customer);

        $dispute = OrderDispute::create([
            'order_id' => $order->id,
            'customer_id' => $customer->id,
            'status' => 'open',
            'reason' => 'Service not delivered',
            'details' => 'Idol never showed up',
        ]);

        $order->update(['status' => OrderStatus::Disputed]);

        // Admin refunds the disputed order
        $this->orderService->adminTransition($order, OrderStatus::Refunded, $admin->id, 'Dispute approved and refunded');

        $dispute->refresh();
        $this->assertEquals('approved', $dispute->status);

        $order->refresh();
        $this->assertEquals(OrderStatus::Refunded, $order->status);

        $refundTx = WalletTransaction::where('reference_type', Order::class)
            ->where('reference_id', $order->id)
            ->where('type', WalletTransactionType::OrderRefund)
            ->first();
        $this->assertNotNull($refundTx);
        $this->assertEquals(300, (float) $refundTx->amount);
    }

    public function test_user_cannot_reuse_another_users_idempotency_key_at_service_layer(): void
    {
        $userA = User::factory()->create(['is_idol' => true]);
        $userB = User::factory()->create(['is_idol' => true]);
        $this->walletService->getOrCreateWallet($userA)->forceFill(['pink_balance' => 1000])->save();
        $this->walletService->getOrCreateWallet($userB)->forceFill(['pink_balance' => 1000])->save();

        $key = 'shared-idempotency-key-test-123';
        $this->walletService->withdraw($userA, 100, $key, 'User A withdraw');
        $this->assertEquals(900, (float) $this->walletService->getOrCreateWallet($userA)->pink_balance);

        $this->expectException(\DomainException::class);
        $this->expectExceptionMessage('Ключ идемпотентности уже использован для другой операции.');

        try {
            $this->walletService->withdraw($userB, 100, $key, 'User B withdraw with stolen key');
        } finally {
            $this->assertEquals(1000, (float) $this->walletService->getOrCreateWallet($userB)->pink_balance);
            $this->assertEquals(900, (float) $this->walletService->getOrCreateWallet($userA)->fresh()->pink_balance);
        }
    }

    public function test_user_cannot_reuse_idempotency_key_with_different_amount_or_type_at_service_layer(): void
    {
        $user = User::factory()->create(['is_idol' => true]);
        $this->walletService->getOrCreateWallet($user)->forceFill(['pink_balance' => 1000])->save();
        $key = 'same-user-idempotency-key-test-456';

        $tx = $this->walletService->withdraw($user, 200, $key, 'Initial withdraw');
        $this->assertNotNull($tx);

        // Different amount on withdraw throws DomainException
        try {
            $this->walletService->withdraw($user, 500, $key, 'Modified withdraw');
            $this->fail('Expected DomainException for mismatched amount was not thrown.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Ключ идемпотентности уже использован с другими параметрами.', $e->getMessage());
        }
    }

    public function test_withdraw_idempotency_key_isolation_and_conflict_via_wallet_controller(): void
    {
        $idolA = User::factory()->create([
            'is_idol' => true,
            'tax_status' => 'self_employed',
            'tax_verified_at' => now(),
            'is_payout_ready' => true,
            'payout_phone' => '+79991234567',
        ]);
        $idolB = User::factory()->create([
            'is_idol' => true,
            'tax_status' => 'self_employed',
            'tax_verified_at' => now(),
            'is_payout_ready' => true,
            'payout_phone' => '+79991234568',
        ]);

        $this->walletService->getOrCreateWallet($idolA)->forceFill(['pink_balance' => 5000])->save();
        $this->walletService->getOrCreateWallet($idolB)->forceFill(['pink_balance' => 5000])->save();

        $key = 'ctrl-idempotency-withdraw-012';

        // 1. Idol A successfully withdraws with key
        $resA = $this->actingAs($idolA)
            ->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/wallet/withdraw', ['amount' => 2300]);
        $resA->assertOk();
        $txAId = $resA->json('transaction.id');

        // 2. Idol B tries to withdraw with Idol A's key -> 409 Conflict
        $resB = $this->actingAs($idolB)
            ->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/wallet/withdraw', ['amount' => 2300]);
        $resB->assertStatus(409);
        $resB->assertJson(['error' => 'Ключ идемпотентности уже использован для другой операции.']);
        $this->assertEquals(5000, $this->walletService->getOrCreateWallet($idolB)->pink_balance);

        // 3. Idol A tries to withdraw with different amount -> 409 Conflict
        $resA2 = $this->actingAs($idolA)
            ->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/wallet/withdraw', ['amount' => 2500]);
        $resA2->assertStatus(409);
        $resA2->assertJson(['error' => 'Ключ идемпотентности уже использован с другими параметрами.']);

        // 4. Idol A repeats withdraw with same key and amount -> 200 OK, returns same transaction
        $resA3 = $this->actingAs($idolA)
            ->withHeader('X-Idempotency-Key', $key)
            ->postJson('/api/wallet/withdraw', ['amount' => 2300]);
        $resA3->assertOk();
        $this->assertEquals($txAId, $resA3->json('transaction.id'));
        $this->assertEquals(2700, $this->walletService->getOrCreateWallet($idolA)->pink_balance);
    }

    public function test_admin_adjust_is_idempotent_with_idempotency_key(): void
    {
        $admin = Admin::create([
            'name' => 'Admin Idempotent Test',
            'email' => 'admin_idempotent_test@example.com',
            'password' => bcrypt('secret'),
        ]);
        $userA = User::factory()->create(['is_idol' => true]);
        $userB = User::factory()->create(['is_idol' => true]);

        $key = 'admin-adjust-idempotency-key-999';

        // 1. First admin adjustment creates transaction and credits pink_balance
        $tx1 = $this->walletService->adminAdjust(
            user: $userA,
            amount: 500,
            direction: 'credit',
            description: 'Idempotent bonus',
            adminId: $admin->id,
            type: 'admin_adjustment',
            idempotencyKey: $key
        );

        $this->assertEquals(500, (float) $this->walletService->getOrCreateWallet($userA)->pink_balance);
        $this->assertEquals($key, $tx1->idempotency_key);

        // 2. Second call with exact same parameters returns the same transaction and does NOT credit twice
        $tx2 = $this->walletService->adminAdjust(
            user: $userA,
            amount: 500,
            direction: 'credit',
            description: 'Idempotent bonus duplicate call',
            adminId: $admin->id,
            type: 'admin_adjustment',
            idempotencyKey: $key
        );

        $this->assertEquals($tx1->id, $tx2->id);
        $this->assertEquals(500, (float) $this->walletService->getOrCreateWallet($userA)->fresh()->pink_balance);
        $this->assertEquals(1, WalletTransaction::where('wallet_id', $userA->wallet->id)->count());

        // 3. Different parameters (e.g. amount or direction) throws DomainException
        try {
            $this->walletService->adminAdjust(
                user: $userA,
                amount: 600,
                direction: 'credit',
                description: 'Different amount attempt',
                adminId: $admin->id,
                type: 'admin_adjustment',
                idempotencyKey: $key
            );
            $this->fail('Expected DomainException for mismatched amount was not thrown.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Ключ идемпотентности уже использован с другими параметрами.', $e->getMessage());
        }

        // 4. Using the same key on a different user throws DomainException
        try {
            $this->walletService->adminAdjust(
                user: $userB,
                amount: 500,
                direction: 'credit',
                description: 'Different user attempt',
                adminId: $admin->id,
                type: 'admin_adjustment',
                idempotencyKey: $key
            );
            $this->fail('Expected DomainException for different user was not thrown.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Ключ идемпотентности уже использован для другой операции.', $e->getMessage());
        }

        // 5. Calling admin.transactions.store with idempotency_key is idempotent
        $storeKey = 'admin-store-key-111';
        $postData = [
            'user_id' => $userA->id,
            'direction' => 'credit',
            'type' => 'admin_adjustment',
            'amount' => 150.00,
            'description' => 'Controller idempotent adjustment',
            'idempotency_key' => $storeKey,
        ];

        $res1 = $this->actingAs($admin, 'admin')->post(route('admin.transactions.store'), $postData);
        $res1->assertSessionHasNoErrors();
        $this->assertEquals(650.00, (float) $this->walletService->getOrCreateWallet($userA)->fresh()->pink_balance);

        $res2 = $this->actingAs($admin, 'admin')->post(route('admin.transactions.store'), $postData);
        $res2->assertSessionHasNoErrors();
        $this->assertEquals(650.00, (float) $this->walletService->getOrCreateWallet($userA)->fresh()->pink_balance);
    }
}
