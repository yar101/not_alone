<?php

use App\Contracts\PaymentGatewayInterface;
use App\Exceptions\PaymentGatewayException;
use App\Models\User;
use App\Services\Payments\StubPaymentGateway;

uses(Tests\TestCase::class);

test('container resolves StubPaymentGateway in testing environment', function () {
    $gateway = app(PaymentGatewayInterface::class);

    expect($gateway)->toBeInstanceOf(StubPaymentGateway::class);
});

test('createTopUpInvoice returns mock payment and qr urls', function () {
    $gateway = new StubPaymentGateway;
    $user = new User(['email' => 'client@test.com', 'name' => 'Test Client']);
    $user->id = 123;

    $invoice = $gateway->createTopUpInvoice($user, 1000.00, 'https://example.com/return', ['coin_pack_id' => 4]);

    expect($invoice['id'])->toStartWith('stub_inv_')
        ->and($invoice['payment_url'])->toContain('/stub-payments/pay/')
        ->and($invoice['qr_code_url'])->toContain('/stub-payments/qr/')
        ->and($invoice['status'])->toBe('pending')
        ->and($invoice['amount'])->toBe(1000.00);
});

test('createTopUpInvoice throws exception for non-positive amount', function () {
    $gateway = new StubPaymentGateway;
    $user = new User;
    $user->id = 123;

    $gateway->createTopUpInvoice($user, 0.00, 'https://example.com/return');
})->throws(PaymentGatewayException::class);

test('bindSelfEmployedInn validates 12 digits and binds INN', function () {
    $gateway = new StubPaymentGateway;

    $result = $gateway->bindSelfEmployedInn('770123456789');

    expect($result['status'])->toBe('bound')
        ->and($result['inn'])->toBe('770123456789')
        ->and($result['bind_id'])->toStartWith('stub_bind_');
});

test('bindSelfEmployedInn throws exception on invalid INN length', function () {
    $gateway = new StubPaymentGateway;

    $gateway->bindSelfEmployedInn('12345');
})->throws(PaymentGatewayException::class);

test('bindSelfEmployedInn throws exception on 000000000000', function () {
    $gateway = new StubPaymentGateway;

    $gateway->bindSelfEmployedInn('000000000000');
})->throws(PaymentGatewayException::class);

test('checkSelfEmployedStatus handles normal, inactive, and limit exceeded cases', function () {
    $gateway = new StubPaymentGateway;

    $normal = $gateway->checkSelfEmployedStatus('770123456789');
    expect($normal['is_self_employed'])->toBeTrue()
        ->and($normal['limit_exceeded'])->toBeFalse();

    $inactive = $gateway->checkSelfEmployedStatus('770123450000');
    expect($inactive['is_self_employed'])->toBeFalse()
        ->and($inactive['status'])->toBe('inactive');

    $exceeded = $gateway->checkSelfEmployedStatus('770123459999');
    expect($exceeded['is_self_employed'])->toBeTrue()
        ->and($exceeded['limit_exceeded'])->toBeTrue();
});

test('registerSelfEmployedReceipt generates valid mock FNS receipt url', function () {
    $gateway = new StubPaymentGateway;

    $receipt = $gateway->registerSelfEmployedReceipt(
        '770123456789',
        1500.00,
        'Услуга совместного времяпрепровождения'
    );

    expect($receipt['receipt_url'])->toContain('https://npd.nalog.ru/receipt/stub-')
        ->and($receipt['amount'])->toBe(1500.00)
        ->and($receipt['receipt_id'])->toStartWith('stub_rcpt_');
});

test('executePayout handles settled, rejected, and pending_bank scenarios', function () {
    $gateway = new StubPaymentGateway;
    $idol = new User(['is_idol' => true]);
    $idol->id = 456;

    $settled = $gateway->executePayout($idol, 2500.00, ['phone' => '+79991234567', 'bank_id' => 'sber'], 'idemp_1');
    expect($settled['status'])->toBe('settled');

    $rejected = $gateway->executePayout($idol, 2500.00, ['phone' => '+79991230000', 'bank_id' => 'sber'], 'idemp_2');
    expect($rejected['status'])->toBe('rejected');

    $pending = $gateway->executePayout($idol, 2500.00, ['phone' => '+79991239999', 'bank_id' => 'sber'], 'idemp_3');
    expect($pending['status'])->toBe('pending_bank');
});

test('getOperationStatus and refundTopUp return valid structures', function () {
    $gateway = new StubPaymentGateway;

    $status = $gateway->getOperationStatus('op_pending_123');
    expect($status['status'])->toBe('pending_bank');

    $refund = $gateway->refundTopUp('inv_123', 500.00, 'Возврат по ст. 32 ЗОЗПП');
    expect($refund['status'])->toBe('succeeded')
        ->and($refund['refund_id'])->toStartWith('stub_ref_');
});
