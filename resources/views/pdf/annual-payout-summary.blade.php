<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8" />
    @php
        $period = $summary['period'] ?? 'year';
        $periodLabel = $summary['period_label'] ?? (($summary['year'] ?? '').' год');
        $tzLabel = $summary['timezone_label'] ?? 'МСК';
        $showDonations = (bool) ($summary['flags']['show_donations'] ?? false);
        $showAdjustments = (bool) ($summary['flags']['show_adjustments'] ?? false);
        $rows = $summary['rows'] ?? $summary['months'] ?? [];
        $totals = $summary['totals'];
        $grossTotal = (float) ($totals['gross_total'] ?? $totals['accrued_net'] ?? 0);
        $platformFees = (float) ($totals['platform_fees'] ?? 0);
        $adjustments = (float) ($totals['adjustments'] ?? 0);
        $netTotal = (float) ($totals['net_total'] ?? ($grossTotal - $platformFees + $adjustments));
        $withdrawals = (float) ($totals['withdrawals'] ?? 0);
        $pendingBank = (float) ($totals['pending_bank_withdrawals'] ?? 0);
        $npdYear = (int) ($totals['npd_year'] ?? ($summary['year'] ?? now()->year));
        $npdUsedPercent = (float) ($totals['npd_year_used_percent'] ?? $totals['npd_limit_used_percent'] ?? 0);
        $npdSharePercent = (float) ($totals['npd_period_share_percent'] ?? 0);
        $npdRemaining = (float) ($totals['npd_remaining'] ?? max(0, 2400000 - $grossTotal));
        $isMonth = $period === 'month';
    @endphp
    <title>Отчёт о начислениях и выплатах — {{ $periodLabel }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: {{ $isMonth ? '9px' : '10px' }}; color: #18181b; margin: {{ $isMonth ? '14px 18px' : '22px' }}; }
        h1 { font-size: {{ $isMonth ? '15px' : '17px' }}; margin: 0 0 4px; }
        .meta { color: #52525b; font-size: {{ $isMonth ? '8.5px' : '9.5px' }}; margin-bottom: {{ $isMonth ? '10px' : '14px' }}; line-height: 1.4; }
        .summary-box { border: 1px solid #d4d4d8; background: #fafafa; padding: {{ $isMonth ? '7px 10px' : '10px 12px' }}; margin-bottom: {{ $isMonth ? '10px' : '14px' }}; line-height: 1.5; font-size: {{ $isMonth ? '8.5px' : '9.5px' }}; }
        .summary-box .muted { color: #71717a; }
        table { width: 100%; border-collapse: collapse; margin-top: 6px; }
        th, td { border: 1px solid #d4d4d8; padding: {{ $isMonth ? '3px 4px' : '5px 7px' }}; text-align: right; white-space: nowrap; }
        th:first-child, td:first-child { text-align: left; }
        th { background: #f4f4f5; font-weight: bold; font-size: {{ $isMonth ? '7.5px' : '8.5px' }}; }
        tbody tr.is-empty td { color: #a1a1aa; }
        tfoot td { font-weight: bold; background: #f4f4f5; }
        .note { margin-top: {{ $isMonth ? '10px' : '14px' }}; font-size: {{ $isMonth ? '7.5px' : '8.5px' }}; color: #71717a; line-height: 1.4; }
    </style>
</head>
<body>
    <h1>Отчёт о начислениях и выплатах — {{ $periodLabel }}</h1>
    <div class="meta">
        Платформа Not Alone · Сформировано: {{ $summary['generated_at'] }} ({{ $tzLabel }})
        @if(!empty($summary['date_from']) && !empty($summary['date_to']))
            · Период: {{ \Carbon\Carbon::parse($summary['date_from'])->format('d.m.Y') }}–{{ \Carbon\Carbon::parse($summary['date_to'])->format('d.m.Y') }} ({{ $tzLabel }})
        @endif
        <br />
        Исполнитель (плательщик НПД): {{ $summary['idol']['name'] }} ({{ $summary['idol']['email'] }})
        @if(!empty($summary['idol']['inn'])) · ИНН: {{ $summary['idol']['inn'] }} @endif
    </div>

    <div class="summary-box">
        <strong>Валовой доход (НПД):</strong> {{ number_format($grossTotal, 2, ',', ' ') }} ₽ &nbsp;|&nbsp;
        <strong>Комиссии:</strong> {{ number_format($platformFees, 2, ',', ' ') }} ₽ &nbsp;|&nbsp;
        @if($showAdjustments)
            <strong>Споры / корр.:</strong> {{ number_format($adjustments, 2, ',', ' ') }} ₽ &nbsp;|&nbsp;
        @endif
        <strong>Чистыми на счёт:</strong> {{ number_format($netTotal, 2, ',', ' ') }} ₽ &nbsp;|&nbsp;
        <strong>Выплачено СБП:</strong> {{ number_format($withdrawals, 2, ',', ' ') }} ₽
        @if($pendingBank > 0)
            <span class="muted">(+ {{ number_format($pendingBank, 2, ',', ' ') }} ₽ в обработке банком)</span>
        @endif
        <br />
        <strong>Лимит НПД (2 400 000 ₽ за {{ $npdYear }} г.):</strong> {{ number_format($npdUsedPercent, 2, ',', ' ') }}%
        <span class="muted">
            (остаток: {{ number_format($npdRemaining, 2, ',', ' ') }} ₽@if($period !== 'year'); вклад периода: +{{ number_format($npdSharePercent, 2, ',', ' ') }}%@endif)
        </span>
    </div>

    <table>
        <thead>
            <tr>
                <th>Период ({{ $tzLabel }})</th>
                <th>Заказы (₽)</th>
                <th>Паки (₽)</th>
                @if($showDonations)
                    <th>Поддержка (₽)</th>
                @endif
                <th>Валовой (₽)</th>
                <th>Комиссии (₽)</th>
                @if($showAdjustments)
                    <th>Споры / корр. (₽)</th>
                @endif
                <th>Чистыми (₽)</th>
                <th>Выплачено СБП (₽)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($rows as $row)
                @php
                    $rowGross = (float) ($row['gross_total'] ?? $row['accrued_net'] ?? 0);
                    $rowFees = (float) ($row['platform_fees'] ?? 0);
                    $rowAdj = (float) ($row['adjustments'] ?? 0);
                    $rowNet = (float) ($row['net_total'] ?? ($rowGross - $rowFees + $rowAdj));
                    $rowWithdrawn = (float) ($row['withdrawals'] ?? 0);
                    $isEmpty = isset($row['has_activity']) ? !$row['has_activity'] : ($rowGross == 0 && $rowFees == 0 && $rowAdj == 0 && $rowWithdrawn == 0);
                @endphp
                <tr class="{{ $isEmpty ? 'is-empty' : '' }}">
                    <td>{{ $row['label'] }}</td>
                    <td>{{ number_format((float) ($row['order_payouts'] ?? 0), 2, ',', ' ') }}</td>
                    <td>{{ number_format((float) ($row['pack_sales'] ?? 0), 2, ',', ' ') }}</td>
                    @if($showDonations)
                        <td>{{ number_format((float) ($row['donations'] ?? 0), 2, ',', ' ') }}</td>
                    @endif
                    <td>{{ number_format($rowGross, 2, ',', ' ') }}</td>
                    <td>{{ number_format($rowFees, 2, ',', ' ') }}</td>
                    @if($showAdjustments)
                        <td>{{ number_format($rowAdj, 2, ',', ' ') }}</td>
                    @endif
                    <td>{{ number_format($rowNet, 2, ',', ' ') }}</td>
                    <td>{{ number_format($rowWithdrawn, 2, ',', ' ') }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td>ИТОГО</td>
                <td>{{ number_format((float) ($totals['order_payouts'] ?? 0), 2, ',', ' ') }}</td>
                <td>{{ number_format((float) ($totals['pack_sales'] ?? 0), 2, ',', ' ') }}</td>
                @if($showDonations)
                    <td>{{ number_format((float) ($totals['donations'] ?? 0), 2, ',', ' ') }}</td>
                @endif
                <td>{{ number_format($grossTotal, 2, ',', ' ') }}</td>
                <td>{{ number_format($platformFees, 2, ',', ' ') }}</td>
                @if($showAdjustments)
                    <td>{{ number_format($adjustments, 2, ',', ' ') }}</td>
                @endif
                <td>{{ number_format($netTotal, 2, ',', ' ') }}</td>
                <td>{{ number_format($withdrawals, 2, ',', ' ') }}</td>
            </tr>
        </tfoot>
    </table>

    <p class="note">
        Документ сформирован для самостоятельного контроля дохода плательщика налога на профессиональный доход
        (422-ФЗ, лимит 2 400 000 ₽ в календарный год) в соответствии с п. 7.4 Агентской оферты Not Alone.
        Валовой доход включает сумму до вычета агентской комиссии платформы. Операции по заказам учитываются по дате окончания удержания (время: {{ $tzLabel }}).
    </p>
</body>
</html>
