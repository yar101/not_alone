<?php

namespace App\Http\Controllers;

use App\Models\AvatarFrame;
use App\Services\AvatarFrames\ConditionRegistry;
use App\Services\Payments\DirectPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class AvatarFrameController extends Controller
{
    /**
     * Получить список всех рамок и статус пользователя.
     */
    public function index(Request $request)
    {
        $user = $request->user();

        // Получаем все активные рамки
        $frames = AvatarFrame::where('is_active', true)
            ->orderBy('type') // Сначала базовые, потом платные, потом ачивки
            ->get()
            ->map(function ($f) {
                $f->image_url = Storage::url($f->image_path);

                // Добавляем текстовое описание условия для фронта
                if ($f->type === 'achievement' && $f->condition_class) {
                    $condition = ConditionRegistry::get($f->condition_class);
                    $f->condition_description = $condition ? $condition->getDescription() : '';
                }

                return $f;
            });

        // Получаем ID рамок, которые юзер уже открыл (заслужил или купил)
        $unlockedFrameIds = $user->avatarFrames()->pluck('avatar_frames.id')->toArray();

        return response()->json([
            'frames' => $frames,
            'unlocked_ids' => $unlockedFrameIds,
            'active_frame' => $user->activeFrame,
        ]);
    }

    /**
     * Надеть рамку.
     */
    public function equip(Request $request, AvatarFrame $avatarFrame)
    {
        if (! $avatarFrame->is_active) {
            return response()->json(['message' => 'Эта рамка временно недоступна.'], 422);
        }

        $user = $request->user();

        // Проверяем, есть ли у юзера доступ к этой рамке
        // Базовые (free) доступны всегда
        if ($avatarFrame->type !== 'free') {
            $owns = $user->avatarFrames()->where('avatar_frame_id', $avatarFrame->id)->exists();
            if (! $owns) {
                return response()->json(['message' => 'Вы еще не открыли эту рамку.'], 403);
            }
        }

        $user->update([
            'active_frame_id' => $avatarFrame->id,
        ]);

        return response()->json([
            'message' => 'Рамка надета!',
            'active_frame' => $avatarFrame,
        ]);
    }

    public function purchase(Request $request, AvatarFrame $avatarFrame, DirectPaymentService $directPaymentService): JsonResponse
    {
        try {
            $intent = $directPaymentService->createAvatarFrameIntent(
                $request->user(),
                $avatarFrame,
                $request->headers->get('referer')
            );
        } catch (\DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'pending_payment',
            'payment_url' => $intent->payment_url,
            'payment_intent_id' => $intent->id,
        ]);
    }

    /**
     * Снять текущую рамку.
     */
    public function unequip(Request $request)
    {
        $user = $request->user();

        $user->update([
            'active_frame_id' => null,
        ]);

        return response()->json(['message' => 'Рамка снята.']);
    }
}
