<?php

namespace App\Services\Payments\Drivers;

use App\Contracts\PaymentGatewayInterface;
use App\Exceptions\PaymentGatewayException;
use App\Models\PaymentIntent;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Драйвер платёжного шлюза PayAnyWay (НКО «МОНЕТА.РУ» + БПА ПА ООО «ПЭЙ ЭНИ ВЭЙ» + MonetaNPD).
 */
class PayAnyWayGateway implements PaymentGatewayInterface
{
    protected string $mntId;

    protected string $integrityCode;

    protected string $assistantUrl;

    protected string $apiUrl;

    protected string $apiToken;

    protected string $bpaUrl;

    protected string $bpaKey;

    protected string $bpaSecret;

    protected string $bpaTransitAccount;

    protected string $npdApiUrl;

    protected bool $isSandbox;

    public function __construct()
    {
        $cfg = config('services.payment_gateway.payanyway', []);
        $this->mntId = (string) ($cfg['mnt_id'] ?? '');
        $this->integrityCode = (string) ($cfg['mnt_integrity_code'] ?? '');
        $this->assistantUrl = rtrim((string) ($cfg['assistant_url'] ?? 'https://www.payanyway.ru/assistant.htm'), '/');
        $this->apiUrl = rtrim((string) ($cfg['api_url'] ?? 'https://api.moneta.ru'), '/');
        $this->apiToken = (string) ($cfg['api_token'] ?? '');
        $this->bpaUrl = rtrim((string) ($cfg['bpa_url'] ?? 'https://bpa.payanyway.ru/api'), '/');
        $this->bpaKey = (string) ($cfg['bpa_key'] ?? '');
        $this->bpaSecret = (string) ($cfg['bpa_secret'] ?? '');
        $this->bpaTransitAccount = (string) ($cfg['bpa_transit_account'] ?? '');
        $this->npdApiUrl = rtrim((string) ($cfg['npd_api_url'] ?? 'https://my.payanyway.ru/npdapi'), '/');
        $this->isSandbox = (bool) ($cfg['is_sandbox'] ?? true);
    }

    public function createSafeDealPayment(PaymentIntent $intent, string $returnUrl): array
    {
        return $this->createAssistantCheckout($intent, $returnUrl, 'Оплата заказа Not Alone (Безопасная сделка)');
    }

    public function closeSafeDealSplit(PaymentIntent $intent, float $netIdolPayout, float $platformReward): array
    {
        if (empty($this->apiToken)) {
            return [
                'split_id' => 'paw_split_'.Str::lower(Str::random(12)),
                'status' => 'settled',
            ];
        }

        $response = $this->request('POST', "{$this->apiUrl}/v2/merchant/payment", [
            'payer' => $this->bpaTransitAccount ?: $this->mntId,
            'amount' => number_format($netIdolPayout, 2, '.', ''),
            'clientTransaction' => 'split_'.$intent->id.'_'.$intent->gateway_operation_id,
            'operationInfo' => [
                'attribute' => [
                    ['key' => 'PARENTID', 'value' => (string) ($intent->safe_deal_id ?: $intent->gateway_operation_id)],
                ],
            ],
        ]);

        return [
            'split_id' => (string) ($response['id'] ?? $intent->gateway_operation_id),
            'status' => (string) ($response['status'] ?? 'settled'),
        ];
    }

    public function createDirectSplitPayment(PaymentIntent $intent, string $returnUrl): array
    {
        return $this->createAssistantCheckout($intent, $returnUrl, 'Прямая оплата Not Alone');
    }

    public function createPlatformPayment(PaymentIntent $intent, string $returnUrl): array
    {
        return $this->createAssistantCheckout($intent, $returnUrl, 'Оплата цифрового оформления Not Alone');
    }

    protected function createAssistantCheckout(PaymentIntent $intent, string $returnUrl, string $description): array
    {
        $amount = (float) $intent->amount;
        if ($amount <= 0) {
            throw new PaymentGatewayException('Сумма оплаты должна быть больше 0', 422);
        }

        $transactionId = $intent->gateway_operation_id ?: ('paw_'.$intent->id.'_'.Str::lower(Str::random(12)));
        $formattedAmount = number_format($amount, 2, '.', '');
        $currency = 'RUB';
        $testMode = $this->isSandbox ? '1' : '0';

        $signature = md5(
            $this->mntId
            .$transactionId
            .$formattedAmount
            .$currency
            .$testMode
            .$this->integrityCode
        );

        $query = http_build_query([
            'MNT_ID' => $this->mntId,
            'MNT_TRANSACTION_ID' => $transactionId,
            'MNT_AMOUNT' => $formattedAmount,
            'MNT_CURRENCY_CODE' => $currency,
            'MNT_TEST_MODE' => $testMode,
            'MNT_SIGNATURE' => $signature,
            'MNT_SUCCESS_URL' => $returnUrl,
            'MNT_FAIL_URL' => $returnUrl,
            'MNT_DESCRIPTION' => $description,
            'MNT_SUBSCRIBER_ID' => (string) $intent->user_id,
            'paymentSystem.unitId' => 'sbp', // SBP-First
            'MNT_CUSTOM1' => json_encode([
                'payment_intent_id' => $intent->id,
                'payable_type' => $intent->payable_type,
                'payable_id' => $intent->payable_id,
                'user_id' => $intent->user_id,
            ], JSON_UNESCAPED_UNICODE),
        ]);

        return [
            'id' => $transactionId,
            'payment_url' => "{$this->assistantUrl}?{$query}",
            'qr_code_url' => null,
            'status' => 'pending',
        ];
    }

    public function bindSelfEmployedInn(string $inn, ?string $callbackUrl = null): array
    {
        $cleanInn = trim($inn);
        if (strlen($cleanInn) !== 12 || ! ctype_digit($cleanInn)) {
            throw new PaymentGatewayException('ИНН физлица РФ должен содержать ровно 12 цифр', 422);
        }

        $status = $this->checkSelfEmployedStatus($cleanInn);
        if (! $status['is_self_employed']) {
            throw new PaymentGatewayException('Указанный ИНН не зарегистрирован в ФНС как плательщик НПД (самозанятый).', 422);
        }

        return [
            'bind_id' => 'paw_npd_'.Str::lower(Str::random(10)),
            'inn' => $cleanInn,
            'status' => 'active',
            'message' => 'Статус плательщика НПД подтверждён в ФНС.',
        ];
    }

    public function checkSelfEmployedStatus(string $inn): array
    {
        $cleanInn = trim($inn);
        $url = 'https://statusnpd.nalog.ru/api/v1/tracker/taxpayer_status';

        try {
            /** @var Response $response */
            $response = Http::timeout(10)->post($url, [
                'inn' => $cleanInn,
                'requestDate' => now()->format('Y-m-d'),
            ]);

            if ($response->failed()) {
                throw new PaymentGatewayException(
                    "Ошибка проверки статуса НПД в ФНС: HTTP {$response->status()}",
                    $response->status(),
                    $response->json()
                );
            }

            $data = (array) $response->json();
            $isSelfEmployed = (bool) ($data['status'] ?? false);

            return [
                'is_self_employed' => $isSelfEmployed,
                'status' => $isSelfEmployed ? 'active' : 'inactive',
                'limit_exceeded' => false,
                'annual_income' => 0.0,
            ];
        } catch (PaymentGatewayException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('payments')->error('FNS NPD status check error', [
                'inn' => $cleanInn,
                'message' => $e->getMessage(),
            ]);

            throw new PaymentGatewayException(
                "Сбой проверки статуса НПД в ФНС: {$e->getMessage()}",
                502,
                null,
                $e
            );
        }
    }

    public function registerSelfEmployedReceipt(
        string $inn,
        float $amount,
        string $serviceName,
        ?string $clientContact = null,
        ?string $operationId = null
    ): array {
        if (empty($this->apiToken)) {
            Log::channel('payments')->info('PayAnyWay 422-FZ partner module not configured; receipt delegated to self-employed idol', [
                'inn' => $inn,
                'amount' => $amount,
                'operation_id' => $operationId,
            ]);

            return [
                'receipt_id' => '',
                'receipt_url' => '',
                'registered_at' => now()->toIso8601String(),
            ];
        }

        $response = $this->request('POST', "{$this->apiUrl}/v2/npd/receipts", [
            'inn' => trim($inn),
            'amount' => number_format($amount, 2, '.', ''),
            'service_name' => $serviceName,
            'client_contact' => $clientContact,
            'external_id' => $operationId,
        ]);

        return [
            'receipt_id' => (string) ($response['id'] ?? ''),
            'receipt_url' => (string) ($response['receipt_url'] ?? ''),
            'registered_at' => (string) ($response['registered_at'] ?? now()->toIso8601String()),
        ];
    }

    public function cancelSelfEmployedReceipt(string $receiptId, string $inn, string $reason): array
    {
        if (empty($this->apiToken)) {
            return [
                'cancelled' => true,
                'receipt_id' => $receiptId,
            ];
        }

        $response = $this->request('POST', "{$this->npdApiUrl}/cancelreceipt", [
            'inn' => trim($inn),
            'receiptid' => $receiptId,
            'reason' => $reason,
        ]);

        return [
            'cancelled' => (bool) ($response['success'] ?? true),
            'receipt_id' => $receiptId,
        ];
    }

    public function executePayout(User $idol, float $amount, array $requisites, string $idempotencyKey): array
    {
        $response = $this->request('POST', "{$this->apiUrl}/v2/payouts/sbp", [
            'client_transaction' => $idempotencyKey,
            'amount' => number_format($amount, 2, '.', ''),
            'currency' => 'RUB',
            'phone' => $requisites['phone'] ?? '',
            'bank_id' => $requisites['bank_id'] ?? '',
        ]);

        $status = match ($response['status'] ?? '') {
            'SUCCEED', 'settled', 'success' => 'settled',
            'INPROGRESS', 'pending', 'processing' => 'pending_bank',
            default => 'rejected',
        };

        return [
            'payout_id' => (string) ($response['id'] ?? $idempotencyKey),
            'status' => $status,
            'message' => $response['message'] ?? null,
        ];
    }

    public function getOperationStatus(string $gatewayOperationId): array
    {
        $response = $this->request('GET', "{$this->apiUrl}/v2/operations/{$gatewayOperationId}");

        $status = match ($response['status'] ?? '') {
            'SUCCEED', 'settled', 'paid', 'success' => 'settled',
            'INPROGRESS', 'pending', 'processing' => 'pending_bank',
            default => 'rejected',
        };

        return [
            'operation_id' => $gatewayOperationId,
            'status' => $status,
            'raw' => $response,
        ];
    }

    public function refundPayment(string $gatewayOperationId, float $amount, string $reason, bool $isCardHold = false): array
    {
        if ($isCardHold && ! empty($this->bpaKey)) {
            $signature = md5($gatewayOperationId.$this->bpaSecret);
            $response = $this->request('POST', "{$this->bpaUrl}/canceloperation?key={$this->bpaKey}", [
                'signature' => $signature,
                'operation' => $gatewayOperationId,
            ]);

            return [
                'refund_id' => (string) ($response['id'] ?? $gatewayOperationId),
                'status' => (string) ($response['status'] ?? 'succeeded'),
            ];
        }

        $response = $this->request('POST', "{$this->apiUrl}/v2/operations/{$gatewayOperationId}/refund", [
            'amount' => number_format($amount, 2, '.', ''),
            'description' => $reason,
        ]);

        return [
            'refund_id' => (string) ($response['id'] ?? ''),
            'status' => (string) ($response['status'] ?? 'succeeded'),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function request(string $method, string $url, array $data = []): array
    {
        if (empty($this->apiToken)) {
            throw new PaymentGatewayException('PayAnyWay API token не настроен', 500);
        }

        try {
            /** @var Response $response */
            $response = Http::withToken($this->apiToken)
                ->acceptJson()
                ->timeout(15)
                ->send($method, $url, ['json' => $data]);

            if ($response->failed()) {
                Log::channel('payments')->error('PayAnyWay API HTTP Error', [
                    'url' => $url,
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                throw new PaymentGatewayException(
                    "Ошибка PayAnyWay API: HTTP {$response->status()}",
                    $response->status(),
                    $response->json()
                );
            }

            return (array) $response->json();
        } catch (PaymentGatewayException $e) {
            throw $e;
        } catch (\Throwable $e) {
            Log::channel('payments')->error('PayAnyWay API Connection Exception', [
                'url' => $url,
                'message' => $e->getMessage(),
            ]);

            throw new PaymentGatewayException(
                "Сбой сетевого соединения с PayAnyWay: {$e->getMessage()}",
                502,
                null,
                $e
            );
        }
    }
}
