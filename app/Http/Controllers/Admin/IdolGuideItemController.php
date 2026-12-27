<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\IdolGuideItem;
use App\Services\IdolGuideService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class IdolGuideItemController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate($this->rules());

        $slug = $this->generateUniqueSlug($data['slug'] ?? null, $data['title']);
        $maxOrder = IdolGuideItem::where('section_id', $data['section_id'])->max('sort_order') ?? -1;

        IdolGuideItem::create([
            'section_id' => $data['section_id'],
            'slug' => $slug,
            'title' => $data['title'],
            'content' => $data['content'],
            'cta_label' => $data['cta_label'] ?: null,
            'cta_url' => $data['cta_url'] ?: null,
            'sort_order' => $maxOrder + 1,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return back()->with('success', 'Вопрос создан.');
    }

    public function update(Request $request, IdolGuideItem $item): RedirectResponse
    {
        $data = $request->validate($this->rules($item->id, updating: true));

        $item->update([
            'title' => $data['title'],
            'slug' => ! empty($data['slug']) ? $data['slug'] : $item->slug,
            'content' => $data['content'],
            'cta_label' => $data['cta_label'] ?: null,
            'cta_url' => $data['cta_url'] ?: null,
            'is_active' => $data['is_active'] ?? $item->is_active,
        ]);

        return back()->with('success', 'Вопрос обновлён.');
    }

    public function destroy(IdolGuideItem $item): RedirectResponse
    {
        $sectionId = $item->section_id;
        $item->delete();

        IdolGuideItem::where('section_id', $sectionId)
            ->orderBy('sort_order')
            ->get()
            ->each(fn (IdolGuideItem $i, int $idx) => $i->update(['sort_order' => $idx]));

        return back()->with('success', 'Вопрос удалён.');
    }

    public function reorder(Request $request): RedirectResponse
    {
        $ids = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:idol_guide_items,id',
        ])['ids'];

        DB::transaction(function () use ($ids) {
            foreach ($ids as $order => $id) {
                IdolGuideItem::where('id', $id)->update(['sort_order' => $order]);
            }
        });

        return back();
    }

    private function rules(?int $ignoreId = null, bool $updating = false): array
    {
        $slugRule = ['nullable', 'string', 'max:100', 'alpha_dash'];
        $slugRule[] = $ignoreId
            ? Rule::unique('idol_guide_items', 'slug')->ignore($ignoreId)
            : Rule::unique('idol_guide_items', 'slug');

        return [
            'section_id' => $updating ? 'sometimes|integer|exists:idol_guide_sections,id' : 'required|integer|exists:idol_guide_sections,id',
            'title' => 'required|string|max:180',
            'slug' => $slugRule,
            'content' => 'required|string',
            'cta_label' => 'nullable|string|max:80',
            'cta_url' => [
                'nullable',
                'string',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) {
                    if ($value !== null && ! IdolGuideService::isSafeCtaUrl((string) $value)) {
                        $fail('Ссылка должна начинаться с /, http://, https:// или быть {profile_url}.');
                    }
                },
            ],
            'is_active' => 'boolean',
        ];
    }

    private function generateUniqueSlug(?string $provided, string $title): string
    {
        $base = Str::slug($provided ?: $title);
        if ($base === '') {
            $base = 'item';
        }
        $base = Str::limit($base, 92, '');

        $slug = $base;
        $counter = 2;
        while (IdolGuideItem::where('slug', $slug)->exists()) {
            $slug = Str::limit($base, 88, '').'-'.$counter;
            $counter++;
        }

        return $slug;
    }
}
