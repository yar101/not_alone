<?php

namespace App\Contracts;

use App\Models\PaymentIntent;
use App\Models\User;

interface PaymentGatewayInterface
{
    /**
     * Создание платежа «Безопасной сделки» (заказ услуг, SBP-First + карты, чек БПА ПА с агентскими тегами).
     *
     * @return array{id: string, payment_url: string, qr_code_url: ?string, status: string}
     */
    public function createSafeDealPayment(PaymentIntent $intent, string $returnUrl): array;

    /**
     * Закрытие «Безопасной сделки» и сплит средств (на субсчёт айдола и счёт платформы).
     *
     * @return array{split_id: string, status: string}
     */
    public function closeSafeDealSplit(PaymentIntent $intent, float $netIdolPayout, float $platformReward): array;

    /**
     * Прямая оплата с мгновенным сплитом (контент-паки, донаты).
     *
     * @return array{id: string, payment_url: string, qr_code_url: ?string, status: string}
     */
    public function createDirectSplitPayment(PaymentIntent $intent, string $returnUrl): array;

    /**
     * Прямая оплата собственных продуктов платформы (платные рамки AvatarFrame, 100% на счёт платформы).
     *
     * @return array{id: string, payment_url: string, qr_code_url: ?string, status: string}
     */
    public function createPlatformPayment(PaymentIntent $intent, string $returnUrl): array;

    /**
     * Запрос на привязку 12-значного ИНН самозанятого айдола в ФНС («Мой налог»).
     *
     * @return array{bind_id: string, inn: string, status: string, message: ?string}
     */
    public function bindSelfEmployedInn(string $inn, ?string $callbackUrl = null): array;

    /**
     * Проверка статуса плательщика НПД и годового лимита (2.4 млн ₽) в ФНС («Мой налог»).
     *
     * @return array{is_self_employed: bool, status: string, limit_exceeded: bool, annual_income: float}
     */
    public function checkSelfEmployedStatus(string $inn): array;

    /**
     * Регистрация чека самозанятого по 422-ФЗ в ФНС («Мой налог»).
     *
     * @return array{receipt_id: string, receipt_url: string, registered_at: string}
     */
    public function registerSelfEmployedReceipt(
        string $inn,
        float $amount,
        string $serviceName,
        ?string $clientContact = null,
        ?string $operationId = null
    ): array;

    /**
     * Сторнирование чека самозанятого по 422-ФЗ (при чарджбэке или возврате).
     *
     * @return array{cancelled: bool, receipt_id: string}
     */
    public function cancelSelfEmployedReceipt(string $receiptId, string $inn, string $reason): array;

    /**
     * Выплата заработанных средств айдолу через СБП (B2COther) с расчётного/транзитного контура платформы.
     *
     * @param  array{phone: string, bank_id: string, bik?: string|null, type?: string}  $requisites
     * @return array{payout_id: string, status: string, message: ?string}
     */
    public function executePayout(User $idol, float $amount, array $requisites, string $idempotencyKey): array;

    /**
     * Опрос статуса операции по ID в платёжном шлюзе (для реконсиляции и верификации вебхуков).
     *
     * @return array{operation_id: string, status: string, raw: array<string, mixed>}
     */
    public function getOperationStatus(string $gatewayOperationId): array;

    /**
     * Прямой возврат средств на исходную карту или счёт СБП клиента (или отмена карточного холда).
     *
     * @return array{refund_id: string, status: string}
     */
    public function refundPayment(string $gatewayOperationId, float $amount, string $reason, bool $isCardHold = false): array;
}
