<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\ProfileChangeRequest;
use App\Models\User;
use App\Models\UserAvatar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileModerationAndAvatarsTest extends TestCase
{
    use RefreshDatabase;

    public function test_about_edit_waits_for_moderation_while_keeping_live_text(): void
    {
        Notification::fake();

        $admin = Admin::create([
            'name' => 'ProfAdmin',
            'email' => 'prof-admin@example.com',
            'password' => bcrypt('StrongPass123!'),
        ]);
        $user = User::factory()->create(['about' => 'Старое описание']);

        $this->actingAs($user)
            ->patch(route('profile.update.about'), ['about' => 'Новое описание'])
            ->assertRedirect();

        // Live field unchanged until approved
        $this->assertSame('Старое описание', $user->fresh()->about);
        $req = ProfileChangeRequest::where('user_id', $user->id)->where('status', 'pending')->firstOrFail();
        $this->assertSame('Новое описание', $req->pending_about);

        // Admin approves
        $this->actingAs($admin, 'admin')
            ->post(route('admin.profile-moderation.decide', $req), [
                'decision' => 'approved',
                'admin_comment' => 'Ок',
            ])
            ->assertRedirect(route('admin.profile-moderation.index'));

        $this->assertSame('Новое описание', $user->fresh()->about);
        $this->assertSame('approved', $req->fresh()->status);
    }

    public function test_avatar_history_moderation_switch_and_delete(): void
    {
        Storage::fake(config('filesystems.default'));
        Notification::fake();

        $admin = Admin::create([
            'name' => 'AvAdmin',
            'email' => 'av-admin@example.com',
            'password' => bcrypt('StrongPass123!'),
        ]);
        $user = User::factory()->create();

        // First approved avatar in history
        Storage::disk(config('filesystems.default'))->put('avatars/old.jpg', 'old');
        $oldAvatar = UserAvatar::create([
            'user_id' => $user->id,
            'path' => 'avatars/old.jpg',
            'is_active' => true,
            'moderation_status' => 'approved',
            'sort_order' => 1,
        ]);
        $user->update(['avatar_path' => 'avatars/old.jpg']);

        // Upload new avatar -> queued for moderation, old stays active
        $file = UploadedFile::fake()->image('new.jpg', 400, 400);
        $this->actingAs($user)
            ->post(route('profile.update.avatar'), ['avatar' => $file])
            ->assertRedirect();

        $this->assertSame('avatars/old.jpg', $user->fresh()->avatar_path);
        $req = ProfileChangeRequest::where('user_id', $user->id)->firstOrFail();

        // Approve new avatar -> becomes active, old kept in history
        $this->actingAs($admin, 'admin')
            ->post(route('admin.profile-moderation.decide', $req), ['decision' => 'approved'])
            ->assertRedirect();

        $newAvatar = UserAvatar::where('id', $req->pending_avatar_id)->firstOrFail();
        $this->assertSame('approved', $newAvatar->moderation_status);
        $this->assertTrue($newAvatar->is_active);
        $this->assertFalse($oldAvatar->fresh()->is_active);
        $this->assertSame($newAvatar->path, $user->fresh()->avatar_path);

        // Switch back to old avatar
        $this->actingAs($user)
            ->post(route('profile.avatars.activate', $oldAvatar))
            ->assertRedirect()
            ->assertSessionHasNoErrors();
        $this->assertSame('avatars/old.jpg', $user->fresh()->avatar_path);

        // Delete active old avatar -> falls back to approved newAvatar
        $this->actingAs($user)
            ->delete(route('profile.avatars.destroy', $oldAvatar))
            ->assertRedirect();
        $this->assertSame($newAvatar->path, $user->fresh()->avatar_path);
    }
}
