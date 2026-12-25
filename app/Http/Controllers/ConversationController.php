<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Events\MessageRead;
use App\Events\MessageSent;
use App\Events\NewMessageReceived;
use App\Events\NewNotification;
use App\Models\ChatBlock;
use App\Models\Conversation;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Notifications\NewMessageNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ConversationController extends Controller
{
    use \App\Traits\SafeBroadcast;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $search = trim($request->input('search', ''));
        $cursorAt = $request->input('cursor_at');
        $cursorId = (int) $request->input('cursor_id', 0);
        $perPage = 10;

        $query = Conversation::whereNull('order_id')
            ->withUser($user->id)
            ->with(['participants.user.activeFrame', 'lastMessage.sender.activeFrame'])
            ->orderByDesc('updated_at')
            ->orderByDesc('id');

        if ($search !== '') {
            $query->search($search, $user->id);
        }

        if ($request->boolean('unread')) {
            $query->unreadForUser($user->id);
        }

        if ($cursorAt && $cursorId) {
            $query->where(function ($q) use ($cursorAt, $cursorId) {
                $q->where('updated_at', '<', $cursorAt)
                    ->orWhere(fn ($q) => $q->where('updated_at', $cursorAt)->where('id', '<', $cursorId));
            });
        }

        $items = $query->limit($perPage + 1)->get();
        $hasMore = $items->count() > $perPage;
        if ($hasMore) {
            $items = $items->take($perPage);
        }

        $otherUserIds = $items->flatMap(fn ($c) => $c->participants)
            ->where('user_id', '!=', $user->id)
            ->pluck('user_id')
            ->unique();

        $activeBlocks = $otherUserIds->isNotEmpty()
            ? ChatBlock::active()->where(function ($q) use ($user, $otherUserIds) {
                $q->where('blocker_id', $user->id)->whereIn('blocked_id', $otherUserIds)
                    ->orWhere(fn ($sq) => $sq->whereIn('blocker_id', $otherUserIds)->where('blocked_id', $user->id));
            })->get()
            : collect();

        $conversations = $items->map(function (Conversation $conversation) use ($user, $activeBlocks) {
            $other = $conversation->participants
                ->firstWhere('user_id', '!=', $user->id)?->user;

            $participantMe = $conversation->participants
                ->firstWhere('user_id', $user->id);

            $hasUnread = $participantMe->has_unread ?? false;

            $blockData = null;
            if ($other) {
                $block = $activeBlocks->first(fn ($b) => ($b->blocker_id === $user->id && $b->blocked_id === $other->id) ||
                    ($b->blocker_id === $other->id && $b->blocked_id === $user->id)
                );
                if ($block) {
                    $blockData = [
                        'active' => true,
                        'i_am_blocker' => $block->blocker_id === $user->id,
                        'reason' => $block->reason,
                        'blocked_until' => $block->blocked_until?->toISOString(),
                    ];
                }
            }

            return [
                'id' => $conversation->id,
                'is_support' => (bool) $conversation->is_support,
                'closed_at' => $conversation->closed_at?->toISOString(),
                'other_user' => $other ? [
                    'id' => $other->id,
                    'name' => $other->name,
                    'avatar_url' => $other->avatar_url,
                    'active_frame' => $other->activeFrame,
                    'is_idol' => $other->is_idol,
                    'gender' => $other->gender,
                ] : null,
                'last_message' => $conversation->lastMessage ? [
                    'body' => $conversation->lastMessage->body,
                    'type' => $conversation->lastMessage->type,
                    'metadata' => $conversation->lastMessage->metadata,
                    'sender_id' => $conversation->lastMessage->sender_id,
                    'created_at' => $conversation->lastMessage->created_at?->toISOString(),
                ] : null,
                'unread' => $hasUnread,
                'updated_at' => $conversation->updated_at?->toISOString(),
                'block' => $blockData,
            ];
        })->values();

        return response()->json(['conversations' => $conversations, 'has_more' => $hasMore]);
    }

    public function show(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $conversation->participants()->where('user_id', $user->id)->exists(),
            403
        );

        $query = $conversation->messages()->with(['sender.activeFrame'])->latest();
        if ($request->before_id) {
            $query->where('id', '<', $request->before_id);
        }
        $messages = $query->take(50)->get()->reverse()->values();

        $hasMore = $messages->isNotEmpty() &&
            $conversation->messages()->where('id', '<', $messages->first()->id)->exists();

        $mapped = $messages->map(fn ($m) => [
            'id' => $m->id,
            'body' => $m->body,
            'type' => $m->type ?? 'user',
            'metadata' => $m->metadata,
            'sender_id' => $m->sender_id,
            'sender_name' => $m->sender?->name,
            'sender_avatar' => $m->sender?->avatar_url,
            'sender_frame' => $m->sender?->activeFrame,
            'created_at' => $m->created_at->toISOString(),
            'conversation_id' => $m->conversation_id,
        ]);

        // Mark as read and broadcast
        $conversation->participants()
            ->where('user_id', $user->id)
            ->update([
                'last_read_at' => now(),
                'has_unread' => false,
            ]);

        $user->unreadNotifications()
            ->where('type', \App\Notifications\NewMessageNotification::class)
            ->whereRaw("data::jsonb->>'conversation_id' = ?", [(string) $conversation->id])
            ->update(['read_at' => now()]);

        $this->safeBroadcast(new MessageRead($conversation->id, $user->id, now()->toISOString()));

        $otherParticipant = $conversation->participants()
            ->with(['user', 'user.activeFrame'])
            ->where('user_id', '!=', $user->id)
            ->first();

        $other = $otherParticipant?->user;

        $orderData = null;
        if ($conversation->order_id) {
            $conversation->load([
                'order.customer.activeFrame',
                'order.idol.activeFrame',
                'order.cancelledBy',
                'order.items.service.category',
                'order.items.service.timeUnit',
            ]);
            $o = $conversation->order;
            if ($o) {
                $orderData = [
                    'id' => $o->id,
                    'status' => $o->status->value,
                    'cancel_reason' => $o->cancel_reason,
                    'cancelled_by' => $o->cancelled_by,
                    'cancelled_by_name' => $o->cancelledBy?->name,
                    'is_customer' => $o->customer_id === $user->id,
                    'paid_at' => $o->paid_at?->toISOString(),
                    'auto_complete_at' => $o->paid_at ? $o->paid_at->copy()->addSeconds((int) ((float) PlatformSetting::get('order_auto_complete_delay', 72) * 3600))->toISOString() : null,
                    'completed_at' => $o->completed_at?->toISOString(),
                    'completion_confirmed_by_idol' => $o->completion_confirmed_by_idol,
                    'completion_confirmed_by_customer' => $o->completion_confirmed_by_customer,
                    'customer' => $o->customer ? [
                        'id' => $o->customer->id,
                        'name' => $o->customer->name,
                        'avatar_url' => $o->customer->avatar_url,
                        'active_frame' => $o->customer->activeFrame,
                    ] : null,
                    'idol' => $o->idol ? [
                        'id' => $o->idol->id,
                        'name' => $o->idol->name,
                        'avatar_url' => $o->idol->avatar_url,
                        'active_frame' => $o->idol->activeFrame,
                        'gender' => $o->idol->gender,
                    ] : null,
                    'items' => $o->items->map(fn ($item) => [
                        'id' => $item->id,
                        'quantity' => $item->quantity ?? 1,
                        'service' => $item->service ? [
                            'id' => $item->service->id,
                            'name' => $item->service->name,
                            'price' => $item->service->price,
                            'time_unit' => $item->service->timeUnit?->name,
                        ] : null,
                    ])->values()->all(),
                ];
            }
        }

        $hasReview = $conversation->order_id
            ? \App\Models\Review::where('reviewer_id', $user->id)
                ->where('idol_id', $conversation->order?->idol_id)
                ->exists()
            : false;

        return response()->json([
            'messages' => $mapped,
            'other_user' => $other ? [
                'id' => $other->id,
                'name' => $other->name,
                'avatar_url' => $other->avatar_url,
                'active_frame' => $other->activeFrame,
                'is_idol' => $other->is_idol,
                'gender' => $other->gender,
            ] : null,
            'other_last_read_at' => $otherParticipant?->last_read_at?->toISOString(),
            'other_disallows_idol_messages' => (bool) ($other && $other->disallow_idol_messages && $user->is_idol && $conversation->order_id === null),
            'has_more' => $hasMore,
            'block' => $this->blockStatus($conversation, $user),
            'order' => $orderData,
            'is_support' => (bool) $conversation->is_support,
            'closed_at' => $conversation->closed_at?->toISOString(),
            'has_review' => $hasReview,
        ]);
    }

    public function read(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $conversation->participants()->where('user_id', $user->id)->exists(),
            403
        );

        $conversation->participants()
            ->where('user_id', $user->id)
            ->update([
                'last_read_at' => now(),
                'has_unread' => false,
            ]);

        $user->unreadNotifications()
            ->where('type', \App\Notifications\NewMessageNotification::class)
            ->whereRaw("data::jsonb->>'conversation_id' = ?", [(string) $conversation->id])
            ->update(['read_at' => now()]);

        $this->safeBroadcast(new MessageRead($conversation->id, $user->id, now()->toISOString()));

        return response()->json(['success' => true]);
    }

    public function check(Request $request, User $user): JsonResponse
    {
        $auth = $request->user();
        abort_unless($auth->is_idol, 403);
        abort_if($user->is_idol, 422, 'target_is_idol');

        $conversation = Conversation::whereNull('order_id')
            ->whereHas('participants', fn ($q) => $q->where('user_id', $auth->id))
            ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id))
            ->first();

        $block = ChatBlock::active()->where(function ($q) use ($auth, $user) {
            $q->where(['blocker_id' => $auth->id, 'blocked_id' => $user->id])
                ->orWhere(['blocker_id' => $user->id, 'blocked_id' => $auth->id]);
        })->first();

        $blockData = $block ? [
            'active' => true,
            'i_am_blocker' => $block->blocker_id === $auth->id,
            'reason' => $block->reason,
            'blocked_until' => $block->blocked_until?->toISOString(),
        ] : null;

        return response()->json([
            'conversation_id' => $conversation?->id,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar_url' => $user->avatar_url,
                'is_idol' => $user->is_idol,
                'gender' => $user->gender,
            ],
            'disallow_idol_messages' => (bool) $user->disallow_idol_messages,
            'block' => $blockData,
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->is_idol, 403);

        $request->validate(['target_user_id' => 'required|exists:users,id']);

        $target = User::findOrFail($request->target_user_id);
        abort_if((int) $target->id === (int) $request->user()->id, 422, 'cannot_message_self');
        abort_if($target->isActiveBanned(), 422, 'user_banned');
        abort_if($target->is_idol, 422, 'target_is_idol');
        abort_if($target->disallow_idol_messages, 403, 'target_disallows_idol_messages');
        $conversation = Conversation::findOrCreateBetween($request->user(), $target);

        return response()->json(['conversation_id' => $conversation->id]);
    }

    public function message(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        [$otherParticipant, $otherUser] = $this->authorizeConversationInteraction($user, $conversation);

        $type = $request->input('type', 'user');

        $request->validate([
            'body' => $type === 'image' ? 'nullable|string|max:5000' : 'required|string|max:5000',
            'type' => 'nullable|string|in:user,image',
            'metadata' => 'nullable|array',
        ]);

        $msg = $conversation->messages()->create([
            'sender_id' => $user->id,
            'body' => $request->body ?? '',
            'type' => $type,
            'metadata' => $request->metadata,
        ]);

        $conversation->touch();
        $conversation->participants()->where('user_id', '!=', $user->id)->update(['has_unread' => true]);

        $msg->setRelation('sender', $user);

        $this->safeBroadcast(new MessageSent($msg));

        // Notify each recipient via their private user channel (for badge update)
        if ($otherParticipant && $otherUser) {
            $this->safeBroadcast(new NewMessageReceived(
                $otherParticipant->user_id,
                $conversation->id,
                $msg,
                $conversation->order_id,
            ));

            try {
                $otherUser->notify(new NewMessageNotification($msg));
            } catch (\Throwable $e) {
                Log::warning("Failed to notify user #{$otherUser->id} about new message: {$e->getMessage()}");
            }
            $this->safeBroadcast(new NewNotification('private', $otherParticipant->user_id));
        }

        return response()->json([
            'id' => $msg->id,
            'body' => $msg->body,
            'type' => $msg->type,
            'metadata' => $msg->metadata,
            'sender_id' => $msg->sender_id,
            'sender_name' => $user->name,
            'sender_avatar' => $user->avatar_url,
            'sender_frame' => $user->activeFrame,
            'created_at' => $msg->created_at->toISOString(),
            'conversation_id' => $msg->conversation_id,
        ]);
    }

    public function offerServices(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        $conversation->loadMissing(['participants.user', 'order']);

        abort_unless(
            $conversation->participants->contains('user_id', $user->id),
            403
        );
        abort_unless($user->is_idol, 403);
        abort_if(method_exists($user, 'isActiveBanned') && $user->isActiveBanned(), 403, 'Операция недоступна для заблокированного аккаунта.');
        abort_if($conversation->closed_at !== null, 422, 'chat_closed');

        $targetUser = $conversation->participants->firstWhere('user_id', '!=', $user->id)?->user;
        if ($targetUser) {
            abort_if($targetUser->isActiveBanned(), 422, 'user_banned');

            $isBlocked = ChatBlock::active()->where(function ($q) use ($user, $targetUser) {
                $q->where('blocker_id', $targetUser->id)->where('blocked_id', $user->id)
                    ->orWhere('blocker_id', $user->id)->where('blocked_id', $targetUser->id);
            })->exists();

            abort_if($isBlocked, 403, 'blocked');
        }

        if ($conversation->order_id) {
            $order = $conversation->order;
            abort_unless($order && $order->status === OrderStatus::Pending, 422, 'Предлагать услуги можно только для заказов со статусом «Создан»');
        } else {
            abort_if($targetUser?->disallow_idol_messages, 403, 'target_disallows_idol_messages');
        }

        $request->validate([
            'services' => ['required', 'array', 'min:1', 'max:2'],
            'services.*' => ['required', 'integer', 'exists:services,id'],
        ]);

        $services = \App\Models\Service::whereIn('id', $request->services)
            ->where('user_id', $user->id)
            ->where('is_active', true)
            ->where('status', 'approved')
            ->with(['category:id,name', 'timeUnit:id,name'])
            ->get();

        abort_if($services->count() !== count(array_unique($request->services)), 422, 'Некоторые услуги недоступны');

        if ($conversation->order_id && $services->contains('is_trial', true)) {
            abort(422, 'Ознакомительную услугу можно оформить только при создании первого заказа.');
        }

        $msg = $conversation->messages()->create([
            'sender_id' => $user->id,
            'body' => '',
            'type' => 'service_offer',
            'metadata' => [
                'services' => $services->map(fn ($s) => [
                    'id' => $s->id,
                    'name' => $s->name,
                    'price' => $s->price,
                    'time_unit' => $s->timeUnit?->name,
                    'category_name' => $s->category?->name,
                ])->values()->all(),
            ],
        ]);

        $conversation->touch();
        $conversation->participants()->where('user_id', '!=', $user->id)->update(['has_unread' => true]);
        $msg->load('sender');
        $this->safeBroadcast(new MessageSent($msg));

        $conversation->participants()
            ->where('user_id', '!=', $user->id)
            ->with('user')
            ->get()
            ->unique('user_id')
            ->each(function ($participant) use ($conversation, $msg) {
                $this->safeBroadcast(new NewMessageReceived($participant->user_id, $conversation->id, $msg));
                try {
                    $participant->user?->notify(new NewMessageNotification($msg));
                } catch (\Throwable $e) {
                    Log::warning("Failed to notify user #{$participant->user_id} about service offer: {$e->getMessage()}");
                }
                if ($participant->user) {
                    $this->safeBroadcast(new NewNotification('private', $participant->user_id));
                }
            });

        return response()->json([
            'id' => $msg->id,
            'body' => $msg->body,
            'type' => $msg->type,
            'metadata' => $msg->metadata,
            'sender_id' => $msg->sender_id,
            'sender_name' => $msg->sender->name,
            'sender_avatar' => $msg->sender->avatar_url,
            'sender_frame' => $msg->sender->activeFrame,
            'created_at' => $msg->created_at->toISOString(),
            'conversation_id' => $msg->conversation_id,
        ]);
    }

    public function upload(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        $this->authorizeConversationInteraction($user, $conversation);

        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);

        $path = $request->file('file')->store("chat/{$conversation->id}");

        return response()->json(['url' => Storage::url($path)]);
    }

    public function block(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $conversation->participants()->where('user_id', $user->id)->exists(),
            403
        );

        $request->validate([
            'reason' => 'required|string|max:255',
            'duration' => 'nullable|integer|min:1',
        ]);

        abort_if($conversation->is_support, 422, 'cannot_block_support');

        $otherId = $conversation->participants()
            ->where('user_id', '!=', $user->id)
            ->value('user_id');

        abort_unless($otherId, 422, 'no_recipient');

        $blockedUntil = $request->duration
            ? now()->addMinutes($request->duration)
            : null;

        ChatBlock::updateOrCreate(
            ['blocker_id' => $user->id, 'blocked_id' => $otherId],
            ['reason' => $request->reason, 'blocked_until' => $blockedUntil]
        );

        return response()->json(['block' => $this->blockStatus($conversation, $user)]);
    }

    public function unblock(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();

        abort_unless(
            $conversation->participants()->where('user_id', $user->id)->exists(),
            403
        );

        $otherId = $conversation->participants()
            ->where('user_id', '!=', $user->id)
            ->value('user_id');

        ChatBlock::where('blocker_id', $user->id)
            ->where('blocked_id', $otherId)
            ->delete();

        return response()->json(['block' => null]);
    }

    public function sendTelemostInvite(Request $request, Conversation $conversation): JsonResponse
    {
        $user = $request->user();
        $conversation->loadMissing(['order', 'participants']);

        abort_unless($conversation->participants->contains('user_id', $user->id), 403);

        $order = $conversation->order;
        if (! $order || $order->idol_id !== $user->id) {
            return response()->json(['message' => 'Создать приглашение во встречу может только айдол заказа.'], 403);
        }

        if ($order->status !== \App\Enums\OrderStatus::Paid) {
            return response()->json(['message' => 'Приглашение во встречу доступно только для оплаченного заказа.'], 422);
        }

        $data = $request->validate([
            'url' => ['required', 'string', 'max:500'],
            'title' => ['nullable', 'string', 'max:120'],
        ]);

        $rawUrl = trim($data['url']);
        if (! preg_match('/^https?:\/\//i', $rawUrl)) {
            $rawUrl = 'https://'.$rawUrl;
        }

        $parts = parse_url($rawUrl);
        $host = mb_strtolower($parts['host'] ?? '');
        $scheme = mb_strtolower($parts['scheme'] ?? '');

        if ($scheme !== 'https' || ($host !== 'telemost.yandex.ru' && ! str_ends_with($host, '.telemost.yandex.ru'))) {
            return response()->json([
                'message' => 'Укажите корректную ссылку Яндекс.Телемост (https://telemost.yandex.ru/...).',
            ], 422);
        }

        $title = trim((string) ($data['title'] ?? '')) ?: "Встреча по заказу #{$order->id}";

        $msg = $conversation->messages()->create([
            'sender_id' => $user->id,
            'body' => $title,
            'type' => 'call_invite',
            'metadata' => [
                'provider' => 'yandex_telemost',
                'url' => $rawUrl,
                'title' => $title,
                'order_id' => $order->id,
            ],
        ]);

        $conversation->touch();
        $msg->load('sender');

        $this->safeBroadcast(new MessageSent($msg));
        foreach ($conversation->participants as $participant) {
            $this->safeBroadcast(new NewMessageReceived(
                $participant->user_id,
                $conversation->id,
                $msg,
                $order->id,
            ));
        }

        return response()->json([
            'id' => $msg->id,
            'body' => $msg->body,
            'type' => $msg->type,
            'metadata' => $msg->metadata,
            'sender_id' => $msg->sender_id,
            'sender_name' => $msg->sender?->name,
            'sender_avatar' => $msg->sender?->avatar_url,
            'created_at' => $msg->created_at?->toISOString(),
        ]);
    }

    private function blockStatus(Conversation $conversation, User $user): ?array
    {
        $participants = $conversation->participants;
        $otherId = $participants->firstWhere('user_id', '!=', $user->id)?->user_id;

        if (! $otherId) {
            return null;
        }

        $block = ChatBlock::active()->where(function ($q) use ($user, $otherId) {
            $q->where(['blocker_id' => $user->id, 'blocked_id' => $otherId])
                ->orWhere(['blocker_id' => $otherId, 'blocked_id' => $user->id]);
        })->first();

        if (! $block) {
            return null;
        }

        return [
            'active' => true,
            'i_am_blocker' => $block->blocker_id === $user->id,
            'reason' => $block->reason,
            'blocked_until' => $block->blocked_until?->toISOString(),
        ];
    }

    private function authorizeConversationInteraction(User $user, Conversation $conversation): array
    {
        $conversation->loadMissing(['participants.user', 'order']);

        $isParticipant = $conversation->participants->contains('user_id', $user->id);
        abort_unless($isParticipant, 403);

        // Block interaction in closed support conversations
        abort_if($conversation->closed_at !== null, 422, 'chat_closed');

        // Block interaction in cancelled or completed order conversations
        if ($conversation->order) {
            $status = $conversation->order->status;
            if ($status === OrderStatus::Cancelled) {
                abort(422, 'order_cancelled');
            }
            if ($status === OrderStatus::Completed) {
                abort(422, 'order_completed');
            }
            if ($status === OrderStatus::Disputed) {
                abort(422, 'order_disputed');
            }
            if ($status === OrderStatus::Refunded) {
                abort(422, 'order_refunded');
            }
        }

        $otherParticipant = $conversation->participants->firstWhere('user_id', '!=', $user->id);
        $otherUser = $otherParticipant?->user;

        if ($otherUser) {
            if ($otherUser->isActiveBanned()) {
                abort(422, 'user_banned');
            }

            $isBlocked = ChatBlock::active()
                ->where('blocker_id', $otherUser->id)
                ->where('blocked_id', $user->id)
                ->exists();

            if ($isBlocked) {
                abort(403, 'blocked');
            }

            if ($conversation->order_id === null && $user->is_idol && $otherUser->disallow_idol_messages) {
                abort(403, 'target_disallows_idol_messages');
            }
        }

        return [$otherParticipant, $otherUser];
    }
}
