<?php

namespace App\Http\Controllers\Admin;

use App\Events\NewNotification;
use App\Http\Controllers\Controller;
use App\Models\ReviewDispute;
use App\Notifications\ReviewDisputeApprovedNotification;
use App\Notifications\ReviewDisputeRejectedNotification;
use App\Services\AdminLogService;
use App\Services\IdolRatingService;
use App\Traits\SafeBroadcast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ReviewDisputeController extends Controller
{
    use SafeBroadcast;

    public function index(Request $request): Response
    {
        $statusFilter = $request->get('status', 'pending');
        $search = $request->get('search', '');

        $query = ReviewDispute::with([
            'review.reviewer:id,name,avatar_path,deleted_at',
            'idol:id,name,avatar_path,deleted_at',
        ])->latest('created_at');

        if ($statusFilter !== 'all') {
            $query->where('status', $statusFilter);
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->whereHas('idol', fn ($iq) => $iq->where('name', 'ilike', "%{$search}%")->orWhere('email', 'ilike', "%{$search}%"))
                    ->orWhereHas('review.reviewer', fn ($rq) => $rq->where('name', 'ilike', "%{$search}%")->orWhere('email', 'ilike', "%{$search}%"))
                    ->orWhere('reason', 'ilike', "%{$search}%");
            });
        }

        $disputes = $query->latest('id')->cursorPaginate(20)->withQueryString()->through(fn (ReviewDispute $d) => $this->format($d));

        $rawCounts = ReviewDispute::query()
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        $pendingCount = (int) ($rawCounts['pending'] ?? 0);
        $approvedCount = (int) ($rawCounts['approved'] ?? 0);
        $rejectedCount = (int) ($rawCounts['rejected'] ?? 0);

        return Inertia::render('Admin/ReviewDisputes/Index', [
            'disputes' => $disputes,
            'status_filter' => $statusFilter,
            'search' => $search,
            'counts' => [
                'all' => $pendingCount + $approvedCount + $rejectedCount,
                'pending' => $pendingCount,
                'approved' => $approvedCount,
                'rejected' => $rejectedCount,
            ],
        ]);
    }

    public function resolve(Request $request, ReviewDispute $reviewDispute): RedirectResponse
    {
        $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'admin_note' => ['nullable', 'string', 'max:2000'],
        ]);

        $adminId = auth('admin')->id();
        $resolved = $this->resolveSingle($reviewDispute, $request->decision, $request->admin_note, $adminId);

        if (! $resolved) {
            return back()->withErrors(['dispute' => 'Жалоба уже рассмотрена.']);
        }

        return back();
    }

    public function bulkResolve(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer', 'exists:review_disputes,id'],
            'decision' => ['required', 'in:approved,rejected'],
            'admin_note' => ['required', 'string', 'max:2000'],
        ]);

        $adminId = auth('admin')->id();
        $disputes = ReviewDispute::whereIn('id', array_unique($data['ids']))->get();
        $processed = 0;

        foreach ($disputes as $dispute) {
            if ($this->resolveSingle($dispute, $data['decision'], $data['admin_note'], $adminId)) {
                $processed++;
            }
        }

        AdminLogService::log(
            $adminId,
            'bulk_resolve_review_disputes',
            'review_dispute',
            null,
            [
                'decision' => $data['decision'],
                'count' => $processed,
                'ids' => $data['ids'],
                'note' => $data['admin_note'],
            ]
        );

        $verb = $data['decision'] === 'approved' ? 'одобрено' : 'отклонено';

        return back()->with('success', "Массово {$verb} жалоб: {$processed}.");
    }

    private function resolveSingle(ReviewDispute $reviewDispute, string $decision, ?string $adminNote, ?int $adminId): bool
    {
        $alreadyResolved = false;

        DB::transaction(function () use ($reviewDispute, $decision, $adminNote, $adminId, &$alreadyResolved) {
            $lockedDispute = ReviewDispute::where('id', $reviewDispute->id)->lockForUpdate()->first();
            if (! $lockedDispute || $lockedDispute->status !== 'pending') {
                $alreadyResolved = true;

                return;
            }

            $lockedDispute->update([
                'status' => $decision,
                'admin_note' => $adminNote,
                'resolved_at' => now(),
            ]);

            $idol = $lockedDispute->idol;

            if ($decision === 'approved') {
                $review = $lockedDispute->review;
                $review?->update(['is_hidden' => true]);

                if ($idol && $review) {
                    $baseDelta = (float) match ((int) $review->rating) {
                        5 => \App\Models\PlatformSetting::get('rating_delta_review_5star', 0.8),
                        4 => \App\Models\PlatformSetting::get('rating_delta_review_4star', 0.4),
                        3 => \App\Models\PlatformSetting::get('rating_delta_review_3star', 0.0),
                        2 => \App\Models\PlatformSetting::get('rating_delta_review_2star', -0.5),
                        1 => \App\Models\PlatformSetting::get('rating_delta_review_1star', -1.2),
                        default => 0.0,
                    };

                    $reversalDelta = -$baseDelta;
                    if ($reversalDelta != 0.0) {
                        IdolRatingService::adjust(
                            $idol,
                            'review_dispute_approved',
                            customDelta: $reversalDelta,
                            note: "Откат рейтинга за отзыв #{$review->id} ({$review->rating}★) по спору #{$lockedDispute->id}"
                        );
                        $idol->refresh();
                        app(\App\Services\AvatarFrames\AchievementService::class)->evaluateUser($idol);
                    }
                }
            }

            AdminLogService::log(
                $adminId,
                'resolve_review_dispute',
                'review_dispute',
                $lockedDispute->id,
                [
                    'decision' => $decision,
                    'review_id' => $lockedDispute->review_id,
                    'note' => $adminNote,
                ]
            );

            DB::afterCommit(function () use ($idol, $decision, $adminNote) {
                if ($idol) {
                    if ($decision === 'approved') {
                        $idol->notify(new ReviewDisputeApprovedNotification($adminNote));
                    } else {
                        $idol->notify(new ReviewDisputeRejectedNotification($adminNote));
                    }

                    $this->safeBroadcast(new NewNotification('private', $idol->id));
                }
            });
        });

        return ! $alreadyResolved;
    }

    private function format(ReviewDispute $d): array
    {
        return [
            'id' => $d->id,
            'reason' => $d->reason,
            'status' => $d->status,
            'admin_note' => $d->admin_note,
            'created_at' => $d->created_at->format('d.m.Y H:i'),
            'resolved_at' => $d->resolved_at?->format('d.m.Y H:i'),
            'idol' => [
                'id' => $d->idol?->id,
                'name' => $d->idol?->name ?? 'Удаленный пользователь',
                'avatar' => $d->idol?->avatar_url,
                'is_deleted' => (bool) $d->idol?->trashed(),
            ],
            'review' => [
                'id' => $d->review?->id,
                'rating' => $d->review?->rating,
                'text' => $d->review?->text,
                'reviewer' => [
                    'id' => $d->review?->reviewer?->id,
                    'name' => $d->review?->reviewer?->name ?? 'Удаленный пользователь',
                    'avatar' => $d->review?->reviewer?->avatar_url,
                    'is_deleted' => (bool) $d->review?->reviewer?->trashed(),
                ],
            ],
        ];
    }
}
