<?php

namespace App\Services;

use App\Enums\WalletTransactionStatus;
use App\Enums\WalletTransactionType;
use App\Models\User;
use App\Models\WalletTransaction;
use Carbon\Carbon;

class AnnualPayoutSummaryService
{
    public const NPD_ANNUAL_LIMIT = 2400000.00;

    public function build(User $idol, int $year): array
    {
        $start = Carbon::create($year, 1, 1, 0, 0, 0)->startOfDay();
        $end = Carbon::create($year, 12, 31, 23, 59, 59)->endOfDay();

        $txs = WalletTransaction::query()
            ->where('user_id', $idol->id)
            ->where('status', WalletTransactionStatus::Completed->value)
            ->whereBetween('created_at', [$start, $end])
            ->get(['type', 'amount', 'created_at']);

        $months = [];
        for ($m = 1; $m <= 12; $m++) {
            $months[$m] = [
                'month' => $m,
                'label' => Carbon::create($year, $m, 1)->locale('ru')->translatedFormat('F'),
                'order_payouts' => 0.0,
                'pack_sales' => 0.0,
                'donations' => 0.0,
                'platform_fees' => 0.0,
                'withdrawals' => 0.0,
                'accrued_net' => 0.0,
            ];
        }

        $totals = [
            'order_payouts' => 0.0,
            'pack_sales' => 0.0,
            'donations' => 0.0,
            'platform_fees' => 0.0,
            'withdrawals' => 0.0,
            'accrued_net' => 0.0,
            'npd_limit' => self::NPD_ANNUAL_LIMIT,
            'npd_limit_used_percent' => 0.0,
        ];

        foreach ($txs as $tx) {
            $m = (int) $tx->created_at->format('n');
            $type = $tx->type instanceof WalletTransactionType ? $tx->type->value : (string) $tx->type;
            $amount = abs((float) $tx->amount);

            switch ($type) {
                case WalletTransactionType::OrderPayout->value:
                    $months[$m]['order_payouts'] += $amount;
                    $months[$m]['accrued_net'] += $amount;
                    $totals['order_payouts'] += $amount;
                    $totals['accrued_net'] += $amount;
                    break;
                case WalletTransactionType::PackSale->value:
                    $months[$m]['pack_sales'] += $amount;
                    $months[$m]['accrued_net'] += $amount;
                    $totals['pack_sales'] += $amount;
                    $totals['accrued_net'] += $amount;
                    break;
                case WalletTransactionType::DonationReceived->value:
                    $months[$m]['donations'] += $amount;
                    $months[$m]['accrued_net'] += $amount;
                    $totals['donations'] += $amount;
                    $totals['accrued_net'] += $amount;
                    break;
                case WalletTransactionType::PlatformFee->value:
                    $months[$m]['platform_fees'] += $amount;
                    $totals['platform_fees'] += $amount;
                    break;
                case WalletTransactionType::Withdrawal->value:
                    $months[$m]['withdrawals'] += $amount;
                    $totals['withdrawals'] += $amount;
                    break;
            }
        }

        foreach ($months as &$row) {
            foreach (['order_payouts', 'pack_sales', 'donations', 'platform_fees', 'withdrawals', 'accrued_net'] as $k) {
                $row[$k] = round($row[$k], 2);
            }
        }
        unset($row);

        foreach (['order_payouts', 'pack_sales', 'donations', 'platform_fees', 'withdrawals', 'accrued_net'] as $k) {
            $totals[$k] = round($totals[$k], 2);
        }

        $totals['npd_limit_used_percent'] = self::NPD_ANNUAL_LIMIT > 0
            ? round(($totals['accrued_net'] / self::NPD_ANNUAL_LIMIT) * 100, 2)
            : 0.0;

        return [
            'year' => $year,
            'generated_at' => now()->format('d.m.Y H:i'),
            'idol' => [
                'id' => $idol->id,
                'name' => $idol->name,
                'email' => $idol->email,
                'inn' => $idol->inn,
            ],
            'months' => array_values($months),
            'totals' => $totals,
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

    public function toCsv(array $summary): string
    {
        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF");

        fputcsv($handle, [
            'Месяц',
            'Заказы (₽)',
            'Контент-паки (₽)',
            'Поддержка (₽)',
            'Комиссии платформы (₽)',
            'Итого начислено (₽)',
            'Выплачено по СБП (₽)',
        ], ';');

        foreach ($summary['months'] as $row) {
            fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], [
                $row['label'],
                number_format($row['order_payouts'], 2, '.', ''),
                number_format($row['pack_sales'], 2, '.', ''),
                number_format($row['donations'], 2, '.', ''),
                number_format($row['platform_fees'], 2, '.', ''),
                number_format($row['accrued_net'], 2, '.', ''),
                number_format($row['withdrawals'], 2, '.', ''),
            ]), ';');
        }

        $t = $summary['totals'];
        fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], [
            'ИТОГО ЗА '.$summary['year'].' Г.',
            number_format($t['order_payouts'], 2, '.', ''),
            number_format($t['pack_sales'], 2, '.', ''),
            number_format($t['donations'], 2, '.', ''),
            number_format($t['platform_fees'], 2, '.', ''),
            number_format($t['accrued_net'], 2, '.', ''),
            number_format($t['withdrawals'], 2, '.', ''),
        ]), ';');

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return (string) $csv;
    }
}
