<?php

namespace App\Http\Controllers\Idol;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Отдельный «Супергид» для одобренных айдолов (#134).
 * Существующая статья вступления (IdolArticleVersion / /idol/apply) не затрагивается.
 */
class GuideController extends Controller
{
    public function show(Request $request): Response
    {
        $user = $request->user();
        abort_unless($user && $user->is_idol, 403);

        return Inertia::render('Idol/Guide', [
            'idolName' => $user->name,
            'isPayoutReady' => (bool) $user->is_payout_ready,
            'rating' => (float) ($user->rating ?? 0),
        ]);
    }
}
