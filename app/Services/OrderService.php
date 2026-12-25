<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Events\MessageSent;
use App\Events\NewMessageReceived;
use App\Events\NewNotification;
use App\Events\OrderChanged;
use App\Events\OrderStatusChanged;
use App\Jobs\CompleteOrderJob;
use App\Models\ChatBlock;
use App\Models\Conversation;
use App\Models\Order;
use App\Models\OrderDispute;
use App\Models\PaymentIntent;
use App\Models\PlatformSetting;
use App\Models\Service;
use App\Models\User;
use App\Models\UserIdolTrial;
use App\Notifications\OrderAcceptedNotification;
use App\Notifications\OrderCancelledNotification;
use App\Notifications\OrderCompletedNotification;
use App\Notifications\OrderPaidNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class OrderService
{
    public function __construct(private ?WalletService $walletService = null)
    {
        $this->walletService = $this->walletService ?? app(WalletService::class);
    }

    // ── Public transitions (user actions) ────────────────────────────────────

    public function createOrder(User $customer, User $idol, array $requestedServices, ?string $ipAddress = null, ?string $deviceTokenHash = null): array
    {
        if ($customer->id === $idol->id) {
            throw new \DomainException('Нельзя заказать услуги у самого себя');
        }

        $serviceIds = collect($requestedServices)->pluck('id');
        $quantityMap = collect($requestedServices)->keyBy('id');

        $services = Service::whereIn('id', $serviceIds)
            ->where('user_id', $idol->id)
            ->where('is_active', true)
            ->where('status', 'approved')
            ->with(['category', 'timeUnit'])
            ->get();

        if ($services->count() !== $serviceIds->unique()->count()) {
            throw new \DomainException('Некоторые услуги недоступны');
        }

        if (method_exists($customer, 'isActiveBanned') && $customer->isActiveBanned()) {
            throw new \DomainException('Операция недоступна для заблокированного аккаунта.');
        }

        if ($idol->isActiveBanned()) {
            throw new \DomainException('Пользователь недоступен');
        }

        if (ChatBlock::active()->where('blocker_id', $idol->id)->where('blocked_id', $customer->id)->exists()) {
            throw new \DomainException('Вы заблокированы этим пользователем');
        }

        if (ChatBlock::active()->where('blocker_id', $customer->id)->where('blocked_id', $idol->id)->exists()) {
            throw new \DomainException('Вы заблокировали этого пользователя');
        }

        return DB::transaction(function () use ($customer, $idol, $services, $quantityMap, $ipAddress, $deviceTokenHash) {
            $hasUsedTrial = UserIdolTrial::where('user_id', $customer->id)
                ->where('idol_id', $idol->id)
                ->lockForUpdate()
                ->exists();

            $effectiveTrialServices = ! $hasUsedTrial
                ? $services->where('is_trial', true)
                : collect();

            if ($effectiveTrialServices->count() < $services->count()) {
                app(TaxStatusGuardService::class)->ensureIdolCanEarn($idol);
            }

            if ($effectiveTrialServices->count() > 1) {
                throw new \DomainException('Нельзя заказать более одной бесплатной услуги одновременно');
            }

            if ($effectiveTrialServices->isNotEmpty()) {
                $weeklyLimit = max(1, (int) PlatformSetting::get('trial_weekly_limit', 3));
                $windowStart = now()->subDays(7);

                $weeklyCount = UserIdolTrial::where('created_at', '>=', $windowStart)
                    ->where(function ($q) use ($customer, $ipAddress, $deviceTokenHash) {
                        $q->where('user_id', $customer->id);
                        if ($deviceTokenHash) {
                            $q->orWhere('device_token_hash', $deviceTokenHash);
                        }
                        if ($ipAddress) {
                            $q->orWhere('ip_address', $ipAddress);
                        }
                    })
                    ->lockForUpdate()
                    ->get(['id'])
                    ->count();

                if ($weeklyCount >= $weeklyLimit) {
                    throw new \DomainException("Достигнут лимит бесплатных пробных заказов (не более {$weeklyLimit} за 7 дней).");
                }
            }

            $order = Order::create([
                'customer_id' => $customer->id,
                'idol_id' => $idol->id,
                'status' => OrderStatus::Pending,
            ]);
            $order->logStatusChange(null, OrderStatus::Pending->value, 'user', $customer->id);

            foreach ($services as $service) {
                $rawQty = (int) ($quantityMap[$service->id]['quantity'] ?? 1);
                $isEffectiveTrial = $service->is_trial && ! $hasUsedTrial;
                if ($isEffectiveTrial && $rawQty > 1) {
                    throw new \DomainException('Ознакомительная услуга может быть заказана только в количестве 1 шт.');
                }
                $qty = max(1, min(100, $rawQty));
                $price = $isEffectiveTrial ? 0 : $service->price;
                $order->items()->create(['service_id' => $service->id, 'quantity' => $qty, 'price' => $price]);
            }

            if ($effectiveTrialServices->isNotEmpty()) {
                UserIdolTrial::create([
                    'user_id' => $customer->id,
                    'idol_id' => $idol->id,
                    'order_id' => $order->id,
                    'ip_address' => $ipAddress,
                    'device_token_hash' => $deviceTokenHash,
                ]);
            }

            $conversation = Conversation::create(['order_id' => $order->id]);
            $conversation->participants()->createMany([
                ['user_id' => $customer->id],
                ['user_id' => $idol->id],
            ]);

            // Calculate customer service fee immediately upon order creation
            $servicePrice = (float) $order->items()->sum(DB::raw('COALESCE(price, 0) * COALESCE(quantity, 1)'));
            $orderMaxTotal = app(PriceLimitService::class)->getOrderMaxTotal();
            if ($servicePrice > $orderMaxTotal) {
                throw new \DomainException('Сумма заказа превышает максимально допустимый лимит ('.number_format($orderMaxTotal, 0, ',', ' ').' ₽).');
            }
            $feePercent = (float) PlatformSetting::get('order_customer_service_fee_percent', config('services.payments.order_customer_service_fee_percent', 0.0));
            $serviceFee = $servicePrice > 0 ? $this->walletService->roundFee($servicePrice, $feePercent) : 0.00;
            $totalPrice = (float) bcadd((string) $servicePrice, (string) $serviceFee, 2);

            $order->update([
                'conversation_id' => $conversation->id,
                'customer_service_fee' => $serviceFee,
                'customer_service_fee_percent' => $feePercent,
            ]);

            $msg = $conversation->messages()->create([
                'sender_id' => $customer->id,
                'body' => '',
                'type' => 'system',
                'metadata' => [
                    'event' => 'order_created',
                    'order_id' => $order->id,
                    'services' => $services->map(fn ($s) => [
                        'id' => $s->id,
                        'name' => $s->name,
                        'price' => ($s->is_trial && ! $hasUsedTrial) ? 0 : $s->price,
                        'time_unit' => $s->timeUnit?->name,
                        'quantity' => ($s->is_trial && ! $hasUsedTrial) ? 1 : max(1, min(100, (int) ($quantityMap[$s->id]['quantity'] ?? 1))),
                    ])->values()->all(),
                    'service_fee' => $serviceFee,
                    'fee_percent' => $feePercent,
                    'service_price' => $servicePrice,
                    'total_price' => $totalPrice,
                ],
            ]);

            $conversation->touch();

            DB::afterCommit(function () use ($msg, $conversation, $order) {
                $msg->load('sender');
                $this->safeBroadcast(new MessageSent($msg));
                foreach ($conversation->participants as $participant) {
                    $this->safeBroadcast(new NewMessageReceived(
                        $participant->user_id,
                        $conversation->id,
                        $msg,
                        $order->id,
                    ));
                }
            });

            $order->load(['customer', 'idol', 'cancelledBy', 'items.service.timeUnit']);

            return [$order, $conversation];
        });
    }

    public function accept(Order $order, User $actor): void
    {
        if (method_exists($actor, 'isActiveBanned') && $actor->isActiveBanned()) {
            throw new \DomainException('Операция недоступна для заблокированного аккаунта.');
        }

        DB::transaction(function () use ($order, $actor) {
            $lockedOrder = Order::lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->status !== OrderStatus::Pending) {
                throw new \DomainException("Невозможно принять заказ в статусе {$lockedOrder->status->label()}");
            }

            if ($lockedOrder->customer && method_exists($lockedOrder->customer, 'isActiveBanned') && $lockedOrder->customer->isActiveBanned()) {
                throw new \DomainException('Пользователь недоступен');
            }

            $lockedOrder->logStatusChange(OrderStatus::Pending->value, OrderStatus::Accepted->value, 'user', $actor->id);
            $lockedOrder->update(['status' => OrderStatus::Accepted]);

            $this->broadcastSystemMessage($lockedOrder, [
                'sender_id' => $actor->id,
                'body' => '',
                'type' => 'system',
                'metadata' => [
                    'event' => 'order_accepted',
                    'idol_id' => $actor->id,
                    'idol_name' => $actor->name,
                    'idol_gender' => $actor->gender,
                ],
            ]);

            $this->broadcastStatusChanged($lockedOrder, 'accepted');
            $this->broadcastOrderChanged($lockedOrder);

            DB::afterCommit(function () use ($lockedOrder) {
                try {
                    $lockedOrder->customer?->notify(new OrderAcceptedNotification($lockedOrder));
                    $this->safeBroadcast(new NewNotification('private', $lockedOrder->customer_id));
                } catch (\Throwable $e) {
                    Log::warning("Failed to dispatch OrderAcceptedNotification for order #{$lockedOrder->id}: {$e->getMessage()}");
                }
            });
        });
    }

    /**
     * Initiate payment for an accepted order:
     * - Trial (0 ₽): transitions immediately to Paid without gateway.
     * - Paid (> 0 ₽): creates PaymentIntent and returns ['payment_url' => ...] for payment gateway Safe Deal.
     *
     * @return array{status: string, payment_url?: string, payment_intent_id?: int}
     */
    public function pay(Order $order, User $actor, bool $feeCoveredPlatform = false, bool $feeCoveredWithdrawal = false): array
    {
        if (method_exists($actor, 'isActiveBanned') && $actor->isActiveBanned()) {
            throw new \DomainException('Операция недоступна для заблокированного аккаунта.');
        }

        $servicePrice = (float) $order->total_price;
        if ($servicePrice > 0) {
            $intent = app(\App\Services\Payments\DirectPaymentService::class)->createOrderIntent(
                $order,
                $actor,
                $feeCoveredPlatform,
                $feeCoveredWithdrawal,
                $order->conversation_id ? route('conversations.show', ['conversation' => $order->conversation_id]) : route('orders.index')
            );

            return [
                'status' => 'pending_payment',
                'payment_url' => $intent->payment_url,
                'payment_intent_id' => $intent->id,
            ];
        }

        DB::transaction(function () use ($order, $actor, $feeCoveredPlatform, $feeCoveredWithdrawal) {
            $lockedOrder = Order::lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->status !== OrderStatus::Accepted) {
                throw new \DomainException("Невозможно оплатить заказ в статусе {$lockedOrder->status->label()}");
            }

            if ($lockedOrder->idol && method_exists($lockedOrder->idol, 'isActiveBanned') && $lockedOrder->idol->isActiveBanned()) {
                throw new \DomainException('Пользователь недоступен');
            }

            $lockedOrder->logStatusChange(OrderStatus::Accepted->value, OrderStatus::Paid->value, 'user', $actor->id);
            $lockedOrder->update([
                'status' => OrderStatus::Paid,
                'paid_at' => now(),
                'customer_service_fee' => 0.00,
                'customer_service_fee_percent' => 0.0,
                'fee_covered_platform' => $feeCoveredPlatform,
                'fee_covered_withdrawal' => $feeCoveredWithdrawal,
                'idol_fee_covered' => 0.00,
            ]);

            $this->broadcastSystemMessage($lockedOrder, [
                'sender_id' => $actor->id,
                'body' => '',
                'type' => 'system',
                'metadata' => [
                    'event' => 'order_paid',
                    'customer_id' => $actor->id,
                    'customer_name' => $actor->name,
                ],
            ]);

            $this->broadcastStatusChanged($lockedOrder, 'paid');
            $this->broadcastOrderChanged($lockedOrder);

            DB::afterCommit(function () use ($lockedOrder) {
                try {
                    $lockedOrder->idol?->notify(new OrderPaidNotification($lockedOrder));
                    $this->safeBroadcast(new NewNotification('private', $lockedOrder->idol_id));
                } catch (\Throwable $e) {
                    Log::warning("Failed to dispatch OrderPaidNotification for order #{$lockedOrder->id}: {$e->getMessage()}");
                }

                $delayHours = (float) PlatformSetting::get('order_auto_complete_delay', 72);
                CompleteOrderJob::dispatch($lockedOrder)->delay(now()->addSeconds((int) ($delayHours * 3600)));
            });
        });

        return ['status' => 'paid'];
    }

    /**
     * Finalize Accepted -> Paid transition strictly upon idempotent payment webhook.
     */
    public function confirmGatewayPayment(PaymentIntent $intent, string $paymentMethod = 'sbp', ?string $safeDealId = null): void
    {
        $lockedOrder = Order::lockForUpdate()->find($intent->payable_id);
        if (! $lockedOrder) {
            return;
        }

        if ($lockedOrder->status === OrderStatus::Paid) {
            $intent->update([
                'status' => PaymentIntent::STATUS_HELD_SAFE_DEAL,
                'payment_method' => $paymentMethod,
                'safe_deal_id' => $safeDealId ?: $intent->gateway_operation_id,
                'paid_at' => now(),
            ]);

            return;
        }

        if ($lockedOrder->status !== OrderStatus::Accepted) {
            Log::warning("Cannot confirm payment for order #{$lockedOrder->id} in status {$lockedOrder->status->value}");

            return;
        }

        $payload = $intent->payload ?? [];
        $feePercent = (float) ($payload['customer_service_fee_percent'] ?? 0.0);
        $feeCoveredPlatform = (bool) ($payload['fee_covered_platform'] ?? false);
        $feeCoveredWithdrawal = (bool) ($payload['fee_covered_withdrawal'] ?? false);

        $lockedOrder->logStatusChange(OrderStatus::Accepted->value, OrderStatus::Paid->value, 'gateway', $intent->user_id);
        $lockedOrder->update([
            'status' => OrderStatus::Paid,
            'paid_at' => now(),
            'customer_service_fee' => (float) $intent->customer_service_fee,
            'customer_service_fee_percent' => $feePercent,
            'fee_covered_platform' => $feeCoveredPlatform,
            'fee_covered_withdrawal' => $feeCoveredWithdrawal,
            'idol_fee_covered' => (float) $intent->idol_fee_covered,
        ]);

        $intent->update([
            'status' => PaymentIntent::STATUS_HELD_SAFE_DEAL,
            'payment_method' => $paymentMethod,
            'safe_deal_id' => $safeDealId ?: $intent->gateway_operation_id,
            'paid_at' => now(),
        ]);

        $this->walletService->recordOrderGatewayPayment($lockedOrder, $intent);

        $actor = $lockedOrder->customer;
        $this->broadcastSystemMessage($lockedOrder, [
            'sender_id' => $actor?->id,
            'body' => '',
            'type' => 'system',
            'metadata' => [
                'event' => 'order_paid',
                'customer_id' => $actor?->id,
                'customer_name' => $actor?->name,
            ],
        ]);

        $this->broadcastStatusChanged($lockedOrder, 'paid');
        $this->broadcastOrderChanged($lockedOrder);

        DB::afterCommit(function () use ($lockedOrder) {
            try {
                $lockedOrder->idol?->notify(new OrderPaidNotification($lockedOrder));
                $this->safeBroadcast(new NewNotification('private', $lockedOrder->idol_id));
            } catch (\Throwable $e) {
                Log::warning("Failed to dispatch OrderPaidNotification for order #{$lockedOrder->id}: {$e->getMessage()}");
            }

            $delayHours = (float) PlatformSetting::get('order_auto_complete_delay', 72);
            CompleteOrderJob::dispatch($lockedOrder)->delay(now()->addSeconds((int) ($delayHours * 3600)));
        });
    }

    public function cancel(Order $order, User $actor, string $reason): void
    {
        DB::transaction(function () use ($order, $actor, $reason) {
            $lockedOrder = Order::lockForUpdate()->findOrFail($order->id);

            if (! in_array($lockedOrder->status, [OrderStatus::Pending, OrderStatus::Accepted, OrderStatus::Paid])) {
                throw new \DomainException("Невозможно отменить заказ в статусе {$lockedOrder->status->label()}");
            }

            if ($actor->id === $lockedOrder->customer_id && $lockedOrder->status === OrderStatus::Paid) {
                throw new \DomainException('Отмена оплаченного заказа клиентом не разрешена. Откройте спор, если услуга не была оказана.');
            }

            if ($actor->id === $lockedOrder->customer_id && $lockedOrder->completion_confirmed_by_idol) {
                throw new \DomainException('Невозможно отменить заказ после того, как айдол подтвердил его выполнение. Если у вас есть претензии, откройте спор.');
            }

            $from = $lockedOrder->status->value;
            $wasPaid = $lockedOrder->status === OrderStatus::Paid;

            $lockedOrder->logStatusChange($from, OrderStatus::Cancelled->value, 'user', $actor->id, $reason);
            $lockedOrder->update([
                'status' => OrderStatus::Cancelled,
                'cancel_reason' => $reason,
                'cancelled_by' => $actor->id,
            ]);

            if ($wasPaid) {
                $this->walletService->refundHold($lockedOrder, $reason);
            }

            UserIdolTrial::where('order_id', $lockedOrder->id)->delete();

            $this->broadcastSystemMessage($lockedOrder, [
                'sender_id' => $actor->id,
                'body' => '',
                'type' => 'system',
                'metadata' => [
                    'event' => 'order_cancelled',
                    'cancelled_by' => $actor->id,
                    'cancelled_by_name' => $actor->name,
                    'cancel_reason' => $reason,
                ],
            ]);

            $this->broadcastStatusChanged($lockedOrder, 'cancelled',
                cancelledBy: $actor->id,
                cancelledByName: $actor->name,
                cancelReason: $reason,
            );
            $this->broadcastOrderChanged($lockedOrder);

            $otherId = $lockedOrder->customer_id === $actor->id ? $lockedOrder->idol_id : $lockedOrder->customer_id;
            $other = User::find($otherId);

            DB::afterCommit(function () use ($other, $otherId, $lockedOrder) {
                try {
                    $other?->notify(new OrderCancelledNotification($lockedOrder));
                    $this->safeBroadcast(new NewNotification('private', $otherId));
                } catch (\Throwable $e) {
                    Log::warning("Failed to dispatch OrderCancelledNotification for order #{$lockedOrder->id}: {$e->getMessage()}");
                }
            });
        });
    }

    public function confirmCompletion(Order $order, User $actor): array
    {
        return DB::transaction(function () use ($order, $actor) {
            $lockedOrder = Order::lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->status === OrderStatus::Completed) {
                return [
                    'confirmed' => true,
                    'completion_confirmed_by_idol' => (bool) $lockedOrder->completion_confirmed_by_idol,
                    'completion_confirmed_by_customer' => (bool) $lockedOrder->completion_confirmed_by_customer,
                ];
            }

            if ($lockedOrder->status !== OrderStatus::Paid) {
                throw new \DomainException("Невозможно подтвердить выполнение заказа в статусе {$lockedOrder->status->label()}");
            }

            $isIdol = $lockedOrder->idol_id === $actor->id;
            $field = $isIdol ? 'completion_confirmed_by_idol' : 'completion_confirmed_by_customer';
            $lockedOrder->update([$field => true]);
            $lockedOrder->refresh();

            $event = $isIdol ? 'completion_confirmed_by_idol' : 'completion_confirmed_by_customer';
            $this->broadcastSystemMessage($lockedOrder, [
                'sender_id' => $actor->id,
                'body' => '',
                'type' => 'system',
                'metadata' => ['event' => $event, 'actor_name' => $actor->name],
            ]);

            // Customer confirmation completes immediately; Idol confirmation waits for customer
            if (! $isIdol || ($lockedOrder->completion_confirmed_by_idol && $lockedOrder->completion_confirmed_by_customer)) {
                $this->complete($lockedOrder, 'user', $actor->id);
            } else {
                $this->broadcastOrderChanged($lockedOrder);
            }

            return [
                'confirmed' => true,
                'completion_confirmed_by_idol' => (bool) $lockedOrder->completion_confirmed_by_idol,
                'completion_confirmed_by_customer' => (bool) $lockedOrder->completion_confirmed_by_customer,
            ];
        });
    }

    public function dispute(Order $order, User $actor, string $reason, string $details): void
    {
        DB::transaction(function () use ($order, $actor, $reason, $details) {
            $lockedOrder = Order::lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->status !== OrderStatus::Paid && $lockedOrder->status !== OrderStatus::Completed) {
                throw new \DomainException("Невозможно открыть спор по заказу в статусе {$lockedOrder->status->label()}");
            }

            $windowMinutes = (int) PlatformSetting::get('order_dispute_window_minutes', 60);
            if ($lockedOrder->completed_at && $lockedOrder->completed_at->lt(now()->subMinutes($windowMinutes))) {
                throw new \DomainException("Время для оспаривания истекло. Спор можно открыть в течение {$windowMinutes} мин после завершения заказа.");
            }

            if ($lockedOrder->disputes()->exists()) {
                throw new \DomainException('По этому заказу уже открыт спор.');
            }

            OrderDispute::create([
                'order_id' => $lockedOrder->id,
                'customer_id' => $actor->id,
                'reason' => $reason,
                'details' => $details,
            ]);

            $fromStatus = $lockedOrder->status->value;
            $lockedOrder->logStatusChange($fromStatus, OrderStatus::Disputed->value, 'user', $actor->id, $reason);
            $lockedOrder->update(['status' => OrderStatus::Disputed]);

            $this->broadcastStatusChanged($lockedOrder, 'disputed');
            $this->broadcastOrderChanged($lockedOrder);
        });
    }

    public function addItem(Order $order, int $serviceId, User $actor): void
    {
        if (method_exists($actor, 'isActiveBanned') && $actor->isActiveBanned()) {
            throw new \DomainException('Операция недоступна для заблокированного аккаунта.');
        }

        DB::transaction(function () use ($order, $serviceId) {
            $lockedOrder = Order::lockForUpdate()->findOrFail($order->id);

            if ($lockedOrder->status !== OrderStatus::Pending) {
                throw new \DomainException('Добавлять услуги можно только к созданным заказам.');
            }

            if ($lockedOrder->idol && method_exists($lockedOrder->idol, 'isActiveBanned') && $lockedOrder->idol->isActiveBanned()) {
                throw new \DomainException('Пользователь недоступен');
            }

            $service = Service::where('id', $serviceId)
                ->where('user_id', $lockedOrder->idol_id)
                ->where('is_active', true)
                ->where('status', 'approved')
                ->with('timeUnit:id,name')
                ->firstOrFail();

            if ($service->is_trial) {
                throw new \DomainException('Ознакомительную услугу можно оформить только при создании первого заказа.');
            }

            $existing = $lockedOrder->items()->where('service_id', $service->id)->first();
            if ($existing && $existing->quantity >= 100) {
                throw new \DomainException('Превышено максимальное количество для услуги (100).');
            }
            if ($existing) {
                $existing->increment('quantity');
            } else {
                $lockedOrder->items()->create(['service_id' => $service->id, 'quantity' => 1, 'price' => $service->price]);
            }

            // Recalculate customer service fee with updated items
            $lockedOrder->load(['items.service.timeUnit']);
            $servicePrice = (float) $lockedOrder->items->sum(function ($item) {
                $price = $item->price ?? $item->service?->price ?? 0;

                return $price * ($item->quantity ?? 1);
            });
            $orderMaxTotal = app(PriceLimitService::class)->getOrderMaxTotal();
            if ($servicePrice > $orderMaxTotal) {
                throw new \DomainException('Сумма заказа превышает максимально допустимый лимит ('.number_format($orderMaxTotal, 0, ',', ' ').' ₽).');
            }
            $feePercent = (float) ($lockedOrder->customer_service_fee_percent !== null
                ? $lockedOrder->customer_service_fee_percent
                : PlatformSetting::get('order_customer_service_fee_percent', config('services.payments.order_customer_service_fee_percent', 0.0)));
            $serviceFee = $servicePrice > 0 ? $this->walletService->roundFee($servicePrice, $feePercent) : 0.00;
            $totalPrice = (float) bcadd((string) $servicePrice, (string) $serviceFee, 2);

            $lockedOrder->update([
                'customer_service_fee' => $serviceFee,
                'customer_service_fee_percent' => $feePercent,
            ]);

            if ($lockedOrder->conversation_id) {
                $allItems = $lockedOrder->items->map(fn ($item) => [
                    'id' => $item->service?->id,
                    'name' => $item->service?->name,
                    'price' => $item->price ?? $item->service?->price,
                    'time_unit' => $item->service?->timeUnit?->name,
                    'quantity' => $item->quantity ?? 1,
                ])->values()->all();

                $this->broadcastSystemMessage($lockedOrder, [
                    'sender_id' => null,
                    'body' => '',
                    'type' => 'system',
                    'metadata' => [
                        'event' => 'item_added',
                        'services' => $allItems,
                        'service_fee' => $serviceFee,
                        'fee_percent' => $feePercent,
                        'service_price' => $servicePrice,
                        'total_price' => $totalPrice,
                    ],
                ]);
            }

            $this->broadcastOrderChanged($lockedOrder);
        });
    }

    // ── Admin transition ──────────────────────────────────────────────────────

    public function adminTransition(Order $order, OrderStatus $to, int $adminId, ?string $note = null): void
    {
        DB::transaction(function () use ($order, $to, $adminId, $note) {
            $lockedOrder = Order::lockForUpdate()->find($order->id);
            if (! $lockedOrder) {
                return;
            }

            $from = $lockedOrder->status->value;

            if (! $lockedOrder->status->canTransitionTo($to)) {
                throw new \DomainException("Недопустимый переход статуса заказа из {$from} в {$to->value}.");
            }

            $attrs = ['status' => $to];

            if ($from === OrderStatus::Disputed->value && $to !== OrderStatus::Disputed) {
                $lockedOrder->disputes()->where('status', 'open')->update([
                    'status' => in_array($to, [OrderStatus::Refunded, OrderStatus::Cancelled]) ? 'approved' : 'rejected',
                    'admin_note' => $note,
                    'resolved_at' => now(),
                ]);
            }

            switch ($to) {
                case OrderStatus::Paid:
                    $isNewPaid = $lockedOrder->status !== OrderStatus::Paid;
                    $attrs['paid_at'] = $lockedOrder->paid_at ?? now();

                    if ($isNewPaid) {
                        $servicePrice = (float) $lockedOrder->total_price;
                        $feePercent = (float) ($lockedOrder->customer_service_fee_percent !== null
                            ? $lockedOrder->customer_service_fee_percent
                            : PlatformSetting::get('order_customer_service_fee_percent', config('services.payments.order_customer_service_fee_percent', 0.0)));
                        $serviceFee = (float) ($lockedOrder->customer_service_fee !== null
                            ? $lockedOrder->customer_service_fee
                            : ($servicePrice > 0 ? $this->walletService->roundFee($servicePrice, $feePercent) : 0.00));

                        $idolFeeCovered = (float) ($lockedOrder->idol_fee_covered ?? 0.00);
                        if ($servicePrice > 0 && $idolFeeCovered <= 0 && ($lockedOrder->fee_covered_platform || $lockedOrder->fee_covered_withdrawal)) {
                            $coverage = $this->walletService->calculateFeeCoverage(
                                $servicePrice,
                                (bool) $lockedOrder->fee_covered_platform,
                                (bool) $lockedOrder->fee_covered_withdrawal
                            );
                            $idolFeeCovered = (float) bcsub((string) $coverage['amount_charged'], (string) $servicePrice, 2);
                        }

                        if ($servicePrice > 0) {
                            $attrs['customer_service_fee'] = $serviceFee;
                            $attrs['customer_service_fee_percent'] = $feePercent;
                            $attrs['idol_fee_covered'] = $idolFeeCovered;
                        }
                    }

                    if ($lockedOrder->conversation_id) {
                        $lockedOrder->conversation->messages()->create([
                            'sender_id' => null,
                            'body' => '',
                            'type' => 'system',
                            'metadata' => ['event' => 'order_paid', 'by_admin' => true],
                        ]);
                        $lockedOrder->conversation->touch();
                    }

                    DB::afterCommit(function () use ($lockedOrder, $isNewPaid) {
                        try {
                            $lockedOrder->idol?->notify(new OrderPaidNotification($lockedOrder));
                            $this->safeBroadcast(new NewNotification('private', $lockedOrder->idol_id));
                        } catch (\Throwable $e) {
                            Log::warning("Failed to dispatch OrderPaidNotification for order #{$lockedOrder->id}: {$e->getMessage()}");
                        }

                        if ($isNewPaid) {
                            $delayHours = (float) PlatformSetting::get('order_auto_complete_delay', 72);
                            CompleteOrderJob::dispatch($lockedOrder)->delay(now()->addSeconds((int) ($delayHours * 3600)));
                        }
                    });
                    break;

                case OrderStatus::Completed:
                    $wasAlreadyCompleted = $lockedOrder->completed_at !== null;
                    $attrs['completed_at'] = $lockedOrder->completed_at ?? now();

                    if (! $wasAlreadyCompleted && $lockedOrder->idol) {
                        IdolRatingService::adjust($lockedOrder->idol, 'order_completed');
                    }

                    $lockedOrder->update($attrs);

                    // Release escrow hold if still held
                    $this->walletService->releaseHold($lockedOrder);

                    // Выплата айдолу — только если окно спора истекло и споров не осталось; иначе выпуск сделает суwp orders:release-idol-holds.
                    $this->walletService->releaseIdolPayout($lockedOrder);

                    if ($lockedOrder->conversation_id) {
                        $lockedOrder->conversation->messages()->create([
                            'sender_id' => null,
                            'body' => '',
                            'type' => 'system',
                            'metadata' => ['event' => 'order_completed', 'by_admin' => true],
                        ]);
                        $lockedOrder->conversation->touch();
                    }

                    DB::afterCommit(function () use ($lockedOrder) {
                        try {
                            $lockedOrder->customer?->notify(new OrderCompletedNotification($lockedOrder));
                            $lockedOrder->idol?->notify(new OrderCompletedNotification($lockedOrder));
                            $this->safeBroadcast(new NewNotification('private', $lockedOrder->customer_id));
                            $this->safeBroadcast(new NewNotification('private', $lockedOrder->idol_id));
                        } catch (\Throwable $e) {
                            Log::warning("Failed to dispatch OrderCompletedNotification for order #{$lockedOrder->id}: {$e->getMessage()}");
                        }
                    });
                    break;

                case OrderStatus::Cancelled:
                    if (! $lockedOrder->cancelled_by) {
                        $attrs['cancelled_by'] = null;
                    }

                    // Refund escrow hold if previously paid
                    $this->walletService->refundHold($lockedOrder, $note ?? 'Отменён администратором');

                    if ($lockedOrder->conversation_id) {
                        $lockedOrder->conversation->messages()->create([
                            'sender_id' => null,
                            'body' => '',
                            'type' => 'system',
                            'metadata' => [
                                'event' => 'order_cancelled',
                                'cancel_reason' => $note ?? 'Отменён администратором',
                                'by_admin' => true,
                            ],
                        ]);
                        $lockedOrder->conversation->touch();
                    }

                    UserIdolTrial::where('order_id', $lockedOrder->id)->delete();
                    break;

                case OrderStatus::Refunded:
                    if ($lockedOrder->idol) {
                        IdolRatingService::adjust($lockedOrder->idol, 'order_refunded');
                    }

                    // Защита от двойного штрафа: скрываем отзыв по аннулированному заказу и откатываем его дельту рейтинга
                    $visibleReviews = \App\Models\Review::where('order_id', $lockedOrder->id)
                        ->where('is_hidden', false)
                        ->get();

                    foreach ($visibleReviews as $review) {
                        $review->update(['is_hidden' => true]);

                        if ($lockedOrder->idol) {
                            $reviewDelta = (float) match ((int) $review->rating) {
                                5 => PlatformSetting::get('rating_delta_review_5star', 0.8),
                                4 => PlatformSetting::get('rating_delta_review_4star', 0.4),
                                3 => PlatformSetting::get('rating_delta_review_3star', 0.0),
                                2 => PlatformSetting::get('rating_delta_review_2star', -0.5),
                                1 => PlatformSetting::get('rating_delta_review_1star', -1.2),
                                default => 0.0,
                            };

                            $reversalDelta = -$reviewDelta;
                            if ($reversalDelta != 0.0) {
                                IdolRatingService::adjust(
                                    $lockedOrder->idol,
                                    'review_dispute_approved',
                                    customDelta: $reversalDelta,
                                    note: "Автооткат рейтинга за отзыв #{$review->id} ({$review->rating}★) при возврате заказа #{$lockedOrder->id}"
                                );
                            }
                        }
                    }

                    if ($visibleReviews->isNotEmpty() && $lockedOrder->idol) {
                        $lockedOrder->idol->refresh();
                        app(\App\Services\AvatarFrames\AchievementService::class)->evaluateUser($lockedOrder->idol);
                    }

                    // Refund escrow hold to customer (and claw back from idol if already completed)
                    $this->walletService->refundHold($lockedOrder, $note ?? 'Аннулирован администратором');

                    if ($lockedOrder->conversation_id) {
                        $lockedOrder->conversation->messages()->create([
                            'sender_id' => null,
                            'body' => '',
                            'type' => 'system',
                            'metadata' => [
                                'event' => 'order_refunded',
                                'reason' => $note ?? 'Аннулирован администратором',
                                'by_admin' => true,
                            ],
                        ]);
                        $lockedOrder->conversation->touch();
                    }

                    UserIdolTrial::where('order_id', $lockedOrder->id)->delete();

                    DB::afterCommit(function () use ($lockedOrder, $note) {
                        try {
                            $lockedOrder->customer?->notify(new \App\Notifications\OrderDisputeResolvedNotification($lockedOrder, 'approved', $note));
                            $lockedOrder->idol?->notify(new \App\Notifications\OrderDisputeResolvedNotification($lockedOrder, 'approved', $note));
                            $this->safeBroadcast(new NewNotification('private', $lockedOrder->customer_id));
                            $this->safeBroadcast(new NewNotification('private', $lockedOrder->idol_id));
                        } catch (\Throwable $e) {
                            Log::warning("Failed to dispatch OrderDisputeResolvedNotification for order #{$lockedOrder->id}: {$e->getMessage()}");
                        }
                    });
                    break;

                case OrderStatus::Closed:
                    $attrs['payout_released_at'] = $lockedOrder->payout_released_at ?? now();
                    $attrs['completed_at'] = $lockedOrder->completed_at ?? now();
                    $lockedOrder->update($attrs);

                    $this->walletService->releaseIdolPayout($lockedOrder);

                    if ($lockedOrder->conversation_id) {
                        $lockedOrder->conversation->messages()->create([
                            'sender_id' => null,
                            'body' => '',
                            'type' => 'system',
                            'metadata' => [
                                'event' => 'order_closed',
                                'by_admin' => true,
                            ],
                        ]);
                        $lockedOrder->conversation->touch();
                    }
                    break;

                default:
                    break;
            }

            $lockedOrder->logStatusChange($from, $to->value, 'admin', $adminId, $note);
            $lockedOrder->update($attrs);

            $this->broadcastStatusChanged($lockedOrder, $to->value);
            $this->broadcastOrderChanged($lockedOrder);
        });
    }

    // ── Scheduled auto-complete ───────────────────────────────────────────────

    public function autoCompleteOrder(Order $order): void
    {
        DB::transaction(function () use ($order) {
            $lockedOrder = Order::lockForUpdate()->find($order->id);
            if (! $lockedOrder || $lockedOrder->status !== OrderStatus::Paid) {
                return;
            }

            $delayHours = (int) PlatformSetting::get('order_auto_complete_delay', 72);
            $this->complete($lockedOrder, 'system', 0, "Auto-completed after {$delayHours}h timeout");
        });
    }

    // ── Order formatter (used by controllers & command) ───────────────────────

    public function formatOrder(Order $order, int $userId): array
    {
        $isCustomer = $order->customer_id === $userId;

        return [
            'id' => $order->id,
            'status' => $order->status->value,
            'cancel_reason' => $order->cancel_reason,
            'cancelled_by' => $order->cancelled_by,
            'cancelled_by_name' => $order->cancelledBy?->name,
            'conversation_id' => $order->conversation_id,
            'created_at' => $order->created_at?->toISOString(),
            'paid_at' => $order->paid_at?->toISOString(),
            'completed_at' => $order->completed_at?->toISOString(),
            'is_customer' => $isCustomer,
            'completion_confirmed_by_idol' => (bool) $order->completion_confirmed_by_idol,
            'completion_confirmed_by_customer' => (bool) $order->completion_confirmed_by_customer,
            'customer' => $order->customer ? [
                'id' => $order->customer->id,
                'name' => $order->customer->name,
                'avatar_url' => $order->customer->avatar_url,
                'active_frame' => $order->customer->activeFrame,
                'gender' => $order->customer->gender,
            ] : null,
            'idol' => $order->idol ? [
                'id' => $order->idol->id,
                'name' => $order->idol->name,
                'avatar_url' => $order->idol->avatar_url,
                'active_frame' => $order->idol->activeFrame,
                'gender' => $order->idol->gender,
            ] : null,
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id,
                'quantity' => $item->quantity ?? 1,
                'service' => $item->service ? [
                    'id' => $item->service->id,
                    'name' => $item->service->name,
                    'price' => $item->price ?? $item->service->price,
                    'time_unit' => $item->service->timeUnit?->name,
                ] : null,
            ])->values()->all(),
            'service_price' => $order->total_price,
            'customer_service_fee' => (float) ($order->customer_service_fee ?? 0.0),
            'customer_service_fee_percent' => (float) ($order->customer_service_fee_percent ?? 0.0),
            'fee_covered_platform' => (bool) ($order->fee_covered_platform ?? false),
            'fee_covered_withdrawal' => (bool) ($order->fee_covered_withdrawal ?? false),
            'idol_fee_covered' => (float) ($order->idol_fee_covered ?? 0.0),
            'total_price' => (float) $order->total_with_fee,
        ];
    }

    // ── Private helpers ───────────────────────────────────────────────────────

    private function complete(Order $order, string $actorType, int $actorId, ?string $note = null): void
    {
        if ($order->status === OrderStatus::Completed) {
            return;
        }

        $old = $order->status->value;
        $order->logStatusChange($old, OrderStatus::Completed->value, $actorType, $actorId, $note);
        $order->update(['status' => OrderStatus::Completed, 'completed_at' => now()]);

        // Release escrow hold to idol
        $this->walletService->releaseHold($order);

        if ($order->idol) {
            IdolRatingService::adjust($order->idol, 'order_completed');
        }
        Cache::forget("user_is_newbie_{$order->idol_id}");

        $this->broadcastSystemMessage($order, [
            'sender_id' => null,
            'body' => '',
            'type' => 'system',
            'metadata' => [
                'event' => $actorType === 'system' ? 'order_auto_completed' : 'order_completed',
                'order_id' => $order->id,
            ],
        ]);

        $this->broadcastStatusChanged($order, 'completed');
        $this->broadcastOrderChanged($order);

        DB::afterCommit(function () use ($order) {
            \App\Events\OrderCompletedEvent::dispatch($order);
            try {
                $order->customer?->notify(new OrderCompletedNotification($order));
                $order->idol?->notify(new OrderCompletedNotification($order));
                $this->safeBroadcast(new NewNotification('private', $order->customer_id));
                $this->safeBroadcast(new NewNotification('private', $order->idol_id));
            } catch (\Throwable $e) {
                Log::warning("Failed to dispatch OrderCompletedNotification for order #{$order->id}: {$e->getMessage()}");
            }
        });
    }

    private function broadcastOrderChanged(Order $order): void
    {
        DB::afterCommit(function () use ($order) {
            $order->loadMissing(['customer', 'idol', 'cancelledBy', 'items.service.timeUnit']);

            $this->safeBroadcast(new OrderChanged(
                $order->idol_id,
                $this->formatOrder($order, $order->idol_id),
                'updated'
            ));
            $this->safeBroadcast(new OrderChanged(
                $order->customer_id,
                $this->formatOrder($order, $order->customer_id),
                'updated'
            ));
        });
    }

    private function broadcastStatusChanged(
        Order $order,
        string $status,
        ?int $cancelledBy = null,
        ?string $cancelledByName = null,
        ?string $cancelReason = null,
    ): void {
        if (! $order->conversation_id) {
            return;
        }

        DB::afterCommit(function () use ($order, $status, $cancelledBy, $cancelledByName, $cancelReason) {
            $this->safeBroadcast(new OrderStatusChanged(
                conversationId: $order->conversation_id,
                orderId: $order->id,
                status: $status,
                cancelledBy: $cancelledBy,
                cancelledByName: $cancelledByName,
                cancelReason: $cancelReason,
                paidAt: $order->paid_at?->toISOString(),
                completedAt: $order->completed_at?->toISOString(),
                autoCompleteAt: $order->paid_at ? $order->paid_at->copy()->addSeconds((int) ((float) PlatformSetting::get('order_auto_complete_delay', 72) * 3600))->toISOString() : null,
                confirmedByIdol: (bool) $order->completion_confirmed_by_idol,
                confirmedByCustomer: (bool) $order->completion_confirmed_by_customer,
            ));
        });
    }

    private function broadcastSystemMessage(Order $order, array $messageAttributes): void
    {
        if (! $order->conversation_id) {
            return;
        }

        $msg = $order->conversation->messages()->create($messageAttributes);
        $order->conversation->touch();

        DB::afterCommit(function () use ($msg, $order) {
            $msg->load('sender');
            $this->safeBroadcast(new MessageSent($msg));

            $order->conversation->loadMissing('participants');
            foreach ($order->conversation->participants as $participant) {
                $this->safeBroadcast(new NewMessageReceived(
                    $participant->user_id,
                    $order->conversation_id,
                    $msg,
                    $order->id,
                ));
            }
        });
    }

    private function safeBroadcast(mixed $event): void
    {
        try {
            broadcast($event);
        } catch (\Throwable $e) {
            Log::warning('Broadcast failed: '.$e->getMessage());
        }
    }
}
