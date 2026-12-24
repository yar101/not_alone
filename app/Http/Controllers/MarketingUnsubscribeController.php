<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\LegalAcceptanceService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

class MarketingUnsubscribeController extends Controller
{
    public static function signedUrlFor(User $user): string
    {
        return URL::signedRoute('marketing.unsubscribe.confirm', ['user' => $user->id]);
    }

    public function confirm(Request $request, User $user): Response
    {
        return Inertia::render('Legal/MarketingUnsubscribe', [
            'alreadyUnsubscribed' => $user->marketing_unsubscribed_at !== null,
            'unsubscribedAt' => $user->marketing_unsubscribed_at?->toIso8601String(),
            'unsubscribeAction' => URL::signedRoute('marketing.unsubscribe.submit', ['user' => $user->id]),
        ]);
    }

    /**
     * Поддержка отписки в 1 клик (в т.ч. RFC 8058 List-Unsubscribe-Post: One-Click).
     */
    public function unsubscribe(Request $request, User $user, LegalAcceptanceService $legalService): JsonResponse|Response
    {
        $legalService->revokeMarketingConsent($user, $request);

        if ($request->expectsJson() || $request->header('List-Unsubscribe') === 'One-Click') {
            return response()->json([
                'unsubscribed' => true,
                'unsubscribed_at' => $user->fresh()->marketing_unsubscribed_at?->toIso8601String(),
            ]);
        }

        return Inertia::render('Legal/MarketingUnsubscribe', [
            'alreadyUnsubscribed' => true,
            'justUnsubscribed' => true,
            'unsubscribedAt' => $user->fresh()->marketing_unsubscribed_at?->toIso8601String(),
            'unsubscribeAction' => URL::signedRoute('marketing.unsubscribe.submit', ['user' => $user->id]),
        ]);
    }
}
