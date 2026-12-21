<?php

namespace Tests\Feature;

use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Models\Donation;
use App\Models\PaymentIntent;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\WalletTransaction;
use App\Notifications\DonationReceivedNotification;
use App\Services\Payments\PaymentWebhookService;
use App\Services\WalletService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

uses(RefreshDatabase::class);

beforeEach(function () {
    Queue::fake();
    Notification::fake();
    Cache::flush();

    config(['features.donations' => true]);
    PlatformSetting::set('platform_fee_percent', '10.0');
    PlatformSetting::set('donation_min_amount', '100');
    PlatformSetting::set('donation_max_amount', '15000');
    PlatformSetting::set('donation_daily_limit', '5');
});

function settleDonationIntent(PaymentIntent $intent): void
{
    $payload = [
        'event_id' => 'evt_'.$intent->gateway_operation_id,
        'event' => 'payment.succeeded',
        'data' => [
            'operation_id' => $intent->gateway_operation_id,
            'amount' => (float) $intent->amount,
            'payment_method' => 'sbp',
        ],
    ];
    app(PaymentWebhookService::class)->handleWebhook($payload, json_encode($payload), 'test-signature', (string) now()->timestamp);
}

it('sends donation via payment gateway PaymentIntent and credits pink immediately with 10% fee', function () {
    $donor = User::factory()->create(['is_idol' => false]);
    $idol = User::factory()->create(['is_idol' => true]);

    $walletService = app(WalletService::class);
    $donorWallet = $walletService->getOrCreateWallet($donor);
    $idolWallet = $walletService->getOrCreateWallet($idol);
    $idolWallet->forceFill(['pink_balance' => 50.00])->save();

    $response = $this->actingAs($donor)->postJson(route('users.donate', $idol->id), [
        'amount' => 500.00,
        'fee_covered_by_donor' => false,
        'message' => 'Спасибо за прекрасные стримы!',
    ]);

    $response->assertOk()->assertJsonPath('ok', true)->assertJsonPath('status', 'pending_payment');

    $intent = PaymentIntent::findOrFail($response->json('payment_intent_id'));
    settleDonationIntent($intent);

    $idolWallet->refresh();

    // Idol credited 500 - 10% (50.00) = 450.00 => 50 + 450 = 500
    expect((float) $idolWallet->pink_balance)->toBe(500.00);

    $donation = Donation::first();
    expect($donation)->not->toBeNull();
    expect((float) $donation->amount)->toBe(450.00);
    expect((float) $donation->amount_charged)->toBe(500.00);
    expect((float) $donation->platform_fee)->toBe(50.00);
    expect($donation->fee_covered_by_donor)->toBeFalse();
    expect($donation->message)->toBe('Спасибо за прекрасные стримы!');

    $donorTx = WalletTransaction::where('wallet_id', $donorWallet->id)
        ->where('type', WalletTransactionType::DonationSent)
        ->first();
    expect($donorTx)->not->toBeNull();
    expect((float) $donorTx->amount)->toBe(-500.00);
    expect($donorTx->currency)->toBe('rub');
    expect($donorTx->status)->toBe(WalletTransactionStatus::Completed);

    $idolTx = WalletTransaction::where('wallet_id', $idolWallet->id)
        ->where('type', WalletTransactionType::DonationReceived)
        ->first();
    expect($idolTx)->not->toBeNull();
    expect((float) $idolTx->amount)->toBe(450.00);
    expect($idolTx->currency)->toBe('pink');
    expect($idolTx->status)->toBe(WalletTransactionStatus::Completed);

    Notification::assertSentTo($idol, DonationReceivedNotification::class);
});

it('sends donation with fee covered by donor: idol receives 100%, donor pays fee', function () {
    $donor = User::factory()->create(['is_idol' => false]);
    $idol = User::factory()->create(['is_idol' => true]);

    $walletService = app(WalletService::class);
    $idolWallet = $walletService->getOrCreateWallet($idol);
    $idolWallet->forceFill(['pink_balance' => 0.00])->save();

    $response = $this->actingAs($donor)->postJson(route('users.donate', $idol->id), [
        'amount' => 1000.00,
        'fee_covered_by_donor' => true,
        'message' => 'Забирай полную сумму!',
    ]);

    $response->assertOk();
    settleDonationIntent(PaymentIntent::findOrFail($response->json('payment_intent_id')));

    $idolWallet->refresh();

    // Idol received exactly 1000.00
    expect((float) $idolWallet->pink_balance)->toBe(1000.00);

    $donation = Donation::first();
    expect((float) $donation->amount)->toBe(1000.00);
    expect((float) $donation->amount_charged)->toBe(1111.11);
    expect((float) $donation->platform_fee)->toBe(111.11);
    expect($donation->fee_covered_by_donor)->toBeTrue();

    $notif = new DonationReceivedNotification($donation);
    $data = $notif->toDatabase($idol);
    expect($data['fee_covered_by_donor'])->toBeTrue()
        ->and($data['message'])->toContain('(пользователь оплатил комиссию)');
});

it('forbids donating to oneself', function () {
    $idol = User::factory()->create(['is_idol' => true]);

    $response = $this->actingAs($idol)->postJson(route('users.donate', $idol->id), [
        'amount' => 100.00,
    ]);

    $response->assertStatus(422);
    $response->assertJsonFragment(['message' => 'Нельзя отправлять донат самому себе.']);
});

it('forbids donating to a non-idol', function () {
    $donor = User::factory()->create(['is_idol' => false]);
    $recipient = User::factory()->create(['is_idol' => false]);

    $response = $this->actingAs($donor)->postJson(route('users.donate', $recipient->id), [
        'amount' => 100.00,
    ]);

    $response->assertStatus(422);
    $response->assertJsonFragment(['message' => 'Донаты можно отправлять только айдолам.']);
});

it('respects min and max donation limits', function () {
    $donor = User::factory()->create(['is_idol' => false]);
    $idol = User::factory()->create(['is_idol' => true]);

    // Less than min (100)
    $resMin = $this->actingAs($donor)->postJson(route('users.donate', $idol->id), [
        'amount' => 50.00,
    ]);
    $resMin->assertStatus(422);

    // More than max (15000)
    $resMax = $this->actingAs($donor)->postJson(route('users.donate', $idol->id), [
        'amount' => 16000.00,
    ]);
    $resMax->assertStatus(422);
});

it('respects daily donation limit to the same idol', function () {
    $donor = User::factory()->create(['is_idol' => false]);
    $idol = User::factory()->create(['is_idol' => true]);

    // Send 5 donations (the daily limit)
    for ($i = 0; $i < 5; $i++) {
        $res = $this->actingAs($donor)->postJson(route('users.donate', $idol->id), [
            'amount' => 100.00,
        ]);
        $res->assertOk();
        settleDonationIntent(PaymentIntent::findOrFail($res->json('payment_intent_id')));
    }

    // 6th donation should fail
    $resFail = $this->actingAs($donor)->postJson(route('users.donate', $idol->id), [
        'amount' => 100.00,
    ]);
    $resFail->assertStatus(422);
    $resFail->assertJsonFragment(['message' => 'Превышен дневной лимит донатов (5 в день на одного айдола).']);
});

it('validates message against links and profanity', function () {
    $donor = User::factory()->create(['is_idol' => false]);
    $idol = User::factory()->create(['is_idol' => true]);

    $response = $this->actingAs($donor)->postJson(route('users.donate', $idol->id), [
        'amount' => 100.00,
        'message' => 'Заходи на https://spam.ru за призами!',
    ]);

    $response->assertStatus(422);
    $response->assertJsonValidationErrors('message');
});

it('handles idempotency smoothly without duplicating transactions', function () {
    $donor = User::factory()->create(['is_idol' => false]);
    $idol = User::factory()->create(['is_idol' => true]);

    $idempotencyKey = 'unique_donation_key_777';

    $res1 = $this->actingAs($donor)->postJson(route('users.donate', $idol->id), [
        'amount' => 200.00,
        'idempotency_key' => $idempotencyKey,
    ]);
    $res1->assertOk();
    settleDonationIntent(PaymentIntent::findOrFail($res1->json('payment_intent_id')));

    $res2 = $this->actingAs($donor)->postJson(route('users.donate', $idol->id), [
        'amount' => 200.00,
        'idempotency_key' => $idempotencyKey,
    ]);
    $res2->assertOk();
    settleDonationIntent(PaymentIntent::findOrFail($res2->json('payment_intent_id')));

    expect(Donation::count())->toBe(1);
    expect((float) $idol->getOrCreateWallet()->fresh()->pink_balance)->toBe(180.00);
});

it('restricts /users/{user}/donations index to the idol owner only', function () {
    $idol = User::factory()->create(['is_idol' => true]);
    $stranger = User::factory()->create(['is_idol' => false]);

    $response = $this->actingAs($stranger)->getJson(route('users.donations', $idol->id));
    $response->assertStatus(403);

    $responseOwner = $this->actingAs($idol)->getJson(route('users.donations', $idol->id));
    $responseOwner->assertOk();
});

it('categorizes donation notification as donation in combined notifications and loads profile and donations list', function () {
    $donor = User::factory()->create(['name' => 'Alice Donor', 'is_idol' => false]);
    $idol = User::factory()->create(['name' => 'Bob Idol', 'is_idol' => true]);

    $donateRes = $this->actingAs($donor)->postJson(route('users.donate', $idol->id), [
        'amount' => 150.00,
        'message' => 'Спасибо за прекрасное настроение!',
    ]);
    $donateRes->assertOk();
    settleDonationIntent(PaymentIntent::findOrFail($donateRes->json('payment_intent_id')));

    $donation = Donation::firstOrFail();

    Notification::assertSentTo($idol, DonationReceivedNotification::class, function ($notification) use ($donation) {
        return $notification->donation->id === $donation->id;
    });

    $donationsIndexRes = $this->actingAs($idol)->getJson(route('users.donations', $idol->id));
    $donationsIndexRes->assertOk();
    $donationsData = $donationsIndexRes->json('data');
    expect($donationsData)->toHaveCount(1);
    expect($donationsData[0]['donor']['name'])->toBe('Alice Donor');
    expect((float) $donationsData[0]['amount'])->toEqual(135.0);

    $profileRes = $this->actingAs($idol)->get(route('profile.show', $idol->id));
    $profileRes->assertOk();
});
