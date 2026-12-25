<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="utf-8" />
    <title>Годовая сводка выплат за {{ $summary['year'] }} г.</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #18181b; margin: 24px; }
        h1 { font-size: 18px; margin: 0 0 6px; }
        .meta { color: #52525b; font-size: 10px; margin-bottom: 16px; }
        .summary-box { border: 1px solid #d4d4d8; background: #fafafa; padding: 10px 12px; margin-bottom: 16px; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #d4d4d8; padding: 6px 8px; text-align: right; }
        th:first-child, td:first-child { text-align: left; }
        th { background: #f4f4f5; font-weight: bold; font-size: 10px; }
        tfoot td { font-weight: bold; background: #f4f4f5; }
        .note { margin-top: 16px; font-size: 9px; color: #71717a; line-height: 1.4; }
    </style>
</head>
<body>
    <h1>Годовая сводка начислений и выплат — {{ $summary['year'] }} г.</h1>
    <div class="meta">
        Платформа Not Alone · Сформировано: {{ $summary['generated_at'] }}<br />
        Исполнитель (плательщик НПД): {{ $summary['idol']['name'] }} ({{ $summary['idol']['email'] }})
        @if(!empty($summary['idol']['inn'])) · ИНН: {{ $summary['idol']['inn'] }} @endif
    </div>

    <div class="summary-box">
        <strong>Итого начислено:</strong> {{ number_format($summary['totals']['accrued_net'], 2, ',', ' ') }} ₽ &nbsp;|&nbsp;
        <strong>Выплачено по СБП:</strong> {{ number_format($summary['totals']['withdrawals'], 2, ',', ' ') }} ₽ &nbsp;|&nbsp;
        <strong>Использовано лимита НПД (2 400 000 ₽):</strong> {{ number_format($summary['totals']['npd_limit_used_percent'], 2, ',', ' ') }}%
    </div>

    <table>
        <thead>
            <tr>
                <th>Месяц</th>
                <th>Заказы (₽)</th>
                <th>Контент-паки (₽)</th>
                <th>Поддержка (₽)</th>
                <th>Комиссии (₽)</th>
                <th>Начислено (₽)</th>
                <th>Выплачено СБП (₽)</th>
            </tr>
        </thead>
        <tbody>
            @foreach($summary['months'] as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td>{{ number_format($row['order_payouts'], 2, ',', ' ') }}</td>
                    <td>{{ number_format($row['pack_sales'], 2, ',', ' ') }}</td>
                    <td>{{ number_format($row['donations'], 2, ',', ' ') }}</td>
                    <td>{{ number_format($row['platform_fees'], 2, ',', ' ') }}</td>
                    <td>{{ number_format($row['accrued_net'], 2, ',', ' ') }}</td>
                    <td>{{ number_format($row['withdrawals'], 2, ',', ' ') }}</td>
                </tr>
            @endforeach
        </tbody>
        <tfoot>
            <tr>
                <td>ИТОГО ЗА {{ $summary['year'] }} Г.</td>
                <td>{{ number_format($summary['totals']['order_payouts'], 2, ',', ' ') }}</td>
                <td>{{ number_format($summary['totals']['pack_sales'], 2, ',', ' ') }}</td>
                <td>{{ number_format($summary['totals']['donations'], 2, ',', ' ') }}</td>
                <td>{{ number_format($summary['totals']['platform_fees'], 2, ',', ' ') }}</td>
                <td>{{ number_format($summary['totals']['accrued_net'], 2, ',', ' ') }}</td>
                <td>{{ number_format($summary['totals']['withdrawals'], 2, ',', ' ') }}</td>
            </tr>
        </tfoot>
    </table>

    <p class="note">
        Документ сформирован для самостоятельного контроля годового лимита дохода плательщика налога на профессиональный доход
        (422-ФЗ, 2 400 000 ₽ в календарный год) в соответствии с п. 7.4 Агентской оферты Not Alone.
    </p>
</body>
</html>
