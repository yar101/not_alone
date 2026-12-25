<?php

namespace App\Http\Controllers;

use App\Models\HelpCategory;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

class HelpController extends Controller
{
    private function loadCategories(): array
    {
        $locale = app()->getLocale();

        return HelpCategory::with(['articles' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get()
            ->map(fn ($cat) => [
                'id' => $cat->id,
                'title' => $cat->getTranslation('title', $locale) ?: $cat->getTranslation('title', 'ru'),
                'questions' => collect($cat->articles)->map(fn ($art) => [
                    'id' => $art->id,
                    'q' => $art->getTranslation('title', $locale) ?: $art->getTranslation('title', 'ru'),
                    'a' => $art->getTranslation('content', $locale) ?: $art->getTranslation('content', 'ru'),
                ])->values()->toArray(),
            ])
            ->values()
            ->toArray();
    }

    public function index(): JsonResponse
    {
        return response()->json([
            'categories' => $this->loadCategories(),
        ]);
    }

    public function page(): Response
    {
        return Inertia::render('Help/Index', [
            'categories' => $this->loadCategories(),
        ]);
    }
}
