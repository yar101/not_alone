<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BanAppeal;
use App\Models\ContentPack;
use App\Models\ProfileChangeRequest;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceTimeUnit;
use App\Models\User;
use App\Models\UserAvatar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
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
            ->assertRedirect()
            ->assertSessionHas('moderation_submitted');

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
            ->assertRedirect()
            ->assertSessionHas('moderation_submitted');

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

    public function test_avatar_history_filters_out_rejected_and_is_private_to_owner(): void
    {
        $owner = User::factory()->create(['is_profile_public' => true]);
        $viewer = User::factory()->create();

        UserAvatar::create([
            'user_id' => $owner->id,
            'path' => 'avatars/ok.jpg',
            'is_active' => true,
            'moderation_status' => 'approved',
            'sort_order' => 1,
        ]);
        UserAvatar::create([
            'user_id' => $owner->id,
            'path' => 'avatars/pending.jpg',
            'is_active' => false,
            'moderation_status' => 'pending',
            'sort_order' => 2,
        ]);
        UserAvatar::create([
            'user_id' => $owner->id,
            'path' => 'avatars/rejected.jpg',
            'is_active' => false,
            'moderation_status' => 'rejected',
            'sort_order' => 3,
        ]);

        // Owner sees approved + pending only (no rejected)
        $this->actingAs($owner)
            ->get(route('profile.show', $owner))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('avatarHistory', 2)
                ->where('avatarHistory', fn ($items) => collect($items)->pluck('moderation_status')->sort()->values()->all() === ['approved', 'pending'])
            );

        // Other user sees empty avatarHistory
        $this->actingAs($viewer)
            ->get(route('profile.show', $owner))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('avatarHistory', 0));
    }

    public function test_profile_moderation_exposes_pending_avatar_id_and_delete_clears_request(): void
    {
        Storage::fake(config('filesystems.default'));

        $user = User::factory()->create();
        Storage::disk(config('filesystems.default'))->put('avatars/pending-remarks.jpg', 'img');
        $pending = UserAvatar::create([
            'user_id' => $user->id,
            'path' => 'avatars/pending-remarks.jpg',
            'is_active' => false,
            'moderation_status' => 'pending',
            'sort_order' => 1,
        ]);

        $req = ProfileChangeRequest::create([
            'user_id' => $user->id,
            'changed_fields' => ['avatar'],
            'pending_avatar_id' => $pending->id,
            'status' => 'has_remarks',
            'flagged_fields' => ['avatar'],
            'field_comments' => ['avatar' => 'Лицо плохо видно'],
            'admin_comment' => 'Загрузите более чёткое фото',
        ]);

        $this->actingAs($user)
            ->get(route('profile.show', $user))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('profileModeration.pending_avatar_id', $pending->id)
                ->where('profileModeration.status', 'has_remarks')
                ->where('profileModeration.field_comments.avatar', 'Лицо плохо видно')
            );

        $this->actingAs($user)
            ->delete(route('profile.avatars.destroy', $pending))
            ->assertRedirect();

        $this->assertNull(UserAvatar::find($pending->id));
        $this->assertNull(ProfileChangeRequest::find($req->id));
    }

    public function test_independent_field_decisions_and_immediate_media_rejection(): void
    {
        Storage::fake(config('filesystems.default'));
        Notification::fake();

        $admin = Admin::create([
            'name' => 'SplitAdmin',
            'email' => 'split-admin@example.com',
            'password' => bcrypt('StrongPass123!'),
        ]);
        $user = User::factory()->create(['about' => 'Старое описание']);

        Storage::disk(config('filesystems.default'))->put('avatars/bad.jpg', 'bad-img');
        $badAvatar = UserAvatar::create([
            'user_id' => $user->id,
            'path' => 'avatars/bad.jpg',
            'is_active' => false,
            'moderation_status' => 'pending',
            'sort_order' => 1,
        ]);

        $req = ProfileChangeRequest::create([
            'user_id' => $user->id,
            'changed_fields' => ['about', 'avatar'],
            'pending_about' => 'Новое классное описание',
            'pending_avatar_id' => $badAvatar->id,
            'status' => 'pending',
        ]);

        // Approve `about`, reject `avatar` independently
        $this->actingAs($admin, 'admin')
            ->post(route('admin.profile-moderation.decide', $req), [
                'field_decisions' => [
                    'about' => 'approved',
                    'avatar' => 'rejected',
                ],
                'field_comments' => [
                    'avatar' => 'Нарушение правил фото',
                ],
            ])
            ->assertRedirect(route('admin.profile-moderation.index'));

        // `about` is applied, bad avatar file is deleted immediately & marked rejected
        $this->assertSame('Новое классное описание', $user->fresh()->about);
        $this->assertSame('rejected', $badAvatar->fresh()->moderation_status);
        $this->assertFalse(Storage::disk(config('filesystems.default'))->exists('avatars/bad.jpg'));

        // User sees `lastAvatarRejection` banner and NO rejected avatar in history
        $this->actingAs($user)
            ->get(route('profile.show', $user))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('avatarHistory', 0)
                ->where('lastAvatarRejection.reason', 'Нарушение правил фото')
            );

        // Once user uploads a newer pending avatar, banner disappears
        $this->travel(5)->seconds();
        UserAvatar::create([
            'user_id' => $user->id,
            'path' => 'avatars/newer.jpg',
            'is_active' => false,
            'moderation_status' => 'pending',
            'sort_order' => 2,
        ]);
        $this->actingAs($user)
            ->get(route('profile.show', $user))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('lastAvatarRejection', null));
    }

    public function test_bulk_has_remarks_on_avatar_is_coerced_to_rejected(): void
    {
        Storage::fake(config('filesystems.default'));
        Notification::fake();

        $admin = Admin::create([
            'name' => 'CoerceAdmin',
            'email' => 'coerce-admin@example.com',
            'password' => bcrypt('StrongPass123!'),
        ]);
        $user = User::factory()->create();

        Storage::disk(config('filesystems.default'))->put('avatars/flagged.jpg', 'img');
        $pending = UserAvatar::create([
            'user_id' => $user->id,
            'path' => 'avatars/flagged.jpg',
            'is_active' => false,
            'moderation_status' => 'pending',
            'sort_order' => 1,
        ]);

        $req = ProfileChangeRequest::create([
            'user_id' => $user->id,
            'changed_fields' => ['about', 'avatar'],
            'pending_about' => 'Текст с замечанием',
            'pending_avatar_id' => $pending->id,
            'status' => 'pending',
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.profile-moderation.decide', $req), [
                'decision' => 'has_remarks',
                'flagged_fields' => ['about', 'avatar'],
                'field_comments' => [
                    'about' => 'Уберите ссылку',
                    'avatar' => 'Плохое качество',
                ],
            ])
            ->assertRedirect(route('admin.profile-moderation.index'));

        // `avatar` immediately rejected & file removed; only `about` remains in open request
        $this->assertSame('rejected', $pending->fresh()->moderation_status);
        $this->assertFalse(Storage::disk(config('filesystems.default'))->exists('avatars/flagged.jpg'));

        $freshReq = $req->fresh();
        $this->assertSame('has_remarks', $freshReq->status);
        $this->assertSame(['about'], $freshReq->changed_fields);
        $this->assertSame(['about'], $freshReq->flagged_fields);
        $this->assertNull($freshReq->pending_avatar_id);
    }

    public function test_moderation_submitted_flash_for_services_suggestions_packs_and_appeals(): void
    {
        $idol = User::factory()->create(['is_idol' => true]);

        $category = ServiceCategory::create([
            'name' => ['ru' => 'Общение'],
            'is_active' => true,
            'sort_order' => 1,
        ]);
        $timeUnit = ServiceTimeUnit::create([
            'name' => ['ru' => 'час'],
            'is_active' => true,
            'sort_order' => 1,
        ]);

        // Service store
        $this->actingAs($idol)
            ->post(route('profile.services.store'), [
                'name_ru' => 'Новая услуга',
                'category_id' => $category->id,
                'time_unit_id' => $timeUnit->id,
                'price' => 500,
            ])
            ->assertRedirect()
            ->assertSessionHas('moderation_submitted');

        $service = Service::where('user_id', $idol->id)->firstOrFail();

        // Trait & interest suggestions
        $this->actingAs($idol)
            ->post(route('profile.trait-suggestions.store'), ['name' => 'Новая черта'])
            ->assertRedirect()
            ->assertSessionHas('moderation_submitted');

        $this->actingAs($idol)
            ->post(route('profile.interest-suggestions.store'), ['name' => 'Новый интерес'])
            ->assertRedirect()
            ->assertSessionHas('moderation_submitted');

        // Approved service update triggers moderation_submitted
        $service->update(['status' => 'approved']);
        $this->actingAs($idol)
            ->patch(route('profile.services.update', $service), ['name_ru' => 'Обновлённое имя'])
            ->assertRedirect()
            ->assertSessionHas('moderation_submitted');

        // Content pack resubmission after has_remarks triggers moderation_submitted
        $pack = ContentPack::create([
            'user_id' => $idol->id,
            'title' => 'Пак',
            'price' => 300,
            'status' => 'has_remarks',
        ]);
        $this->actingAs($idol)
            ->patch(route('content-packs.update', $pack), [])
            ->assertRedirect()
            ->assertSessionHas('moderation_submitted');

        // Ban appeal submission triggers moderation_submitted
        $plainToken = str_repeat('a', 32);
        BanAppeal::create([
            'user_id' => $idol->id,
            'token_hash' => BanAppeal::hashToken($plainToken),
            'rule_reference' => 'Правило 1.1',
            'status' => 'awaiting_submission',
            'expires_at' => now()->addDays(10),
        ]);
        $this->post(route('appeals.store'), [
            'token' => $plainToken,
            'reason_text' => 'Подробное описание причины обжалования блокировки аккаунта.',
        ])
            ->assertRedirect()
            ->assertSessionHas('moderation_submitted');
    }
}
