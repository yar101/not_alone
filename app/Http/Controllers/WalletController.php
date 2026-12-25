<?php

namespace App\Http\Controllers;

use App\Contracts\PaymentGatewayInterface;
use App\Enums\OrderStatus;
use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Http\Controllers\Idol\IdolOnboardingController;
use App\Models\ContentPack;
use App\Models\Order;
use App\Models\PlatformSetting;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\WalletService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class WalletController extends Controller
{
    public function __construct(
        private WalletService $walletService,
        private PaymentGatewayInterface $paymentGateway
    ) {}

    public function show(Request $request): Response
    {
        $user = $request->user();
        $wallet = $this->walletService->getOrCreateWallet($user);

        $filter = $request->query('filter', 'all');
        $currency = $request->query('currency');

        $query = WalletTransaction::where('wallet_id', $wallet->id);
        $this->applyTransactionFilters($query, $filter, $currency);

        $page = $query
            ->orderByDesc('id')
            ->cursorPaginate(20)
            ->appends(array_merge($request->query(), ['tab' => 'history']));

        $display = $this->resolveDisplayPage($page->getCollection(), $wallet, $filter, $currency);
        $packTitles = $this->loadPackTitles(collect($display)->merge($page->getCollection()));

        $transactions = $page->through(fn ($tx) => $this->serializeTx($tx, $packTitles));

        $walletData = [
            'currency' => $wallet->currency,
            'is_active' => $wallet->is_active,
        ];

        if ($user->is_idol) {
            $walletData['pink_balance'] = (float) $wallet->pink_balance;
            $walletData['pink_held_balance'] = (float) $wallet->pink_held_balance;
            $walletData['pink_total_balance'] = $wallet->pink_total_balance;
            $walletData['available_for_payout'] = (float) $wallet->available_for_payout;
            $walletData['chargeback_debt'] = (float) $user->chargeback_debt;
        }

        $minPayout = (float) PlatformSetting::get('payout_min_threshold', config('services.payments.payout_min_threshold', 2300.0));
        $withdrawalFeePercent = (float) PlatformSetting::get('withdrawal_fee_percent', config('services.payments.withdrawal_fee_percent', 0.0));
        $reportService = app(\App\Services\AnnualPayoutSummaryService::class);

        return Inertia::render('Wallet/Index', [
            'wallet' => $walletData,
            'transactions' => $transactions,
            'displayTransactions' => collect($display)->map(fn ($tx) => $this->serializeTx($tx, $packTitles))->values()->all(),
            'activeFilter' => $filter,
            'isIdol' => (bool) $user->is_idol,
            'canWithdraw' => (bool) $user->is_idol,
            'taxStatus' => $user->tax_status,
            'isPayoutReady' => (bool) $user->is_payout_ready,
            'payoutPhone' => $user->payout_phone,
            'sbpBankId' => $user->sbp_bank_id,
            'sbpBankName' => IdolOnboardingController::resolveSbpBankName($user->sbp_bank_id),
            'minPayoutThreshold' => $minPayout,
            'withdrawalFeePercent' => $withdrawalFeePercent,
            'holdMinutes' => (int) PlatformSetting::get('order_dispute_window_minutes', 60),
            'minReportYear' => $user->is_idol ? $reportService->minAllowedYear($user) : \App\Services\AnnualPayoutSummaryService::MIN_YEAR,
            'todayReportingDate' => $reportService->todayReportingDate(),
        ]);
    }

    /**
     * Rows to render for the current page: order and content-pack purchase blocks
     * are shown whole, on the page whose window contains the block's newest
     * transaction; other rows of the same block are hidden elsewhere. Cursor links
     * stay bound to the raw page window.
     *
     * @param  \Illuminate\Support\Collection<int, WalletTransaction>  $pageModels
     * @return array<int, WalletTransaction>
     */
    private function resolveDisplayPage(Collection $pageModels, Wallet $wallet, string $filter, ?string $currency): array
    {
        $pageIds = $pageModels->pluck('id');
        $pageOrderIds = $pageModels
            ->where('reference_type', Order::class)
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values();
        $pagePackIds = $pageModels
            ->where('reference_type', ContentPack::class)
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values();

        if ($pageOrderIds->isEmpty() && $pagePackIds->isEmpty()) {
            return $pageModels->all();
        }

        $membersQuery = WalletTransaction::where('wallet_id', $wallet->id)
            ->where(function ($q) use ($pageOrderIds, $pagePackIds) {
                if ($pageOrderIds->isNotEmpty()) {
                    $q->orWhere(function ($sub) use ($pageOrderIds) {
                        $sub->where('reference_type', Order::class)
                            ->whereIn('reference_id', $pageOrderIds->all());
                    });
                }
                if ($pagePackIds->isNotEmpty()) {
                    $q->orWhere(function ($sub) use ($pagePackIds) {
                        $sub->where('reference_type', ContentPack::class)
                            ->whereIn('reference_id', $pagePackIds->all());
                    });
                }
            });
        $this->applyTransactionFilters($membersQuery, $filter, $currency);
        $members = $membersQuery->orderByDesc('id')->get();

        $groups = $members->groupBy(fn (WalletTransaction $tx) => $this->resolveTxGroupKey($tx) ?? '');
        $groups->forget('');

        $ownGroupIds = [];
        foreach ($groups as $groupKey => $txs) {
            if ($pageIds->contains($txs->max('id'))) {
                $ownGroupIds[(string) $groupKey] = $txs->pluck('id')->all();
            }
        }

        $display = [];
        foreach ($pageModels as $tx) {
            $groupKey = $this->resolveTxGroupKey($tx);
            if ($groupKey !== null && isset($groups[$groupKey]) && ! isset($ownGroupIds[$groupKey])) {
                continue;
            }
            $display[$tx->id] = $tx;
        }

        foreach ($ownGroupIds as $txIds) {
            foreach ($txIds as $txId) {
                if (! isset($display[$txId])) {
                    $display[$txId] = $members->firstWhere('id', $txId);
                }
            }
        }

        krsort($display);

        return array_values($display);
    }

    /**
     * Build a grouping key so order transactions stay grouped by order and
     * content-pack transactions stay grouped per purchase (pack + buyer).
     */
    private function resolveTxGroupKey(WalletTransaction $tx): ?string
    {
        if ($tx->reference_type === Order::class && $tx->reference_id) {
            return "order:{$tx->reference_id}";
        }

        if ($tx->reference_type === ContentPack::class && $tx->reference_id) {
            if (is_string($tx->idempotency_key)
                && preg_match('/^pack_(?:purchase|sale|fee)_(\d+)_(\d+)$/', $tx->idempotency_key, $m)) {
                return "pack:{$m[2]}:buyer:{$m[1]}";
            }

            return "pack:{$tx->reference_id}";
        }

        return null;
    }

    /**
     * Preload content pack titles (including soft-deleted packs) to avoid N+1 queries.
     *
     * @param  \Illuminate\Support\Collection<int, WalletTransaction>  $transactions
     * @return array<int, string>
     */
    private function loadPackTitles(Collection $transactions): array
    {
        $packIds = $transactions
            ->where('reference_type', ContentPack::class)
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values();

        if ($packIds->isEmpty()) {
            return [];
        }

        return ContentPack::withTrashed()
            ->whereIn('id', $packIds->all())
            ->pluck('title', 'id')
            ->all();
    }

    private function extractPackTitleFromDescription(?string $description): ?string
    {
        if (! $description) {
            return null;
        }

        if (preg_match('/«([^»]+)»/u', $description, $m)) {
            return $m[1];
        }

        return null;
    }

    private function serializeTx(WalletTransaction $tx, array $packTitles = []): array
    {
        $packId = $tx->reference_type === ContentPack::class && $tx->reference_id
            ? (int) $tx->reference_id
            : null;

        return [
            'id' => $tx->id,
            'type' => $tx->type->value,
            'type_label' => $tx->type->label(),
            'currency' => $tx->currency ?? 'blue',
            'amount' => (float) $tx->amount,
            'balance_before' => (float) $tx->balance_before,
            'balance_after' => (float) $tx->balance_after,
            'held_balance_before' => (float) $tx->held_balance_before,
            'held_balance_after' => (float) $tx->held_balance_after,
            'status' => $tx->status->value,
            'status_label' => $tx->status->label(),
            'description' => $tx->description,
            'metadata' => $tx->metadata,
            'created_at' => $tx->created_at->toISOString(),
            'order_id' => $tx->reference_type === Order::class ? (int) $tx->reference_id : null,
            'pack_id' => $packId,
            'pack_title' => $packId ? ($packTitles[$packId] ?? $this->extractPackTitleFromDescription($tx->description)) : null,
            'pack_group_key' => $packId ? $this->resolveTxGroupKey($tx) : null,
        ];
    }

    public function showJson(Request $request): JsonResponse
    {
        $user = $request->user();
        $wallet = $this->walletService->getOrCreateWallet($user);

        $filter = $request->query('filter', 'all');
        $query = WalletTransaction::where('wallet_id', $wallet->id);
        $this->applyTransactionFilters($query, $filter, $request->query('currency'));

        $rows = $query
            ->latest('id')
            ->limit(20)
            ->get();
        $packTitles = $this->loadPackTitles($rows);
        $transactions = $rows->map(fn ($tx) => $this->serializeTx($tx, $packTitles));

        $walletData = [
            'currency' => $wallet->currency,
            'is_active' => $wallet->is_active,
        ];

        if ($user->is_idol) {
            $walletData['pink_balance'] = (float) $wallet->pink_balance;
            $walletData['pink_held_balance'] = (float) $wallet->pink_held_balance;
            $walletData['pink_total_balance'] = $wallet->pink_total_balance;
            $walletData['available_for_payout'] = (float) $wallet->available_for_payout;
            $walletData['chargeback_debt'] = (float) $user->chargeback_debt;
        }

        return response()->json([
            'wallet' => $walletData,
            'transactions' => $transactions,
            'isIdol' => (bool) $user->is_idol,
            'canWithdraw' => (bool) $user->is_idol,
        ]);
    }

    private function applyTransactionFilters(Builder $query, string $filter, ?string $currencyFilter): void
    {
        if ($currencyFilter && in_array($currencyFilter, ['rub', 'pink'], true)) {
            $query->where('currency', $currencyFilter);
        }

        if ($filter === 'holds') {
            $query->where('type', \App\Enums\WalletTransactionType::OrderPayout)
                ->where('status', \App\Enums\WalletTransactionStatus::Pending);
        } elseif ($filter === 'orders') {
            $query->where(function ($q) {
                $q->whereIn('type', [
                    \App\Enums\WalletTransactionType::GatewayPayment,
                    \App\Enums\WalletTransactionType::OrderPayout,
                    \App\Enums\WalletTransactionType::OrderRefund,
                    \App\Enums\WalletTransactionType::OrderClawback,
                    \App\Enums\WalletTransactionType::CustomerServiceFee,
                ])->orWhere(function ($sub) {
                    $sub->where('type', \App\Enums\WalletTransactionType::PlatformFee)
                        ->where('reference_type', \App\Models\Order::class);
                });
            });
        } elseif ($filter === 'packs') {
            $query->where(function ($q) {
                $q->whereIn('type', [
                    \App\Enums\WalletTransactionType::PackPurchase,
                    \App\Enums\WalletTransactionType::PackSale,
                ])->orWhere(function ($sub) {
                    $sub->where('type', \App\Enums\WalletTransactionType::PlatformFee)
                        ->where('reference_type', \App\Models\ContentPack::class);
                });
            });
        } elseif ($filter === 'donations') {
            $query->whereIn('type', [
                \App\Enums\WalletTransactionType::DonationSent,
                \App\Enums\WalletTransactionType::DonationReceived,
                \App\Enums\WalletTransactionType::DonationFee,
            ]);
        } elseif ($filter === 'withdrawal' || $filter === 'withdrawals') {
            $query->where('type', \App\Enums\WalletTransactionType::Withdrawal);
        } elseif ($filter === 'frames') {
            $query->where('type', \App\Enums\WalletTransactionType::FramePurchase);
        }
    }

    public function withdraw(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->is_idol) {
            return response()->json(['error' => 'Вывод средств доступен только айдолам.'], 403);
        }

        if (! $user->isSelfEmployedVerified()) {
            return response()->json(['error' => 'Для вывода средств необходимо подключить статус самозанятого (422-ФЗ).'], 422);
        }

        if (! $user->is_payout_ready || empty($user->payout_phone)) {
            return response()->json(['error' => 'Реквизиты для выплат по СБП не настроены.'], 422);
        }

        $minThreshold = (float) PlatformSetting::get('payout_min_threshold', config('services.payments.payout_min_threshold', 2300.0));

        $data = $request->validate([
            'amount' => ['required', 'numeric', "min:{$minThreshold}", 'max:1000000', 'regex:/^\d+(\.\d{1,2})?$/'],
            'idempotency_key' => ['nullable', 'string', 'max:64'],
        ], [
            'amount.min' => "Минимальная сумма вывода по СБП составляет {$minThreshold} ₽.",
        ]);

        $rawKey = $request->header('X-Idempotency-Key') ?? $request->input('idempotency_key');
        if (is_array($rawKey)) {
            $rawKey = reset($rawKey);
        }
        if ($rawKey !== null && (! is_string($rawKey) || strlen($rawKey) > 64)) {
            return response()->json([
                'message' => 'The given data was invalid.',
                'errors' => ['idempotency_key' => ['Длина ключа идемпотентности не должна превышать 64 символа.']],
                'error' => 'Длина ключа идемпотентности не должна превышать 64 символа.',
            ], 422);
        }
        $idempotencyKey = $rawKey ? (string) $rawKey : null;

        $wallet = $user->getOrCreateWallet();
        if ((float) $data['amount'] > (float) $wallet->available_for_payout) {
            return response()->json([
                'error' => 'Сумма вывода превышает доступный лимит с учётом долговых обязательств.',
            ], 422);
        }

        try {
            $tx = $this->walletService->withdraw(
                user: $user,
                amount: (float) $data['amount'],
                idempotencyKey: $idempotencyKey,
                description: 'Вывод средств по СБП',
                metadata: [
                    'gateway' => config('services.payment_gateway.driver', 'stub'),
                    'method' => 'sbp',
                    'payout_phone' => $user->payout_phone,
                    'sbp_bank_id' => $user->sbp_bank_id,
                ]
            );

            return response()->json([
                'success' => true,
                'transaction' => $this->serializeTx($tx),
                'pink_balance' => (float) $tx->balance_after,
                'available_for_payout' => (float) $user->wallet->fresh()->available_for_payout,
            ]);
        } catch (\DomainException $e) {
            if (str_contains(mb_strtolower($e->getMessage()), 'идемпотентност')) {
                return response()->json(['error' => $e->getMessage()], 409);
            }

            return response()->json(['error' => $e->getMessage()], 403);
        } catch (\App\Exceptions\InsufficientFundsException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['error' => $e->getMessage()], 422);
        }
    }

    public function holds(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! $user->is_idol) {
            return response()->json(['error' => 'Доступно только айдолам.'], 403);
        }

        $wallet = $this->walletService->getOrCreateWallet($user);
        $windowMinutes = max(1, (int) PlatformSetting::get('order_dispute_window_minutes', 60));

        $orderTxs = WalletTransaction::where('wallet_id', $wallet->id)
            ->where('currency', 'pink')
            ->where('type', WalletTransactionType::OrderPayout)
            ->where('status', WalletTransactionStatus::Pending)
            ->orderBy('id')
            ->get();

        $orderIds = $orderTxs
            ->where('reference_type', Order::class)
            ->pluck('reference_id')
            ->filter()
            ->unique()
            ->values();

        $ordersById = $orderIds->isNotEmpty()
            ? Order::with(['customer:id,name', 'items.service:id,name'])
                ->whereIn('id', $orderIds->all())
                ->get()
                ->keyBy('id')
            : collect();

        $orderItems = $orderTxs->map(function (WalletTransaction $tx) use ($ordersById, $windowMinutes) {
            $meta = $tx->metadata ?? [];
            $orderId = $tx->reference_type === Order::class && $tx->reference_id
                ? (int) $tx->reference_id
                : (int) ($meta['order_id'] ?? 0);

            /** @var Order|null $order */
            $order = $orderId > 0 ? $ordersById->get($orderId) : null;

            $grossAmount = (float) ($meta['gross_amount'] ?? abs((float) $tx->amount));
            $feeAmount = (float) ($meta['fee_amount'] ?? 0.0);
            $netPayout = (float) ($meta['net_payout'] ?? bcsub((string) $grossAmount, (string) $feeAmount, 2));

            $holdEndsAt = null;
            if ($order?->completed_at) {
                $holdEndsAt = $order->completed_at->copy()->addMinutes($windowMinutes)->toISOString();
            } elseif (! empty($meta['held_until'])) {
                $holdEndsAt = $meta['held_until'];
            }

            $services = $order
                ? $order->items->map(function ($item) {
                    $name = $item->service?->name;
                    if (! $name) {
                        return null;
                    }
                    $qty = (int) ($item->quantity ?? 1);

                    return $qty > 1 ? "{$name} × {$qty}" : $name;
                })->filter()->values()->all()
                : [];

            $isDisputed = $order?->status === OrderStatus::Disputed;

            return [
                'id' => $orderId > 0 ? $orderId : $tx->id,
                'tx_id' => $tx->id,
                'customer_name' => $order?->customer?->name ?? 'Клиент',
                'services' => $services,
                'net_payout' => $netPayout,
                'gross_amount' => $grossAmount,
                'fee_amount' => $feeAmount,
                'fee_percent' => (float) ($meta['fee_percent'] ?? 0.0),
                'is_disputed' => $isDisputed,
                'status_label' => $order?->status?->label() ?? 'В холде',
                'completed_at' => $order?->completed_at?->toISOString(),
                'hold_ends_at' => $holdEndsAt,
                'conversation_id' => $order?->conversation_id,
            ];
        })->sortBy(function (array $item) {
            if ($item['is_disputed']) {
                return '9999-12-31T23:59:59Z';
            }

            return $item['hold_ends_at'] ?? '9999-12-30T23:59:59Z';
        })->values()->all();

        $withdrawalTxs = WalletTransaction::where('wallet_id', $wallet->id)
            ->where('currency', 'pink')
            ->where('type', WalletTransactionType::Withdrawal)
            ->where('status', WalletTransactionStatus::PendingBank)
            ->orderByDesc('id')
            ->get();

        $withdrawalItems = $withdrawalTxs->map(fn (WalletTransaction $tx) => [
            'tx_id' => $tx->id,
            'amount' => abs((float) $tx->amount),
            'description' => $tx->description ?? 'Выплата по СБП',
            'created_at' => $tx->created_at->toISOString(),
        ])->values()->all();

        return response()->json([
            'pink_held_balance' => (float) $wallet->pink_held_balance,
            'hold_minutes' => $windowMinutes,
            'server_now' => now()->toISOString(),
            'orders' => $orderItems,
            'withdrawals' => $withdrawalItems,
        ]);
    }

    public function reports(Request $request, \App\Services\AnnualPayoutSummaryService $service): JsonResponse
    {
        return response()->json($this->resolveValidatedReport($request, $service));
    }

    public function exportReportsCsv(Request $request, \App\Services\AnnualPayoutSummaryService $service): \Illuminate\Http\Response
    {
        $report = $this->resolveValidatedReport($request, $service);
        $csv = $service->toCsv($report);
        $filename = "not-alone-report-{$report['period']}-{$report['period_key']}.csv";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function exportReportsPdf(Request $request, \App\Services\AnnualPayoutSummaryService $service): \Illuminate\Http\Response
    {
        $report = $this->resolveValidatedReport($request, $service);
        $filename = "not-alone-report-{$report['period']}-{$report['period_key']}.pdf";
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.annual-payout-summary', ['summary' => $report]);

        return $pdf->download($filename);
    }

    private function resolveValidatedReport(Request $request, \App\Services\AnnualPayoutSummaryService $service): array
    {
        $user = $request->user();
        abort_unless($user->is_idol, 403);

        $period = (string) $request->query('period', 'year');
        $rawValue = $request->query('value');
        $value = is_string($rawValue) && $rawValue !== '' ? trim($rawValue) : null;

        try {
            return $service->buildPeriodReport($user, $period, $value, enforceBounds: true);
        } catch (\InvalidArgumentException $e) {
            abort(422, $e->getMessage());
        }
    }

    public function annualSummary(Request $request, int $year, \App\Services\AnnualPayoutSummaryService $service): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->is_idol, 403);
        abort_if($year < 2024 || $year > (int) now()->year + 1, 422);

        return response()->json($service->build($user, $year));
    }

    public function exportAnnualSummaryCsv(Request $request, int $year, \App\Services\AnnualPayoutSummaryService $service): \Illuminate\Http\Response
    {
        $user = $request->user();
        abort_unless($user->is_idol, 403);
        abort_if($year < 2024 || $year > (int) now()->year + 1, 422);

        $csv = $service->toCsv($service->build($user, $year));

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"not-alone-payouts-{$year}.csv\"",
        ]);
    }

    public function exportAnnualSummaryPdf(Request $request, int $year, \App\Services\AnnualPayoutSummaryService $service): \Illuminate\Http\Response
    {
        $user = $request->user();
        abort_unless($user->is_idol, 403);
        abort_if($year < 2024 || $year > (int) now()->year + 1, 422);

        $summary = $service->build($user, $year);
        $pdf = \Barryvdh\DomPDF\Facade\Pdf::loadView('pdf.annual-payout-summary', ['summary' => $summary]);

        return $pdf->download("not-alone-payouts-{$year}.pdf");
    }
}
