<?php

use App\Exceptions\PaymentGatewayException;
use App\Models\PaymentIntent;
use App\Models\User;
use App\Services\Payments\Drivers\PayAnyWayGateway;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

uses(Tests\TestCase::class);

beforeEach(function () {
    Config::set('services.payment_gateway.driver', 'payanyway');
    Config::set('services.payment_gateway.payanyway.mnt_id', '12345678');
    Config::set('services.payment_gateway.payanyway.mnt_integrity_code', 'secret_integrity_123');
    Config::set('services.payment_gateway.payanyway.assistant_url', 'https://www.payanyway.ru/assistant.htm');
    Config::set('services.payment_gateway.payanyway.api_url', 'https://api.moneta.ru');
    Config::set('services.payment_gateway.payanyway.api_token', 'paw_token_789');
    Config::set('services.payment_gateway.payanyway.is_sandbox', true);
});

test('PayAnyWayGateway builds SBP-First signed payment URL', function () {
    $gateway = new PayAnyWayGateway;
    $intent = new PaymentIntent([
        'user_id' => 42,
        'payable_type' => PaymentIntent::TYPE_ORDER,
        'payable_id' => 9,
        'amount' => 500.00,
        'gateway_operation_id' => 'ord_9_abc',
    ]);
    $intent->id = 77;

    $res = $gateway->createSafeDealPayment($intent, 'https://notalone.local/orders');

    expect($res['id'])->toBe('ord_9_abc')
        ->and($res['status'])->toBe('pending')
        ->and($res['payment_url'])->toContain('https://www.payanyway.ru/assistant.htm?')
        ->and($res['payment_url'])->toContain('MNT_ID=12345678')
        ->and($res['payment_url'])->toContain('MNT_AMOUNT=500.00')
        ->and($res['payment_url'])->toContain('paymentSystem.unitId=sbp');
});

test('PayAnyWayGateway checks NPD status via public FNS API', function () {
    Http::fake([
        'https://statusnpd.nalog.ru/api/v1/tracker/taxpayer_status' => Http::response([
            'status' => true,
            'message' => 'Самозанятый',
        ], 200),
    ]);

    $gateway = new PayAnyWayGateway;
    $res = $gateway->checkSelfEmployedStatus('770123456789');

    expect($res['is_self_employed'])->toBeTrue()
        ->and($res['status'])->toBe('active')
        ->and($res['limit_exceeded'])->toBeFalse();

    Http::assertSent(fn (Request $request) => $request->url() === 'https://statusnpd.nalog.ru/api/v1/tracker/taxpayer_status'
        && $request['inn'] === '770123456789');
});

test('PayAnyWayGateway executes SBP payout', function () {
    Http::fake([
        'https://api.moneta.ru/v2/payouts/sbp' => Http::response([
            'id' => 'paw_payout_777',
            'status' => 'SUCCEED',
        ], 200),
    ]);

    $gateway = new PayAnyWayGateway;
    $idol = new User(['is_idol' => true]);
    $idol->id = 99;

    $res = $gateway->executePayout($idol, 3000.00, [
        'phone' => '+79991112233',
        'bank_id' => '100000000004',
    ], 'idemp_99_1');

    expect($res['payout_id'])->toBe('paw_payout_777')
        ->and($res['status'])->toBe('settled');
});

test('PayAnyWayGateway throws PaymentGatewayException on API error', function () {
    Http::fake([
        'https://api.moneta.ru/v2/payouts/sbp' => Http::response([
            'error' => 'Unauthorized',
        ], 401),
    ]);

    $gateway = new PayAnyWayGateway;
    $idol = new User(['is_idol' => true]);
    $idol->id = 99;

    $gateway->executePayout($idol, 3000.00, [
        'phone' => '+79991112233',
        'bank_id' => '100000000004',
    ], 'idemp_99_err');
})->throws(PaymentGatewayException::class);
