<?php

namespace App\Http\Controllers;

use App\Models\InterestCategory;
use App\Models\PersonalityTrait;
use App\Models\ServiceCategory;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class UserSearchController extends Controller
{
    public function index(Request $request): Response
    {
        $query = User::query()->where('is_banned', false);

        // Текстовые фильтры
        if ($v = $request->name) {
            $query->where('name', 'ilike', "%{$v}%");
        }

        // Пол
        if ($v = $request->gender) {
            $query->where('gender', $v);
        }

        // Возраст (через birth_date)
        if ($request->filled('age_from')) {
            $query->whereDate('birth_date', '<=', now()->subYears((int) $request->age_from));
        }
        if ($request->filled('age_to')) {
            $query->whereDate('birth_date', '>=', now()->subYears((int) $request->age_to + 1)->addDay());
        }

        // Айдол
        if ($request->filled('is_idol') && $request->is_idol !== '') {
            $query->where('is_idol', (bool) (int) $request->is_idol);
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

        // Сортировка
        $sortBy = in_array($request->sort_by, ['rating', 'created_at']) ? $request->sort_by : 'rating';
        $sortDir = $request->sort_dir === 'asc' ? 'asc' : 'desc';
        $query->orderBy($sortBy, $sortDir)->orderBy('id', $sortDir);

        $users = $query
            ->select(['id', 'name', 'avatar_path', 'active_frame_id', 'gender', 'birth_date', 'is_idol', 'rating', 'about', 'timezone', 'created_at'])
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
            ->cursorPaginate(20)
            ->withQueryString();

        $users->getCollection()->transform(function ($user) {
            $user->is_newbie = $user->completed_orders_count < 25;
            $user->min_service_price = $user->min_service_price !== null ? (float) $user->min_service_price : null;

            return $user;
        });

        return Inertia::render('Search/Index', [
            'users' => $users,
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
            'serviceCategories' => cache()->rememberForever('search_service_categories', fn () => ServiceCategory::where('is_active', true)->orderBy('sort_order')->get(['id', 'name'])->map(fn ($c) => [
                'id' => $c->id, 'name_ru' => $c->getTranslation('name', 'ru'), 'name_en' => $c->getTranslation('name', 'en', false) ?: null,
            ])),
            'filters' => $request->only([
                'name', 'gender', 'age_from', 'age_to', 'is_idol',
                'rating_from', 'rating_to', 'traits', 'interests', 'languages',
                'timezone', 'service_categories', 'sort_by', 'sort_dir',
            ]),
        ]);
    }
}
