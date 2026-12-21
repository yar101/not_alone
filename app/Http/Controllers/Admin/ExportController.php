<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Models\IdolApplication;
use App\Models\Order;
use App\Models\User;
use App\Models\UserReport;
use App\Models\WalletTransaction;
use App\Services\KudirReportService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ExportController extends Controller
{
    public function users(): StreamedResponse
    {
        return response()->stream(function () {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM for Excel
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['ID', 'Имя', 'Email', 'Пол', 'Айдол', 'Рейтинг', 'Дата регистрации', 'Заблокирован'], ';');

            User::select(['id', 'name', 'email', 'gender', 'is_idol', 'rating', 'created_at', 'is_banned'])
                ->chunkById(500, function ($users) use ($handle) {
                    foreach ($users as $u) {
                        $row = [
                            $u->id,
                            $u->name,
                            $u->email,
                            $u->gender ?? '',
                            $u->is_idol ? 'Да' : 'Нет',
                            $u->rating ?? '',
                            $u->created_at?->format('d.m.Y H:i') ?? '',
                            $u->is_banned ? 'Да' : 'Нет',
                        ];
                        fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], $row), ';');
                    }
                });

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="users.csv"',
        ]);
    }

    public function applications(): StreamedResponse
    {
        return response()->stream(function () {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['ID', 'Имя пользователя', 'Email', 'Статус', 'Дата заявки', 'Дата рассмотрения'], ';');

            IdolApplication::with('user')->chunkById(500, function ($apps) use ($handle) {
                foreach ($apps as $app) {
                    $row = [
                        $app->id,
                        $app->user?->name ?? '',
                        $app->user?->email ?? '',
                        $app->status,
                        $app->created_at?->format('d.m.Y H:i') ?? '',
                        $app->reviewed_at?->format('d.m.Y H:i') ?? '',
                    ];
                    fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], $row), ';');
                }
            });

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="applications.csv"',
        ]);
    }

    public function orders(): StreamedResponse
    {
        return response()->stream(function () {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['ID', 'Клиент', 'Email клиента', 'Айдол', 'Email айдола', 'Статус', 'Сумма (₽)', 'Создан', 'Завершен'], ';');

            Order::with(['customer', 'idol', 'items.service'])
                ->chunkByIdDesc(500, function ($orders) use ($handle) {
                    foreach ($orders as $order) {
                        $row = [
                            $order->id,
                            $order->customer?->name ?? '—',
                            $order->customer?->email ?? '—',
                            $order->idol?->name ?? '—',
                            $order->idol?->email ?? '—',
                            $order->status?->value ?? (string) $order->status,
                            number_format((float) $order->total_price, 2, '.', ''),
                            $order->created_at?->format('d.m.Y H:i') ?? '',
                            $order->completed_at?->format('d.m.Y H:i') ?? '',
                        ];
                        fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], $row), ';');
                    }
                });

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="orders.csv"',
        ]);
    }

    public function transactions(): StreamedResponse
    {
        return response()->stream(function () {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['ID', 'Пользователь', 'Email', 'Тип', 'Сумма (₽)', 'Баланс до', 'Баланс после', 'Статус', 'Описание', 'Дата'], ';');

            WalletTransaction::with('user')
                ->chunkByIdDesc(500, function ($transactions) use ($handle) {
                    foreach ($transactions as $tx) {
                        $row = [
                            $tx->id,
                            $tx->user?->name ?? '—',
                            $tx->user?->email ?? '—',
                            $tx->type?->value ?? $tx->type,
                            $tx->amount,
                            $tx->balance_before,
                            $tx->balance_after,
                            $tx->status?->value ?? $tx->status,
                            $tx->description ?? '',
                            $tx->created_at?->format('d.m.Y H:i') ?? '',
                        ];
                        fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], $row), ';');
                    }
                });

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="transactions.csv"',
        ]);
    }

    public function logs(): StreamedResponse
    {
        return response()->stream(function () {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['ID', 'Администратор', 'Email админа', 'Действие', 'Тип сущности', 'ID сущности', 'Детали', 'Дата'], ';');

            AdminLog::with('admin')
                ->chunkByIdDesc(500, function ($logs) use ($handle) {
                    foreach ($logs as $log) {
                        $row = [
                            $log->id,
                            $log->admin?->name ?? '—',
                            $log->admin?->email ?? '—',
                            $log->action,
                            $log->target_type ?? '',
                            $log->target_id ?? '',
                            $log->details ? json_encode($log->details, JSON_UNESCAPED_UNICODE) : '',
                            $log->created_at?->format('d.m.Y H:i') ?? '',
                        ];
                        fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], $row), ';');
                    }
                });

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="admin_logs.csv"',
        ]);
    }

    public function reports(): StreamedResponse
    {
        return response()->stream(function () {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, ['ID', 'Заявитель', 'На кого жалоба', 'Причина', 'Описание', 'Статус', 'Комментарий админа', 'Администратор', 'Дата создания', 'Дата рассмотрения'], ';');

            UserReport::with(['reporter', 'reported', 'reviewer'])
                ->chunkByIdDesc(500, function ($reports) use ($handle) {
                    foreach ($reports as $report) {
                        $row = [
                            $report->id,
                            $report->reporter?->name ?? '—',
                            $report->reported?->name ?? '—',
                            $report->reason,
                            $report->details ?? '',
                            $report->status,
                            $report->admin_note ?? '',
                            $report->reviewer?->name ?? '—',
                            $report->created_at?->format('d.m.Y H:i') ?? '',
                            $report->reviewed_at?->format('d.m.Y H:i') ?? '',
                        ];
                        fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], $row), ';');
                    }
                });

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="user_reports.csv"',
        ]);
    }

    public function kudir(Request $request, KudirReportService $kudirService): StreamedResponse
    {
        $year = (int) $request->integer('year', now()->year);
        if ($year < 2020 || $year > now()->year + 1) {
            $year = now()->year;
        }

        $report = $kudirService->buildYearlyReport($year);

        return response()->stream(function () use ($report, $year) {
            $handle = fopen('php://output', 'w');
            fwrite($handle, "\xEF\xBB\xBF");

            // Блок 1: Итоги нарастающим итогом (УСН Доходы 6%, ИП без сотрудников)
            fputcsv($handle, [
                "КУДиР (УСН 6%, ИП без сотрудников) — Итоги за {$year} год",
            ], ';');
            fputcsv($handle, [
                'Отчётный период',
                'Диапазон дат',
                'Операций',
                'Доходы точные (₽, коп.)',
                'Доходы для КУДиР (полные ₽)',
                'Взносы точные (₽, коп.)',
                'Взносы для КУДиР (полные ₽)',
                'Исчисленный налог 6% (₽)',
                'Уменьшение на взносы (₽)',
                'Налог нарастающим итогом (₽)',
                'К доплате за период (₽)',
            ], ';');

            foreach ($report['periods'] as $p) {
                fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], [
                    $p['label'],
                    $p['period_range'],
                    $p['entries_count'],
                    number_format((float) $p['income_exact'], 2, '.', ''),
                    $p['income_rounded'],
                    number_format((float) $p['contributions_exact'], 2, '.', ''),
                    $p['contributions_rounded'],
                    $p['tax_calculated'],
                    $p['tax_deduction'],
                    $p['tax_payable_cumulative'],
                    $p['advance_to_pay'],
                ]), ';');
            }

            fputcsv($handle, [], ';');
            fputcsv($handle, ['Раздел I. Доходы платформы (первичные операции с копейками)'], ';');
            fputcsv($handle, ['№ п/п', 'Дата', 'Квартал', 'Номер документа', 'Источник', 'Содержание операции', 'Доход (₽)'], ';');

            foreach ($report['entries'] as $entry) {
                fputcsv($handle, array_map([$this, 'sanitizeCsvCell'], [
                    $entry['row_number'],
                    $entry['date_formatted'],
                    $entry['quarter'],
                    $entry['document_number'],
                    $entry['source_type'],
                    $entry['description'],
                    number_format((float) $entry['amount'], 2, '.', ''),
                ]), ';');
            }

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"kudir_{$year}.csv\"",
        ]);
    }

    private function sanitizeCsvCell(mixed $value): mixed
    {
        if (is_string($value) && strlen($value) > 0 && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"])) {
            return "'".$value;
        }

        return $value;
    }
}
