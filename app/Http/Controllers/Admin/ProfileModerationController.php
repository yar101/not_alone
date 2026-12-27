<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ProfileChangeRequest;
use App\Services\ProfileModerationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class ProfileModerationController extends Controller
{
    public function index(Request $request): Response
    {
        $status = $request->input('status', 'pending');
        $search = trim((string) $request->input('search', ''));

        $query = ProfileChangeRequest::with([
            'user:id,name,email,avatar_path,about,voice_path,is_idol',
            'pendingAvatar',
            'reviewer:id,name',
        ])->orderByDesc('updated_at');

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if ($search !== '') {
            $query->whereHas('user', fn ($q) => $q
                ->where('name', 'ilike', "%{$search}%")
                ->orWhere('email', 'ilike', "%{$search}%"));
        }

        $items = $query->paginate(25)->withQueryString()->through(fn (ProfileChangeRequest $r) => [
            'id' => $r->id,
            'user' => [
                'id' => $r->user?->id,
                'name' => $r->user?->name ?? 'Удалён',
                'email' => $r->user?->email,
                'avatar_url' => $r->user?->avatar_url,
                'is_idol' => (bool) $r->user?->is_idol,
            ],
            'changed_fields' => $r->changed_fields ?? [],
            'status' => $r->status,
            'reviewer_name' => $r->reviewer?->name,
            'admin_comment' => $r->admin_comment,
            'created_at' => $r->created_at?->format('d.m.Y H:i'),
            'reviewed_at' => $r->reviewed_at?->format('d.m.Y H:i'),
        ]);

        $rawCounts = ProfileChangeRequest::query()
            ->selectRaw('status, count(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        return Inertia::render('Admin/ProfileModeration/Index', [
            'items' => $items,
            'filters' => [
                'status' => $status,
                'search' => $search,
            ],
            'counts' => [
                'pending' => (int) ($rawCounts['pending'] ?? 0),
                'has_remarks' => (int) ($rawCounts['has_remarks'] ?? 0),
                'approved' => (int) ($rawCounts['approved'] ?? 0),
                'rejected' => (int) ($rawCounts['rejected'] ?? 0),
                'all' => (int) $rawCounts->sum(),
            ],
        ]);
    }

    public function show(ProfileChangeRequest $changeRequest): Response
    {
        $changeRequest->load(['user:id,name,email,avatar_path,about,voice_path,is_idol', 'pendingAvatar', 'reviewer:id,name']);
        $user = $changeRequest->user;
        $changed = $changeRequest->changed_fields ?? [];
        $flagged = $changeRequest->flagged_fields ?? [];
        $comments = $changeRequest->field_comments ?? [];

        $fields = [];
        if (in_array('about', $changed, true)) {
            $fields['about'] = [
                'label' => 'О себе',
                'current' => $user?->about,
                'pending' => $changeRequest->pending_about,
                'flagged' => in_array('about', $flagged, true),
                'admin_comment' => $comments['about'] ?? null,
            ];
        }
        if (in_array('voice', $changed, true)) {
            $fields['voice'] = [
                'label' => 'Аудиозапись',
                'current' => $user?->voice_path ? Storage::url($user->voice_path) : null,
                'pending' => $changeRequest->pending_voice_path ? Storage::url($changeRequest->pending_voice_path) : null,
                'flagged' => in_array('voice', $flagged, true),
                'admin_comment' => $comments['voice'] ?? null,
            ];
        }
        if (in_array('avatar', $changed, true)) {
            $fields['avatar'] = [
                'label' => 'Аватарка',
                'current' => $user?->avatar_url,
                'pending' => $changeRequest->pendingAvatar?->url,
                'flagged' => in_array('avatar', $flagged, true),
                'admin_comment' => $comments['avatar'] ?? null,
            ];
        }

        return Inertia::render('Admin/ProfileModeration/Show', [
            'requestItem' => [
                'id' => $changeRequest->id,
                'status' => $changeRequest->status,
                'admin_comment' => $changeRequest->admin_comment,
                'created_at' => $changeRequest->created_at?->format('d.m.Y H:i'),
                'reviewed_at' => $changeRequest->reviewed_at?->format('d.m.Y H:i'),
                'reviewer_name' => $changeRequest->reviewer?->name,
                'user' => [
                    'id' => $user?->id,
                    'name' => $user?->name ?? 'Удалён',
                    'email' => $user?->email,
                    'avatar_url' => $user?->avatar_url,
                    'is_idol' => (bool) $user?->is_idol,
                ],
                'fields' => $fields,
            ],
        ]);
    }

    public function decide(Request $request, ProfileChangeRequest $changeRequest, ProfileModerationService $service): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required_without:field_decisions', 'nullable', 'in:approved,has_remarks,rejected'],
            'field_decisions' => ['nullable', 'array'],
            'field_decisions.about' => ['nullable', 'in:approved,has_remarks,rejected'],
            'field_decisions.voice' => ['nullable', 'in:approved,rejected'],
            'field_decisions.avatar' => ['nullable', 'in:approved,rejected'],
            'flagged_fields' => ['nullable', 'array'],
            'flagged_fields.*' => ['string', 'in:about,voice,avatar'],
            'field_comments' => ['nullable', 'array'],
            'field_comments.*' => ['nullable', 'string', 'max:500'],
            'admin_comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $ok = $service->decide(
            $changeRequest,
            (int) auth('admin')->id(),
            $data['decision'] ?? null,
            $data['flagged_fields'] ?? [],
            $data['field_comments'] ?? [],
            $data['admin_comment'] ?? null,
            $data['field_decisions'] ?? null
        );

        if (! $ok) {
            return back()->withErrors(['decision' => 'Запрос уже обработан.']);
        }

        return redirect()->route('admin.profile-moderation.index')
            ->with('success', 'Решение по модерации профиля сохранено.');
    }
}
