<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Models\ContentPack;
use App\Models\Donation;
use App\Models\KudirContribution;
use App\Models\Order;
use App\Models\PaymentIntent;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Единый сервис расчёта собственной выручки платформы и формирования КУДиР (УСН «Доходы» 6%, ИП без сотрудников).
 */
class KudirReportService
{
    public const USN_TAX_RATE_PERCENT = 6;

    public function __construct(
        protected WalletService $walletService
    ) {}

    /**
     * Точная выручка платформы (счёт 90.01) в рублях и копейках за опциональный период.
     * Используется на Дашборде, в Транзакциях и в КУДиР как единый источник правды.
     *
     * @return array{
     *     platform_fee: float,
     *     customer_service_fee: float,
     *     donation_fee: float,
     *     frame_revenue: float,
     *     withdrawal_fee: float,
     *     total: float
     * }
     */
    public function getPlatformRevenueSummary(?Carbon $from = null, ?Carbon $to = null): array
    {
        $txBase = WalletTransaction::query()->where('status', WalletTransactionStatus::Completed);
        if ($from) {
            $txBase->where('created_at', '>=', $from);
        }
        if ($to) {
            $txBase->where('created_at', '<=', $to);
        }

        $platformFee = (float) (clone $txBase)
            ->where('type', WalletTransactionType::PlatformFee)
            ->whereRaw("(metadata->>'refunded') is null")
            ->sum(DB::raw('ABS(amount)'));

        $customerServiceFee = (float) (clone $txBase)
            ->where('type', WalletTransactionType::CustomerServiceFee)
            ->sum(DB::raw('ABS(amount)'));

        $frameRevenue = (float) (clone $txBase)
            ->where('type', WalletTransactionType::FramePurchase)
            ->sum(DB::raw('ABS(amount)'));

        $withdrawalFee = (float) (clone $txBase)
            ->where('type', WalletTransactionType::Withdrawal)
            ->whereNotNull('metadata->fee_amount')
            ->sum(DB::raw("CAST(metadata->>'fee_amount' AS NUMERIC)"));

        $donationQuery = Donation::query();
        if ($from) {
            $donationQuery->where('created_at', '>=', $from);
        }
        if ($to) {
            $donationQuery->where('created_at', '<=', $to);
        }
        $donationFee = (float) $donationQuery->sum('platform_fee');

        $total = '0.00';
        foreach ([$platformFee, $customerServiceFee, $donationFee, $frameRevenue, $withdrawalFee] as $part) {
            $total = bcadd($total, number_format($part, 2, '.', ''), 2);
        }

        return [
            'platform_fee' => round($platformFee, 2),
            'customer_service_fee' => round($customerServiceFee, 2),
            'donation_fee' => round($donationFee, 2),
            'frame_revenue' => round($frameRevenue, 2),
            'withdrawal_fee' => round($withdrawalFee, 2),
            'total' => (float) $total,
        ];
    }

    /**
     * Полный отчёт КУДиР за календарный год:
     * - первичные строки доходов (Раздел I) с точными копейками;
     * - 4 периода нарастающим итогом (1 кв., полугодие, 9 мес., год) с округлением до полных рублей;
     * - страховые взносы (Раздел IV) с уменьшением налога УСН 6% до 100%;
     * - контрольная сверка остатка номинального счёта.
     *
     * @return array<string, mixed>
     */
    public function buildYearlyReport(int $year): array
    {
        $yearStart = Carbon::create($year, 1, 1, 0, 0, 0)->startOfDay();
        $yearEnd = Carbon::create($year, 12, 31, 23, 59, 59)->endOfDay();

        $entries = $this->collectRevenueEntries($yearStart, $yearEnd);

        $contributions = KudirContribution::query()
            ->whereBetween('paid_at', [$yearStart->toDateString(), $yearEnd->toDateString()])
            ->orderBy('paid_at')
            ->orderBy('id')
            ->get()
            ->map(fn (KudirContribution $c) => [
                'id' => $c->id,
                'paid_at' => $c->paid_at->format('Y-m-d'),
                'paid_at_formatted' => $c->paid_at->format('d.m.Y'),
                'quarter' => (int) ceil($c->paid_at->month / 3),
                'amount' => (float) $c->amount,
                'type' => $c->type,
                'type_label' => $c->type_label,
                'document_number' => $c->document_number,
                'description' => $c->description,
            ])
            ->values()
            ->all();

        $periods = $this->buildCumulativePeriods($year, $entries, $contributions);
        $reconciliation = $this->getNominalReconciliation();
        $availableYears = $this->getAvailableYears($year);

        return [
            'year' => $year,
            'available_years' => $availableYears,
            'tax_regime' => 'usn_income_6_ip',
            'tax_rate_percent' => self::USN_TAX_RATE_PERCENT,
            'periods' => $periods,
            'entries' => $entries,
            'contributions' => $contributions,
            'reconciliation' => $reconciliation,
        ];
    }

    /**
     * Собрать все операции собственной выручки платформы за период в хронологическом порядке.
     *
     * @return array<int, array<string, mixed>>
     */
    public function collectRevenueEntries(Carbon $from, Carbon $to): array
    {
        $rows = [];

        $txs = WalletTransaction::query()
            ->where('status', WalletTransactionStatus::Completed)
            ->whereBetween('created_at', [$from, $to])
            ->where(function ($q) {
                $q->where(function ($q1) {
                    $q1->where('type', WalletTransactionType::PlatformFee)
                        ->whereRaw("(metadata->>'refunded') is null");
                })
                    ->orWhere('type', WalletTransactionType::CustomerServiceFee)
                    ->orWhere('type', WalletTransactionType::FramePurchase)
                    ->orWhere(function ($q2) {
                        $q2->where('type', WalletTransactionType::Withdrawal)
                            ->whereRaw("COALESCE(CAST(metadata->>'fee_amount' AS NUMERIC), 0) > 0");
                    });
            })
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($txs as $tx) {
            $meta = $tx->metadata ?? [];
            $amount = $tx->type === WalletTransactionType::Withdrawal
                ? round((float) ($meta['fee_amount'] ?? 0), 2)
                : round(abs((float) $tx->amount), 2);

            if ($amount <= 0) {
                continue;
            }

            $docNumber = $this->formatDocumentNumber($tx);
            $sourceType = match ($tx->type) {
                WalletTransactionType::PlatformFee => $tx->reference_type === ContentPack::class
                    ? 'Комиссия с контент-пака'
                    : 'Агентская комиссия (заказ)',
                WalletTransactionType::CustomerServiceFee => 'Сервисный сбор клиента',
                WalletTransactionType::FramePurchase => 'Продажа платной рамки',
                WalletTransactionType::Withdrawal => 'Комиссия вывода',
                default => $tx->type->label(),
            };

            $rows[] = [
                'sort_ts' => $tx->created_at?->timestamp ?? 0,
                'sort_id' => $tx->id,
                'date' => $tx->created_at?->format('Y-m-d') ?? '',
                'date_formatted' => $tx->created_at?->format('d.m.Y') ?? '',
                'quarter' => $tx->created_at ? (int) ceil($tx->created_at->month / 3) : 1,
                'document_number' => $docNumber,
                'source_type' => $sourceType,
                'description' => $tx->description ?: $sourceType,
                'amount' => $amount,
            ];
        }

        $donations = Donation::query()
            ->whereBetween('created_at', [$from, $to])
            ->where('platform_fee', '>', 0)
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        foreach ($donations as $donation) {
            $amount = round((float) $donation->platform_fee, 2);
            if ($amount <= 0) {
                continue;
            }

            $rows[] = [
                'sort_ts' => $donation->created_at?->timestamp ?? 0,
                'sort_id' => $donation->id,
                'date' => $donation->created_at?->format('Y-m-d') ?? '',
                'date_formatted' => $donation->created_at?->format('d.m.Y') ?? '',
                'quarter' => $donation->created_at ? (int) ceil($donation->created_at->month / 3) : 1,
                'document_number' => "ДОН-#{$donation->id}",
                'source_type' => 'Агентская комиссия (донат)',
                'description' => "Агентская комиссия по донату #{$donation->id}",
                'amount' => $amount,
            ];
        }

        usort($rows, function ($a, $b) {
            if ($a['sort_ts'] !== $b['sort_ts']) {
                return $a['sort_ts'] <=> $b['sort_ts'];
            }

            return $a['sort_id'] <=> $b['sort_id'];
        });

        $result = [];
        foreach ($rows as $idx => $row) {
            unset($row['sort_ts'], $row['sort_id']);
            $row['row_number'] = $idx + 1;
            $result[] = $row;
        }

        return $result;
    }

    /**
     * Расчёт 4 периодов нарастающим итогом: 1 кв., полугодие, 9 мес., календарный год.
     *
     * @param  array<int, array<string, mixed>>  $entries
     * @param  array<int, array<string, mixed>>  $contributions
     * @return array<int, array<string, mixed>>
     */
    protected function buildCumulativePeriods(int $year, array $entries, array $contributions): array
    {
        $definitions = [
            ['key' => 'q1', 'label' => '1 квартал', 'max_quarter' => 1, 'end_date' => "31.03.{$year}"],
            ['key' => 'h1', 'label' => 'Полугодие', 'max_quarter' => 2, 'end_date' => "30.06.{$year}"],
            ['key' => 'm9', 'label' => '9 месяцев', 'max_quarter' => 3, 'end_date' => "30.09.{$year}"],
            ['key' => 'year', 'label' => 'Календарный год', 'max_quarter' => 4, 'end_date' => "31.12.{$year}"],
        ];

        $periods = [];
        $prevTaxPayable = 0;

        foreach ($definitions as $def) {
            $maxQ = $def['max_quarter'];

            $incomeExactStr = '0.00';
            $entriesCount = 0;
            foreach ($entries as $entry) {
                if ($entry['quarter'] <= $maxQ) {
                    $incomeExactStr = bcadd($incomeExactStr, number_format((float) $entry['amount'], 2, '.', ''), 2);
                    $entriesCount++;
                }
            }

            $contribExactStr = '0.00';
            foreach ($contributions as $c) {
                if ($c['quarter'] <= $maxQ) {
                    $contribExactStr = bcadd($contribExactStr, number_format((float) $c['amount'], 2, '.', ''), 2);
                }
            }

            $incomeExact = (float) $incomeExactStr;
            $incomeRounded = $this->walletService->roundToWholeRuble($incomeExactStr);
            $roundingDelta = round($incomeRounded - $incomeExact, 2);

            $contributionsExact = (float) $contribExactStr;
            $contributionsRounded = $this->walletService->roundToWholeRuble($contribExactStr);

            // Налог УСН 6% считается от округлённой до полных рублей налоговой базы
            $taxCalculatedExact = bcmul((string) $incomeRounded, '0.06', 4);
            $taxCalculated = $this->walletService->roundToWholeRuble($taxCalculatedExact);

            // ИП без сотрудников уменьшает налог на уплаченные взносы вплоть до 100%
            $taxDeduction = min($taxCalculated, $contributionsRounded);
            $taxPayableCumulative = max(0, $taxCalculated - $taxDeduction);
            $advanceToPay = max(0, $taxPayableCumulative - $prevTaxPayable);
            $prevTaxPayable = $taxPayableCumulative;

            $periods[] = [
                'key' => $def['key'],
                'label' => $def['label'],
                'period_range' => "01.01.{$year} – {$def['end_date']}",
                'entries_count' => $entriesCount,
                'income_exact' => $incomeExact,
                'income_rounded' => $incomeRounded,
                'rounding_delta' => $roundingDelta,
                'contributions_exact' => $contributionsExact,
                'contributions_rounded' => $contributionsRounded,
                'tax_calculated' => $taxCalculated,
                'tax_deduction' => $taxDeduction,
                'tax_payable_cumulative' => $taxPayableCumulative,
                'advance_to_pay' => $advanceToPay,
            ];
        }

        return $periods;
    }

    /**
     * Контрольная сверка расчётного контура: обязательства перед пользователями + средства в пути + выручка платформы.
     *
     * @return array<string, float>
     */
    public function getNominalReconciliation(): array
    {
        $row = Wallet::query()->selectRaw('
            COALESCE(SUM(pink_balance), 0) as pink_balance,
            COALESCE(SUM(pink_held_balance), 0) as pink_held
        ')->first();

        $pinkBalance = round((float) ($row->pink_balance ?? 0), 2);
        $pinkHeld = round((float) ($row->pink_held ?? 0), 2);

        $activeSafeDealOrders = round((float) PaymentIntent::query()
            ->where('payable_type', PaymentIntent::TYPE_ORDER)
            ->where('status', PaymentIntent::STATUS_HELD_SAFE_DEAL)
            ->whereExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('orders')
                    ->whereColumn('orders.id', 'payment_intents.payable_id')
                    ->whereIn('orders.status', [OrderStatus::Paid->value, OrderStatus::Disputed->value]);
            })
            ->sum('amount'), 2);

        $payoutsInTransit = round((float) abs(WalletTransaction::query()
            ->where('type', WalletTransactionType::Withdrawal)
            ->where('status', WalletTransactionStatus::PendingBank)
            ->sum('amount')), 2);

        $refundsInTransit = round((float) PaymentIntent::query()
            ->where('status', PaymentIntent::STATUS_REFUND_PENDING)
            ->sum('amount'), 2);

        $platformRevenue = $this->getPlatformRevenueSummary();
        $platformUnsettledRevenue = round((float) ($platformRevenue['total'] ?? 0.00), 2);

        $usersTotal = bcadd(
            number_format($activeSafeDealOrders, 2, '.', ''),
            bcadd(number_format($pinkBalance, 2, '.', ''), number_format($pinkHeld, 2, '.', ''), 2),
            2
        );

        $totalNominal = bcadd(
            bcadd($usersTotal, number_format($refundsInTransit, 2, '.', ''), 2),
            number_format($platformUnsettledRevenue, 2, '.', ''),
            2
        );

        return [
            'active_safe_deal_orders' => $activeSafeDealOrders,
            'pink_balance' => $pinkBalance,
            'pink_held' => $pinkHeld,
            'payouts_in_transit' => $payoutsInTransit,
            'refunds_in_transit' => $refundsInTransit,
            'platform_unsettled_revenue' => $platformUnsettledRevenue,
            'total_users_obligations' => (float) $usersTotal,
            'total_nominal' => (float) $totalNominal,
        ];
    }

    protected function formatDocumentNumber(WalletTransaction $tx): string
    {
        if ($tx->reference_type === Order::class && $tx->reference_id) {
            return "ЗАК-#{$tx->reference_id} / ТР-#{$tx->id}";
        }
        if ($tx->reference_type === ContentPack::class && $tx->reference_id) {
            return "ПАК-#{$tx->reference_id} / ТР-#{$tx->id}";
        }

        return "ТР-#{$tx->id}";
    }

    /**
     * @return array<int, int>
     */
    protected function getAvailableYears(int $selectedYear): array
    {
        $years = [now()->year, $selectedYear];

        $minTx = WalletTransaction::min('created_at');
        $minDonation = Donation::min('created_at');
        $minContrib = KudirContribution::min('paid_at');

        foreach ([$minTx, $minDonation, $minContrib] as $minDate) {
            if ($minDate) {
                $minYear = Carbon::parse($minDate)->year;
                for ($y = $minYear; $y <= now()->year; $y++) {
                    $years[] = $y;
                }
            }
        }

        $years = array_values(array_unique($years));
        rsort($years);

        return $years;
    }
}
