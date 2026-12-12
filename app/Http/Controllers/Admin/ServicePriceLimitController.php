<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Models\ServiceCategory;
use App\Models\ServicePriceLimit;
use App\Services\AdminLogService;
use App\Services\PriceLimitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ServicePriceLimitController extends Controller
{
    public function __construct(private PriceLimitService $priceLimitService) {}

    public function index(): Response
    {
        return Inertia::render('Admin/Services/PriceLimits', [
            'limits' => ServicePriceLimit::with('category')->get()->map(fn ($l) => [
                'id' => $l->id,
                'category_id' => $l->category_id,
                'min_price' => $l->min_price,
                'max_price' => $l->max_price,
                'low_rating_max_price' => $l->low_rating_max_price,
                'category' => $l->category ? [
                    'id' => $l->category->id,
                    'name' => $l->category->getTranslation('name', 'ru'),
                    'name_ru' => $l->category->getTranslation('name', 'ru'),
                ] : null,
            ]),
            'categories' => ServiceCategory::where('is_active', true)
                ->orderBy('sort_order')
                ->get(['id', 'name']),
            'globalLimits' => $this->priceLimitService->getGlobalServiceLimits(),
            'ratingLowThreshold' => $this->priceLimitService->getRatingLowThreshold(),
            'active_tab' => 'price-limits',
        ]);
    }

    public function updateGlobal(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'min_price' => ['nullable', 'integer', 'min:1', 'max:'.PriceLimitService::TECHNICAL_MAX_PRICE],
            'max_price' => ['nullable', 'integer', 'min:1', 'max:'.PriceLimitService::TECHNICAL_MAX_PRICE],
            'low_rating_max_price' => ['nullable', 'integer', 'min:1', 'max:'.PriceLimitService::TECHNICAL_MAX_PRICE],
        ]);

        $validator->after(function ($validator) use ($request) {
            $this->validatePriceBounds(
                $validator,
                $request->input('min_price'),
                $request->input('max_price'),
                $request->input('low_rating_max_price')
            );
        });

        $data = $validator->validate();

        $mapping = [
            'service_price_min' => $data['min_price'] ?? null,
            'service_price_max' => $data['max_price'] ?? null,
            'service_low_rating_max_price' => $data['low_rating_max_price'] ?? null,
        ];

        foreach ($mapping as $key => $value) {
            if ($value === null) {
                PlatformSetting::remove($key);
            } else {
                PlatformSetting::set($key, $value);
            }
        }

        AdminLogService::log(
            auth('admin')->id(),
            'update_global_service_price_limits',
            'platform_setting',
            null,
            $data
        );

        return back()->with('success', 'Глобальные лимиты цен для услуг сохранены.');
    }

    public function store(Request $request): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'category_id' => ['required', 'integer', 'exists:service_categories,id', 'unique:service_price_limits,category_id'],
            'min_price' => ['nullable', 'integer', 'min:1', 'max:'.PriceLimitService::TECHNICAL_MAX_PRICE],
            'max_price' => ['nullable', 'integer', 'min:1', 'max:'.PriceLimitService::TECHNICAL_MAX_PRICE],
            'low_rating_max_price' => ['nullable', 'integer', 'min:1', 'max:'.PriceLimitService::TECHNICAL_MAX_PRICE],
        ]);

        $validator->after(function ($validator) use ($request) {
            $minPrice = $request->input('min_price');
            $maxPrice = $request->input('max_price');
            $lowRatingMaxPrice = $request->input('low_rating_max_price');

            if (empty($minPrice) && empty($maxPrice) && empty($lowRatingMaxPrice)) {
                $validator->errors()->add('max_price', 'Хотя бы один из лимитов должен быть заполнен.');

                return;
            }

            $this->validatePriceBounds($validator, $minPrice, $maxPrice, $lowRatingMaxPrice);
        });

        $data = $validator->validate();

        $limit = ServicePriceLimit::create($data);

        AdminLogService::log(
            auth('admin')->id(),
            'create_service_price_limit',
            'service_price_limit',
            $limit->id,
            $data
        );

        return back()->with('success', 'Лимит цены создан.');
    }

    public function update(Request $request, ServicePriceLimit $priceLimit): RedirectResponse
    {
        $validator = Validator::make($request->all(), [
            'category_id' => [
                'sometimes',
                'required',
                'integer',
                'exists:service_categories,id',
                Rule::unique('service_price_limits', 'category_id')->ignore($priceLimit->id),
            ],
            'min_price' => ['nullable', 'integer', 'min:1', 'max:'.PriceLimitService::TECHNICAL_MAX_PRICE],
            'max_price' => ['nullable', 'integer', 'min:1', 'max:'.PriceLimitService::TECHNICAL_MAX_PRICE],
            'low_rating_max_price' => ['nullable', 'integer', 'min:1', 'max:'.PriceLimitService::TECHNICAL_MAX_PRICE],
        ]);

        $validator->after(function ($validator) use ($request, $priceLimit) {
            $minPrice = $request->has('min_price') ? $request->input('min_price') : $priceLimit->min_price;
            $maxPrice = $request->has('max_price') ? $request->input('max_price') : $priceLimit->max_price;
            $lowRatingMaxPrice = $request->has('low_rating_max_price') ? $request->input('low_rating_max_price') : $priceLimit->low_rating_max_price;

            if (empty($minPrice) && empty($maxPrice) && empty($lowRatingMaxPrice)) {
                $validator->errors()->add('max_price', 'Хотя бы один из лимитов должен быть заполнен.');

                return;
            }

            $this->validatePriceBounds($validator, $minPrice, $maxPrice, $lowRatingMaxPrice);
        });

        $data = $validator->validate();

        $priceLimit->update($data);

        AdminLogService::log(
            auth('admin')->id(),
            'update_service_price_limit',
            'service_price_limit',
            $priceLimit->id,
            $data
        );

        return back()->with('success', 'Лимит цены обновлён.');
    }

    public function destroy(ServicePriceLimit $priceLimit): RedirectResponse
    {
        $limitId = $priceLimit->id;
        $payload = [
            'category_id' => $priceLimit->category_id,
            'min_price' => $priceLimit->min_price,
            'max_price' => $priceLimit->max_price,
            'low_rating_max_price' => $priceLimit->low_rating_max_price,
        ];

        $priceLimit->delete();

        AdminLogService::log(
            auth('admin')->id(),
            'delete_service_price_limit',
            'service_price_limit',
            $limitId,
            $payload
        );

        return back()->with('success', 'Лимит цены удалён.');
    }

    private function validatePriceBounds($validator, mixed $minPrice, mixed $maxPrice, mixed $lowRatingMaxPrice): void
    {
        $hasMin = $minPrice !== null && $minPrice !== '';
        $hasMax = $maxPrice !== null && $maxPrice !== '';
        $hasLow = $lowRatingMaxPrice !== null && $lowRatingMaxPrice !== '';

        if ($hasMin && $hasMax && (int) $minPrice > (int) $maxPrice) {
            $validator->errors()->add('min_price', 'Минимальная цена не может превышать максимальную.');
        }

        if ($hasMax && $hasLow && (int) $lowRatingMaxPrice > (int) $maxPrice) {
            $validator->errors()->add('low_rating_max_price', 'Лимит для низкого рейтинга не может превышать общий лимит.');
        }

        if ($hasMin && $hasLow && (int) $lowRatingMaxPrice < (int) $minPrice) {
            $validator->errors()->add('low_rating_max_price', 'Лимит для низкого рейтинга не может быть ниже минимальной цены.');
        }
    }
}
