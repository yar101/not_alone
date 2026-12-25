<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlockedRegistryAccessLog;
use App\Models\BlockedRegistryEntry;
use App\Services\BlockedRegistryService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class BlockedRegistryController extends Controller
{
    public function index(Request $request, BlockedRegistryService $service): Response
    {
        $search = trim((string) $request->input('search', ''));
        $tab = $request->input('tab', 'entries') === 'logs' ? 'logs' : 'entries';
        $adminId = auth('admin')->id();

        $entriesQuery = BlockedRegistryEntry::query()
            ->with(['createdByAdmin:id,name'])
            ->orderByDesc('blocked_at');

        if ($search !== '') {
            $possibleHash = $service->hashIdentifier($search);
            $entriesQuery->where(function ($q) use ($search, $possibleHash) {
                $q->where('nickname', 'like', "%{$search}%")
                    ->orWhere('rule_reference', 'like', "%{$search}%")
                    ->orWhere('ip_address', 'like', "%{$search}%")
                    ->orWhere('email_hash', $possibleHash)
                    ->orWhere('phone_hash', $possibleHash)
                    ->orWhere('email_hash', $search)
                    ->orWhere('phone_hash', $search);
            });
        }

        $entries = $entriesQuery->paginate(25, ['*'], 'entries_page')->withQueryString()
            ->through(fn (BlockedRegistryEntry $e) => [
                'id' => $e->id,
                'user_id' => $e->user_id,
                'nickname' => $e->nickname,
                'email_hash_preview' => mb_substr($e->email_hash, 0, 12).'…',
                'phone_hash_preview' => $e->phone_hash ? mb_substr($e->phone_hash, 0, 12).'…' : null,
                'ip_address' => $e->ip_address,
                'device_fingerprint_preview' => $e->device_fingerprint ? mb_substr($e->device_fingerprint, 0, 12).'…' : null,
                'rule_reference' => $e->rule_reference,
                'blocked_at' => $e->blocked_at?->toIso8601String(),
                'expires_at' => $e->expires_at?->toIso8601String(),
                'admin_name' => $e->createdByAdmin?->name,
            ]);

        $logs = BlockedRegistryAccessLog::query()
            ->with(['admin:id,name'])
            ->orderByDesc('created_at')
            ->paginate(40, ['*'], 'logs_page')
            ->withQueryString()
            ->through(fn (BlockedRegistryAccessLog $log) => [
                'id' => $log->id,
                'admin_name' => $log->admin?->name ?? 'Система',
                'entry_id' => $log->entry_id,
                'action' => $log->action,
                'ip_address' => $log->ip_address,
                'user_agent' => $log->user_agent,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);

        if (! $request->header('X-Inertia-Partial-Data')) {
            $service->logAccess($search !== '' ? 'search' : 'view', $adminId, null, $request);
        }

        return Inertia::render('Admin/BlockedRegistry/Index', [
            'entries' => $entries,
            'logs' => $logs,
            'filters' => [
                'search' => $search,
                'tab' => $tab,
            ],
            'stats' => [
                'active_count' => BlockedRegistryEntry::where('expires_at', '>', now())->count(),
                'total_logs' => BlockedRegistryAccessLog::count(),
            ],
        ]);
    }
}
