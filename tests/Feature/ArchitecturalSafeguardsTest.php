<?php

use App\Enums\OrderStatus;
use App\Models\Admin;
use App\Models\ContentPack;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\PlatformSetting;
use App\Models\Review;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Notifications\SelfEmployedStatusLostNotification;
use App\Services\KudirReportService;
use App\Services\OrderService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

test('refunding a completed order auto-hides its review and reverts review rating delta', function () {
    $admin = Admin::create([
        'name' => 'Admin Guard',
        'email' => 'admin_guard@test.local',
        'password' => bcrypt('password'),
    ]);

    PlatformSetting::set('rating_delta_order_completed', 0.2);
    PlatformSetting::set('rating_delta_order_refunded', -10.0);
    PlatformSetting::set('rating_delta_review_1star', -1.2);

    $customer = User::factory()->create();
    $idol = User::factory()->create(['is_idol' => true, 'rating' => 50.00]);

    $orderService = app(OrderService::class);

    $cat = ServiceCategory::create(['name' => 'Тест']);
    $unit = ServiceTimeUnit::create(['name' => 'Час']);
    $service = Service::create([
        'user_id' => $idol->id,
        'category_id' => $cat->id,
        'time_unit_id' => $unit->id,
        'name' => 'Услуга',
        'price' => 500.00,
        'is_active' => true,
        'status' => 'approved',
    ]);

    [$order] = $orderService->createOrder($customer, $idol, [['id' => $service->id, 'quantity' => 1]]);
    $orderService->accept($order, $idol);
    $payRes = $orderService->pay($order, $customer);
    $intent = \App\Models\PaymentIntent::findOrFail($payRes['payment_intent_id']);
    $payload = [
        'event_id' => 'evt_safeguard_1',
        'event' => 'payment.succeeded',
        'data' => ['operation_id' => $intent->gateway_operation_id, 'amount' => (float) $intent->amount, 'payment_method' => 'sbp'],
    ];
    app(\App\Services\Payments\PaymentWebhookService::class)->handleWebhook($payload, json_encode($payload), 'test-signature', (string) now()->timestamp);
    $orderService->confirmCompletion($order, $customer);

    $ratingAfterComplete = (float) $idol->fresh()->rating;

    // Customer leaves 1-star review during Completed window
    $this->actingAs($customer)
        ->postJson(route('orders.review.store', $order->id), [
            'rating' => 1,
            'text' => 'Плохо',
        ])
        ->assertOk();

    $review = Review::where('order_id', $order->id)->firstOrFail();
    expect($review->is_hidden)->toBeFalse();
    expect((float) $idol->fresh()->rating)->toBe(round($ratingAfterComplete - 1.2, 2));

    // Customer disputes order and admin approves Refunded
    $orderService->dispute($order->fresh(), $customer, 'order_not_completed', 'Подробное описание причины спора по заказу');
    $dispute = OrderDispute::where('order_id', $order->id)->firstOrFail();

    $this->actingAs($admin, 'admin')
        ->patchJson("/admin/disputes/{$dispute->id}/resolve", [
            'decision' => 'approved',
            'admin_note' => 'Возврат',
        ])
        ->assertRedirect();

    expect($order->fresh()->status)->toBe(OrderStatus::Refunded);
    expect($review->fresh()->is_hidden)->toBeTrue();
    // Only -10.0 order_refunded penalty remains; -1.2 from hidden 1-star review was reverted
    expect((float) $idol->fresh()->rating)->toBe(round($ratingAfterComplete - 10.0, 2));
});

test('NPD status guard blocks paid orders, content packs, and donations with idol_npd_unavailable code', function () {
    config(['features.donations' => true]);
    $customer = User::factory()->create();
    $idol = User::factory()->create([
        'is_idol' => true,
        'tax_status' => 'npd_lost',
    ]);

    $cat = ServiceCategory::create(['name' => 'Тест']);
    $unit = ServiceTimeUnit::create(['name' => 'Час']);
    $paidService = Service::create([
        'user_id' => $idol->id,
        'category_id' => $cat->id,
        'time_unit_id' => $unit->id,
        'name' => 'Платная услуга',
        'price' => 500.00,
        'is_active' => true,
        'status' => 'approved',
    ]);
    $trialService = Service::create([
        'user_id' => $idol->id,
        'category_id' => $cat->id,
        'time_unit_id' => $unit->id,
        'name' => 'Пробная услуга',
        'price' => 500.00,
        'is_trial' => true,
        'is_active' => true,
        'status' => 'approved',
    ]);
    $pack = ContentPack::create([
        'user_id' => $idol->id,
        'title' => 'Тест пак',
        'price' => 300.00,
        'status' => 'published',
    ]);

    // Paid order blocked with idol_npd_unavailable
    $this->actingAs($customer)
        ->postJson(route('orders.store'), [
            'idol_id' => $idol->id,
            'services' => [['id' => $paidService->id, 'quantity' => 1]],
        ])
        ->assertStatus(422)
        ->assertJson(['error_code' => 'idol_npd_unavailable']);

    // Content pack purchase blocked
    $this->actingAs($customer)
        ->postJson(route('content-packs.purchase'), [
            'items' => [$pack->id],
        ])
        ->assertStatus(422)
        ->assertJson(['error_code' => 'idol_npd_unavailable']);

    // Donation blocked
    $this->actingAs($customer)
        ->postJson(route('users.donate', $idol->id), [
            'amount' => 100,
        ])
        ->assertStatus(422)
        ->assertJson(['error_code' => 'idol_npd_unavailable']);

    // Free trial order still allowed
    $this->actingAs($customer)
        ->postJson(route('orders.store'), [
            'idol_id' => $idol->id,
            'services' => [['id' => $trialService->id, 'quantity' => 1]],
        ])
        ->assertOk();
});

test('verifyAndSyncBeforeOperation blocks payout and notifies idol when NPD status is lost', function () {
    Notification::fake();

    $admin = Admin::create([
        'name' => 'Admin Payout',
        'email' => 'admin_npd_payout@test.local',
        'password' => bcrypt('password'),
    ]);

    // INN ending with 0000 triggers inactive NPD in StubPaymentGateway
    $idol = User::factory()->create([
        'is_idol' => true,
        'tax_status' => 'self_employed',
        'inn' => '770123450000',
        'payout_phone' => '+79991234567',
        'sbp_bank_id' => '100000000004',
        'is_payout_ready' => true,
    ]);

    $wallet = app(WalletService::class)->getOrCreateWallet($idol);
    $wallet->forceFill(['pink_balance' => 1500.00])->save();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.payouts.dispatch-single', $idol->id), [
            'amount' => 500.00,
            'bypass_anti_fraud' => true,
        ])
        ->assertSessionHas('error');

    $idol->refresh();
    expect($idol->tax_status)->toBe('npd_lost')
        ->and($idol->is_payout_ready)->toBeFalse();

    Notification::assertSentTo($idol, SelfEmployedStatusLostNotification::class);
});

test('manual out-of-turn payout enforces payout_manual_min_amount and Kudir reconciliation includes unsettled revenue', function () {
    $admin = Admin::create([
        'name' => 'Admin Min',
        'email' => 'admin_min@test.local',
        'password' => bcrypt('password'),
    ]);
    PlatformSetting::set('payout_manual_min_amount', '100.00');

    $idol = User::factory()->create([
        'is_idol' => true,
        'tax_status' => 'self_employed',
        'inn' => '770123456789',
        'payout_phone' => '+79991234567',
        'sbp_bank_id' => '100000000004',
        'is_payout_ready' => true,
    ]);
    $wallet = app(WalletService::class)->getOrCreateWallet($idol);
    $wallet->forceFill(['pink_balance' => 500.00])->save();

    $this->actingAs($admin, 'admin')
        ->post(route('admin.payouts.dispatch-single', $idol->id), [
            'amount' => 50.00,
            'bypass_anti_fraud' => true,
        ])
        ->assertSessionHasErrors('amount');

    $reconciliation = app(KudirReportService::class)->getNominalReconciliation();
    expect($reconciliation)->toHaveKeys([
        'active_safe_deal_orders',
        'pink_balance',
        'pink_held',
        'payouts_in_transit',
        'refunds_in_transit',
        'platform_unsettled_revenue',
        'total_users_obligations',
        'total_nominal',
    ]);
});
