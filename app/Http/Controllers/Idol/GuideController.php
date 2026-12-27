<?php

namespace App\Http\Controllers\Idol;

use App\Http\Controllers\Controller;
use App\Models\IdolGuideSection;
use App\Services\IdolGuideService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Текстовый FAQ (/guide) для не-айдолов и айдолов (#217).
 * Существующая статья вступления (IdolArticleVersion / /idol/apply) не затрагивается.
 */
class GuideController extends Controller
{
    public function show(Request $request, IdolGuideService $guideService): Response
    {
        $user = $request->user();
        abort_unless($user, 403);

        $isIdol = (bool) $user->is_idol;

        $sections = IdolGuideSection::active()
            ->forAudience($isIdol)
            ->with(['activeItems'])
            ->orderBy('sort_order')
            ->get()
            ->map(fn (IdolGuideSection $section) => [
                'id' => $section->id,
                'slug' => $section->slug,
                'audience' => $section->audience,
                'title' => $guideService->resolveText($section->title, $user),
                'description' => $section->description ? $guideService->resolveText($section->description, $user) : null,
                'icon' => $section->icon,
                'items' => $section->activeItems->map(fn ($item) => [
                    'id' => $item->id,
                    'slug' => $item->slug,
                    'title' => $guideService->resolveText($item->title, $user),
                    'content' => $guideService->resolveContent($item->content, $user),
                    'cta_label' => $item->cta_label ? $guideService->resolveText($item->cta_label, $user) : null,
                    'cta_url' => $guideService->resolveCtaUrl($item->cta_url, $user),
                ])->values()->all(),
            ])
            ->filter(fn (array $section) => count($section['items']) > 0)
            ->values()
            ->all();

        $initialTab = $isIdol && $request->query('tab') === 'idol' ? 'idol' : 'all';

        return Inertia::render('Idol/Guide', [
            'isIdol' => $isIdol,
            'userName' => $user->name,
            'isPayoutReady' => (bool) $user->is_payout_ready,
            'rating' => (float) ($user->rating ?? 0),
            'profileUrl' => route('profile.show', ['user' => $user->id], false),
            'initialTab' => $initialTab,
            'sections' => $sections,
        ]);
    }

    public function markWelcomeSeen(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_unless($user && $user->is_idol, 403);

        if ($request->session()->has('impersonator_admin_id')) {
            return response()->json(['ok' => true, 'skipped' => true]);
        }

        if ($user->idol_welcome_shown_at === null) {
            $user->forceFill(['idol_welcome_shown_at' => now()])->save();
        }

        return response()->json(['ok' => true]);
    }
}
