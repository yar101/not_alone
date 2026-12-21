<?php

namespace App\Services;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Events\NewNotification;
use App\Models\Donation;
use App\Models\PaymentIntent;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Notifications\DonationReceivedNotification;
use App\Traits\SafeBroadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DonationService
{
    use SafeBroadcast;

    public function __construct(
        protected WalletService $walletService
    ) {}

    public function validateDonationRequest(User $donor, User $idol, float $amount): void
    {
        if (! $idol->is_idol) {
            throw new \DomainException('Донаты можно отправлять только айдолам.');
        }

        if ($donor->id === $idol->id) {
            throw new \DomainException('Нельзя отправлять донат самому себе.');
        }

        if (method_exists($donor, 'isActiveBanned') && $donor->isActiveBanned()) {
            throw new \DomainException('Операция недоступна для заблокированного аккаунта.');
        }

        if (method_exists($idol, 'isActiveBanned') && $idol->isActiveBanned()) {
            throw new \DomainException('Получатель заблокирован.');
        }

        app(TaxStatusGuardService::class)->ensureIdolCanEarn($idol);

        $minAmount = (float) PlatformSetting::get('donation_min_amount', 100.0);
        $maxAmount = (float) PlatformSetting::get('donation_max_amount', 15000.0);

        if (bccomp((string) $amount, (string) $minAmount, 2) < 0) {
            throw new \DomainException("Минимальная сумма доната составляет {$minAmount} ₽.");
        }

        if (bccomp((string) $amount, (string) $maxAmount, 2) > 0) {
            throw new \DomainException("Максимальная сумма доната составляет {$maxAmount} ₽.");
        }

        $dailyLimit = (int) PlatformSetting::get('donation_daily_limit', 10);
        $todayCount = Donation::where('donor_id', $donor->id)
            ->where('idol_id', $idol->id)
            ->where('created_at', '>=', now()->startOfDay())
            ->count();

        if ($todayCount >= $dailyLimit) {
            throw new \DomainException("Превышен дневной лимит донатов ({$dailyLimit} в день на одного айдола).");
        }
    }

    /**
     * Settle donation upon PayAnyWay webhook confirmation (instant split to idol pink_balance).
     */
    public function settleGatewayDonation(PaymentIntent $intent, string $paymentMethod = 'sbp'): Donation
    {
        $donor = User::findOrFail($intent->user_id);
        $idol = User::findOrFail($intent->idol_id);
        $payload = $intent->payload ?? [];

        $feeCoveredByDonor = (bool) ($payload['fee_covered_by_donor'] ?? false);
        $feeCoveredWithdrawal = (bool) ($payload['fee_covered_withdrawal'] ?? false);
        $message = $payload['message'] ?? null;
        $effectiveKey = (string) ($payload['idempotency_key'] ?? ('donation_pi_'.$intent->id));
        $platformFeePercent = (float) ($payload['platform_fee_percent'] ?? PlatformSetting::get('platform_fee_percent', config('services.payments.platform_fee_percent', 8.0)));

        $amountCharged = (float) $intent->amount;
        $feeAmount = (float) $intent->platform_fee;
        $netPayout = (float) bcsub((string) $amountCharged, (string) $feeAmount, 2);

        $existing = Donation::where('idempotency_key', $effectiveKey)->first();
        if ($existing) {
            $intent->update([
                'status' => PaymentIntent::STATUS_SETTLED,
                'payment_method' => $paymentMethod,
                'paid_at' => now(),
                'settled_at' => now(),
            ]);

            return $existing;
        }

        $donorWallet = $this->walletService->getOrCreateWallet($donor);
        $idolWallet = $this->walletService->getOrCreateWallet($idol);
        $lockedIdolWallet = Wallet::where('id', $idolWallet->id)->lockForUpdate()->first();

        $idolPinkBalBefore = (float) $lockedIdolWallet->pink_balance;
        $idolPinkBalAfter = (float) bcadd((string) $idolPinkBalBefore, (string) $netPayout, 2);
        $lockedIdolWallet->forceFill(['pink_balance' => $idolPinkBalAfter])->save();

        $donation = Donation::create([
            'donor_id' => $donor->id,
            'idol_id' => $idol->id,
            'amount' => $netPayout,
            'amount_charged' => $amountCharged,
            'platform_fee' => $feeAmount,
            'withdrawal_fee' => 0.00,
            'fee_covered_by_donor' => $feeCoveredByDonor,
            'fee_covered_withdrawal' => $feeCoveredWithdrawal,
            'message' => $message,
            'idempotency_key' => $effectiveKey,
        ]);

        WalletTransaction::create([
            'wallet_id' => $donorWallet->id,
            'user_id' => $donor->id,
            'type' => WalletTransactionType::DonationSent,
            'currency' => 'rub',
            'amount' => -$amountCharged,
            'balance_before' => 0.00,
            'balance_after' => 0.00,
            'held_balance_before' => 0.00,
            'held_balance_after' => 0.00,
            'status' => WalletTransactionStatus::Completed,
            'reference_type' => Donation::class,
            'reference_id' => $donation->id,
            'idempotency_key' => "donation_sent_{$donation->id}",
            'description' => "Донат для «{$idol->name}»",
            'metadata' => [
                'donation_id' => $donation->id,
                'idol_id' => $idol->id,
                'payment_intent_id' => $intent->id,
                'payment_method' => $paymentMethod,
                'net_payout' => $netPayout,
                'platform_fee' => $feeAmount,
                'fee_covered_by_donor' => $feeCoveredByDonor,
                'fee_covered_withdrawal' => $feeCoveredWithdrawal,
                'message' => $message,
            ],
        ]);

        WalletTransaction::create([
            'wallet_id' => $lockedIdolWallet->id,
            'user_id' => $idol->id,
            'type' => WalletTransactionType::DonationReceived,
            'currency' => 'pink',
            'amount' => $netPayout,
            'balance_before' => $idolPinkBalBefore,
            'balance_after' => $idolPinkBalAfter,
            'held_balance_before' => (float) $lockedIdolWallet->pink_held_balance,
            'held_balance_after' => (float) $lockedIdolWallet->pink_held_balance,
            'status' => WalletTransactionStatus::Completed,
            'reference_type' => Donation::class,
            'reference_id' => $donation->id,
            'idempotency_key' => "donation_received_{$donation->id}",
            'description' => "Донат от «{$donor->name}»",
            'metadata' => [
                'donation_id' => $donation->id,
                'donor_id' => $donor->id,
                'amount_charged' => $amountCharged,
                'platform_fee' => $feeAmount,
                'platform_fee_percent' => $platformFeePercent,
                'fee_covered_by_donor' => $feeCoveredByDonor,
                'fee_covered_withdrawal' => $feeCoveredWithdrawal,
                'message' => $message,
            ],
        ]);

        $intent->update([
            'status' => PaymentIntent::STATUS_SETTLED,
            'payment_method' => $paymentMethod,
            'paid_at' => now(),
            'settled_at' => now(),
        ]);

        DB::afterCommit(function () use ($idol, $donor, $donation, $amountCharged) {
            try {
                $idol->notify(new DonationReceivedNotification($donation));
                $this->safeBroadcast(new NewNotification('private', $idol->id));
            } catch (\Throwable $e) {
                Log::warning('Failed to dispatch donation notification: '.$e->getMessage());
            }

            if ($idol->isSelfEmployedVerified() && $idol->inn) {
                try {
                    app(PaymentGatewayInterface::class)->registerSelfEmployedReceipt(
                        inn: $idol->inn,
                        amount: $amountCharged,
                        serviceName: "Вознаграждение за поддержку создания контента #{$donation->id}",
                        clientContact: $donor->email,
                        operationId: "donation_{$donation->id}"
                    );
                } catch (\Throwable $e) {
                    Log::warning("422-FZ donation receipt error: {$e->getMessage()}");
                }
            }
        });

        return $donation;
    }

    /**
     * Direct internal settlement helper (used by tests or synchronous flows when needed).
     */
    public function send(
        User $donor,
        User $idol,
        float $amount,
        bool $feeCoveredByDonor = false,
        ?string $message = null,
        ?string $idempotencyKey = null,
        ?float $platformFeePercent = null,
        bool $feeCoveredWithdrawal = false,
        ?float $withdrawalFeePercent = null
    ): Donation {
        $this->validateDonationRequest($donor, $idol, $amount);

        $coverage = $this->walletService->calculateFeeCoverage(
            $amount,
            $feeCoveredByDonor,
            $feeCoveredWithdrawal,
            $platformFeePercent,
            $withdrawalFeePercent
        );

        return DB::transaction(function () use ($donor, $idol, $amount, $coverage, $feeCoveredByDonor, $feeCoveredWithdrawal, $message, $idempotencyKey) {
            $intent = PaymentIntent::create([
                'user_id' => $donor->id,
                'idol_id' => $idol->id,
                'payable_type' => PaymentIntent::TYPE_DONATION,
                'payable_id' => $idol->id,
                'payload' => [
                    'message' => $message,
                    'idempotency_key' => $idempotencyKey ?: ('donation_'.$donor->id.'_'.$idol->id.'_'.Str::uuid()),
                    'fee_covered_by_donor' => $feeCoveredByDonor,
                    'fee_covered_withdrawal' => $feeCoveredWithdrawal,
                    'platform_fee_percent' => $coverage['platform_fee_percent'],
                ],
                'amount' => $coverage['amount_charged'],
                'service_amount' => $amount,
                'platform_fee' => $coverage['platform_fee'],
                'customer_service_fee' => 0.00,
                'idol_fee_covered' => (float) bcsub((string) $coverage['amount_charged'], (string) $amount, 2),
                'gateway_driver' => 'stub',
                'gateway_operation_id' => 'don_sync_'.Str::lower(Str::random(12)),
                'status' => PaymentIntent::STATUS_PENDING,
            ]);

            return $this->settleGatewayDonation($intent);
        });
    }
}
