<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BanAppeal;
use App\Notifications\BanAppealResolvedNotification;
use App\Services\AdminLogService;
use App\Services\BlockedRegistryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class BanAppealController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->input('status', 'pending');

        $query = BanAppeal::with(['user:id,name,email,is_banned,ban_reason', 'admin:id,name'])
            ->where('status', '!=', 'awaiting_submission')
            ->orderBy('sla_due_at');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $appeals = $query->paginate(25)->withQueryString()->through(fn (BanAppeal $a) => [
            'id' => $a->id,
            'user' => [
                'id' => $a->user?->id,
                'name' => $a->user?->name ?? 'Удалён',
                'email' => $a->user?->email,
                'is_banned' => (bool) $a->user?->is_banned,
            ],
            'rule_reference' => $a->rule_reference,
            'reason_text' => $a->reason_text,
            'status' => $a->status,
            'submitted_at' => $a->submitted_at?->format('d.m.Y H:i'),
            'sla_due_at' => $a->sla_due_at?->format('d.m.Y'),
            'is_overdue' => $a->status === 'pending' && $a->sla_due_at?->isPast(),
            'admin_name' => $a->admin?->name,
            'admin_comment' => $a->admin_comment,
            'resolved_at' => $a->resolved_at?->format('d.m.Y H:i'),
        ]);

        $rawCounts = BanAppeal::where('status', '!=', 'awaiting_submission')
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        return Inertia::render('Admin/Appeals/Index', [
            'appeals' => $appeals,
            'status_filter' => $status,
            'counts' => [
                'pending' => (int) ($rawCounts['pending'] ?? 0),
                'approved' => (int) ($rawCounts['approved'] ?? 0),
                'rejected' => (int) ($rawCounts['rejected'] ?? 0),
                'all' => (int) $rawCounts->sum(),
            ],
        ]);
    }

    public function resolve(Request $request, BanAppeal $appeal, BlockedRegistryService $registry): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'admin_comment' => ['required', 'string', 'max:2000'],
        ]);

        $adminId = (int) auth('admin')->id();
        $already = false;

        DB::transaction(function () use ($appeal, $data, $adminId, $registry, $request, &$already) {
            $locked = BanAppeal::where('id', $appeal->id)->lockForUpdate()->with('user')->first();
            if (! $locked || $locked->status !== 'pending') {
                $already = true;

                return;
            }

            $locked->update([
                'status' => $data['decision'],
                'admin_id' => $adminId,
                'admin_comment' => $data['admin_comment'],
                'resolved_at' => now(),
                'registry_removal_due_at' => $data['decision'] === 'approved'
                    ? now()->addWeekdays(BanAppeal::REGISTRY_REMOVAL_BUSINESS_DAYS)
                    : null,
            ]);

            $user = $locked->user;

            if ($data['decision'] === 'approved' && $user) {
                $user->update([
                    'is_banned' => false,
                    'banned_at' => null,
                    'banned_until' => null,
                    'ban_reason' => null,
                    'banned_by' => null,
                ]);
                $registry->removeByUser($user, $adminId, $request);
            }

            AdminLogService::log(
                $adminId,
                'resolve_ban_appeal',
                'ban_appeal',
                $locked->id,
                ['decision' => $data['decision'], 'user_id' => $user?->id]
            );

            DB::afterCommit(function () use ($user, $data) {
                if ($user) {
                    $user->notify(new BanAppealResolvedNotification($data['decision'], $data['admin_comment']));
                }
            });
        });

        if ($already) {
            return back()->withErrors(['appeal' => 'Апелляция уже рассмотрена.']);
        }

        return back()->with('success', 'Решение по апелляции сохранено.');
    }
}
