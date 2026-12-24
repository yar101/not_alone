<?php

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Events\NewNotification;
use App\Events\OrderChanged;
use App\Http\Requests\Order\CreateOrderRequest;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderCreatedNotification;
use App\Services\OrderService;
use App\Traits\SafeBroadcast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class OrderController extends Controller
{
    use SafeBroadcast;

    public const DISPUTE_REASONS = [
        'Непристойное поведение',
        'Оскорбления',
        'Мошенничество',
        'Заказ не выполнен',
        'Угрозы',
        'Спам и навязывание',
    ];

    public function __construct(private OrderService $service) {}

    public function store(CreateOrderRequest $request): JsonResponse
    {
        $user = $request->user();
        $idol = User::findOrFail($request->integer('idol_id'));

        try {
            [$order, $conversation] = $this->service->createOrder(
                $user,
                $idol,
                $request->services,
                $request->ip(),
                \App\Http\Middleware\EnsureDeviceToken::hashFromRequest($request)
            );
        } catch (\App\Exceptions\IdolTaxStatusException $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'message' => $e->getMessage(),
                'error_code' => $e->errorCode,
            ], 422);
        } catch (\DomainException|\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Order creation failed: '.$e->getMessage(), ['exception' => $e]);

            return response()->json(['error' => 'Не удалось создать заказ. Попробуйте позже.'], 422);
        }

        $this->safeBroadcast(new OrderChanged($idol->id, $this->service->formatOrder($order, $idol->id), 'created'));
        $this->safeBroadcast(new OrderChanged($user->id, $this->service->formatOrder($order, $user->id), 'created'));

        try {
            $idol?->notify(new OrderCreatedNotification($order));
        } catch (\Throwable $e) {
            Log::warning("Failed to notify idol #{$idol->id} about order #{$order->id}: {$e->getMessage()}");
        }
        $this->safeBroadcast(new NewNotification('private', $idol->id));

        return response()->json([
            'order_id' => $order->id,
            'conversation_id' => $conversation->id,
        ]);
    }

    public function accept(Request $request, Order $order): JsonResponse
    {
        $this->authorize('accept', $order);

        try {
            $this->service->accept($order, $request->user());
        } catch (\DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'accepted']);
    }

    public function pay(Request $request, Order $order): JsonResponse
    {
        $this->authorize('pay', $order);

        $validated = $request->validate([
            'fee_covered' => ['sometimes', 'boolean'],
            'fee_covered_platform' => ['sometimes', 'boolean'],
            'fee_covered_withdrawal' => ['sometimes', 'boolean'],
        ]);

        try {
            $result = $this->service->pay(
                $order,
                $request->user(),
                (bool) ($validated['fee_covered_platform'] ?? $validated['fee_covered'] ?? false),
                (bool) ($validated['fee_covered_withdrawal'] ?? $validated['fee_covered'] ?? false),
            );
        } catch (\App\Exceptions\IdolTaxStatusException $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'message' => $e->getMessage(),
                'error_code' => $e->errorCode,
            ], 422);
        } catch (\DomainException|\App\Exceptions\InsufficientFundsException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        $this->authorize('cancel', $order);

        $request->validate(['cancel_reason' => 'required|string|max:1000']);

        try {
            $this->service->cancel($order, $request->user(), $request->cancel_reason);
        } catch (\DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'cancelled']);
    }

    public function confirmCompletion(Request $request, Order $order): JsonResponse
    {
        $this->authorize('confirmCompletion', $order);

        try {
            $result = $this->service->confirmCompletion($order, $request->user());
        } catch (\DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    public function disputable(Request $request): JsonResponse
    {
        $user = $request->user();
        $windowMinutes = (int) \App\Models\PlatformSetting::get('order_dispute_window_minutes', 60);
        $cutoff = now()->subMinutes($windowMinutes);

        $orders = Order::where('customer_id', $user->id)
            ->where(function ($q) use ($cutoff) {
                $q->where('status', OrderStatus::Paid)
                    ->orWhere(function ($sub) use ($cutoff) {
                        $sub->where('status', OrderStatus::Completed)
                            ->where('completed_at', '>=', $cutoff);
                    });
            })
            ->whereDoesntHave('disputes')
            ->with(['idol', 'items.service'])
            ->latest('id')
            ->get()
            ->map(function (Order $o) use ($windowMinutes) {
                $deadline = $o->completed_at ? $o->completed_at->copy()->addMinutes($windowMinutes)->toISOString() : null;

                return [
                    'id' => $o->id,
                    'status' => $o->status->value,
                    'status_label' => $o->status->label(),
                    'idol_name' => $o->idol?->name ?? 'Пользователь',
                    'total' => $o->total_price,
                    'created_at' => $o->created_at->toISOString(),
                    'paid_at' => $o->paid_at?->toISOString(),
                    'completed_at' => $o->completed_at?->toISOString(),
                    'dispute_deadline' => $deadline,
                    'window_minutes' => $windowMinutes,
                ];
            });

        return response()->json($orders);
    }

    public function dispute(Request $request, Order $order): JsonResponse
    {
        $this->authorize('dispute', $order);

        $user = $request->user();
        if (method_exists($user, 'isActiveBanned') && $user->isActiveBanned()) {
            return response()->json(['error' => 'Операция недоступна для заблокированного аккаунта.'], 403);
        }

        $request->validate([
            'reason' => ['required', Rule::in(self::DISPUTE_REASONS)],
            'details' => ['required', 'string', 'min:100', 'max:5000'],
        ]);

        $details = trim($request->details);
        abort_unless(mb_strlen($details) >= 100 && mb_strlen($details) <= 5000, 422);

        try {
            $this->service->dispute($order, $user, $request->reason, $details);
        } catch (\DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true]);
    }

    public function addItem(Request $request, Order $order): JsonResponse
    {
        $this->authorize('addItem', $order);

        $request->validate(['service_id' => ['required', 'integer', 'exists:services,id']]);

        try {
            $existing = $order->items()->where('service_id', $request->integer('service_id'))->first();
            if ($existing && $existing->quantity >= 100) {
                throw new \DomainException('Превышено максимальное количество для услуги (100).');
            }

            $this->service->addItem($order, $request->integer('service_id'), $request->user());
        } catch (\DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }

        return response()->json(['success' => true]);
    }

    public function index(Request $request): JsonResponse|InertiaResponse
    {
        $user = $request->user();
        $perPage = 10;
        $cursor = (int) $request->input('cursor', 0);
        $status = $request->input('status');
        $role = $request->input('role');

        $scopeByRole = function ($q) use ($user, $role) {
            if ($role === 'customer') {
                $q->where('customer_id', $user->id);
            } elseif ($role === 'idol') {
                $q->where('idol_id', $user->id);
            } else {
                $q->where(fn ($q) => $q->where('customer_id', $user->id)
                    ->orWhere('idol_id', $user->id));
            }
        };

        $rawCounts = Order::where($scopeByRole)
            ->selectRaw('status, count(*) as cnt')
            ->groupBy('status')
            ->pluck('cnt', 'status');

        $allStatuses = ['pending', 'accepted', 'paid', 'completed', 'cancelled', 'refunded', 'disputed', 'closed'];
        $counts = ['all' => 0];
        foreach ($allStatuses as $s) {
            $counts[$s] = (int) ($rawCounts[$s] ?? 0);
            $counts['all'] += $counts[$s];
        }

        $search = trim($request->input('search', ''));

        $query = Order::where($scopeByRole)
            ->with([
                'customer.activeFrame',
                'idol.activeFrame',
                'cancelledBy',
                'items.service.category',
                'items.service.timeUnit',
                'conversation' => fn ($q) => $q->with([
                    'participants' => fn ($q) => $q->where('user_id', $user->id),
                ]),
            ])
            ->orderByDesc('id');

        if ($status) {
            $query->where('status', $status);
        }
        if ($search !== '') {
            $like = '%'.$search.'%';
            $query->where(function ($q) use ($like, $role) {
                if ($role === 'customer' || ! $role) {
                    $q->orWhereHas('idol', fn ($r) => $r->whereRaw('LOWER(name) LIKE LOWER(?)', [$like]));
                }
                if ($role === 'idol' || ! $role) {
                    $q->orWhereHas('customer', fn ($r) => $r->whereRaw('LOWER(name) LIKE LOWER(?)', [$like]));
                }
            });
        }

        if ($request->boolean('unread')) {
            $userId = $user->id;
            $query->whereHas('conversation.participants', function ($pq) use ($userId) {
                $pq->where('user_id', $userId)->where('has_unread', true);
            });
        }

        if ($cursor > 0) {
            $query->where('id', '<', $cursor);
        }

        $items = $query->limit($perPage + 1)->get();
        $hasMore = $items->count() > $perPage;
        if ($hasMore) {
            $items = $items->take($perPage);
        }

        $orders = $items->map(function (Order $order) use ($user) {
            $formatted = $this->service->formatOrder($order, $user->id);
            $formatted['unread'] = $this->getOrderUnread($order, $user->id);

            return $formatted;
        });

        if ($request->wantsJson()) {
            return response()->json(['orders' => $orders, 'has_more' => $hasMore, 'counts' => $counts]);
        }

        return Inertia::render('Orders/Index', [
            'orders' => $orders,
            'has_more' => $hasMore,
            'counts' => $counts,
        ]);
    }

    private function getOrderUnread(Order $order, int $userId): bool
    {
        if (! $order->conversation) {
            return false;
        }
        $participant = $order->conversation->participants->firstWhere('user_id', $userId);

        return (bool) ($participant->has_unread ?? false);
    }
}
