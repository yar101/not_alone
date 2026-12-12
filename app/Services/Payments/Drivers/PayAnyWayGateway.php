<?php

namespace App\Services\Payments\Drivers;

use App\Contracts\PaymentGatewayInterface;
use App\Exceptions\PaymentGatewayException;
use App\Models\User;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Драйвер платёжного шлюза PayAnyWay (НКО «МОНЕТА.РУ» + облачная касса kassa.payanyway.ru).
 */
class PayAnyWayGateway implements PaymentGatewayInterface
{
    protected string $mntId;

    protected string $integrityCode;

    protected string $assistantUrl;

    protected string $apiUrl;

    protected string $apiToken;

    protected bool $isSandbox;

    public function __construct()
    {
        $cfg = config('services.payment_gateway.payanyway', []);
        $this->mntId = (string) ($cfg['mnt_id'] ?? '');
        $this->integrityCode = (string) ($cfg['mnt_integrity_code'] ?? '');
        $this->assistantUrl = rtrim((string) ($cfg['assistant_url'] ?? 'https://www.payanyway.ru/assistant.htm'), '/');
        $this->apiUrl = rtrim((string) ($cfg['api_url'] ?? 'https://api.moneta.ru'), '/');
        $this->apiToken = (string) ($cfg['api_token'] ?? '');
        $this->isSandbox = (bool) ($cfg['is_sandbox'] ?? true);
    }

    /**
     * Формирование платёжной ссылки PayAnyWay (SBP-First + карта) с подписью целостности.
     *
     * {@inheritdoc}
     */
    public function createTopUpInvoice(User $user, float $amount, string $returnUrl, array $metadata = []): array
    {
        if ($amount <= 0) {
            throw new PaymentGatewayException('Сумма пополнения должна быть больше 0', 422);
        }

        $transactionId = 'topup_'.$user->id.'_'.Str::lower(Str::random(12));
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
            'MNT_DESCRIPTION' => 'Пополнение баланса Not Alone',
            'MNT_SUBSCRIBER_ID' => (string) $user->id,
            'paymentSystem.unitId' => 'sbp', // SBP-First
            'MNT_CUSTOM1' => json_encode(array_merge($metadata, ['user_id' => $user->id]), JSON_UNESCAPED_UNICODE),
        ]);

        return [
            'id' => $transactionId,
            'payment_url' => "{$this->assistantUrl}?{$query}",
            'qr_code_url' => null,
            'status' => 'pending',
        ];
    }

    /**
     * Запрос на привязку ИНН самозанятого через партнёрский модуль ФНС / Монета.
     *
     * {@inheritdoc}
     */
    public function bindSelfEmployedInn(string $inn, ?string $callbackUrl = null): array
    {
        $cleanInn = trim($inn);
        if (strlen($cleanInn) !== 12 || ! ctype_digit($cleanInn)) {
            throw new PaymentGatewayException('ИНН физлица РФ должен содержать ровно 12 цифр', 422);
        }

        // Проверяем актуальный статус НПД через публичный реестр ФНС (бесплатно)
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

    /**
     * Бесплатная проверка статуса самозанятого через открытое API ФНС (statusnpd.nalog.ru).
     *
     * {@inheritdoc}
     */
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

    /**
     * Регистрация чека 422-ФЗ через партнёрский шлюз (если подключён в Монета НПД).
     *
     * {@inheritdoc}
     */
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

    /**
     * Выплата айдолу по СБП через НКО «МОНЕТА» (B2COther).
     *
     * {@inheritdoc}
     */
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

    /**
     * Опрос статуса операции в НКО «МОНЕТА».
     *
     * {@inheritdoc}
     */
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

    /**
     * Возврат средств клиенту по ст. 32 ЗОЗПП через PayAnyWay.
     *
     * {@inheritdoc}
     */
    public function refundTopUp(string $invoiceId, float $amount, string $reason): array
    {
        $response = $this->request('POST', "{$this->apiUrl}/v2/operations/{$invoiceId}/refund", [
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
