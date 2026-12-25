<?php

namespace App\Services;

use App\Models\PlatformSetting;
use App\Models\ServiceCategory;
use App\Models\ServicePriceLimit;
use App\Models\User;
use Illuminate\Validation\ValidationException;

class PriceLimitService
{
    public const TECHNICAL_MAX_PRICE = 999999;

    public const DEFAULT_CONTENT_PACK_MIN = 100;

    public const DEFAULT_CONTENT_PACK_MAX = 10000;

    public const DEFAULT_SERVICE_PRICE_MAX = 50000;

    public const DEFAULT_CART_MAX_ITEMS = 10;

    public const DEFAULT_CART_MAX_TOTAL = 50000;

    public const DEFAULT_ORDER_MAX_TOTAL = 50000;

    public function getCartMaxItems(): int
    {
        return max(1, (int) PlatformSetting::get('content_pack_cart_max_items', self::DEFAULT_CART_MAX_ITEMS));
    }

    public function getCartMaxTotal(): int
    {
        return max(1, (int) PlatformSetting::get('content_pack_cart_max_total', self::DEFAULT_CART_MAX_TOTAL));
    }

    public function getOrderMaxTotal(): int
    {
        return max(1, (int) PlatformSetting::get('order_max_total', self::DEFAULT_ORDER_MAX_TOTAL));
    }

    public function getRatingLowThreshold(): float
    {
        return (float) PlatformSetting::get('rating_low_threshold', 30);
    }

    /**
     * Global fallback limits for services.
     *
     * @return array{min_price: ?int, max_price: ?int, low_rating_max_price: ?int}
     */
    public function getGlobalServiceLimits(): array
    {
        $max = $this->getNullableIntSetting('service_price_max');

        return [
            'min_price' => $this->getNullableIntSetting('service_price_min'),
            'max_price' => $max ?? self::DEFAULT_SERVICE_PRICE_MAX,
            'low_rating_max_price' => $this->getNullableIntSetting('service_low_rating_max_price'),
        ];
    }

    /**
     * Platform settings for content pack pricing.
     *
     * @return array{min_price: int, max_price: int, low_rating_max_price: ?int}
     */
    public function getContentPackSettings(): array
    {
        return [
            'min_price' => max(1, (int) PlatformSetting::get('content_pack_price_min', self::DEFAULT_CONTENT_PACK_MIN)),
            'max_price' => max(1, (int) PlatformSetting::get('content_pack_price_max', self::DEFAULT_CONTENT_PACK_MAX)),
            'low_rating_max_price' => $this->getNullableIntSetting('content_pack_low_rating_max_price'),
        ];
    }

    /**
     * Resolve effective service price limits for a given category and idol rating.
     *
     * @return array{
     *     min: int,
     *     max: ?int,
     *     normal_max: ?int,
     *     low_rating_max: ?int,
     *     is_low_rating: bool,
     *     is_low_rating_capped: bool,
     *     threshold: float,
     *     min_from_category: bool,
     *     normal_max_from_category: bool,
     *     low_rating_max_from_category: bool
     * }
     */
    public function resolveServiceLimits(?int $categoryId, float $idolRating, ?ServicePriceLimit $preloadedLimit = null): array
    {
        $global = $this->getGlobalServiceLimits();
        $threshold = $this->getRatingLowThreshold();
        $limit = $preloadedLimit ?? ($categoryId ? ServicePriceLimit::where('category_id', $categoryId)->first() : null);

        $minFromCategory = $limit?->min_price !== null;
        $normalMaxFromCategory = $limit?->max_price !== null;
        $lowMaxFromCategory = $limit?->low_rating_max_price !== null;

        $min = max(1, $limit?->min_price ?? $global['min_price'] ?? 1);
        $normalMax = $limit?->max_price ?? $global['max_price'];
        $lowRatingMax = $limit?->low_rating_max_price ?? $global['low_rating_max_price'];

        $isLowRating = $idolRating < $threshold;
        $effectiveMax = $normalMax;
        $isLowRatingCapped = false;

        if ($isLowRating && $lowRatingMax !== null) {
            if ($normalMax === null || $lowRatingMax <= $normalMax) {
                $effectiveMax = $lowRatingMax;
                $isLowRatingCapped = true;
            }
        }

        return [
            'min' => $min,
            'max' => $effectiveMax,
            'normal_max' => $normalMax,
            'low_rating_max' => $lowRatingMax,
            'is_low_rating' => $isLowRating,
            'is_low_rating_capped' => $isLowRatingCapped,
            'threshold' => $threshold,
            'min_from_category' => $minFromCategory,
            'normal_max_from_category' => $normalMaxFromCategory,
            'low_rating_max_from_category' => $lowMaxFromCategory,
        ];
    }

    /**
     * Validate a service price for an idol and category.
     *
     * @throws ValidationException
     */
    public function validateServicePrice(User $idol, int $categoryId, int $price): void
    {
        $rating = (float) ($idol->rating ?? 50);
        $resolved = $this->resolveServiceLimits($categoryId, $rating);

        if ($price < $resolved['min']) {
            $suffix = $resolved['min_from_category'] ? ' для данной категории' : '';
            throw ValidationException::withMessages([
                'price' => "Цена услуги не может быть ниже {$resolved['min']} ₽{$suffix}.",
            ]);
        }

        if ($resolved['is_low_rating_capped'] && $resolved['max'] !== null && $price > $resolved['max']) {
            $suffix = $resolved['low_rating_max_from_category'] ? ' для данной категории' : '';
            throw ValidationException::withMessages([
                'price' => "При вашем рейтинге цена не может превышать {$resolved['max']} ₽{$suffix}.",
            ]);
        }

        if ($resolved['normal_max'] !== null && $price > $resolved['normal_max']) {
            $suffix = $resolved['normal_max_from_category'] ? ' для данной категории' : '';
            throw ValidationException::withMessages([
                'price' => "Цена услуги не может превышать {$resolved['normal_max']} ₽{$suffix}.",
            ]);
        }
    }

    /**
     * Map of effective service limits per active category + default for idol profile UI.
     */
    public function getServiceLimitsForIdol(User $idol): array
    {
        $rating = (float) ($idol->rating ?? 50);
        $limitsByCategory = ServicePriceLimit::all()->keyBy('category_id');
        $categoryIds = ServiceCategory::where('is_active', true)->pluck('id');

        $default = $this->resolveServiceLimits(null, $rating);
        $byCategory = [];

        foreach ($categoryIds as $categoryId) {
            $resolved = $this->resolveServiceLimits(
                $categoryId,
                $rating,
                $limitsByCategory->get($categoryId)
            );

            $byCategory[$categoryId] = [
                'min' => $resolved['min'],
                'max' => $resolved['max'],
                'is_low_rating_capped' => $resolved['is_low_rating_capped'],
            ];
        }

        return [
            'threshold' => $default['threshold'],
            'is_low_rating' => $default['is_low_rating'],
            'default' => [
                'min' => $default['min'],
                'max' => $default['max'],
                'is_low_rating_capped' => $default['is_low_rating_capped'],
            ],
            'by_category' => $byCategory,
        ];
    }

    /**
     * Resolve effective content pack price limits for an idol (or general if user is null).
     *
     * @return array{
     *     min: int,
     *     max: int,
     *     normal_max: int,
     *     low_rating_max: ?int,
     *     is_low_rating: bool,
     *     is_low_rating_capped: bool,
     *     threshold: float
     * }
     */
    public function resolveContentPackLimits(?User $idol = null): array
    {
        $settings = $this->getContentPackSettings();
        $threshold = $this->getRatingLowThreshold();
        $rating = $idol ? (float) ($idol->rating ?? 50) : $threshold;

        $min = $settings['min_price'];
        $normalMax = max($min, $settings['max_price']);
        $lowRatingMax = $settings['low_rating_max_price'];

        $isLowRating = $idol !== null && $rating < $threshold;
        $effectiveMax = $normalMax;
        $isLowRatingCapped = false;

        if ($isLowRating && $lowRatingMax !== null && $lowRatingMax <= $normalMax) {
            $effectiveMax = max($min, $lowRatingMax);
            $isLowRatingCapped = true;
        }

        return [
            'min' => $min,
            'max' => $effectiveMax,
            'normal_max' => $normalMax,
            'low_rating_max' => $lowRatingMax,
            'is_low_rating' => $isLowRating,
            'is_low_rating_capped' => $isLowRatingCapped,
            'threshold' => $threshold,
        ];
    }

    /**
     * Validate a content pack price for an idol.
     *
     * @throws ValidationException
     */
    public function validateContentPackPrice(User $idol, int $price): void
    {
        $limits = $this->resolveContentPackLimits($idol);

        if ($price < $limits['min']) {
            throw ValidationException::withMessages([
                'price' => "Цена слишком низкая, минимум {$limits['min']} ₽",
            ]);
        }

        if ($limits['is_low_rating_capped'] && $price > $limits['max']) {
            throw ValidationException::withMessages([
                'price' => "При вашем рейтинге цена контент-пака не может превышать {$limits['max']} ₽",
            ]);
        }

        if ($price > $limits['normal_max']) {
            throw ValidationException::withMessages([
                'price' => "Цена слишком высокая, максимум {$limits['normal_max']} ₽",
            ]);
        }
    }

    private function getNullableIntSetting(string $key): ?int
    {
        $value = PlatformSetting::get($key);
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }
}
