<?php

namespace App\Http\Controllers;

use App\Models\ContentPack;
use App\Models\ContentPackPurchase;
use App\Services\Payments\DirectPaymentService;
use App\Services\PriceLimitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContentPackPurchaseController extends Controller
{
    public function __construct(private ?DirectPaymentService $directPaymentService = null)
    {
        $this->directPaymentService = $this->directPaymentService ?? app(DirectPaymentService::class);
    }

    public function store(Request $request): JsonResponse
    {
        $maxItems = app(PriceLimitService::class)->getCartMaxItems();

        $data = $request->validate([
            'items' => ['required', 'array', 'min:1', 'max:'.$maxItems],
            'items.*' => ['integer', 'min:1'],
            'fee_covered' => ['sometimes', 'boolean'],
            'fee_covered_platform' => ['sometimes', 'boolean'],
            'fee_covered_withdrawal' => ['sometimes', 'boolean'],
        ], [
            'items.max' => "В одной покупке можно выбрать не более {$maxItems} контент-паков.",
        ]);

        $feeCoveredPlatform = (bool) ($data['fee_covered_platform'] ?? $data['fee_covered'] ?? false);
        $feeCoveredWithdrawal = (bool) ($data['fee_covered_withdrawal'] ?? $data['fee_covered'] ?? false);

        $user = $request->user();
        $packIds = array_values(array_unique($data['items']));

        $packs = ContentPack::whereIn('id', $packIds)
            ->where('status', 'published')
            ->whereNull('hidden_at')
            ->whereHas('user', fn ($q) => $q->whereNull('deleted_at')->where('is_banned', false))
            ->with(['user'])
            ->get();

        if ($packs->count() !== count($packIds)) {
            return response()->json(['error' => 'Один или несколько контент-паков недоступны для покупки.'], 422);
        }

        if ($packs->pluck('user_id')->unique()->count() > 1) {
            return response()->json(['error' => 'В одной покупке могут находиться контент-паки только одного айдола.'], 422);
        }

        try {
            $intent = $this->directPaymentService->createContentPackIntent(
                $user,
                $packs,
                $feeCoveredPlatform,
                $feeCoveredWithdrawal,
                $request->headers->get('referer')
            );
        } catch (\App\Exceptions\IdolTaxStatusException $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'message' => $e->getMessage(),
                'error_code' => $e->errorCode,
            ], 422);
        } catch (\DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json([
            'success' => true,
            'status' => 'pending_payment',
            'payment_url' => $intent->payment_url,
            'payment_intent_id' => $intent->id,
        ]);
    }

    public function markAsViewed(Request $request, ContentPack $pack): JsonResponse
    {
        ContentPackPurchase::where('user_id', $request->user()->id)
            ->where('content_pack_id', $pack->id)
            ->whereNull('viewed_at')
            ->update(['viewed_at' => now()]);

        return response()->json(['success' => true]);
    }
}
