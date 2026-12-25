<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BanAppeal;
use App\Models\BlockedRegistryEntry;
use App\Models\User;
use App\Notifications\BanAppealResolvedNotification;
use App\Notifications\UserBannedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class BanAppealTest extends TestCase
{
    use RefreshDatabase;

    public function test_ban_sends_appeal_link_and_admin_approval_unbans_and_clears_registry(): void
    {
        Notification::fake();

        $admin = Admin::create([
            'name' => 'AppealAdmin',
            'email' => 'appeal-admin@example.com',
            'password' => bcrypt('StrongPass123!'),
        ]);
        $user = User::factory()->create(['email' => 'banned-appeal@example.com']);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.users.ban', $user), ['reason' => 'п. 2.9 Правил'])
            ->assertRedirect();

        $this->assertTrue($user->fresh()->is_banned);
        $this->assertTrue(BlockedRegistryEntry::where('user_id', $user->id)->exists());

        $appealUrl = null;
        Notification::assertSentTo($user, UserBannedNotification::class, function ($n) use (&$appealUrl) {
            $appealUrl = $n->appealUrl;

            return str_contains($n->appealUrl, 'token=');
        });

        parse_str((string) parse_url($appealUrl, PHP_URL_QUERY), $q);
        $token = $q['token'] ?? '';
        $this->assertNotEmpty($token);

        // Public form loads without login
        $this->get(route('appeals.create', ['token' => $token]))->assertOk();

        // Submit appeal
        $this->post(route('appeals.store'), [
            'token' => $token,
            'reason_text' => 'Я считаю блокировку ошибочной, прошу пересмотреть решение по переписке.',
        ])->assertRedirect();

        $appeal = BanAppeal::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('pending', $appeal->status);
        $this->assertNotNull($appeal->sla_due_at);

        // Admin approves appeal -> unbans + clears BlockedRegistry
        $this->actingAs($admin, 'admin')
            ->patch(route('admin.appeals.resolve', $appeal), [
                'decision' => 'approved',
                'admin_comment' => 'Ошибка подтверждена, аккаунт восстановлен.',
            ])
            ->assertRedirect();

        $this->assertFalse($user->fresh()->is_banned);
        $this->assertFalse(BlockedRegistryEntry::where('user_id', $user->id)->exists());
        Notification::assertSentTo($user, BanAppealResolvedNotification::class);
    }
}
