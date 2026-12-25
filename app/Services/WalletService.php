<?php

namespace App\Services;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\OrderStatus;
use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Events\ContentPackPurchasedEvent;
use App\Events\NewNotification;
use App\Exceptions\InsufficientFundsException;
use App\Jobs\ReleaseIdolOrderHoldJob;
use App\Models\Admin;
use App\Models\AvatarFrame;
use App\Models\ContentPack;
use App\Models\ContentPackPurchase;
use App\Models\Order;
use App\Models\PaymentIntent;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Notifications\IdolPayoutReleasedNotification;
use App\Traits\SafeBroadcast;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class WalletService
{
    use SafeBroadcast;

    public const CRITICAL_OVERDRAFT_THRESHOLD = -40000.00;

    /**
     * Calculate idol fee coverage parameters using Option A reverse calculation.
     *
     * @return array{
     *     amount_charged: float,
     *     net_payout: float,
     *     platform_fee: float,
     *     expected_withdrawal_payout: float,
     *     platform_fee_percent: float,
     *     withdrawal_fee_percent: float
     * }
     */
    public function calculateFeeCoverage(
        float $nominalAmount,
        bool $coverPlatform = false,
        bool $coverWithdrawal = false,
        ?float $customPlatformFeePercent = null,
        ?float $customWithdrawalFeePercent = null
    ): array {
        $pPercent = $customPlatformFeePercent ?? (float) PlatformSetting::get('platform_fee_percent', config('services.payments.platform_fee_percent', 8.0));
        $wPercent = $customWithdrawalFeePercent ?? (float) PlatformSetting::get('withdrawal_fee_percent', config('services.payments.withdrawal_fee_percent', 0.0));

        if ($pPercent < 0 || $pPercent >= 100) {
            throw new \InvalidArgumentException('Процент комиссии платформы должен быть в диапазоне от 0 до 99.99.');
        }
        if ($wPercent < 0 || $wPercent >= 100) {
            throw new \InvalidArgumentException('Процент комиссии на вывод должен быть в диапазоне от 0 до 99.99.');
        }

        $pFactor = $coverPlatform ? ((100.0 - $pPercent) / 100.0) : 1.0;
        $wFactor = $coverWithdrawal ? ((100.0 - $wPercent) / 100.0) : 1.0;

        $combinedFactor = $pFactor * $wFactor;
        if ($combinedFactor <= 0.0001) {
            throw new \InvalidArgumentException('Недопустимый совокупный коэффициент комиссии.');
        }

        $amountCharged = round((float) bcdiv((string) $nominalAmount, (string) $combinedFactor, 4), 2, PHP_ROUND_HALF_UP);
        $platformFee = $this->roundFee($amountCharged, $pPercent);
        $netPayout = (float) bcsub((string) $amountCharged, (string) $platformFee, 2);
        $withdrawalFee = $this->roundFee($netPayout, $wPercent);
        $expectedWithdrawalPayout = (float) bcsub((string) $netPayout, (string) $withdrawalFee, 2);

        return [
            'amount_charged' => $amountCharged,
            'net_payout' => $netPayout,
            'platform_fee' => $platformFee,
            'expected_withdrawal_payout' => $expectedWithdrawalPayout,
            'platform_fee_percent' => $pPercent,
            'withdrawal_fee_percent' => $wPercent,
        ];
    }

    /**
     * Get the user's wallet (idol earnings ledger & client payment history) or create one if it doesn't exist.
     */
    public function getOrCreateWallet(User $user): Wallet
    {
        return Wallet::firstOrCreate(
            ['user_id' => $user->id],
            [
                'currency' => 'RUB',
                'is_active' => true,
            ]
        );
    }

    /**
     * Record a direct gateway payment on the customer's transaction history when an order enters Paid.
     */
    public function recordOrderGatewayPayment(Order $order, PaymentIntent $intent): WalletTransaction
    {
        $customer = $order->customer;
        $wallet = $this->getOrCreateWallet($customer);
        $idempotencyKey = "order_gw_pay_{$order->id}_{$intent->id}";

        $existing = WalletTransaction::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        return WalletTransaction::create([
            'wallet_id' => $wallet->id,
            'user_id' => $customer->id,
            'type' => WalletTransactionType::GatewayPayment,
            'currency' => 'rub',
            'amount' => -(float) $intent->amount,
            'balance_before' => 0.00,
            'balance_after' => 0.00,
            'held_balance_before' => 0.00,
            'held_balance_after' => 0.00,
            'status' => WalletTransactionStatus::Completed,
            'reference_type' => Order::class,
            'reference_id' => $order->id,
            'idempotency_key' => $idempotencyKey,
            'description' => "Прямая оплата заказа #{$order->id}",
            'metadata' => [
                'order_id' => $order->id,
                'payment_intent_id' => $intent->id,
                'gateway_operation_id' => $intent->gateway_operation_id,
                'payment_method' => $intent->payment_method,
                'service_price' => (float) $intent->service_amount,
                'customer_service_fee' => (float) $intent->customer_service_fee,
                'idol_fee_covered' => (float) $intent->idol_fee_covered,
            ],
        ]);
    }

    /**
     * Enter 60-minute dispute window upon Order::Completed: credit idol's pink_held_balance and create Pending fees.
     */
    public function releaseHold(Order $order, ?float $platformFeePercent = null): array
    {
        if ($platformFeePercent !== null && ($platformFeePercent < 0 || $platformFeePercent > 100)) {
            throw new \InvalidArgumentException('Процент комиссии платформы должен быть в диапазоне от 0 до 100.');
        }

        return DB::transaction(function () use ($order, $platformFeePercent) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->first();
            if (! $lockedOrder) {
                return [];
            }

            $servicePrice = (float) $lockedOrder->total_price;
            $idolFeeCovered = (float) ($lockedOrder->idol_fee_covered ?? 0.00);
            $grossAmount = (float) bcadd((string) $servicePrice, (string) $idolFeeCovered, 2);

            if ($grossAmount <= 0) {
                return []; // Trial order (0 ₽)
            }

            $existingRefund = WalletTransaction::where('reference_type', Order::class)
                ->where('reference_id', $lockedOrder->id)
                ->where('type', WalletTransactionType::OrderRefund)
                ->first();

            if ($existingRefund) {
                return [];
            }

            $existingPayout = WalletTransaction::where('reference_type', Order::class)
                ->where('reference_id', $lockedOrder->id)
                ->where('type', WalletTransactionType::OrderPayout)
                ->where('status', '!=', WalletTransactionStatus::Cancelled)
                ->first();

            if ($existingPayout) {
                $existingFee = WalletTransaction::where('reference_type', Order::class)
                    ->where('reference_id', $lockedOrder->id)
                    ->where('type', WalletTransactionType::PlatformFee)
                    ->where('status', '!=', WalletTransactionStatus::Cancelled)
                    ->first();

                return ['payout' => $existingPayout, 'fee' => $existingFee];
            }

            if (! $lockedOrder->idol) {
                throw new \DomainException('Исполнитель заказа не найден.');
            }

            $idolWallet = $this->getOrCreateWallet($lockedOrder->idol);
            $lockedIdolWallet = Wallet::where('id', $idolWallet->id)->lockForUpdate()->first();

            if (! $lockedIdolWallet->is_active) {
                throw new \DomainException('Счёт исполнителя деактивирован.');
            }

            $feePercent = $platformFeePercent ?? (float) PlatformSetting::get('platform_fee_percent', config('services.payments.platform_fee_percent', 8.0));
            $feeAmount = $this->roundFee($grossAmount, $feePercent);
            $netPayout = (float) bcsub((string) $grossAmount, (string) $feeAmount, 2);

            $pinkBalBefore = (float) $lockedIdolWallet->pink_balance;
            $pinkHeldBefore = (float) $lockedIdolWallet->pink_held_balance;
            $pinkHeldAfter = (float) bcadd((string) $pinkHeldBefore, (string) $netPayout, 2);

            $lockedIdolWallet->forceFill([
                'pink_held_balance' => $pinkHeldAfter,
            ])->save();

            $windowMinutes = (int) PlatformSetting::get('order_dispute_window_minutes', 60);
            $heldUntil = now()->addMinutes($windowMinutes);

            $payoutTx = WalletTransaction::create([
                'wallet_id' => $lockedIdolWallet->id,
                'user_id' => $lockedOrder->idol_id,
                'type' => WalletTransactionType::OrderPayout,
                'currency' => 'pink',
                'amount' => $grossAmount,
                'balance_before' => $pinkBalBefore,
                'balance_after' => $pinkBalBefore,
                'held_balance_before' => $pinkHeldBefore,
                'held_balance_after' => $pinkHeldAfter,
                'status' => WalletTransactionStatus::Pending,
                'reference_type' => Order::class,
                'reference_id' => $lockedOrder->id,
                'idempotency_key' => "order_payout_{$lockedOrder->id}",
                'description' => "Оплата за заказ #{$lockedOrder->id} (удержание {$windowMinutes} мин.)",
                'metadata' => [
                    'order_id' => $lockedOrder->id,
                    'gross_amount' => $grossAmount,
                    'service_price' => $servicePrice,
                    'idol_fee_covered' => $idolFeeCovered,
                    'fee_percent' => $feePercent,
                    'fee_amount' => $feeAmount,
                    'net_payout' => $netPayout,
                    'held' => true,
                    'held_until' => $heldUntil->toIso8601String(),
                ],
            ]);

            $feeTx = WalletTransaction::create([
                'wallet_id' => $lockedIdolWallet->id,
                'user_id' => $lockedOrder->idol_id,
                'type' => WalletTransactionType::PlatformFee,
                'currency' => 'pink',
                'amount' => -$feeAmount,
                'balance_before' => $pinkBalBefore,
                'balance_after' => $pinkBalBefore,
                'held_balance_before' => $pinkHeldAfter,
                'held_balance_after' => $pinkHeldAfter,
                'status' => WalletTransactionStatus::Pending,
                'reference_type' => Order::class,
                'reference_id' => $lockedOrder->id,
                'idempotency_key' => "order_fee_{$lockedOrder->id}",
                'description' => "Комиссия платформы ({$feePercent}%) по заказу #{$lockedOrder->id}",
                'metadata' => [
                    'order_id' => $lockedOrder->id,
                    'fee_percent' => $feePercent,
                    'gross_amount' => $grossAmount,
                    'held' => true,
                ],
            ]);

            $customerFee = (float) ($lockedOrder->customer_service_fee ?? 0.00);
            if ($customerFee > 0 && $lockedOrder->customer) {
                $customerWallet = $this->getOrCreateWallet($lockedOrder->customer);
                WalletTransaction::firstOrCreate(
                    ['idempotency_key' => "order_cust_fee_{$lockedOrder->id}"],
                    [
                        'wallet_id' => $customerWallet->id,
                        'user_id' => $lockedOrder->customer_id,
                        'type' => WalletTransactionType::CustomerServiceFee,
                        'currency' => 'rub',
                        'amount' => -$customerFee,
                        'balance_before' => 0.00,
                        'balance_after' => 0.00,
                        'held_balance_before' => 0.00,
                        'held_balance_after' => 0.00,
                        'status' => WalletTransactionStatus::Pending,
                        'reference_type' => Order::class,
                        'reference_id' => $lockedOrder->id,
                        'description' => "Сервисный сбор по заказу #{$lockedOrder->id}",
                        'metadata' => [
                            'order_id' => $lockedOrder->id,
                            'fee_percent' => (float) ($lockedOrder->customer_service_fee_percent ?? 0.0),
                            'held' => true,
                        ],
                    ]
                );
            }

            DB::afterCommit(function () use ($lockedOrder, $heldUntil) {
                ReleaseIdolOrderHoldJob::dispatch($lockedOrder)->delay($heldUntil);
            });

            return ['payout' => $payoutTx, 'fee' => $feeTx];
        });
    }

    /**
     * Release held payout funds to the idol's available pink_balance after dispute window expires (Closed).
     */
    public function releaseIdolPayout(Order $order): ?WalletTransaction
    {
        return DB::transaction(function () use ($order) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->first();
            if (! $lockedOrder || $lockedOrder->status !== OrderStatus::Completed) {
                return null;
            }

            if ($lockedOrder->payout_released_at !== null) {
                return null;
            }

            if ($lockedOrder->disputes()->where('status', 'open')->exists()) {
                return null;
            }

            if (! $lockedOrder->completed_at) {
                return null;
            }

            $windowMinutes = (int) PlatformSetting::get('order_dispute_window_minutes', 60);
            $deadline = $lockedOrder->completed_at->copy()->addMinutes($windowMinutes);
            if (now()->lt($deadline)) {
                return null;
            }

            $payoutTx = WalletTransaction::where('reference_type', Order::class)
                ->where('reference_id', $lockedOrder->id)
                ->where('type', WalletTransactionType::OrderPayout)
                ->where('status', WalletTransactionStatus::Pending)
                ->first();

            if (! $payoutTx) {
                $lockedOrder->forceFill(['payout_released_at' => now()])->save();

                return null;
            }

            $grossAmount = abs((float) $payoutTx->amount);
            $payoutMeta = $payoutTx->metadata ?? [];
            $feeAmount = (float) ($payoutMeta['fee_amount'] ?? 0.0);
            $netPayout = (float) ($payoutMeta['net_payout'] ?? bcsub((string) $grossAmount, (string) $feeAmount, 2));

            if ($netPayout <= 0 && $grossAmount <= 0) {
                $lockedOrder->forceFill(['payout_released_at' => now()])->save();

                return null;
            }

            if (! $lockedOrder->idol) {
                $lockedOrder->forceFill(['payout_released_at' => now()])->save();

                return null;
            }

            $idolWallet = $this->getOrCreateWallet($lockedOrder->idol);
            $lockedIdolWallet = Wallet::where('id', $idolWallet->id)->lockForUpdate()->first();

            if (! $lockedIdolWallet->is_active) {
                $lockedOrder->forceFill(['payout_released_at' => now()])->save();

                return null;
            }

            $pinkHeldBefore = (float) $lockedIdolWallet->pink_held_balance;
            $pinkHeldAfter = max(0.00, (float) bcsub((string) $pinkHeldBefore, (string) $netPayout, 2));
            $pinkBalBefore = (float) $lockedIdolWallet->pink_balance;
            $pinkBalAfter = (float) bcadd((string) $pinkBalBefore, (string) $netPayout, 2);

            $lockedIdolWallet->forceFill([
                'pink_balance' => $pinkBalAfter,
                'pink_held_balance' => $pinkHeldAfter,
            ])->save();

            $payoutMeta['held'] = false;
            $payoutMeta['released_at'] = now()->toISOString();

            $feeTx = WalletTransaction::where('reference_type', Order::class)
                ->where('reference_id', $lockedOrder->id)
                ->where('type', WalletTransactionType::PlatformFee)
                ->where('status', WalletTransactionStatus::Pending)
                ->first();

            $payoutBalAfter = $feeTx
                ? (float) bcadd((string) $pinkBalBefore, (string) $grossAmount, 2)
                : $pinkBalAfter;

            $payoutTx->update([
                'status' => WalletTransactionStatus::Completed,
                'currency' => 'pink',
                'balance_before' => $pinkBalBefore,
                'balance_after' => $payoutBalAfter,
                'held_balance_before' => $pinkHeldBefore,
                'held_balance_after' => $pinkHeldAfter,
                'description' => "Оплата за заказ #{$lockedOrder->id}",
                'metadata' => $payoutMeta,
            ]);

            if ($feeTx) {
                $feeMeta = $feeTx->metadata ?? [];
                $feeMeta['held'] = false;
                $feeTx->update([
                    'status' => WalletTransactionStatus::Completed,
                    'currency' => 'pink',
                    'balance_before' => $payoutBalAfter,
                    'balance_after' => $pinkBalAfter,
                    'held_balance_before' => $pinkHeldAfter,
                    'held_balance_after' => $pinkHeldAfter,
                    'metadata' => $feeMeta,
                ]);
            }

            $custFeeTx = WalletTransaction::where('reference_type', Order::class)
                ->where('reference_id', $lockedOrder->id)
                ->where('type', WalletTransactionType::CustomerServiceFee)
                ->where('status', WalletTransactionStatus::Pending)
                ->first();

            if ($custFeeTx) {
                $custFeeMeta = $custFeeTx->metadata ?? [];
                $custFeeMeta['held'] = false;
                $custFeeMeta['recognized_at'] = now()->toISOString();
                $custFeeTx->update([
                    'status' => WalletTransactionStatus::Completed,
                    'metadata' => $custFeeMeta,
                ]);
            }

            $intent = PaymentIntent::where('payable_type', PaymentIntent::TYPE_ORDER)
                ->where('payable_id', $lockedOrder->id)
                ->where('status', PaymentIntent::STATUS_HELD_SAFE_DEAL)
                ->first();

            if ($intent) {
                $intent->update([
                    'status' => PaymentIntent::STATUS_SETTLED,
                    'settled_at' => now(),
                ]);
            }

            $lockedOrder->forceFill([
                'payout_released_at' => now(),
                'status' => OrderStatus::Closed,
            ])->save();

            $lockedOrder->logStatusChange(
                OrderStatus::Completed->value,
                OrderStatus::Closed->value,
                'system',
                null,
                'Автоматическое закрытие сделки по истечении 60 минут (ст. 720 ГК РФ)'
            );

            $customerFeeAmt = (float) ($lockedOrder->customer_service_fee ?? 0.0);
            $platformReward = (float) bcadd((string) $feeAmount, (string) $customerFeeAmt, 2);

            DB::afterCommit(function () use ($lockedOrder, $netPayout, $grossAmount, $intent, $platformReward) {
                try {
                    $lockedOrder->idol?->notify(new IdolPayoutReleasedNotification($lockedOrder, $netPayout));
                    $this->safeBroadcast(new NewNotification('private', $lockedOrder->idol_id));

                    $gateway = app(PaymentGatewayInterface::class);

                    if ($intent) {
                        try {
                            $gateway->closeSafeDealSplit($intent, $netPayout, $platformReward);
                        } catch (\Throwable $splitEx) {
                            Log::warning("Safe Deal split call failed for order #{$lockedOrder->id}: {$splitEx->getMessage()}");
                        }
                    }

                    if ($lockedOrder->idol?->isSelfEmployedVerified() && $lockedOrder->idol->inn) {
                        try {
                            $npdActive = app(TaxStatusGuardService::class)->verifyAndSyncBeforeOperation($lockedOrder->idol, $gateway);

                            if ($npdActive) {
                                $lockedOrder->loadMissing('items.service.category');
                                $itemDescriptions = $lockedOrder->items->map(function ($item) {
                                    $serviceName = $item->service?->name ?? 'Онлайн-услуга';
                                    $categoryName = $item->service?->category?->name;

                                    return $categoryName
                                        ? "«{$serviceName}» (категория «{$categoryName}»)"
                                        : "«{$serviceName}»";
                                })->filter()->unique()->values()->all();

                                $receiptServiceName = $itemDescriptions !== []
                                    ? \Illuminate\Support\Str::limit("Онлайн-услуга по заказу №{$lockedOrder->id}: ".implode(', ', $itemDescriptions), 240, '…')
                                    : "Онлайн-услуга по заказу №{$lockedOrder->id}";

                                $receipt = $gateway->registerSelfEmployedReceipt(
                                    inn: $lockedOrder->idol->inn,
                                    amount: (float) ($grossAmount ?: $lockedOrder->total_price),
                                    serviceName: $receiptServiceName,
                                    clientContact: $lockedOrder->customer?->email,
                                    operationId: "order_{$lockedOrder->id}"
                                );
                                if (! empty($receipt['receipt_url'])) {
                                    $lockedOrder->forceFill(['npd_receipt_url' => $receipt['receipt_url']])->save();
                                }
                            }
                        } catch (\Throwable $npdEx) {
                            Log::warning("422-FZ receipt registration skipped/failed for order #{$lockedOrder->id}: {$npdEx->getMessage()}");
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning("Failed post-release actions for order #{$lockedOrder->id}: {$e->getMessage()}");
                }
            });

            return $payoutTx;
        });
    }

    /**
     * Direct refund to customer's original card/SBP via PaymentGatewayInterface before Closed.
     */
    public function refundHold(Order $order, ?string $reason = null): ?WalletTransaction
    {
        return DB::transaction(function () use ($order, $reason) {
            $lockedOrder = Order::where('id', $order->id)->lockForUpdate()->first();
            if (! $lockedOrder) {
                return null;
            }

            if ($lockedOrder->payout_released_at !== null) {
                throw new \DomainException('Сделка по заказу уже закрыта (ст. 720 ГК РФ), возврат средств невозможен.');
            }

            $existingRefund = WalletTransaction::where('reference_type', Order::class)
                ->where('reference_id', $lockedOrder->id)
                ->where('type', WalletTransactionType::OrderRefund)
                ->latest('id')
                ->first();

            if ($existingRefund) {
                return $existingRefund;
            }

            $intent = PaymentIntent::where('payable_type', PaymentIntent::TYPE_ORDER)
                ->where('payable_id', $lockedOrder->id)
                ->whereIn('status', [PaymentIntent::STATUS_HELD_SAFE_DEAL, PaymentIntent::STATUS_PAID])
                ->lockForUpdate()
                ->first();

            $refundAmount = $intent
                ? (float) $intent->amount
                : (float) bcadd(
                    bcadd((string) $lockedOrder->total_price, (string) ($lockedOrder->idol_fee_covered ?? 0.0), 2),
                    (string) ($lockedOrder->customer_service_fee ?? 0.0),
                    2
                );

            if ($refundAmount <= 0) {
                return null;
            }

            // Cancel any pending idol hold & platform/service fees
            $payoutTx = WalletTransaction::where('reference_type', Order::class)
                ->where('reference_id', $lockedOrder->id)
                ->where('type', WalletTransactionType::OrderPayout)
                ->where('status', WalletTransactionStatus::Pending)
                ->first();

            if ($payoutTx && $lockedOrder->idol) {
                $idolWallet = Wallet::where('user_id', $lockedOrder->idol_id)->lockForUpdate()->first();
                if ($idolWallet) {
                    $heldDeduct = (float) ($payoutTx->metadata['net_payout'] ?? abs((float) $payoutTx->amount));
                    $idolWallet->forceFill([
                        'pink_held_balance' => max(0.00, (float) bcsub((string) $idolWallet->pink_held_balance, (string) $heldDeduct, 2)),
                    ])->save();
                }

                $payoutTx->update([
                    'status' => WalletTransactionStatus::Cancelled,
                    'metadata' => array_merge($payoutTx->metadata ?? [], ['cancelled_reason' => $reason]),
                ]);
            }

            WalletTransaction::where('reference_type', Order::class)
                ->where('reference_id', $lockedOrder->id)
                ->whereIn('type', [WalletTransactionType::PlatformFee, WalletTransactionType::CustomerServiceFee])
                ->where('status', WalletTransactionStatus::Pending)
                ->update(['status' => WalletTransactionStatus::Cancelled]);

            if ($intent) {
                try {
                    app(PaymentGatewayInterface::class)->refundPayment(
                        $intent->gateway_operation_id,
                        $refundAmount,
                        $reason ?? "Возврат по заказу #{$lockedOrder->id}",
                        $intent->payment_method === 'card'
                    );
                } catch (\Throwable $e) {
                    Log::error("Gateway refund failed for order #{$lockedOrder->id}: {$e->getMessage()}");
                }

                $intent->update([
                    'status' => PaymentIntent::STATUS_REFUNDED,
                    'refunded_at' => now(),
                ]);
            }

            if (! $lockedOrder->customer) {
                return null;
            }

            $customerWallet = $this->getOrCreateWallet($lockedOrder->customer);

            return WalletTransaction::create([
                'wallet_id' => $customerWallet->id,
                'user_id' => $lockedOrder->customer_id,
                'type' => WalletTransactionType::OrderRefund,
                'currency' => 'rub',
                'amount' => $refundAmount,
                'balance_before' => 0.00,
                'balance_after' => 0.00,
                'held_balance_before' => 0.00,
                'held_balance_after' => 0.00,
                'status' => WalletTransactionStatus::Completed,
                'reference_type' => Order::class,
                'reference_id' => $lockedOrder->id,
                'idempotency_key' => "order_refund_{$lockedOrder->id}",
                'description' => "Прямой возврат на карту/СБП по заказу #{$lockedOrder->id}",
                'metadata' => [
                    'order_id' => $lockedOrder->id,
                    'reason' => $reason,
                    'net_refund' => $refundAmount,
                    'gateway_operation_id' => $intent?->gateway_operation_id,
                ],
            ]);
        });
    }

    /**
     * Settle content pack purchase after payment webhook confirmation (instant split to idol pink_balance).
     */
    public function settleContentPackIntent(PaymentIntent $intent, string $paymentMethod = 'sbp'): void
    {
        $packIds = (array) ($intent->payload['pack_ids'] ?? ($intent->payable_id ? [$intent->payable_id] : []));
        if ($packIds === []) {
            return;
        }

        $buyer = User::find($intent->user_id);
        $seller = User::find($intent->idol_id);
        if (! $buyer || ! $seller) {
            return;
        }

        $feeCoveredPlatform = (bool) ($intent->payload['fee_covered_platform'] ?? false);
        $feeCoveredWithdrawal = (bool) ($intent->payload['fee_covered_withdrawal'] ?? false);
        $platformFeePercent = (float) ($intent->payload['platform_fee_percent'] ?? PlatformSetting::get('platform_fee_percent', config('services.payments.platform_fee_percent', 8.0)));

        $packs = ContentPack::whereIn('id', $packIds)->orderBy('id')->get();
        $buyerWallet = $this->getOrCreateWallet($buyer);
        $sellerWallet = $this->getOrCreateWallet($seller);
        $lockedSellerWallet = Wallet::where('id', $sellerWallet->id)->lockForUpdate()->first();

        $createdPurchases = [];

        foreach ($packs as $pack) {
            $already = ContentPackPurchase::where('content_pack_id', $pack->id)
                ->where('user_id', $buyer->id)
                ->exists();
            if ($already) {
                continue;
            }

            $price = (float) ($pack->price ?? 0);
            $coverage = $this->calculateFeeCoverage($price, $feeCoveredPlatform, $feeCoveredWithdrawal, $platformFeePercent);
            $amountCharged = $coverage['amount_charged'];
            $feeAmount = $coverage['platform_fee'];
            $netPayout = $coverage['net_payout'];

            WalletTransaction::create([
                'wallet_id' => $buyerWallet->id,
                'user_id' => $buyer->id,
                'type' => WalletTransactionType::PackPurchase,
                'currency' => 'rub',
                'amount' => -$amountCharged,
                'balance_before' => 0.00,
                'balance_after' => 0.00,
                'held_balance_before' => 0.00,
                'held_balance_after' => 0.00,
                'status' => WalletTransactionStatus::Completed,
                'reference_type' => ContentPack::class,
                'reference_id' => $pack->id,
                'idempotency_key' => "pack_buy_{$intent->id}_{$pack->id}",
                'description' => "Покупка контент-пака «{$pack->title}»",
                'metadata' => [
                    'content_pack_id' => $pack->id,
                    'payment_intent_id' => $intent->id,
                    'payment_method' => $paymentMethod,
                    'fee_covered_platform' => $feeCoveredPlatform,
                    'fee_covered_withdrawal' => $feeCoveredWithdrawal,
                ],
            ]);

            $pinkBefore = (float) $lockedSellerWallet->pink_balance;
            $pinkGrossAfter = (float) bcadd((string) $pinkBefore, (string) $amountCharged, 2);
            $pinkNetAfter = (float) bcadd((string) $pinkBefore, (string) $netPayout, 2);

            $lockedSellerWallet->forceFill(['pink_balance' => $pinkNetAfter])->save();

            WalletTransaction::create([
                'wallet_id' => $lockedSellerWallet->id,
                'user_id' => $seller->id,
                'type' => WalletTransactionType::PackSale,
                'currency' => 'pink',
                'amount' => $amountCharged,
                'balance_before' => $pinkBefore,
                'balance_after' => $pinkGrossAfter,
                'held_balance_before' => (float) $lockedSellerWallet->pink_held_balance,
                'held_balance_after' => (float) $lockedSellerWallet->pink_held_balance,
                'status' => WalletTransactionStatus::Completed,
                'reference_type' => ContentPack::class,
                'reference_id' => $pack->id,
                'idempotency_key' => "pack_sale_{$intent->id}_{$pack->id}",
                'description' => "Продажа контент-пака «{$pack->title}»",
                'metadata' => [
                    'content_pack_id' => $pack->id,
                    'buyer_id' => $buyer->id,
                    'gross_amount' => $amountCharged,
                    'fee_amount' => $feeAmount,
                    'net_payout' => $netPayout,
                    'fee_covered_platform' => $feeCoveredPlatform,
                    'fee_covered_withdrawal' => $feeCoveredWithdrawal,
                ],
            ]);

            WalletTransaction::create([
                'wallet_id' => $lockedSellerWallet->id,
                'user_id' => $seller->id,
                'type' => WalletTransactionType::PlatformFee,
                'currency' => 'pink',
                'amount' => -$feeAmount,
                'balance_before' => $pinkGrossAfter,
                'balance_after' => $pinkNetAfter,
                'held_balance_before' => (float) $lockedSellerWallet->pink_held_balance,
                'held_balance_after' => (float) $lockedSellerWallet->pink_held_balance,
                'status' => WalletTransactionStatus::Completed,
                'reference_type' => ContentPack::class,
                'reference_id' => $pack->id,
                'idempotency_key' => "pack_fee_{$intent->id}_{$pack->id}",
                'description' => "Комиссия платформы ({$platformFeePercent}%) с продажи пака «{$pack->title}»",
                'metadata' => [
                    'content_pack_id' => $pack->id,
                    'fee_percent' => $platformFeePercent,
                ],
            ]);

            $purchase = ContentPackPurchase::create([
                'content_pack_id' => $pack->id,
                'user_id' => $buyer->id,
                'price_paid' => $price,
                'amount_charged' => $amountCharged,
                'fee_covered_platform' => $feeCoveredPlatform,
                'fee_covered_withdrawal' => $feeCoveredWithdrawal,
                'purchased_at' => now(),
            ]);

            $createdPurchases[] = ['purchase' => $purchase, 'pack' => $pack];
        }

        $intent->update([
            'status' => PaymentIntent::STATUS_SETTLED,
            'payment_method' => $paymentMethod,
            'paid_at' => now(),
            'settled_at' => now(),
        ]);

        DB::afterCommit(function () use ($createdPurchases, $seller, $buyer) {
            foreach ($createdPurchases as $entry) {
                ContentPackPurchasedEvent::dispatch($entry['purchase']);
            }
            if ($seller->isSelfEmployedVerified() && $seller->inn) {
                try {
                    $gateway = app(PaymentGatewayInterface::class);
                    foreach ($createdPurchases as $entry) {
                        $packServiceName = \Illuminate\Support\Str::limit(
                            "Доступ к авторскому цифровому фото-набору «{$entry['pack']->title}» (материалы собственного создания)",
                            240,
                            '…'
                        );
                        $gateway->registerSelfEmployedReceipt(
                            inn: $seller->inn,
                            amount: (float) $entry['purchase']->price_paid,
                            serviceName: $packServiceName,
                            clientContact: $buyer->email,
                            operationId: "pack_{$entry['purchase']->id}"
                        );
                    }
                } catch (\Throwable $e) {
                    Log::warning("422-FZ pack receipt error: {$e->getMessage()}");
                }
            }
        });
    }

    /**
     * Settle paid avatar frame purchase after payment webhook confirmation (100% platform revenue).
     */
    public function settleAvatarFrameIntent(PaymentIntent $intent, string $paymentMethod = 'sbp'): void
    {
        $user = User::find($intent->user_id);
        $frame = AvatarFrame::find($intent->payable_id);
        if (! $user || ! $frame) {
            return;
        }

        $user->avatarFrames()->syncWithoutDetaching([$frame->id]);

        $wallet = $this->getOrCreateWallet($user);
        WalletTransaction::firstOrCreate(
            ['idempotency_key' => "frame_buy_{$intent->id}"],
            [
                'wallet_id' => $wallet->id,
                'user_id' => $user->id,
                'type' => WalletTransactionType::FramePurchase,
                'currency' => 'rub',
                'amount' => -(float) $intent->amount,
                'balance_before' => 0.00,
                'balance_after' => 0.00,
                'held_balance_before' => 0.00,
                'held_balance_after' => 0.00,
                'status' => WalletTransactionStatus::Completed,
                'reference_type' => AvatarFrame::class,
                'reference_id' => $frame->id,
                'description' => "Покупка рамки аватара «{$frame->name}»",
                'metadata' => [
                    'avatar_frame_id' => $frame->id,
                    'payment_intent_id' => $intent->id,
                    'payment_method' => $paymentMethod,
                    'platform_revenue' => (float) $intent->amount,
                ],
            ]
        );

        $intent->update([
            'status' => PaymentIntent::STATUS_SETTLED,
            'payment_method' => $paymentMethod,
            'paid_at' => now(),
            'settled_at' => now(),
        ]);
    }

    /**
     * Withdraw funds from an idol's available pink_balance.
     */
    public function withdraw(
        User $user,
        float $amount,
        ?string $idempotencyKey = null,
        ?string $description = null,
        ?array $metadata = null
    ): WalletTransaction {
        $amount = round($amount, 2);

        if (! $user->is_idol) {
            throw new \DomainException('Вывод средств разрешён только айдолам.');
        }

        if (method_exists($user, 'isActiveBanned') && $user->isActiveBanned()) {
            throw new \DomainException('Операция недоступна для заблокированного аккаунта.');
        }

        if ($amount <= 0) {
            throw new \InvalidArgumentException('Сумма вывода должна быть больше нуля.');
        }

        $wallet = $this->getOrCreateWallet($user);

        if ($idempotencyKey) {
            $existing = $this->findExistingIdempotentTransaction($wallet, $idempotencyKey, WalletTransactionType::Withdrawal, $amount);
            if ($existing) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($user, $amount, $idempotencyKey, $description, $metadata, $wallet) {
                $lockedWallet = Wallet::where('id', $wallet->id)->lockForUpdate()->first();
                $lockedWallet?->setRelation('user', $user);

                if (! $lockedWallet->is_active) {
                    throw new \DomainException('Счёт деактивирован.');
                }

                if ($idempotencyKey) {
                    $existing = $this->findExistingIdempotentTransaction($lockedWallet, $idempotencyKey, WalletTransactionType::Withdrawal, $amount);
                    if ($existing) {
                        return $existing;
                    }
                }

                $available = (float) $lockedWallet->available_for_payout;
                if ($amount > $available) {
                    throw new InsufficientFundsException(
                        "Сумма вывода ({$amount} ₽) превышает доступный лимит ({$available} ₽) с учётом долговых обязательств."
                    );
                }

                if (! $lockedWallet->hasSufficientPinkBalance($amount)) {
                    throw new InsufficientFundsException(
                        "Недостаточно средств для вывода. Доступно: {$lockedWallet->pink_balance} ₽, запрошено: {$amount} ₽"
                    );
                }

                $feePercent = (float) PlatformSetting::get('withdrawal_fee_percent', config('services.payments.withdrawal_fee_percent', 0.0));
                $feeAmount = $this->roundFee($amount, $feePercent);
                $payoutAmount = (float) bcsub((string) $amount, (string) $feeAmount, 2);

                $metadata = $metadata ?? [];
                $metadata = array_merge([
                    'payout_method' => 'sbp',
                    'fee_percent' => $feePercent,
                    'fee_amount' => $feeAmount,
                    'payout_amount' => $payoutAmount,
                ], $metadata);

                $pinkBalBefore = (float) $lockedWallet->pink_balance;
                $pinkBalAfter = (float) bcsub((string) $pinkBalBefore, (string) $amount, 2);

                $lockedWallet->forceFill(['pink_balance' => $pinkBalAfter])->save();
                $this->checkOverdraftAlert($lockedWallet, $pinkBalAfter);

                return WalletTransaction::create([
                    'wallet_id' => $lockedWallet->id,
                    'user_id' => $user->id,
                    'type' => WalletTransactionType::Withdrawal,
                    'currency' => 'pink',
                    'amount' => -$amount,
                    'balance_before' => $pinkBalBefore,
                    'balance_after' => $pinkBalAfter,
                    'held_balance_before' => (float) $lockedWallet->pink_held_balance,
                    'held_balance_after' => (float) $lockedWallet->pink_held_balance,
                    'status' => WalletTransactionStatus::Completed,
                    'idempotency_key' => $idempotencyKey,
                    'description' => $description ?? 'Вывод средств по СБП',
                    'metadata' => $metadata,
                ]);
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            return $this->handleIdempotencyConflict(
                $e,
                $wallet,
                $idempotencyKey,
                WalletTransactionType::Withdrawal,
                $amount
            );
        }
    }

    /**
     * Perform an administrative balance adjustment on idol's pink_balance (only for confirmed bank incidents).
     */
    public function adminAdjust(
        User $user,
        float $amount,
        string $direction,
        ?string $description = null,
        ?int $adminId = null,
        ?string $type = null,
        ?string $idempotencyKey = null
    ): WalletTransaction {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Сумма операции должна быть больше нуля.');
        }

        if (! in_array($direction, ['credit', 'debit'], true)) {
            throw new \InvalidArgumentException('Некорректное направление операции.');
        }

        if (! $user->is_idol) {
            throw new \DomainException('Ручная корректировка счёта доступна только для заработанного счёта айдола.');
        }

        $wallet = $this->getOrCreateWallet($user);

        $txType = $type === 'withdrawal'
            ? WalletTransactionType::Withdrawal
            : WalletTransactionType::AdminAdjustment;

        if ($txType === WalletTransactionType::Withdrawal && $direction === 'credit') {
            throw new \InvalidArgumentException('Начисление не может иметь тип «withdrawal».');
        }

        if ($idempotencyKey) {
            $existing = $this->findExistingIdempotentTransaction($wallet, $idempotencyKey, $txType, $amount, $direction);
            if ($existing) {
                return $existing;
            }
        }

        try {
            return DB::transaction(function () use ($user, $amount, $direction, $description, $adminId, $wallet, $txType, $idempotencyKey) {
                $lockedWallet = Wallet::where('id', $wallet->id)->lockForUpdate()->first();
                $lockedWallet?->setRelation('user', $user);

                if (! $lockedWallet->is_active) {
                    throw new \DomainException('Счёт пользователя деактивирован.');
                }

                if ($idempotencyKey) {
                    $existing = $this->findExistingIdempotentTransaction($lockedWallet, $idempotencyKey, $txType, $amount, $direction);
                    if ($existing) {
                        return $existing;
                    }
                }

                $balanceBefore = (float) $lockedWallet->pink_balance;
                $heldBalance = (float) $lockedWallet->pink_held_balance;

                if ($direction === 'debit') {
                    if (! $lockedWallet->hasSufficientPinkBalance($amount)) {
                        throw new InsufficientFundsException(
                            "Недостаточно средств на счёте айдола. Доступно: {$balanceBefore} ₽, запрошено к списанию: {$amount} ₽."
                        );
                    }
                    $signedAmount = -$amount;
                    $balanceAfter = (float) bcsub((string) $balanceBefore, (string) $amount, 2);
                } else {
                    $signedAmount = $amount;
                    $balanceAfter = (float) bcadd((string) $balanceBefore, (string) $amount, 2);
                }

                $lockedWallet->forceFill(['pink_balance' => $balanceAfter])->save();

                $admin = $adminId ? Admin::find($adminId) : (auth('admin')->check() ? auth('admin')->user() : null);
                $effectiveAdminId = $adminId ?? (auth('admin')->check() ? auth('admin')->id() : null);

                $tx = WalletTransaction::create([
                    'wallet_id' => $lockedWallet->id,
                    'user_id' => $user->id,
                    'type' => $txType,
                    'currency' => 'pink',
                    'amount' => $signedAmount,
                    'balance_before' => $balanceBefore,
                    'balance_after' => $balanceAfter,
                    'held_balance_before' => $heldBalance,
                    'held_balance_after' => $heldBalance,
                    'status' => WalletTransactionStatus::Completed,
                    'idempotency_key' => $idempotencyKey,
                    'description' => $description ?? ($direction === 'credit' ? 'Корректировка (зачисление)' : 'Корректировка (списание)'),
                    'metadata' => [
                        'admin_id' => $effectiveAdminId,
                        'admin_name' => $admin?->name ?? 'Администратор',
                        'direction' => $direction,
                        'reason' => $description,
                    ],
                ]);

                if ($effectiveAdminId) {
                    AdminLogService::log($effectiveAdminId, 'wallet_adjustment', 'wallet_transaction', $tx->id, [
                        'user_id' => $user->id,
                        'direction' => $direction,
                        'amount' => $amount,
                        'description' => $description,
                    ]);
                }

                return $tx;
            });
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            return $this->handleIdempotencyConflict(
                $e,
                $wallet,
                $idempotencyKey,
                $txType,
                $amount,
                $direction
            );
        }
    }

    protected function findExistingIdempotentTransaction(
        Wallet $wallet,
        string $idempotencyKey,
        WalletTransactionType $expectedType,
        float $amount,
        ?string $direction = null
    ): ?WalletTransaction {
        $existing = WalletTransaction::where('wallet_id', $wallet->id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing) {
            $this->validateIdempotentTransaction($existing, $expectedType, $amount, $direction);

            return $existing;
        }

        $globalExisting = WalletTransaction::where('idempotency_key', $idempotencyKey)->first();
        if ($globalExisting && $globalExisting->wallet_id !== $wallet->id) {
            throw new \DomainException('Ключ идемпотентности уже использован для другой операции.');
        }

        return null;
    }

    protected function handleIdempotencyConflict(
        \Illuminate\Database\UniqueConstraintViolationException $e,
        Wallet $wallet,
        ?string $idempotencyKey,
        WalletTransactionType $expectedType,
        float $amount,
        ?string $direction = null
    ): WalletTransaction {
        if ($idempotencyKey) {
            $existing = WalletTransaction::where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                if ($existing->wallet_id !== $wallet->id) {
                    throw new \DomainException('Ключ идемпотентности уже использован для другой операции.');
                }
                $this->validateIdempotentTransaction($existing, $expectedType, $amount, $direction);

                return $existing;
            }
        }

        throw $e;
    }

    protected function validateIdempotentTransaction(
        WalletTransaction $existing,
        WalletTransactionType $expectedType,
        float $amount,
        ?string $direction = null
    ): void {
        if ($existing->type !== $expectedType && $existing->type?->value !== $expectedType->value) {
            throw new \DomainException('Ключ идемпотентности уже использован с другими параметрами.');
        }

        $existingAmount = number_format(abs((float) $existing->amount), 2, '.', '');
        $expectedAmount = number_format(abs($amount), 2, '.', '');
        $amountMatches = bccomp($existingAmount, $expectedAmount, 2) === 0;

        if (! $amountMatches && isset($existing->metadata['gross_amount'])) {
            $grossAmount = number_format(abs((float) $existing->metadata['gross_amount']), 2, '.', '');
            if (bccomp($grossAmount, $expectedAmount, 2) === 0) {
                $amountMatches = true;
            }
        }

        if (! $amountMatches && isset($existing->metadata['requested_amount'])) {
            $requestedAmount = number_format(abs((float) $existing->metadata['requested_amount']), 2, '.', '');
            if (bccomp($requestedAmount, $expectedAmount, 2) === 0) {
                $amountMatches = true;
            }
        }

        if (! $amountMatches) {
            throw new \DomainException('Ключ идемпотентности уже использован с другими параметрами.');
        }

        if ($direction !== null) {
            $isCredit = (float) $existing->amount > 0;
            $isDebit = (float) $existing->amount < 0;
            if ($direction === 'credit' && ! $isCredit) {
                throw new \DomainException('Ключ идемпотентности уже использован с другими параметрами.');
            }
            if ($direction === 'debit' && ! $isDebit) {
                throw new \DomainException('Ключ идемпотентности уже использован с другими параметрами.');
            }
        }
    }

    public function checkOverdraftAlert(Wallet $wallet, float $balanceAfter): void
    {
        if ($balanceAfter <= self::CRITICAL_OVERDRAFT_THRESHOLD) {
            Log::alert("Wallet #{$wallet->id} for user #{$wallet->user_id} reached critical negative balance: {$balanceAfter} RUB");
        }
    }

    public function roundFee(float $amount, float $feePercent): float
    {
        if ($feePercent <= 0 || $amount <= 0) {
            return 0.0;
        }

        return round((float) bcdiv(bcmul((string) $amount, (string) $feePercent, 4), '100', 4), 2, PHP_ROUND_HALF_UP);
    }

    public function roundToWholeRuble(float|string $amount): int
    {
        $normalized = number_format((float) $amount, 2, '.', '');
        $isNegative = str_starts_with($normalized, '-');
        $abs = ltrim($normalized, '-');
        [$rubles, $kopecks] = explode('.', $abs);

        $result = (int) $rubles + ((int) $kopecks >= 50 ? 1 : 0);

        return $isNegative ? -$result : $result;
    }
}
