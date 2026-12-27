<?php

namespace App\Services;

use App\Models\PlatformSetting;
use App\Models\User;

class IdolGuideService
{
    public const AUDIENCE_OPTIONS = [
        'client' => 'Для не-айдолов (клиентов)',
        'idol' => 'Для айдолов',
        'all' => 'Для всех',
    ];

    public const PLACEHOLDER_HINTS = [
        ['token' => '{payout_min}', 'label' => 'Порог автовывода (напр. 2 300 ₽)'],
        ['token' => '{payout_manual_min}', 'label' => 'Мин. ручная выплата (напр. 100 ₽)'],
        ['token' => '{withdrawal_fee}', 'label' => 'Комиссия вывода (напр. 0%)'],
        ['token' => '{platform_fee}', 'label' => 'Комиссия платформы (напр. 8%)'],
        ['token' => '{customer_service_fee}', 'label' => 'Сервисный сбор клиента'],
        ['token' => '{cart_max_items}', 'label' => 'Макс. паков в покупке'],
        ['token' => '{cart_max_total}', 'label' => 'Макс. сумма корзины'],
        ['token' => '{order_max_total}', 'label' => 'Макс. сумма заказа'],
        ['token' => '{rating_threshold}', 'label' => 'Порог низкого рейтинга'],
        ['token' => '{content_pack_min}', 'label' => 'Мин. цена контент-пака'],
        ['token' => '{content_pack_max}', 'label' => 'Макс. цена контент-пака'],
        ['token' => '{service_max}', 'label' => 'Глобальный лимит цены услуги'],
        ['token' => '{hold_minutes}', 'label' => 'Окно удержания (мин.)'],
        ['token' => '{npd_limit}', 'label' => 'Годовой лимит НПД'],
        ['token' => '{idol_rating}', 'label' => 'Рейтинг текущего айдола'],
        ['token' => '{idol_name}', 'label' => 'Имя текущего пользователя'],
        ['token' => '{profile_url}', 'label' => 'Ссылка на профиль (для CTA URL)'],
    ];

    public function __construct(
        private readonly PriceLimitService $priceLimitService,
    ) {}

    public function getAudienceOptions(): array
    {
        return collect(self::AUDIENCE_OPTIONS)
            ->map(fn (string $label, string $value) => ['value' => $value, 'label' => $label])
            ->values()
            ->all();
    }

    public function buildReplacements(?User $user = null): array
    {
        $packSettings = $this->priceLimitService->getContentPackSettings();
        $serviceLimits = $this->priceLimitService->getGlobalServiceLimits();

        $payoutMin = (float) PlatformSetting::get('payout_min_threshold', 2300.0);
        $payoutManualMin = (float) PlatformSetting::get('payout_manual_min_amount', 100.0);
        $withdrawalFee = (float) PlatformSetting::get('withdrawal_fee_percent', config('services.payments.withdrawal_fee_percent', 0.0));
        $platformFee = (float) PlatformSetting::get('platform_fee_percent', config('services.payments.platform_fee_percent', 8.0));
        $customerServiceFee = (float) PlatformSetting::get('order_customer_service_fee_percent', config('services.payments.order_customer_service_fee_percent', 0.0));
        $holdMinutes = (int) PlatformSetting::get('order_dispute_window_minutes', 60);

        return [
            '{payout_min}' => $this->formatRub($payoutMin),
            '{payout_manual_min}' => $this->formatRub($payoutManualMin),
            '{withdrawal_fee}' => $this->formatPercent($withdrawalFee),
            '{platform_fee}' => $this->formatPercent($platformFee),
            '{customer_service_fee}' => $this->formatPercent($customerServiceFee),
            '{cart_max_items}' => (string) $this->priceLimitService->getCartMaxItems(),
            '{cart_max_total}' => $this->formatRub($this->priceLimitService->getCartMaxTotal()),
            '{order_max_total}' => $this->formatRub($this->priceLimitService->getOrderMaxTotal()),
            '{rating_threshold}' => $this->formatNumber($this->priceLimitService->getRatingLowThreshold()),
            '{content_pack_min}' => $this->formatRub($packSettings['min_price']),
            '{content_pack_max}' => $this->formatRub($packSettings['max_price']),
            '{service_max}' => $serviceLimits['max_price'] !== null ? $this->formatRub($serviceLimits['max_price']) : 'без лимита',
            '{hold_minutes}' => (string) max(1, $holdMinutes),
            '{npd_limit}' => '2 400 000 ₽',
            '{idol_rating}' => $user ? $this->formatNumber((float) ($user->rating ?? 0)) : '0',
            '{idol_name}' => $user ? e($user->name) : 'пользователь',
        ];
    }

    public function resolveContent(string $html, ?User $user = null): string
    {
        return strtr($html, $this->buildReplacements($user));
    }

    public function resolveText(string $text, ?User $user = null): string
    {
        $replacements = $this->buildReplacements($user);
        if ($user) {
            $replacements['{idol_name}'] = $user->name;
        }

        return strtr($text, $replacements);
    }

    public function resolveCtaUrl(?string $url, ?User $user = null): ?string
    {
        if ($url === null) {
            return null;
        }

        $trimmed = trim($url);
        if ($trimmed === '') {
            return null;
        }

        if ($trimmed === '{profile_url}') {
            return $user ? route('profile.show', ['user' => $user->id], false) : '/profile';
        }

        if (! self::isSafeCtaUrl($trimmed)) {
            return null;
        }

        return $trimmed;
    }

    public static function isSafeCtaUrl(string $url): bool
    {
        $trimmed = trim($url);
        if ($trimmed === '' || $trimmed === '{profile_url}') {
            return true;
        }

        if (str_starts_with($trimmed, '//')) {
            return false;
        }

        if (str_starts_with($trimmed, '/')) {
            return true;
        }

        $scheme = parse_url($trimmed, PHP_URL_SCHEME);

        return is_string($scheme) && in_array(strtolower($scheme), ['http', 'https'], true);
    }

    private function formatRub(float|int $amount): string
    {
        $rounded = round((float) $amount, 2);
        $decimals = floor($rounded) == $rounded ? 0 : 2;

        return number_format($rounded, $decimals, ',', ' ').' ₽';
    }

    private function formatPercent(float $percent): string
    {
        $rounded = round($percent, 2);
        $decimals = floor($rounded) == $rounded ? 0 : 1;

        return number_format($rounded, $decimals, ',', ' ').'%';
    }

    private function formatNumber(float $value): string
    {
        $rounded = round($value, 1);
        $decimals = floor($rounded) == $rounded ? 0 : 1;

        return number_format($rounded, $decimals, ',', ' ');
    }
}
