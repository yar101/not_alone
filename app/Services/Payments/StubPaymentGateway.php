<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Exceptions\PaymentGatewayException;
use App\Models\PaymentIntent;
use App\Models\User;
use Illuminate\Support\Str;

class StubPaymentGateway implements PaymentGatewayInterface
{
    public function createSafeDealPayment(PaymentIntent $intent, string $returnUrl): array
    {
        return $this->buildStubCheckout($intent, $returnUrl, 'safe_deal');
    }

    public function closeSafeDealSplit(PaymentIntent $intent, float $netIdolPayout, float $platformReward): array
    {
        return [
            'split_id' => 'stub_split_'.Str::lower(Str::random(12)),
            'status' => 'settled',
        ];
    }

    public function createDirectSplitPayment(PaymentIntent $intent, string $returnUrl): array
    {
        return $this->buildStubCheckout($intent, $returnUrl, 'direct_split');
    }

    public function createPlatformPayment(PaymentIntent $intent, string $returnUrl): array
    {
        return $this->buildStubCheckout($intent, $returnUrl, 'platform');
    }

    protected function buildStubCheckout(PaymentIntent $intent, string $returnUrl, string $flow): array
    {
        if ((float) $intent->amount <= 0) {
            throw new PaymentGatewayException('Сумма оплаты должна быть больше 0', 422);
        }

        $operationId = $intent->gateway_operation_id ?: ('stub_op_'.Str::lower(Str::random(16)));
        $baseUrl = rtrim((string) (config('app.url') ?? 'http://localhost'), '/');
        $query = http_build_query(['return_url' => $returnUrl, 'flow' => $flow]);

        return [
            'id' => $operationId,
            'payment_url' => "{$baseUrl}/stub-payments/pay/{$operationId}?{$query}",
            'qr_code_url' => "{$baseUrl}/stub-payments/qr/{$operationId}",
            'status' => 'pending',
        ];
    }

    public function bindSelfEmployedInn(string $inn, ?string $callbackUrl = null): array
    {
        $cleanInn = trim($inn);

        if (strlen($cleanInn) !== 12 || ! ctype_digit($cleanInn)) {
            throw new PaymentGatewayException('ИНН физлица РФ должен содержать ровно 12 цифр', 422);
        }

        if ($cleanInn === '000000000000') {
            throw new PaymentGatewayException('Тестовый ИНН 000000000000 отклонён ФНС', 422);
        }

        return [
            'bind_id' => 'stub_bind_'.Str::lower(Str::random(12)),
            'inn' => $cleanInn,
            'status' => 'bound',
            'message' => 'ИНН успешно привязан в тестовом режиме (эмуляция ФНС «Мой налог»)',
        ];
    }

    public function checkSelfEmployedStatus(string $inn): array
    {
        $cleanInn = trim($inn);

        if (str_ends_with($cleanInn, '0000')) {
            return [
                'is_self_employed' => false,
                'status' => 'inactive',
                'limit_exceeded' => false,
                'annual_income' => 0.00,
            ];
        }

        if (str_ends_with($cleanInn, '9999')) {
            return [
                'is_self_employed' => true,
                'status' => 'active',
                'limit_exceeded' => true,
                'annual_income' => 2550000.00,
            ];
        }

        return [
            'is_self_employed' => true,
            'status' => 'active',
            'limit_exceeded' => false,
            'annual_income' => 150000.00,
        ];
    }

    public function registerSelfEmployedReceipt(
        string $inn,
        float $amount,
        string $serviceName,
        ?string $clientContact = null,
        ?string $operationId = null
    ): array {
        if ($amount <= 0) {
            throw new PaymentGatewayException('Сумма чека должна быть больше 0', 422);
        }

        $receiptId = 'stub_rcpt_'.Str::lower(Str::random(14));
        $hash = md5($inn.$amount.microtime());

        return [
            'receipt_id' => $receiptId,
            'receipt_url' => "https://npd.nalog.ru/receipt/stub-{$hash}",
            'registered_at' => now()->toIso8601String(),
        ];
    }

    public function cancelSelfEmployedReceipt(string $receiptId, string $inn, string $reason): array
    {
        return [
            'cancelled' => true,
            'receipt_id' => $receiptId,
        ];
    }

    public function executePayout(User $idol, float $amount, array $requisites, string $idempotencyKey): array
    {
        if ($amount <= 0) {
            throw new PaymentGatewayException('Сумма выплаты должна быть больше 0', 422);
        }

        $phone = $requisites['phone'] ?? '';

        if (str_ends_with($phone, '0000')) {
            return [
                'payout_id' => 'stub_payout_'.Str::lower(Str::random(14)),
                'status' => 'rejected',
                'message' => 'Счёт получателя СБП заблокирован банком (тестовый отказ)',
            ];
        }

        if (str_ends_with($phone, '9999')) {
            return [
                'payout_id' => 'stub_payout_'.Str::lower(Str::random(14)),
                'status' => 'pending_bank',
                'message' => 'Платёж передан в клиринг СБП (межбанковская задержка)',
            ];
        }

        return [
            'payout_id' => 'stub_payout_'.Str::lower(Str::random(14)),
            'status' => 'settled',
            'message' => 'Выплата по СБП успешно проведена',
        ];
    }

    public function getOperationStatus(string $gatewayOperationId): array
    {
        if (str_contains($gatewayOperationId, 'rejected')) {
            $status = 'rejected';
        } elseif (str_contains($gatewayOperationId, 'pending')) {
            $status = 'pending_bank';
        } else {
            $status = 'settled';
        }

        return [
            'operation_id' => $gatewayOperationId,
            'status' => $status,
            'raw' => [
                'stub' => true,
                'checked_at' => now()->toIso8601String(),
            ],
        ];
    }

    public function refundPayment(string $gatewayOperationId, float $amount, string $reason, bool $isCardHold = false): array
    {
        return [
            'refund_id' => 'stub_ref_'.Str::lower(Str::random(14)),
            'status' => 'succeeded',
        ];
    }
}
