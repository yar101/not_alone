<?php

namespace App\Services;

use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Models\Order;
use App\Models\User;
use App\Models\WalletTransaction;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class AnnualPayoutSummaryService
{
    public const NPD_ANNUAL_LIMIT = 2400000.00;

    public const MIN_YEAR = 2024;

    public function reportingTimezone(): string
    {
        return (string) config('app.reporting_timezone', 'Europe/Moscow');
    }

    public function reportingTimezoneLabel(): string
    {
        return $this->reportingTimezone() === 'Europe/Moscow' ? 'МСК' : $this->reportingTimezone();
    }

    public function todayReportingDate(): string
    {
        return CarbonImmutable::now($this->reportingTimezone())->format('Y-m-d');
    }

    public function minAllowedYear(User $idol): int
    {
        $tz = $this->reportingTimezone();
        $currentYear = CarbonImmutable::now($tz)->year;
        $createdYear = $idol->created_at
            ? $idol->created_at->copy()->setTimezone($tz)->year
            : self::MIN_YEAR;

        return min($currentYear, max(self::MIN_YEAR, $createdYear));
    }

    /**
     * Backward-compatible annual summary builder (used by CLI command & legacy endpoints).
     */
    public function build(User $idol, int $year): array
    {
        $report = $this->buildPeriodReport($idol, 'year', sprintf('%04d', $year), enforceBounds: false);
        $report['year'] = $year;
        $report['months'] = $report['rows'];

        return $report;
    }

    /**
     * Build a financial payout report for a week, month, or year in the reporting timezone.
     *
     * @throws \InvalidArgumentException
     */
    public function buildPeriodReport(
        User $idol,
        string $period,
        ?string $anchor = null,
        bool $enforceBounds = true,
    ): array {
        if (! in_array($period, ['week', 'month', 'year'], true)) {
            throw new \InvalidArgumentException('Недопустимый тип периода отчёта.');
        }

        $tz = $this->reportingTimezone();
        $minYear = $this->minAllowedYear($idol);
        $nowLocal = CarbonImmutable::now($tz);

        $bounds = $this->resolvePeriodBounds($period, $anchor, $minYear, $nowLocal, $enforceBounds);
        $rows = $this->initBuckets($period, $bounds['start_local'], $bounds['end_local']);

        $totals = $this->emptyMoneyBucket();
        $hasAdjustments = false;

        $entries = $this->fetchCompletedEntries($idol, $bounds['start_utc'], $bounds['end_utc']);

        foreach ($entries as $entry) {
            /** @var WalletTransaction $tx */
            $tx = $entry['tx'];
            /** @var CarbonImmutable $effectiveAtLocal */
            $effectiveAtLocal = $entry['effective_at']->setTimezone($tz);
            $bucketKey = $this->resolveBucketKey($period, $effectiveAtLocal);

            if (! isset($rows[$bucketKey])) {
                continue;
            }

            $type = $tx->type instanceof WalletTransactionType ? $tx->type->value : (string) $tx->type;
            $rawAmount = $this->decimalString($tx->amount);
            $absAmount = $this->bcAbs($rawAmount);

            switch ($type) {
                case WalletTransactionType::OrderPayout->value:
                    $rows[$bucketKey]['order_payouts'] = bcadd($rows[$bucketKey]['order_payouts'], $absAmount, 2);
                    $totals['order_payouts'] = bcadd($totals['order_payouts'], $absAmount, 2);
                    break;
                case WalletTransactionType::PackSale->value:
                    $rows[$bucketKey]['pack_sales'] = bcadd($rows[$bucketKey]['pack_sales'], $absAmount, 2);
                    $totals['pack_sales'] = bcadd($totals['pack_sales'], $absAmount, 2);
                    break;
                case WalletTransactionType::DonationReceived->value:
                    $rows[$bucketKey]['donations'] = bcadd($rows[$bucketKey]['donations'], $absAmount, 2);
                    $totals['donations'] = bcadd($totals['donations'], $absAmount, 2);
                    break;
                case WalletTransactionType::PlatformFee->value:
                    $rows[$bucketKey]['platform_fees'] = bcadd($rows[$bucketKey]['platform_fees'], $absAmount, 2);
                    $totals['platform_fees'] = bcadd($totals['platform_fees'], $absAmount, 2);
                    break;
                case WalletTransactionType::OrderClawback->value:
                    $signed = $this->bcNegate($absAmount);
                    $rows[$bucketKey]['adjustments'] = bcadd($rows[$bucketKey]['adjustments'], $signed, 2);
                    $totals['adjustments'] = bcadd($totals['adjustments'], $signed, 2);
                    $hasAdjustments = true;
                    break;
                case WalletTransactionType::AdminAdjustment->value:
                    $rows[$bucketKey]['adjustments'] = bcadd($rows[$bucketKey]['adjustments'], $rawAmount, 2);
                    $totals['adjustments'] = bcadd($totals['adjustments'], $rawAmount, 2);
                    $hasAdjustments = true;
                    break;
                case WalletTransactionType::Withdrawal->value:
                    $rows[$bucketKey]['withdrawals'] = bcadd($rows[$bucketKey]['withdrawals'], $absAmount, 2);
                    $totals['withdrawals'] = bcadd($totals['withdrawals'], $absAmount, 2);
                    break;
            }
        }

        $formattedRows = [];
        foreach ($rows as $row) {
            $gross = bcadd(bcadd($row['order_payouts'], $row['pack_sales'], 2), $row['donations'], 2);
            $net = bcadd(bcsub($gross, $row['platform_fees'], 2), $row['adjustments'], 2);

            $hasActivity = bccomp($gross, '0.00', 2) !== 0
                || bccomp($row['platform_fees'], '0.00', 2) !== 0
                || bccomp($row['adjustments'], '0.00', 2) !== 0
                || bccomp($row['withdrawals'], '0.00', 2) !== 0;

            $formattedRows[] = [
                'key' => $row['key'],
                'month' => $row['month'] ?? null,
                'label' => $row['label'],
                'order_payouts' => (float) $row['order_payouts'],
                'pack_sales' => (float) $row['pack_sales'],
                'donations' => (float) $row['donations'],
                'platform_fees' => (float) $row['platform_fees'],
                'adjustments' => (float) $row['adjustments'],
                'gross_total' => (float) $gross,
                'net_total' => (float) $net,
                'accrued_net' => (float) $gross,
                'withdrawals' => (float) $row['withdrawals'],
                'has_activity' => $hasActivity,
            ];
        }

        $grossTotal = bcadd(bcadd($totals['order_payouts'], $totals['pack_sales'], 2), $totals['donations'], 2);
        $netTotal = bcadd(bcsub($grossTotal, $totals['platform_fees'], 2), $totals['adjustments'], 2);

        $pendingBankWithdrawals = $this->computePendingBankWithdrawals(
            $idol,
            $bounds['start_utc'],
            $bounds['end_utc'],
            $bounds['is_current']
        );

        $npdYear = $bounds['start_local']->year;
        $npdYearGross = $period === 'year'
            ? $grossTotal
            : $this->computeYearGross($idol, $npdYear, $tz);

        $npdLimitStr = number_format(self::NPD_ANNUAL_LIMIT, 2, '.', '');
        $npdRemaining = bccomp($npdLimitStr, $npdYearGross, 2) > 0
            ? bcsub($npdLimitStr, $npdYearGross, 2)
            : '0.00';

        $npdYearUsedPercent = self::NPD_ANNUAL_LIMIT > 0
            ? round(((float) $npdYearGross / self::NPD_ANNUAL_LIMIT) * 100, 2)
            : 0.0;
        $npdPeriodSharePercent = self::NPD_ANNUAL_LIMIT > 0
            ? round(((float) $grossTotal / self::NPD_ANNUAL_LIMIT) * 100, 2)
            : 0.0;

        $showAdjustments = $hasAdjustments || bccomp($totals['adjustments'], '0.00', 2) !== 0;

        return [
            'period' => $period,
            'period_key' => $bounds['key'],
            'period_label' => $bounds['label'],
            'date_from' => $bounds['start_local']->format('Y-m-d'),
            'date_to' => $bounds['end_local']->format('Y-m-d'),
            'timezone' => $tz,
            'timezone_label' => $this->reportingTimezoneLabel(),
            'generated_at' => $nowLocal->format('d.m.Y H:i'),
            'min_year' => $minYear,
            'max_date' => $nowLocal->format('Y-m-d'),
            'navigation' => [
                'prev_key' => $bounds['prev_key'],
                'next_key' => $bounds['next_key'],
                'can_go_prev' => $bounds['prev_key'] !== null,
                'can_go_next' => $bounds['next_key'] !== null,
                'is_current' => $bounds['is_current'],
            ],
            'flags' => [
                'show_donations' => (bool) config('features.donations', false),
                'show_adjustments' => $showAdjustments,
            ],
            'idol' => [
                'id' => $idol->id,
                'name' => $idol->name,
                'email' => $idol->email,
                'inn' => $idol->inn,
            ],
            'rows' => $formattedRows,
            'totals' => [
                'order_payouts' => (float) $totals['order_payouts'],
                'pack_sales' => (float) $totals['pack_sales'],
                'donations' => (float) $totals['donations'],
                'platform_fees' => (float) $totals['platform_fees'],
                'adjustments' => (float) $totals['adjustments'],
                'gross_total' => (float) $grossTotal,
                'net_total' => (float) $netTotal,
                'accrued_net' => (float) $grossTotal,
                'withdrawals' => (float) $totals['withdrawals'],
                'pending_bank_withdrawals' => (float) $pendingBankWithdrawals,
                'npd_year' => $npdYear,
                'npd_limit' => self::NPD_ANNUAL_LIMIT,
                'npd_year_gross' => (float) $npdYearGross,
                'npd_limit_used_percent' => $npdYearUsedPercent,
                'npd_year_used_percent' => $npdYearUsedPercent,
                'npd_period_share_percent' => $npdPeriodSharePercent,
                'npd_remaining' => (float) $npdRemaining,
            ],
        ];
    }

    public function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) $value;
        if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }

    public function toCsv(array $report): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");

        $showDonations = (bool) ($report['flags']['show_donations'] ?? false);
        $showAdjustments = (bool) ($report['flags']['show_adjustments'] ?? false);
        $tzLabel = (string) ($report['timezone_label'] ?? 'МСК');
        $periodLabel = (string) ($report['period_label'] ?? ($report['year'] ?? ''));
        $rows = $report['rows'] ?? $report['months'] ?? [];
        $t = $report['totals'];

        $headers = [
            "Период ({$tzLabel})",
            'Заказы (₽)',
            'Контент-паки (₽)',
        ];
        if ($showDonations) {
            $headers[] = 'Поддержка (₽)';
        }
        $headers[] = 'Валовой доход НПД (₽)';
        $headers[] = 'Комиссии платформы (₽)';
        if ($showAdjustments) {
            $headers[] = 'Споры / корр. (₽)';
        }
        $headers[] = 'Чистыми на счёт (₽)';
        $headers[] = 'Выплачено по СБП (₽)';

        fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], $headers), ';');

        foreach ($rows as $row) {
            $gross = $row['gross_total'] ?? $row['accrued_net'] ?? 0.0;
            $net = $row['net_total'] ?? ($gross - ($row['platform_fees'] ?? 0.0) + ($row['adjustments'] ?? 0.0));

            $line = [
                $row['label'],
                number_format((float) ($row['order_payouts'] ?? 0), 2, '.', ''),
                number_format((float) ($row['pack_sales'] ?? 0), 2, '.', ''),
            ];
            if ($showDonations) {
                $line[] = number_format((float) ($row['donations'] ?? 0), 2, '.', '');
            }
            $line[] = number_format((float) $gross, 2, '.', '');
            $line[] = number_format((float) ($row['platform_fees'] ?? 0), 2, '.', '');
            if ($showAdjustments) {
                $line[] = number_format((float) ($row['adjustments'] ?? 0), 2, '.', '');
            }
            $line[] = number_format((float) $net, 2, '.', '');
            $line[] = number_format((float) ($row['withdrawals'] ?? 0), 2, '.', '');

            fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], $line), ';');
        }

        $totalGross = $t['gross_total'] ?? $t['accrued_net'] ?? 0.0;
        $totalNet = $t['net_total'] ?? ($totalGross - ($t['platform_fees'] ?? 0.0) + ($t['adjustments'] ?? 0.0));

        $totalLine = [
            'ИТОГО ЗА '.mb_strtoupper($periodLabel),
            number_format((float) ($t['order_payouts'] ?? 0), 2, '.', ''),
            number_format((float) ($t['pack_sales'] ?? 0), 2, '.', ''),
        ];
        if ($showDonations) {
            $totalLine[] = number_format((float) ($t['donations'] ?? 0), 2, '.', '');
        }
        $totalLine[] = number_format((float) $totalGross, 2, '.', '');
        $totalLine[] = number_format((float) ($t['platform_fees'] ?? 0), 2, '.', '');
        if ($showAdjustments) {
            $totalLine[] = number_format((float) ($t['adjustments'] ?? 0), 2, '.', '');
        }
        $totalLine[] = number_format((float) $totalNet, 2, '.', '');
        $totalLine[] = number_format((float) ($t['withdrawals'] ?? 0), 2, '.', '');

        fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], $totalLine), ';');

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return (string) $csv;
    }

    /**
     * Resolve start/end boundaries in reporting timezone and UTC, plus prev/next navigation keys.
     *
     * @throws \InvalidArgumentException
     */
    private function resolvePeriodBounds(
        string $period,
        ?string $anchor,
        int $minYear,
        CarbonImmutable $nowLocal,
        bool $enforceBounds,
    ): array {
        $tz = $nowLocal->getTimezone()->getName();

        if ($period === 'year') {
            if ($anchor === null || $anchor === '') {
                $year = $nowLocal->year;
            } elseif (preg_match('/^\d{4}$/', $anchor)) {
                $year = (int) $anchor;
            } else {
                throw new \InvalidArgumentException('Некорректный формат года (ожидается YYYY).');
            }

            if ($enforceBounds && ($year < $minYear || $year > $nowLocal->year)) {
                throw new \InvalidArgumentException('Выбранный год вне доступного диапазона.');
            }
            if (! $enforceBounds && ($year < self::MIN_YEAR || $year > $nowLocal->year + 1)) {
                throw new \InvalidArgumentException('Выбранный год вне допустимого диапазона.');
            }

            $startLocal = CarbonImmutable::create($year, 1, 1, 0, 0, 0, $tz)->startOfDay();
            $endLocal = $startLocal->endOfYear();

            $prevKey = $year > $minYear ? sprintf('%04d', $year - 1) : null;
            $nextKey = $year < $nowLocal->year ? sprintf('%04d', $year + 1) : null;

            return [
                'key' => sprintf('%04d', $year),
                'label' => "{$year} год",
                'start_local' => $startLocal,
                'end_local' => $endLocal,
                'start_utc' => $startLocal->setTimezone('UTC'),
                'end_utc' => $endLocal->setTimezone('UTC'),
                'prev_key' => $prevKey,
                'next_key' => $nextKey,
                'is_current' => $year === $nowLocal->year,
            ];
        }

        if ($period === 'month') {
            $currentMonthStart = $nowLocal->startOfMonth()->startOfDay();

            if ($anchor === null || $anchor === '') {
                $monthStart = $currentMonthStart;
            } elseif (preg_match('/^(\d{4})-(\d{2})$/', $anchor, $m)) {
                $y = (int) $m[1];
                $mo = (int) $m[2];
                if ($mo < 1 || $mo > 12) {
                    throw new \InvalidArgumentException('Некорректный месяц.');
                }
                $monthStart = CarbonImmutable::create($y, $mo, 1, 0, 0, 0, $tz)->startOfMonth()->startOfDay();
            } else {
                throw new \InvalidArgumentException('Некорректный формат месяца (ожидается YYYY-MM).');
            }

            if ($enforceBounds && ($monthStart->year < $minYear || $monthStart->gt($currentMonthStart))) {
                throw new \InvalidArgumentException('Выбранный месяц вне доступного диапазона.');
            }

            $endLocal = $monthStart->endOfMonth();
            $prevMonth = $monthStart->subMonth();
            $nextMonth = $monthStart->addMonth();

            return [
                'key' => $monthStart->format('Y-m'),
                'label' => $this->ucfirstMb($monthStart->locale('ru')->translatedFormat('F Y')),
                'start_local' => $monthStart,
                'end_local' => $endLocal,
                'start_utc' => $monthStart->setTimezone('UTC'),
                'end_utc' => $endLocal->setTimezone('UTC'),
                'prev_key' => $prevMonth->year >= $minYear ? $prevMonth->format('Y-m') : null,
                'next_key' => $nextMonth->lte($currentMonthStart) ? $nextMonth->format('Y-m') : null,
                'is_current' => $monthStart->equalTo($currentMonthStart),
            ];
        }

        // week (Monday - Sunday)
        $currentWeekStart = $nowLocal->startOfWeek(CarbonInterface::MONDAY)->startOfDay();

        if ($anchor === null || $anchor === '') {
            $weekStart = $currentWeekStart;
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $anchor, $m)) {
            $y = (int) $m[1];
            $mo = (int) $m[2];
            $d = (int) $m[3];
            if (! checkdate($mo, $d, $y)) {
                throw new \InvalidArgumentException('Некорректная дата недели.');
            }
            $weekStart = CarbonImmutable::create($y, $mo, $d, 0, 0, 0, $tz)
                ->startOfWeek(CarbonInterface::MONDAY)
                ->startOfDay();
        } else {
            throw new \InvalidArgumentException('Некорректный формат недели (ожидается YYYY-MM-DD).');
        }

        $weekEnd = $weekStart->endOfWeek(CarbonInterface::SUNDAY);

        if ($enforceBounds && ($weekEnd->year < $minYear || $weekStart->gt($currentWeekStart))) {
            throw new \InvalidArgumentException('Выбранная неделя вне доступного диапазона.');
        }

        $prevWeek = $weekStart->subWeek();
        $nextWeek = $weekStart->addWeek();

        return [
            'key' => $weekStart->format('Y-m-d'),
            'label' => $this->formatWeekLabel($weekStart, $weekEnd),
            'start_local' => $weekStart,
            'end_local' => $weekEnd,
            'start_utc' => $weekStart->setTimezone('UTC'),
            'end_utc' => $weekEnd->setTimezone('UTC'),
            'prev_key' => $prevWeek->endOfWeek(CarbonInterface::SUNDAY)->year >= $minYear ? $prevWeek->format('Y-m-d') : null,
            'next_key' => $nextWeek->lte($currentWeekStart) ? $nextWeek->format('Y-m-d') : null,
            'is_current' => $weekStart->equalTo($currentWeekStart),
        ];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function initBuckets(string $period, CarbonImmutable $startLocal, CarbonImmutable $endLocal): array
    {
        $buckets = [];

        if ($period === 'year') {
            $year = $startLocal->year;
            for ($m = 1; $m <= 12; $m++) {
                $key = sprintf('%04d-%02d', $year, $m);
                $label = $this->ucfirstMb(
                    CarbonImmutable::create($year, $m, 1, 0, 0, 0, $startLocal->getTimezone())
                        ->locale('ru')
                        ->translatedFormat('F')
                );
                $buckets[$key] = array_merge([
                    'key' => $key,
                    'month' => $m,
                    'label' => $label,
                ], $this->emptyMoneyBucket());
            }

            return $buckets;
        }

        $cursor = $startLocal->startOfDay();
        $lastDay = $endLocal->startOfDay();

        while ($cursor->lte($lastDay)) {
            $key = $cursor->format('Y-m-d');
            $label = $period === 'week'
                ? $this->ucfirstMb($cursor->locale('ru')->translatedFormat('D, j M'))
                : $cursor->locale('ru')->translatedFormat('j M');
            $buckets[$key] = array_merge([
                'key' => $key,
                'month' => null,
                'label' => $label,
            ], $this->emptyMoneyBucket());
            $cursor = $cursor->addDay();
        }

        return $buckets;
    }

    private function resolveBucketKey(string $period, CarbonImmutable $dtLocal): string
    {
        return $period === 'year'
            ? $dtLocal->format('Y-m')
            : $dtLocal->format('Y-m-d');
    }

    /**
     * Fetch completed pink-currency wallet transactions whose effective recognition time
     * falls inside [$startUtc, $endUtc].
     *
     * For OrderPayout and order-scoped PlatformFee, the effective time is orders.payout_released_at
     * (fallback: metadata.released_at, then created_at). For all other types, it is created_at.
     *
     * @return array<int, array{tx: WalletTransaction, effective_at: CarbonImmutable}>
     */
    private function fetchCompletedEntries(User $idol, CarbonImmutable $startUtc, CarbonImmutable $endUtc): array
    {
        $releasedOrders = Order::query()
            ->toBase()
            ->where('idol_id', $idol->id)
            ->whereNotNull('payout_released_at')
            ->whereBetween('payout_released_at', [$startUtc->format('Y-m-d H:i:s'), $endUtc->format('Y-m-d H:i:s')])
            ->pluck('payout_released_at', 'id');

        $releasedOrderIds = $releasedOrders->keys()->all();

        $txs = WalletTransaction::query()
            ->where('user_id', $idol->id)
            ->where('currency', 'pink')
            ->where('status', WalletTransactionStatus::Completed->value)
            ->where(function ($q) use ($startUtc, $endUtc, $releasedOrderIds) {
                $q->whereBetween('created_at', [$startUtc->format('Y-m-d H:i:s'), $endUtc->format('Y-m-d H:i:s')]);

                if (! empty($releasedOrderIds)) {
                    $q->orWhere(function ($sub) use ($releasedOrderIds) {
                        $sub->where('reference_type', Order::class)
                            ->whereIn('type', [
                                WalletTransactionType::OrderPayout->value,
                                WalletTransactionType::PlatformFee->value,
                            ])
                            ->whereIn('reference_id', $releasedOrderIds);
                    });
                }

                // Catch order txs where created_at was shortly before window start and released_at
                // only exists in metadata (e.g. legacy rows without orders.payout_released_at).
                $q->orWhere(function ($sub) use ($startUtc) {
                    $sub->where('reference_type', Order::class)
                        ->whereIn('type', [
                            WalletTransactionType::OrderPayout->value,
                            WalletTransactionType::PlatformFee->value,
                        ])
                        ->whereBetween('created_at', [
                            $startUtc->subDay()->format('Y-m-d H:i:s'),
                            $startUtc->format('Y-m-d H:i:s'),
                        ]);
                });
            })
            ->get(['id', 'type', 'amount', 'reference_type', 'reference_id', 'metadata', 'created_at']);

        // Load payout_released_at for any additional order IDs found via created_at so an order
        // released in the next period is excluded from this period.
        $orderIdsToLookup = $txs
            ->filter(fn (WalletTransaction $tx) => $this->isOrderSettlementTx($tx) && $tx->reference_id)
            ->pluck('reference_id')
            ->unique()
            ->reject(fn ($id) => $releasedOrders->has($id))
            ->values()
            ->all();

        /** @var Collection<int, mixed> $extraOrderDates */
        $extraOrderDates = ! empty($orderIdsToLookup)
            ? Order::query()
                ->toBase()
                ->whereIn('id', $orderIdsToLookup)
                ->whereNotNull('payout_released_at')
                ->pluck('payout_released_at', 'id')
            : collect();

        $allOrderDates = $releasedOrders->union($extraOrderDates);

        $entries = [];
        foreach ($txs as $tx) {
            $effectiveAt = $this->resolveEffectiveTimestamp($tx, $allOrderDates);
            if (! $effectiveAt->betweenIncluded($startUtc, $endUtc)) {
                continue;
            }
            $entries[] = [
                'tx' => $tx,
                'effective_at' => $effectiveAt,
            ];
        }

        return $entries;
    }

    private function isOrderSettlementTx(WalletTransaction $tx): bool
    {
        if ($tx->reference_type !== Order::class) {
            return false;
        }

        $type = $tx->type instanceof WalletTransactionType ? $tx->type->value : (string) $tx->type;

        return in_array($type, [
            WalletTransactionType::OrderPayout->value,
            WalletTransactionType::PlatformFee->value,
        ], true);
    }

    private function resolveEffectiveTimestamp(WalletTransaction $tx, Collection $orderReleasedDates): CarbonImmutable
    {
        $dbTz = (string) config('app.timezone', 'UTC');

        if ($this->isOrderSettlementTx($tx)) {
            if ($tx->reference_id && $orderReleasedDates->has($tx->reference_id)) {
                $released = $orderReleasedDates->get($tx->reference_id);
                if (is_string($released) && $released !== '') {
                    return CarbonImmutable::parse($released, $dbTz)->setTimezone('UTC');
                }
                if ($released instanceof CarbonInterface) {
                    return CarbonImmutable::instance($released)->setTimezone('UTC');
                }
            }

            $metaReleased = is_array($tx->metadata) ? ($tx->metadata['released_at'] ?? null) : null;
            if (is_string($metaReleased) && $metaReleased !== '') {
                try {
                    return CarbonImmutable::parse($metaReleased, $dbTz)->setTimezone('UTC');
                } catch (\Throwable) {
                    // Fallback to created_at below.
                }
            }
        }

        $rawCreated = $tx->getRawOriginal('created_at');
        if (is_string($rawCreated) && $rawCreated !== '') {
            return CarbonImmutable::parse($rawCreated, $dbTz)->setTimezone('UTC');
        }

        return CarbonImmutable::instance($tx->created_at)->setTimezone('UTC');
    }

    private function computeYearGross(User $idol, int $year, string $tz): string
    {
        $startLocal = CarbonImmutable::create($year, 1, 1, 0, 0, 0, $tz)->startOfDay();
        $endLocal = $startLocal->endOfYear();

        $entries = $this->fetchCompletedEntries(
            $idol,
            $startLocal->setTimezone('UTC'),
            $endLocal->setTimezone('UTC')
        );

        $gross = '0.00';
        foreach ($entries as $entry) {
            $tx = $entry['tx'];
            $type = $tx->type instanceof WalletTransactionType ? $tx->type->value : (string) $tx->type;
            if (in_array($type, [
                WalletTransactionType::OrderPayout->value,
                WalletTransactionType::PackSale->value,
                WalletTransactionType::DonationReceived->value,
            ], true)) {
                $gross = bcadd($gross, $this->bcAbs($this->decimalString($tx->amount)), 2);
            }
        }

        return $gross;
    }

    private function computePendingBankWithdrawals(
        User $idol,
        CarbonImmutable $startUtc,
        CarbonImmutable $endUtc,
        bool $isCurrentPeriod,
    ): string {
        $query = WalletTransaction::query()
            ->where('user_id', $idol->id)
            ->where('currency', 'pink')
            ->where('type', WalletTransactionType::Withdrawal->value)
            ->where('status', WalletTransactionStatus::PendingBank->value);

        if (! $isCurrentPeriod) {
            $query->whereBetween('created_at', [$startUtc, $endUtc]);
        }

        $total = '0.00';
        foreach ($query->pluck('amount') as $amount) {
            $total = bcadd($total, $this->bcAbs($this->decimalString($amount)), 2);
        }

        return $total;
    }

    /**
     * @return array<string, string>
     */
    private function emptyMoneyBucket(): array
    {
        return [
            'order_payouts' => '0.00',
            'pack_sales' => '0.00',
            'donations' => '0.00',
            'platform_fees' => '0.00',
            'adjustments' => '0.00',
            'withdrawals' => '0.00',
        ];
    }

    private function decimalString(mixed $value): string
    {
        $str = str_replace(',', '.', trim((string) $value));
        if ($str === '' || ! is_numeric($str)) {
            return '0.00';
        }

        return bcadd($str, '0', 2);
    }

    private function bcAbs(string $value): string
    {
        return bccomp($value, '0', 2) < 0 ? bcmul($value, '-1', 2) : $value;
    }

    private function bcNegate(string $value): string
    {
        return bccomp($value, '0', 2) === 0 ? '0.00' : bcmul($value, '-1', 2);
    }

    private function ucfirstMb(string $str): string
    {
        if ($str === '') {
            return $str;
        }

        return mb_strtoupper(mb_substr($str, 0, 1)).mb_substr($str, 1);
    }

    private function formatWeekLabel(CarbonImmutable $start, CarbonImmutable $end): string
    {
        $s = $start->locale('ru');
        $e = $end->locale('ru');

        if ($start->year !== $end->year) {
            return $s->translatedFormat('j M Y').' – '.$e->translatedFormat('j M Y');
        }

        if ($start->month !== $end->month) {
            return $s->translatedFormat('j M').' – '.$e->translatedFormat('j M Y');
        }

        return $start->day.'–'.$e->translatedFormat('j M Y');
    }
}
