<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminLog;
use App\Models\KudirContribution;
use App\Services\KudirReportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class KudirController extends Controller
{
    public function __construct(
        protected KudirReportService $kudirService
    ) {}

    public function index(Request $request): Response
    {
        $year = (int) $request->integer('year', now()->year);
        if ($year < 2020 || $year > now()->year + 1) {
            $year = now()->year;
        }

        $report = $this->kudirService->buildYearlyReport($year);

        return Inertia::render('Admin/Kudir/Index', [
            'report' => $report,
        ]);
    }

    public function storeContribution(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'paid_at' => ['required', 'date'],
            'amount' => ['required', 'numeric', 'min:0.01', 'max:10000000'],
            'type' => ['required', 'string', 'in:fixed_ip,one_percent,other'],
            'document_number' => ['nullable', 'string', 'max:100'],
            'description' => ['required', 'string', 'max:255'],
        ], [
            'paid_at.required' => 'Укажите дату уплаты взноса.',
            'amount.required' => 'Укажите сумму взноса.',
            'amount.min' => 'Сумма взноса должна быть больше 0.',
            'description.required' => 'Укажите назначение платежа.',
        ]);

        $admin = auth('admin')->user();

        $contribution = KudirContribution::create([
            'paid_at' => $validated['paid_at'],
            'amount' => round((float) $validated['amount'], 2),
            'type' => $validated['type'],
            'document_number' => $validated['document_number'] ?: null,
            'description' => trim($validated['description']),
            'admin_id' => $admin?->id,
        ]);

        AdminLog::create([
            'admin_id' => $admin?->id,
            'action' => 'kudir_contribution_created',
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'target_type' => KudirContribution::class,
            'target_id' => $contribution->id,
            'details' => [
                'paid_at' => $contribution->paid_at->format('Y-m-d'),
                'amount' => (float) $contribution->amount,
                'type' => $contribution->type,
            ],
            'created_at' => now(),
        ]);

        return back()->with('success', 'Страховой взнос добавлен в КУДиР.');
    }

    public function destroyContribution(KudirContribution $contribution): RedirectResponse
    {
        $admin = auth('admin')->user();
        $details = [
            'paid_at' => $contribution->paid_at?->format('Y-m-d'),
            'amount' => (float) $contribution->amount,
            'type' => $contribution->type,
        ];
        $id = $contribution->id;

        $contribution->delete();

        AdminLog::create([
            'admin_id' => $admin?->id,
            'action' => 'kudir_contribution_deleted',
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'target_type' => KudirContribution::class,
            'target_id' => $id,
            'details' => $details,
            'created_at' => now(),
        ]);

        return back()->with('success', 'Запись о страховом взносе удалена.');
    }
}
