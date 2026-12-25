<?php

namespace App\Http\Controllers\Admin;

use App\Events\MessageSent;
use App\Events\NewMessageReceived;
use App\Events\NewNotification;
use App\Http\Controllers\Controller;
use App\Models\Conversation;
use App\Models\OrderDispute;
use App\Models\ReviewDispute;
use App\Models\User;
use App\Models\UserReport;
use App\Notifications\NewMessageNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class SupportChatController extends Controller
{
    private const ADMIN_NAME = 'Поддержка Not Alone';

    private const PER_PAGE = 20;

    public function index(): Response
    {
        [$conversations, $hasMore] = $this->queryConversations(request(), 1);
        $initialConvId = request()->integer('conversation_id') ?: null;

        if ($initialConvId && ! collect($conversations)->contains('id', $initialConvId)) {
            $conv = Conversation::where('is_support', true)
                ->with(['participants.user', 'lastMessage'])
                ->find($initialConvId);
            if ($conv) {
                array_unshift($conversations, $this->formatConversation($conv));
            }
        }

        return Inertia::render('Admin/Support/Index', [
            'conversations' => $conversations,
            'has_more' => $hasMore,
            'initial_conversation_id' => $initialConvId,
        ]);
    }

    public function moreConversations(Request $request): JsonResponse
    {
        [$conversations, $hasMore] = $this->queryConversations($request, $request->integer('page', 2));

        return response()->json([
            'conversations' => $conversations,
            'has_more' => $hasMore,
        ]);
    }

    private function queryConversations(Request $request, int $page): array
    {
        $query = Conversation::where('is_support', true)
            ->with(['participants.user', 'lastMessage']);

        if ($search = $request->search) {
            $query->whereHas('participants.user', fn ($q) => $q->where('name', 'ilike', "%{$search}%")
                ->orWhere('email', 'ilike', "%{$search}%")
            );
        }

        if ($request->status === 'open') {
            $query->whereNull('closed_at');
        } elseif ($request->status === 'closed') {
            $query->whereNotNull('closed_at');
        }

        $total = $query->count();
        $items = $query->latest('updated_at')
            ->skip(($page - 1) * self::PER_PAGE)
            ->take(self::PER_PAGE)
            ->get()
            ->map(fn (Conversation $c) => $this->formatConversation($c));

        return [$items, ($page * self::PER_PAGE) < $total];
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'entity' => ['nullable', 'array'],
            'entity.entity_type' => ['required_with:entity', 'in:order_dispute,review_dispute,report'],
            'entity.entity_id' => ['required_with:entity', 'integer', 'min:1'],
        ]);

        $user = User::findOrFail($data['user_id']);

        $conversation = Conversation::where('is_support', true)
            ->whereHas('participants', fn ($q) => $q->where('user_id', $user->id))
            ->latest('updated_at')
            ->first();

        if (! $conversation) {
            $conversation = Conversation::create(['is_support' => true]);
            $conversation->participants()->create(['user_id' => $user->id]);
        }

        if (! empty($data['entity'])) {
            $cardMeta = $this->buildEntityCardMetadata(
                $data['entity']['entity_type'],
                (int) $data['entity']['entity_id']
            );
            if ($cardMeta) {
                $msg = $conversation->messages()->create([
                    'sender_id' => null,
                    'body' => $cardMeta['title'],
                    'type' => 'entity_card',
                    'metadata' => $cardMeta,
                ]);
                $conversation->touch();
                $this->broadcastToAll($conversation, $msg);
            }
        }

        return response()->json($this->formatConversation($conversation->load(['participants.user', 'lastMessage'])));
    }

    private function buildEntityCardMetadata(string $type, int $id): ?array
    {
        return match ($type) {
            'order_dispute' => ($d = OrderDispute::with('order:id,status')->find($id)) ? [
                'entity_type' => 'order_dispute',
                'entity_id' => $d->id,
                'title' => "Спор по заказу #{$d->order_id} (спор #{$d->id})",
                'status' => $d->status,
                'summary' => mb_substr((string) $d->reason, 0, 220),
                'admin_url' => route('admin.disputes.index'),
            ] : null,
            'review_dispute' => ($d = ReviewDispute::with('review:id,rating,text')->find($id)) ? [
                'entity_type' => 'review_dispute',
                'entity_id' => $d->id,
                'title' => "Жалоба на отзыв #{$d->review_id} (обращение #{$d->id})",
                'status' => $d->status,
                'summary' => mb_substr((string) $d->reason, 0, 220),
                'admin_url' => route('admin.review-disputes.index'),
            ] : null,
            'report' => ($r = UserReport::find($id)) ? [
                'entity_type' => 'report',
                'entity_id' => $r->id,
                'title' => "Репорт #{$r->id} ({$r->reason})",
                'status' => $r->status,
                'summary' => mb_substr((string) ($r->details ?? $r->reason), 0, 220),
                'admin_url' => route('admin.reports.show', $r->id),
            ] : null,
            default => null,
        };
    }

    public function messages(Request $request, Conversation $conversation): JsonResponse
    {
        abort_unless($conversation->is_support, 404);

        $query = $conversation->messages()->with('sender')->latest();

        if ($request->before_id) {
            $query->where('id', '<', $request->before_id);
        }

        $messages = $query->take(50)->get()->reverse()->values();

        $hasMore = $messages->isNotEmpty() &&
            $conversation->messages()->where('id', '<', $messages->first()->id)->exists();

        // Mark conversation as read by admin
        $conversation->update(['admin_read_at' => now()]);

        return response()->json([
            'messages' => $messages->map(fn ($m) => $this->formatMessage($m)),
            'has_more' => $hasMore,
        ]);
    }

    public function send(Request $request, Conversation $conversation): JsonResponse
    {
        abort_unless($conversation->is_support, 404);

        $request->validate(['body' => ['required', 'string', 'max:5000']]);

        $admin = auth('admin')->user();

        $msg = $conversation->messages()->create([
            'sender_id' => null,
            'body' => $request->body,
            'type' => 'support',
            'metadata' => ['admin_id' => $admin->id, 'admin_name' => self::ADMIN_NAME],
        ]);

        $conversation->touch();
        $msg->load('sender');

        $this->broadcastToAll($conversation, $msg);

        return response()->json($this->formatMessage($msg));
    }

    public function upload(Request $request, Conversation $conversation): JsonResponse
    {
        abort_unless($conversation->is_support, 404);

        $request->validate([
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:5120'],
        ]);

        $path = $request->file('file')->store("chat/{$conversation->id}");

        return response()->json(['url' => Storage::url($path)]);
    }

    public function sendImage(Request $request, Conversation $conversation): JsonResponse
    {
        abort_unless($conversation->is_support, 404);

        $request->validate(['image_url' => ['required', 'string']]);

        $admin = auth('admin')->user();

        $msg = $conversation->messages()->create([
            'sender_id' => null,
            'body' => '',
            'type' => 'image',
            'metadata' => [
                'admin_id' => $admin->id,
                'admin_name' => self::ADMIN_NAME,
                'image_url' => $request->image_url,
            ],
        ]);

        $conversation->touch();
        $msg->load('sender');

        $this->broadcastToAll($conversation, $msg);

        return response()->json($this->formatMessage($msg));
    }

    public function close(Conversation $conversation): JsonResponse
    {
        abort_unless($conversation->is_support, 404);

        $conversation->update(['closed_at' => now()]);

        $msg = $conversation->messages()->create([
            'sender_id' => null,
            'body' => '',
            'type' => 'system',
            'metadata' => ['event' => 'chat_closed'],
        ]);
        $msg->load('sender');
        $this->broadcastToAll($conversation, $msg);

        return response()->json(['closed_at' => $conversation->closed_at->toISOString()]);
    }

    public function open(Conversation $conversation): JsonResponse
    {
        abort_unless($conversation->is_support, 404);

        $conversation->update(['closed_at' => null]);

        $msg = $conversation->messages()->create([
            'sender_id' => null,
            'body' => '',
            'type' => 'system',
            'metadata' => ['event' => 'chat_opened'],
        ]);
        $msg->load('sender');
        $this->broadcastToAll($conversation, $msg);

        return response()->json(['closed_at' => null]);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function formatConversation(Conversation $c): array
    {
        $participant = $c->participants->first();
        $user = $participant?->user;

        // In-memory unread check using already eager-loaded lastMessage
        $hasUnread = false;
        if ($c->lastMessage && $c->lastMessage->sender_id !== null) {
            $hasUnread = $c->admin_read_at === null || $c->lastMessage->created_at > $c->admin_read_at;
        }

        return [
            'id' => $c->id,
            'closed_at' => $c->closed_at?->toISOString(),
            'updated_at' => $c->updated_at->toISOString(),
            'unread' => $hasUnread,
            'user' => $user ? [
                'id' => $user->id,
                'name' => $user->name,
                'avatar' => $user->avatar_url,
            ] : null,
            'last_message' => $c->lastMessage ? [
                'body' => $c->lastMessage->type === 'image' ? '[фото]' : $c->lastMessage->body,
                'type' => $c->lastMessage->type,
                'created_at' => $c->lastMessage->created_at->toISOString(),
            ] : null,
        ];
    }

    private function formatMessage($m): array
    {
        return [
            'id' => $m->id,
            'body' => $m->body,
            'type' => $m->type ?? 'user',
            'metadata' => $m->metadata,
            'sender_id' => $m->sender_id,
            'sender_name' => $m->sender?->name,
            'sender_avatar' => $m->sender?->avatar_url,
            'created_at' => $m->created_at->toISOString(),
        ];
    }

    private function broadcastToAll(Conversation $conversation, $msg): void
    {
        try {
            broadcast(new MessageSent($msg));
        } catch (\Throwable $e) {
            \Log::warning('Broadcast failed: '.$e->getMessage());
        }

        $conversation->loadMissing('participants.user');

        $uniqueParticipants = $conversation->participants->unique('user_id');

        foreach ($uniqueParticipants as $participant) {
            try {
                broadcast(new NewMessageReceived($participant->user_id, $conversation->id, $msg));
            } catch (\Throwable $e) {
                \Log::warning('Broadcast NewMessageReceived failed: '.$e->getMessage());
            }

            if ($participant->user) {
                try {
                    $participant->user->notify(new NewMessageNotification($msg));
                } catch (\Throwable $e) {
                    \Log::warning('Notification NewMessageNotification failed: '.$e->getMessage());
                }
                try {
                    broadcast(new NewNotification('private', $participant->user_id));
                } catch (\Throwable $e) {
                    \Log::warning('Broadcast NewNotification failed: '.$e->getMessage());
                }
            }
        }
    }
}
