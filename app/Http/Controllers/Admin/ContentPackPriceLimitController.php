<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PlatformSetting;
use App\Services\AdminLogService;
use App\Services\PriceLimitService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ContentPackPriceLimitController extends Controller
{
    public function __construct(private PriceLimitService $priceLimitService) {}

    public function index(): Response
    {
        return Inertia::render('Admin/ContentPacks/PriceLimits', [
            'settings' => $this->priceLimitService->getContentPackSettings(),
            'ratingLowThreshold' => $this->priceLimitService->getRatingLowThreshold(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'min_price' => ['required', 'integer', 'min:1', 'max:'.PriceLimitService::TECHNICAL_MAX_PRICE],
            'max_price' => ['required', 'integer', 'gte:min_price', 'max:'.PriceLimitService::TECHNICAL_MAX_PRICE],
            'low_rating_max_price' => ['nullable', 'integer', 'gte:min_price', 'lte:max_price'],
        ], [
            'max_price.gte' => 'Максимальная цена должна быть не ниже минимальной.',
            'low_rating_max_price.gte' => 'Лимит для низкого рейтинга не может быть ниже минимальной цены.',
            'low_rating_max_price.lte' => 'Лимит для низкого рейтинга не может превышать общую максимальную цену.',
        ]);

        PlatformSetting::set('content_pack_price_min', $data['min_price']);
        PlatformSetting::set('content_pack_price_max', $data['max_price']);

        if (isset($data['low_rating_max_price']) && $data['low_rating_max_price'] !== null) {
            PlatformSetting::set('content_pack_low_rating_max_price', $data['low_rating_max_price']);
        } else {
            PlatformSetting::remove('content_pack_low_rating_max_price');
        }

        AdminLogService::log(
            auth('admin')->id(),
            'update_content_pack_price_limits',
            'platform_setting',
            null,
            $data
        );

        return back()->with('success', 'Лимиты цен для контент-паков сохранены.');
    }
}
