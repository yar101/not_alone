<?php

namespace App\Services;

use App\Events\NewNotification;
use App\Models\ProfileChangeRequest;
use App\Models\User;
use App\Models\UserAvatar;
use App\Notifications\ProfileModerationNotification;
use App\Services\Media\AvatarService;
use App\Traits\SafeBroadcast;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ProfileModerationService
{
    use SafeBroadcast;

    public function __construct(
        private AvatarService $avatarService,
    ) {}

    public function getActiveRequest(User $user): ?ProfileChangeRequest
    {
        return ProfileChangeRequest::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'has_remarks'])
            ->with('pendingAvatar')
            ->latest('id')
            ->first();
    }

    public function submitAboutChange(User $user, ?string $about): ?ProfileChangeRequest
    {
        $normalized = $about !== null ? trim($about) : null;
        if ($normalized === '') {
            $normalized = null;
        }

        // Clearing bio completely is always allowed immediately
        if ($normalized === null) {
            $user->update(['about' => null]);
            $this->removeFieldFromActiveRequest($user, 'about');

            return null;
        }

        // Reverting back to already approved bio cancels pending change
        if ($normalized === $user->about) {
            $this->removeFieldFromActiveRequest($user, 'about');

            return null;
        }

        return DB::transaction(function () use ($user, $normalized) {
            $req = $this->lockOrCreateActiveRequest($user);
            $changed = array_values(array_unique([...($req->changed_fields ?? []), 'about']));
            $flagged = array_values(array_diff($req->flagged_fields ?? [], ['about']));
            $comments = $req->field_comments ?? [];
            unset($comments['about']);

            $req->update([
                'changed_fields' => $changed,
                'pending_about' => $normalized,
                'status' => 'pending',
                'flagged_fields' => $flagged,
                'field_comments' => $comments,
            ]);

            return $req->fresh(['pendingAvatar']);
        });
    }

    public function submitVoiceChange(User $user, UploadedFile $file): ProfileChangeRequest
    {
        $disk = config('filesystems.default');
        $ext = $file->getClientOriginalExtension() ?: 'webm';
        $filename = "{$user->id}_".Str::uuid().".{$ext}";
        $path = $file->storeAs('voices', $filename, $disk);

        return DB::transaction(function () use ($user, $path, $disk) {
            $req = $this->lockOrCreateActiveRequest($user);
            if ($req->pending_voice_path && $req->pending_voice_path !== $user->voice_path) {
                Storage::disk($disk)->delete($req->pending_voice_path);
            }

            $changed = array_values(array_unique([...($req->changed_fields ?? []), 'voice']));
            $flagged = array_values(array_diff($req->flagged_fields ?? [], ['voice']));
            $comments = $req->field_comments ?? [];
            unset($comments['voice']);

            $req->update([
                'changed_fields' => $changed,
                'pending_voice_path' => $path,
                'status' => 'pending',
                'flagged_fields' => $flagged,
                'field_comments' => $comments,
            ]);

            return $req->fresh(['pendingAvatar']);
        });
    }

    public function submitAvatarChange(User $user, UploadedFile $file): ProfileChangeRequest
    {
        $newAvatar = $this->avatarService->createPendingAvatar($user, $file);

        return DB::transaction(function () use ($user, $newAvatar) {
            $req = $this->lockOrCreateActiveRequest($user);

            // Clean up superseded unapproved pending avatar
            if ($req->pending_avatar_id && $req->pending_avatar_id !== $newAvatar->id) {
                $oldPending = UserAvatar::find($req->pending_avatar_id);
                if ($oldPending && $oldPending->moderation_status === 'pending') {
                    Storage::disk(config('filesystems.default'))->delete($oldPending->path);
                    $oldPending->delete();
                }
            }

            $changed = array_values(array_unique([...($req->changed_fields ?? []), 'avatar']));
            $flagged = array_values(array_diff($req->flagged_fields ?? [], ['avatar']));
            $comments = $req->field_comments ?? [];
            unset($comments['avatar']);

            $req->update([
                'changed_fields' => $changed,
                'pending_avatar_id' => $newAvatar->id,
                'status' => 'pending',
                'flagged_fields' => $flagged,
                'field_comments' => $comments,
            ]);

            return $req->fresh(['pendingAvatar']);
        });
    }

    /**
     * Get last avatar rejection reason that has not been superseded by a newer avatar upload.
     *
     * @return array{reason: string, reviewed_at: string|null}|null
     */
    public function getLastAvatarRejection(User $user): ?array
    {
        $lastRejected = ProfileChangeRequest::where('user_id', $user->id)
            ->whereNotNull('reviewed_at')
            ->where(function ($q) {
                $q->whereNotNull('field_comments->avatar')
                    ->orWhere(function ($sub) {
                        $sub->where('status', 'rejected')
                            ->whereJsonContains('changed_fields', 'avatar');
                    });
            })
            ->latest('reviewed_at')
            ->first();

        if (! $lastRejected) {
            return null;
        }

        // Hide banner once user uploads a newer pending or approved avatar
        $hasNewerAvatar = UserAvatar::where('user_id', $user->id)
            ->whereIn('moderation_status', ['pending', 'approved'])
            ->where('created_at', '>', $lastRejected->reviewed_at)
            ->exists();

        if ($hasNewerAvatar) {
            return null;
        }

        $reason = trim((string) (($lastRejected->field_comments ?? [])['avatar'] ?? ''));
        if ($reason === '') {
            $reason = trim((string) ($lastRejected->admin_comment ?? ''));
        }
        if ($reason === '') {
            $reason = 'Аватарка не прошла модерацию. Пожалуйста, загрузите другое фото.';
        }

        return [
            'reason' => $reason,
            'reviewed_at' => $lastRejected->reviewed_at?->format('d.m.Y H:i'),
        ];
    }

    /**
     * Resolve a profile change request either with a single bulk decision or independent per-field decisions.
     *
     * Domain invariant: media fields (`avatar`, `voice`) never stay in `has_remarks`.
     * Any `has_remarks` decision on `avatar`/`voice` is automatically treated as `rejected`
     * so unapproved media files are immediately removed from storage and slots are freed.
     *
     * @param  array<string, string>|null  $fieldDecisions
     */
    public function decide(
        ProfileChangeRequest $request,
        int $adminId,
        ?string $decision = null,
        array $flaggedFields = [],
        array $fieldComments = [],
        ?string $adminComment = null,
        ?array $fieldDecisions = null
    ): bool {
        $disk = config('filesystems.default');
        $processed = false;

        DB::transaction(function () use ($request, $adminId, $decision, $flaggedFields, $fieldComments, $adminComment, $fieldDecisions, $disk, &$processed) {
            $locked = ProfileChangeRequest::where('id', $request->id)->lockForUpdate()->with('pendingAvatar')->first();
            if (! $locked || ! in_array($locked->status, ['pending', 'has_remarks'], true)) {
                return;
            }

            $user = User::where('id', $locked->user_id)->lockForUpdate()->first();
            if (! $user) {
                return;
            }

            $changed = array_values($locked->changed_fields ?? []);
            $resolvedDecisions = $this->resolveFieldDecisions($changed, $decision, $flaggedFields, $fieldDecisions);

            $userUpdates = [];
            $remainingChanged = [];
            $newFlagged = [];
            $storedComments = [];
            $notifiedComments = [];

            foreach ($changed as $field) {
                $fieldDecision = $resolvedDecisions[$field] ?? 'rejected';
                $comment = trim((string) ($fieldComments[$field] ?? ''));

                if ($fieldDecision === 'approved') {
                    if ($field === 'about') {
                        $userUpdates['about'] = $locked->pending_about;
                    } elseif ($field === 'voice' && $locked->pending_voice_path) {
                        if ($user->voice_path && $user->voice_path !== $locked->pending_voice_path) {
                            Storage::disk($disk)->delete($user->voice_path);
                        }
                        $userUpdates['voice_path'] = $locked->pending_voice_path;
                    } elseif ($field === 'avatar' && $locked->pendingAvatar) {
                        UserAvatar::where('user_id', $user->id)->update(['is_active' => false]);
                        $locked->pendingAvatar->update([
                            'moderation_status' => 'approved',
                            'is_active' => true,
                        ]);
                        $userUpdates['avatar_path'] = $locked->pendingAvatar->path;
                    }

                    continue;
                }

                if ($fieldDecision === 'has_remarks' && $field === 'about') {
                    $remainingChanged[] = 'about';
                    $newFlagged[] = 'about';
                    if ($comment !== '') {
                        $storedComments['about'] = $comment;
                        $notifiedComments['about'] = $comment;
                    }

                    continue;
                }

                // Rejected (also enforced for `avatar`/`voice` if admin sent `has_remarks`)
                if ($field === 'voice' && $locked->pending_voice_path && $locked->pending_voice_path !== $user->voice_path) {
                    Storage::disk($disk)->delete($locked->pending_voice_path);
                } elseif ($field === 'avatar' && $locked->pendingAvatar && $locked->pendingAvatar->moderation_status === 'pending') {
                    Storage::disk($disk)->delete($locked->pendingAvatar->path);
                    $locked->pendingAvatar->update(['moderation_status' => 'rejected', 'is_active' => false]);
                }

                // Persist explicit rejection marker for avatar so user sees why it was rejected in profile
                if ($comment !== '') {
                    $storedComments[$field] = $comment;
                    $notifiedComments[$field] = $comment;
                } elseif ($field === 'avatar') {
                    $storedComments['avatar'] = trim((string) ($adminComment ?? '')) ?: 'Аватарка не прошла модерацию. Пожалуйста, загрузите другое фото.';
                    $notifiedComments['avatar'] = $storedComments['avatar'];
                }
            }

            if ($userUpdates) {
                $user->update($userUpdates);
            }

            $approvedCount = count(array_filter($resolvedDecisions, fn (string $d) => $d === 'approved'));
            $hasAboutRemarks = in_array('about', $newFlagged, true);

            if ($hasAboutRemarks) {
                $finalStatus = 'has_remarks';
                $notifyDecision = 'has_remarks';
            } elseif ($approvedCount > 0) {
                $finalStatus = 'approved';
                $notifyDecision = 'approved';
            } else {
                $finalStatus = 'rejected';
                $notifyDecision = 'rejected';
            }

            $updatePayload = [
                'status' => $finalStatus,
                'flagged_fields' => $newFlagged,
                'field_comments' => $storedComments,
                'reviewed_by' => $adminId,
                'reviewed_at' => now(),
                'admin_comment' => $adminComment,
            ];

            // Clear decided media pointers when `about` stays open with remarks
            if ($hasAboutRemarks) {
                $updatePayload['changed_fields'] = $remainingChanged;
                if (($resolvedDecisions['voice'] ?? null) !== null && $resolvedDecisions['voice'] !== 'approved') {
                    $updatePayload['pending_voice_path'] = null;
                }
                if (($resolvedDecisions['avatar'] ?? null) !== null && $resolvedDecisions['avatar'] !== 'approved') {
                    $updatePayload['pending_avatar_id'] = null;
                }
            }

            $locked->update($updatePayload);

            AdminLogService::log(
                $adminId,
                'moderate_profile_change',
                'profile_change_request',
                $locked->id,
                [
                    'user_id' => $user->id,
                    'decision' => $finalStatus,
                    'field_decisions' => $resolvedDecisions,
                    'fields' => $changed,
                    'admin_comment' => $adminComment,
                ]
            );

            $processed = true;

            DB::afterCommit(function () use ($user, $notifyDecision, $adminComment, $notifiedComments) {
                $user->notify(new ProfileModerationNotification($notifyDecision, $adminComment, $notifiedComments));
                $this->safeBroadcast(new NewNotification('private', $user->id));
            });
        });

        return $processed;
    }

    /**
     * Normalize bulk or per-field decisions and enforce binary decisions for media fields.
     *
     * @param  list<string>  $changed
     * @param  list<string>  $flaggedFields
     * @param  array<string, string>|null  $fieldDecisions
     * @return array<string, 'approved'|'has_remarks'|'rejected'>
     */
    private function resolveFieldDecisions(
        array $changed,
        ?string $bulkDecision,
        array $flaggedFields,
        ?array $fieldDecisions
    ): array {
        $resolved = [];

        foreach ($changed as $field) {
            if (is_array($fieldDecisions) && isset($fieldDecisions[$field])) {
                $d = $fieldDecisions[$field];
            } elseif ($bulkDecision === 'approved') {
                $d = 'approved';
            } elseif ($bulkDecision === 'has_remarks') {
                $d = in_array($field, $flaggedFields, true) || empty($flaggedFields)
                    ? 'has_remarks'
                    : 'approved';
            } else {
                $d = 'rejected';
            }

            // Media fields cannot stay in `has_remarks`: coerce to immediate `rejected`
            if ($d === 'has_remarks' && in_array($field, ['avatar', 'voice'], true)) {
                $d = 'rejected';
            }

            $resolved[$field] = in_array($d, ['approved', 'has_remarks', 'rejected'], true) ? $d : 'rejected';
        }

        return $resolved;
    }

    public function removeFieldFromActiveRequest(User $user, string $field): void
    {
        $req = ProfileChangeRequest::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'has_remarks'])
            ->latest('id')
            ->first();

        if (! $req) {
            return;
        }

        $changed = array_values(array_diff($req->changed_fields ?? [], [$field]));
        $updates = ['changed_fields' => $changed];

        if ($field === 'about') {
            $updates['pending_about'] = null;
        } elseif ($field === 'voice') {
            if ($req->pending_voice_path && $req->pending_voice_path !== $user->voice_path) {
                Storage::disk(config('filesystems.default'))->delete($req->pending_voice_path);
            }
            $updates['pending_voice_path'] = null;
        } elseif ($field === 'avatar') {
            if ($req->pending_avatar_id) {
                $av = UserAvatar::find($req->pending_avatar_id);
                if ($av && $av->moderation_status === 'pending') {
                    Storage::disk(config('filesystems.default'))->delete($av->path);
                    $av->delete();
                }
            }
            $updates['pending_avatar_id'] = null;
        }

        if (empty($changed)) {
            $req->delete();
        } else {
            $req->update($updates);
        }
    }

    private function lockOrCreateActiveRequest(User $user): ProfileChangeRequest
    {
        $existing = ProfileChangeRequest::where('user_id', $user->id)
            ->whereIn('status', ['pending', 'has_remarks'])
            ->lockForUpdate()
            ->latest('id')
            ->first();

        if ($existing) {
            return $existing;
        }

        return ProfileChangeRequest::create([
            'user_id' => $user->id,
            'changed_fields' => [],
            'status' => 'pending',
            'flagged_fields' => [],
            'field_comments' => [],
        ]);
    }
}
