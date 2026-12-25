<?php

namespace App\Http\Controllers;

use App\Models\InterestCategory;
use App\Models\PersonalityTrait;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class UserSearchController extends Controller
{
    public function index(Request $request): Response
    {
        // Только незабаненные пользователи с явным согласием на публичное распространение ПДн (ст. 10.1 № 152-ФЗ)
        $query = User::query()
            ->where('is_banned', false)
            ->where('is_profile_public', true);

        // Текстовые фильтры
        if ($v = $request->name) {
            $query->where('name', 'ilike', "%{$v}%");
        }

        // Пол
        if ($v = $request->gender) {
            $query->where('gender', $v);
        }

        // Возраст (только для пользователей с включённым show_age = true, чтобы скрывшие возраст не вычислялись фильтром)
        if ($request->filled('age_from') || $request->filled('age_to')) {
            $query->where('show_age', true);
            if ($request->filled('age_from')) {
                $query->whereDate('birth_date', '<=', now()->subYears((int) $request->age_from));
            }
            if ($request->filled('age_to')) {
                $query->whereDate('birth_date', '>=', now()->subYears((int) $request->age_to + 1)->addDay());
            }
        }

        // Айдол (по умолчанию при первом заходе — '1' / «Да»; 'all' — все публичные; '0' — только клиенты)
        $isIdolFilter = $request->has('is_idol') ? (string) $request->input('is_idol') : '1';
        if ($isIdolFilter === '1') {
            $query->where('is_idol', true);
        } elseif ($isIdolFilter === '0') {
            $query->where('is_idol', false);
        }

        // Рейтинг
        if ($request->filled('rating_from')) {
            $query->where('rating', '>=', (float) $request->rating_from);
        }
        if ($request->filled('rating_to')) {
            $query->where('rating', '<=', (float) $request->rating_to);
        }

        // Черты (OR)
        if ($v = $request->traits) {
            $traitIds = array_filter(array_map('intval', (array) $v));
            if (! empty($traitIds)) {
                $query->whereHas('traits', fn ($q) => $q->whereIn('traits.id', $traitIds));
            }
        }

        // Интересы (OR)
        if ($v = $request->interests) {
            $interestIds = array_filter(array_map('intval', (array) $v));
            if (! empty($interestIds)) {
                $query->whereHas('interests', fn ($q) => $q->whereIn('interests.id', $interestIds));
            }
        }

        // Языки (OR)
        if ($v = $request->languages) {
            $query->whereHas('languages', fn ($q) => $q->whereIn('language_code', (array) $v));
        }

        // Часовой пояс
        if ($v = $request->timezone) {
            $query->where('timezone', $v);
        }

        // Категории услуг
        if ($v = $request->service_categories) {
            $query->whereHas('services', fn ($q) => $q
                ->whereIn('category_id', (array) $v)
                ->where('status', 'approved')
                ->where('is_active', true)
            );
        }

        // Сортировка (строго детерминированная, без рекомендательных алгоритмов по ст. 10.2-2 № 149-ФЗ)
        $sortBy = in_array($request->sort_by, ['rating', 'created_at'], true) ? $request->sort_by : 'rating';
        $sortDir = $request->sort_dir === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir)->orderBy('id', $sortDir);

        $totalCount = (clone $query)->count();

        $paginator = $query
            ->select(['id', 'name', 'avatar_path', 'active_frame_id', 'gender', 'birth_date', 'show_age', 'is_idol', 'rating', 'about', 'timezone', 'pd_spread_notice', 'created_at'])
            ->with('activeFrame')
            ->withCount([
                'ordersAsIdol as completed_orders_count' => fn ($q) => $q->whereIn('status', ['completed', 'closed']),
                'ordersAsCustomer as purchased_orders_count' => fn ($q) => $q->whereIn('status', ['completed', 'closed']),
                'services as active_services_count' => fn ($q) => $q->where('status', 'approved')->where('is_active', true),
                'services as trial_services_count' => fn ($q) => $q->where('status', 'approved')->where('is_active', true)->where('is_trial', true),
            ])
            ->withMin([
                'services as min_service_price' => fn ($q) => $q
                    ->where('status', 'approved')
                    ->where('is_active', true)
                    ->where('is_trial', false)
                    ->where('price', '>', 0),
            ], 'price')
            ->cursorPaginate(21)
            ->withQueryString();

        // Безопасная проекция без birth_date и с учётом категорий согласия ст. 10.1 № 152-ФЗ
        $paginator->setCollection(
            $paginator->getCollection()->map(function (User $user): array {
                $spreadCats = is_array($user->pd_spread_notice['categories'] ?? null)
                    ? $user->pd_spread_notice['categories']
                    : [];
                $allowImages = ! $user->is_idol || (($spreadCats['images'] ?? true) !== false);
                $allowActivity = ! $user->is_idol || (($spreadCats['activity'] ?? true) !== false);

                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'avatar_url' => $allowImages ? $user->avatar_url : null,
                    'active_frame_url' => $allowImages ? $user->activeFrame?->image_url : null,
                    'active_frame' => ($allowImages && $user->activeFrame) ? [
                        'id' => $user->activeFrame->id,
                        'image_url' => $user->activeFrame->image_url,
                    ] : null,
                    'gender' => $user->gender,
                    'age' => $user->show_age ? $user->age : null,
                    'is_idol' => (bool) $user->is_idol,
                    'rating' => $user->rating !== null ? (float) $user->rating : null,
                    'about' => ($allowActivity && $user->about) ? Str::limit(trim(strip_tags($user->about)), 140) : null,
                    'timezone' => $user->timezone,
                    'is_newbie' => (int) $user->completed_orders_count < 25,
                    'active_services_count' => (int) $user->active_services_count,
                    'trial_services_count' => (int) $user->trial_services_count,
                    'completed_orders_count' => (int) $user->completed_orders_count,
                    'purchased_orders_count' => (int) $user->purchased_orders_count,
                    'min_service_price' => $user->min_service_price !== null ? (float) $user->min_service_price : null,
                ];
            })
        );

        $filters = array_merge(
            $request->only([
                'name', 'gender', 'age_from', 'age_to',
                'rating_from', 'rating_to', 'traits', 'interests', 'languages',
                'timezone', 'service_categories', 'sort_by', 'sort_dir',
            ]),
            ['is_idol' => $isIdolFilter]
        );

        return Inertia::render('Search/Index', [
            'users' => Inertia::scroll(fn () => $paginator),
            'totalCount' => $totalCount,
            'traits' => cache()->rememberForever('search_traits', fn () => PersonalityTrait::orderBy('sort_order')->get(['id', 'name'])->map(fn ($t) => [
                'id' => $t->id, 'name_ru' => $t->getTranslation('name', 'ru'), 'name_en' => $t->getTranslation('name', 'en', false) ?: null,
            ])),
            'interestCategories' => cache()->rememberForever('search_interest_categories', fn () => InterestCategory::with(['interests' => fn ($q) => $q->orderBy('sort_order')])
                ->orderBy('sort_order')->get()->map(fn ($cat) => [
                    'id' => $cat->id,
                    'name_ru' => $cat->getTranslation('name', 'ru'),
                    'name_en' => $cat->getTranslation('name', 'en', false) ?: null,
                    'interests' => $cat->interests->map(fn ($i) => [
                        'id' => $i->id, 'name_ru' => $i->getTranslation('name', 'ru'), 'name_en' => $i->getTranslation('name', 'en', false) ?: null,
                    ])->values(),
                ])),
            'serviceCategories' => cache()->rememberForever('search_service_categories_v2', fn () => ServiceCategory::where('is_active', true)->orderBy('sort_order')->get(['id', 'name', 'description'])->map(fn ($c) => [
                'id' => $c->id,
                'name_ru' => $c->getTranslation('name', 'ru'),
                'name_en' => $c->getTranslation('name', 'en', false) ?: null,
                'description_ru' => $c->getTranslation('description', 'ru', false) ?: null,
                'description_en' => $c->getTranslation('description', 'en', false) ?: null,
            ])),
            'filters' => $filters,
        ]);
    }
}
