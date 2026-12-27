<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IdolGuideSection;
use App\Services\IdolGuideService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class IdolGuideSectionController extends Controller
{
    public function index(IdolGuideService $guideService): Response
    {
        $sections = IdolGuideSection::with(['items' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('sort_order')
            ->get()
            ->map(fn (IdolGuideSection $section) => [
                'id' => $section->id,
                'slug' => $section->slug,
                'audience' => $section->audience,
                'title' => $section->title,
                'description' => $section->description ?? '',
                'icon' => $section->icon ?? '',
                'sort_order' => $section->sort_order,
                'is_active' => (bool) $section->is_active,
                'items' => $section->items->map(fn ($item) => [
                    'id' => $item->id,
                    'section_id' => $item->section_id,
                    'slug' => $item->slug,
                    'title' => $item->title,
                    'content' => $item->content,
                    'cta_label' => $item->cta_label ?? '',
                    'cta_url' => $item->cta_url ?? '',
                    'sort_order' => $item->sort_order,
                    'is_active' => (bool) $item->is_active,
                ])->values()->all(),
            ])
            ->values()
            ->all();

        return Inertia::render('Admin/IdolGuide/Index', [
            'sections' => $sections,
            'audienceOptions' => $guideService->getAudienceOptions(),
            'placeholderHints' => IdolGuideService::PLACEHOLDER_HINTS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:180',
            'slug' => 'nullable|string|max:80|alpha_dash|unique:idol_guide_sections,slug',
            'audience' => ['required', 'string', Rule::in(array_keys(IdolGuideService::AUDIENCE_OPTIONS))],
            'description' => 'nullable|string|max:1000',
            'icon' => 'nullable|string|max:80',
            'is_active' => 'boolean',
        ]);

        $slug = $this->generateUniqueSlug($data['slug'] ?? null, $data['title']);
        $maxOrder = IdolGuideSection::max('sort_order') ?? -1;

        IdolGuideSection::create([
            'title' => $data['title'],
            'slug' => $slug,
            'audience' => $data['audience'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? null,
            'sort_order' => $maxOrder + 1,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return back()->with('success', 'Раздел создан.');
    }

    public function update(Request $request, IdolGuideSection $section): RedirectResponse
    {
        $data = $request->validate([
            'title' => 'required|string|max:180',
            'slug' => [
                'nullable',
                'string',
                'max:80',
                'alpha_dash',
                Rule::unique('idol_guide_sections', 'slug')->ignore($section->id),
            ],
            'audience' => ['required', 'string', Rule::in(array_keys(IdolGuideService::AUDIENCE_OPTIONS))],
            'description' => 'nullable|string|max:1000',
            'icon' => 'nullable|string|max:80',
            'is_active' => 'boolean',
        ]);

        $slug = ! empty($data['slug']) ? $data['slug'] : $section->slug;

        $section->update([
            'title' => $data['title'],
            'slug' => $slug,
            'audience' => $data['audience'],
            'description' => $data['description'] ?? null,
            'icon' => $data['icon'] ?? null,
            'is_active' => $data['is_active'] ?? $section->is_active,
        ]);

        return back()->with('success', 'Раздел обновлён.');
    }

    public function destroy(IdolGuideSection $section): RedirectResponse
    {
        $section->delete();

        IdolGuideSection::orderBy('sort_order')
            ->get()
            ->each(fn (IdolGuideSection $s, int $idx) => $s->update(['sort_order' => $idx]));

        return back()->with('success', 'Раздел удалён.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:idol_guide_sections,id',
        ])['ids'];

        DB::transaction(function () use ($ids) {
            foreach ($ids as $order => $id) {
                IdolGuideSection::where('id', $id)->update(['sort_order' => $order]);
            }
        });

        return back();
    }

    private function generateUniqueSlug(?string $provided, string $title): string
    {
        $base = Str::slug($provided ?: $title);
        if ($base === '') {
            $base = 'section';
        }
        $base = Str::limit($base, 72, '');

        $slug = $base;
        $counter = 2;
        while (IdolGuideSection::where('slug', $slug)->exists()) {
            $slug = Str::limit($base, 68, '').'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
