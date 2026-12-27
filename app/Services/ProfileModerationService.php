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

    public function decide(
        ProfileChangeRequest $request,
        int $adminId,
        string $decision,
        array $flaggedFields = [],
        array $fieldComments = [],
        ?string $adminComment = null
    ): bool {
        $disk = config('filesystems.default');
        $processed = false;

        DB::transaction(function () use ($request, $adminId, $decision, $flaggedFields, $fieldComments, $adminComment, $disk, &$processed) {
            $locked = ProfileChangeRequest::where('id', $request->id)->lockForUpdate()->with('pendingAvatar')->first();
            if (! $locked || ! in_array($locked->status, ['pending', 'has_remarks'], true)) {
                return;
            }

            $user = User::where('id', $locked->user_id)->lockForUpdate()->first();
            if (! $user) {
                return;
            }

            $changed = $locked->changed_fields ?? [];
            $notifiedFieldComments = [];

            if ($decision === 'approved') {
                $updates = [];

                if (in_array('about', $changed, true)) {
                    $updates['about'] = $locked->pending_about;
                }

                if (in_array('voice', $changed, true) && $locked->pending_voice_path) {
                    if ($user->voice_path && $user->voice_path !== $locked->pending_voice_path) {
                        Storage::disk($disk)->delete($user->voice_path);
                    }
                    $updates['voice_path'] = $locked->pending_voice_path;
                }

                if (in_array('avatar', $changed, true) && $locked->pendingAvatar) {
                    UserAvatar::where('user_id', $user->id)->update(['is_active' => false]);
                    $locked->pendingAvatar->update([
                        'moderation_status' => 'approved',
                        'is_active' => true,
                    ]);
                    $updates['avatar_path'] = $locked->pendingAvatar->path;
                }

                if ($updates) {
                    $user->update($updates);
                }

                $locked->update([
                    'status' => 'approved',
                    'flagged_fields' => [],
                    'field_comments' => [],
                    'reviewed_by' => $adminId,
                    'reviewed_at' => now(),
                    'admin_comment' => $adminComment,
                ]);
            } elseif ($decision === 'has_remarks') {
                $validFlagged = array_values(array_intersect($flaggedFields, $changed));
                $validComments = array_intersect_key($fieldComments, array_flip($validFlagged));

                $locked->update([
                    'status' => 'has_remarks',
                    'flagged_fields' => $validFlagged,
                    'field_comments' => $validComments,
                    'reviewed_by' => $adminId,
                    'reviewed_at' => now(),
                    'admin_comment' => $adminComment,
                ]);
                $notifiedFieldComments = $validComments;
            } else {
                // rejected: remove unapproved pending media files without touching live profile
                if (in_array('voice', $changed, true) && $locked->pending_voice_path && $locked->pending_voice_path !== $user->voice_path) {
                    Storage::disk($disk)->delete($locked->pending_voice_path);
                }
                if (in_array('avatar', $changed, true) && $locked->pendingAvatar && $locked->pendingAvatar->moderation_status === 'pending') {
                    Storage::disk($disk)->delete($locked->pendingAvatar->path);
                    $locked->pendingAvatar->update(['moderation_status' => 'rejected', 'is_active' => false]);
                }

                $filteredComments = array_filter(
                    $fieldComments,
                    fn ($v) => is_string($v) && trim($v) !== ''
                );

                $locked->update([
                    'status' => 'rejected',
                    'flagged_fields' => [],
                    'field_comments' => $filteredComments,
                    'reviewed_by' => $adminId,
                    'reviewed_at' => now(),
                    'admin_comment' => $adminComment,
                ]);
                $notifiedFieldComments = $filteredComments;
            }

            AdminLogService::log(
                $adminId,
                'moderate_profile_change',
                'profile_change_request',
                $locked->id,
                [
                    'user_id' => $user->id,
                    'decision' => $decision,
                    'fields' => $changed,
                    'admin_comment' => $adminComment,
                ]
            );

            $processed = true;

            DB::afterCommit(function () use ($user, $decision, $adminComment, $notifiedFieldComments) {
                $user->notify(new ProfileModerationNotification($decision, $adminComment, $notifiedFieldComments));
                $this->safeBroadcast(new NewNotification('private', $user->id));
            });
        });

        return $processed;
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
