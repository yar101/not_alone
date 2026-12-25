<?php

namespace App\Services\Payments;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\OrderStatus;
use App\Models\AvatarFrame;
use App\Models\ContentPack;
use App\Models\ContentPackPurchase;
use App\Models\Order;
use App\Models\PaymentIntent;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\DonationService;
use App\Services\PriceLimitService;
use App\Services\TaxStatusGuardService;
use App\Services\WalletService;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class DirectPaymentService
{
    public function __construct(
        protected PaymentGatewayInterface $gateway,
        protected WalletService $walletService,
    ) {}

    public function createOrderIntent(
        Order $order,
        User $customer,
        bool $feeCoveredPlatform = false,
        bool $feeCoveredWithdrawal = false,
        ?string $returnUrl = null
    ): PaymentIntent {
        $order = Order::with('idol')->findOrFail($order->id);

        if ($order->status !== OrderStatus::Accepted) {
            throw new \DomainException("Невозможно оплатить заказ в статусе {$order->status->label()}");
        }

        if ($order->idol && method_exists($order->idol, 'isActiveBanned') && $order->idol->isActiveBanned()) {
            throw new \DomainException('Пользователь недоступен');
        }

        $servicePrice = (float) $order->total_price;
        if ($servicePrice <= 0) {
            throw new \DomainException('Бесплатный заказ не требует оплаты через платёжный шлюз.');
        }

        if ($order->idol) {
            app(TaxStatusGuardService::class)->ensureIdolCanEarn($order->idol);
        }

        $feePercent = (float) ($order->customer_service_fee_percent !== null
            ? $order->customer_service_fee_percent
            : PlatformSetting::get('order_customer_service_fee_percent', config('services.payments.order_customer_service_fee_percent', 0.0)));

        $serviceFee = (float) ($order->customer_service_fee !== null
            ? $order->customer_service_fee
            : $this->walletService->roundFee($servicePrice, $feePercent));

        $idolFeeCovered = 0.00;
        $platformFeePercent = (float) PlatformSetting::get('platform_fee_percent', config('services.payments.platform_fee_percent', 8.0));
        if ($feeCoveredPlatform || $feeCoveredWithdrawal) {
            $coverage = $this->walletService->calculateFeeCoverage($servicePrice, $feeCoveredPlatform, $feeCoveredWithdrawal, $platformFeePercent);
            $idolFeeCovered = (float) bcsub((string) $coverage['amount_charged'], (string) $servicePrice, 2);
            $platformFee = $coverage['platform_fee'];
        } else {
            $platformFee = $this->walletService->roundFee($servicePrice, $platformFeePercent);
        }

        $totalAmount = (float) bcadd(
            bcadd((string) $servicePrice, (string) $idolFeeCovered, 2),
            (string) $serviceFee,
            2
        );

        $orderMaxTotal = app(PriceLimitService::class)->getOrderMaxTotal();
        if ($servicePrice > $orderMaxTotal) {
            throw new \DomainException('Сумма заказа превышает максимально допустимый лимит ('.number_format($orderMaxTotal, 0, ',', ' ').' ₽).');
        }

        $driver = (string) config('services.payment_gateway.driver', 'stub');
        $operationId = 'ord_'.$order->id.'_'.Str::lower(Str::random(12));

        $intent = PaymentIntent::create([
            'user_id' => $customer->id,
            'idol_id' => $order->idol_id,
            'payable_type' => PaymentIntent::TYPE_ORDER,
            'payable_id' => $order->id,
            'payload' => [
                'order_id' => $order->id,
                'fee_covered_platform' => $feeCoveredPlatform,
                'fee_covered_withdrawal' => $feeCoveredWithdrawal,
                'customer_service_fee_percent' => $feePercent,
                'platform_fee_percent' => $platformFeePercent,
            ],
            'amount' => $totalAmount,
            'service_amount' => $servicePrice,
            'platform_fee' => $platformFee,
            'customer_service_fee' => $serviceFee,
            'idol_fee_covered' => $idolFeeCovered,
            'gateway_driver' => $driver,
            'gateway_operation_id' => $operationId,
            'status' => PaymentIntent::STATUS_PENDING,
        ]);

        $effectiveReturnUrl = $returnUrl ?: route('orders.index');
        $gatewayRes = $this->gateway->createSafeDealPayment($intent, $effectiveReturnUrl);

        $intent->update([
            'gateway_operation_id' => $gatewayRes['id'] ?: $operationId,
            'payment_url' => $gatewayRes['payment_url'],
        ]);

        return $intent;
    }

    /**
     * @param  Collection<int, ContentPack>  $packs
     */
    public function createContentPackIntent(
        User $buyer,
        Collection $packs,
        bool $feeCoveredPlatform = false,
        bool $feeCoveredWithdrawal = false,
        ?string $returnUrl = null
    ): PaymentIntent {
        if ($packs->isEmpty()) {
            throw new \DomainException('Корзина контент-паков пуста.');
        }

        $priceLimits = app(PriceLimitService::class);
        $maxCartItems = $priceLimits->getCartMaxItems();
        if ($packs->count() > $maxCartItems) {
            throw new \DomainException("В одной покупке можно выбрать не более {$maxCartItems} контент-паков.");
        }

        $idolIds = $packs->pluck('user_id')->unique()->values();
        if ($idolIds->count() > 1) {
            throw new \DomainException('В одной покупке могут находиться контент-паки только одного айдола.');
        }

        $idol = $packs->first()->user;
        if (! $idol || (method_exists($idol, 'trashed') && $idol->trashed())) {
            throw new \DomainException('Автор контент-пака недоступен.');
        }

        if ($idol->id === $buyer->id) {
            throw new \DomainException('Нельзя приобрести собственный контент-пак.');
        }

        if (method_exists($buyer, 'isActiveBanned') && $buyer->isActiveBanned()) {
            throw new \DomainException('Операция недоступна для заблокированного аккаунта.');
        }

        if (method_exists($idol, 'isActiveBanned') && $idol->isActiveBanned()) {
            throw new \DomainException('Автор контент-пака заблокирован.');
        }

        app(TaxStatusGuardService::class)->ensureIdolCanEarn($idol);

        $packIds = $packs->pluck('id')->all();
        $alreadyBought = ContentPackPurchase::where('user_id', $buyer->id)
            ->whereIn('content_pack_id', $packIds)
            ->exists();
        if ($alreadyBought) {
            throw new \DomainException('Один или несколько контент-паков уже приобретены.');
        }

        $platformFeePercent = (float) PlatformSetting::get('platform_fee_percent', config('services.payments.platform_fee_percent', 8.0));
        $totalNominal = '0.00';
        $totalCharged = '0.00';
        $totalFee = '0.00';
        $totalCovered = '0.00';

        foreach ($packs as $pack) {
            $price = (float) ($pack->price ?? 0);
            if ($price <= 0) {
                continue;
            }
            $coverage = $this->walletService->calculateFeeCoverage($price, $feeCoveredPlatform, $feeCoveredWithdrawal, $platformFeePercent);
            $covered = bcsub((string) $coverage['amount_charged'], (string) $price, 2);

            $totalNominal = bcadd($totalNominal, (string) $price, 2);
            $totalCharged = bcadd($totalCharged, (string) $coverage['amount_charged'], 2);
            $totalFee = bcadd($totalFee, (string) $coverage['platform_fee'], 2);
            $totalCovered = bcadd($totalCovered, $covered, 2);
        }

        if ((float) $totalCharged <= 0) {
            throw new \DomainException('Сумма оплаты контент-паков должна быть больше 0.');
        }

        $maxCartTotal = $priceLimits->getCartMaxTotal();
        if ((float) $totalNominal > $maxCartTotal) {
            throw new \DomainException('Сумма корзины контент-паков превышает лимит ('.number_format($maxCartTotal, 0, ',', ' ').' ₽).');
        }

        $driver = (string) config('services.payment_gateway.driver', 'stub');
        $operationId = 'pack_'.$buyer->id.'_'.Str::lower(Str::random(12));

        $intent = PaymentIntent::create([
            'user_id' => $buyer->id,
            'idol_id' => $idol->id,
            'payable_type' => PaymentIntent::TYPE_CONTENT_PACK,
            'payable_id' => count($packIds) === 1 ? $packIds[0] : null,
            'payload' => [
                'pack_ids' => $packIds,
                'fee_covered_platform' => $feeCoveredPlatform,
                'fee_covered_withdrawal' => $feeCoveredWithdrawal,
                'platform_fee_percent' => $platformFeePercent,
            ],
            'amount' => (float) $totalCharged,
            'service_amount' => (float) $totalNominal,
            'platform_fee' => (float) $totalFee,
            'customer_service_fee' => 0.00,
            'idol_fee_covered' => (float) $totalCovered,
            'gateway_driver' => $driver,
            'gateway_operation_id' => $operationId,
            'status' => PaymentIntent::STATUS_PENDING,
        ]);

        $effectiveReturnUrl = $returnUrl ?: route('profile.show', ['user' => $idol->id]);
        $gatewayRes = $this->gateway->createDirectSplitPayment($intent, $effectiveReturnUrl);

        $intent->update([
            'gateway_operation_id' => $gatewayRes['id'] ?: $operationId,
            'payment_url' => $gatewayRes['payment_url'],
        ]);

        return $intent;
    }

    public function createDonationIntent(
        User $donor,
        User $idol,
        float $amount,
        bool $feeCoveredByDonor = false,
        bool $feeCoveredWithdrawal = false,
        ?string $message = null,
        ?string $idempotencyKey = null,
        ?string $returnUrl = null
    ): PaymentIntent {
        $donationService = app(DonationService::class);
        $donationService->validateDonationRequest($donor, $idol, $amount);

        $platformFeePercent = (float) PlatformSetting::get('platform_fee_percent', config('services.payments.platform_fee_percent', 8.0));
        $coverage = $this->walletService->calculateFeeCoverage($amount, $feeCoveredByDonor, $feeCoveredWithdrawal, $platformFeePercent);
        $idolFeeCovered = (float) bcsub((string) $coverage['amount_charged'], (string) $amount, 2);

        $driver = (string) config('services.payment_gateway.driver', 'stub');
        $operationId = 'don_'.$donor->id.'_'.$idol->id.'_'.Str::lower(Str::random(10));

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
                'platform_fee_percent' => $platformFeePercent,
            ],
            'amount' => $coverage['amount_charged'],
            'service_amount' => $amount,
            'platform_fee' => $coverage['platform_fee'],
            'customer_service_fee' => 0.00,
            'idol_fee_covered' => $idolFeeCovered,
            'gateway_driver' => $driver,
            'gateway_operation_id' => $operationId,
            'status' => PaymentIntent::STATUS_PENDING,
        ]);

        $effectiveReturnUrl = $returnUrl ?: route('profile.show', ['user' => $idol->id]);
        $gatewayRes = $this->gateway->createDirectSplitPayment($intent, $effectiveReturnUrl);

        $intent->update([
            'gateway_operation_id' => $gatewayRes['id'] ?: $operationId,
            'payment_url' => $gatewayRes['payment_url'],
        ]);

        return $intent;
    }

    public function createAvatarFrameIntent(
        User $user,
        AvatarFrame $frame,
        ?string $returnUrl = null
    ): PaymentIntent {
        if (! $frame->is_active || $frame->type !== 'paid') {
            throw new \DomainException('Эта рамка недоступна для покупки.');
        }

        if ($user->avatarFrames()->where('avatar_frame_id', $frame->id)->exists()) {
            throw new \DomainException('Эта рамка уже разблокирована.');
        }

        $price = (float) ($frame->price ?? 0);
        if ($price <= 0) {
            throw new \DomainException('Некорректная стоимость рамки.');
        }

        $driver = (string) config('services.payment_gateway.driver', 'stub');
        $operationId = 'frm_'.$user->id.'_'.$frame->id.'_'.Str::lower(Str::random(10));

        $intent = PaymentIntent::create([
            'user_id' => $user->id,
            'idol_id' => null,
            'payable_type' => PaymentIntent::TYPE_AVATAR_FRAME,
            'payable_id' => $frame->id,
            'payload' => [
                'avatar_frame_id' => $frame->id,
                'frame_name' => $frame->name,
            ],
            'amount' => $price,
            'service_amount' => $price,
            'platform_fee' => $price,
            'customer_service_fee' => 0.00,
            'idol_fee_covered' => 0.00,
            'gateway_driver' => $driver,
            'gateway_operation_id' => $operationId,
            'status' => PaymentIntent::STATUS_PENDING,
        ]);

        $effectiveReturnUrl = $returnUrl ?: route('settings.edit');
        $gatewayRes = $this->gateway->createPlatformPayment($intent, $effectiveReturnUrl);

        $intent->update([
            'gateway_operation_id' => $gatewayRes['id'] ?: $operationId,
            'payment_url' => $gatewayRes['payment_url'],
        ]);

        return $intent;
    }
}
