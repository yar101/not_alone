<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\BlockedRegistryAccessLog;
use App\Models\BlockedRegistryEntry;
use App\Models\User;
use App\Services\BlockedRegistryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlockedRegistryHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdmin(): Admin
    {
        return Admin::create([
            'name' => 'RegistryAdmin',
            'email' => 'registry-admin@example.com',
            'password' => bcrypt('StrongPass123!'),
        ]);
    }

    public function test_blocked_email_cannot_register_or_change_email(): void
    {
        $service = app(BlockedRegistryService::class);
        BlockedRegistryEntry::create([
            'user_id' => null,
            'nickname' => 'BannedOne',
            'email_hash' => $service->hashIdentifier('blocked@example.com'),
            'phone_hash' => $service->hashIdentifier('+79990001122'),
            'rule_reference' => 'п. 2.9',
            'blocked_at' => now(),
            'expires_at' => now()->addYears(3),
        ]);

        $this->post('/register', [
            'name' => 'NewUser123',
            'gender' => 'male',
            'birth_date' => '1998-05-01',
            'email' => 'blocked@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'is_adult' => true,
            'accept_terms' => true,
            'accept_pd' => true,
        ])->assertSessionHasErrors('email');

        $user = User::factory()->create(['email' => 'ok@example.com']);
        $this->actingAs($user)
            ->patch(route('settings.update'), ['email' => 'blocked@example.com'])
            ->assertSessionHasErrors('email');
    }

    public function test_ban_captures_user_last_ip_instead_of_admin_ip(): void
    {
        $admin = $this->makeAdmin();
        $user = User::factory()->create([
            'email' => 'ipuser@example.com',
            'last_ip' => '203.0.113.42',
            'last_device_fingerprint' => 'devhash123456',
        ]);

        $this->actingAs($admin, 'admin')
            ->withServerVariables(['REMOTE_ADDR' => '10.0.0.99'])
            ->post(route('admin.users.ban', $user), [
                'reason' => 'п. 3.1',
            ])
            ->assertRedirect();

        $entry = BlockedRegistryEntry::where('user_id', $user->id)->firstOrFail();
        $this->assertSame('203.0.113.42', $entry->ip_address);
        $this->assertSame('devhash123456', $entry->device_fingerprint);

        $log = BlockedRegistryAccessLog::where('entry_id', $entry->id)->where('action', 'create')->firstOrFail();
        $this->assertSame('10.0.0.99', $log->ip_address);
    }

    public function test_third_strike_auto_ban_records_blocked_registry(): void
    {
        $admin = $this->makeAdmin();
        $user = User::factory()->create(['email' => 'striker@example.com']);

        for ($i = 0; $i < 3; $i++) {
            $payload = [
                'user_id' => $user->id,
                'admin_note' => 'Strike '.($i + 1),
            ];
            if ($i === 2) {
                $payload['ban_reason'] = 'п. 5.1 Правил — 3 страйка';
            }

            $this->actingAs($admin, 'admin')
                ->post(route('admin.strikes.store'), $payload)
                ->assertRedirect();
        }

        $this->assertTrue($user->fresh()->is_banned);
        $this->assertTrue(BlockedRegistryEntry::where('user_id', $user->id)->exists());
    }

    public function test_expired_temp_ban_is_removed_from_registry_on_middleware_pass(): void
    {
        $user = User::factory()->create([
            'email' => 'tempban@example.com',
            'is_banned' => true,
            'banned_at' => now()->subDays(5),
            'banned_until' => now()->subHour(),
            'ban_reason' => 'Временный бан',
        ]);

        app(BlockedRegistryService::class)->recordBan($user, 'Временный бан');
        $this->assertTrue(BlockedRegistryEntry::where('user_id', $user->id)->exists());

        $this->actingAs($user)->get(route('settings.edit'))->assertOk();

        $this->assertFalse($user->fresh()->is_banned);
        $this->assertFalse(BlockedRegistryEntry::where('user_id', $user->id)->exists());
    }

    public function test_admin_blocked_registry_page_renders_and_logs_view(): void
    {
        $admin = $this->makeAdmin();
        $user = User::factory()->create(['email' => 'listed@example.com']);
        app(BlockedRegistryService::class)->recordBan($user, 'п. 2.1', $admin->id);

        $this->actingAs($admin, 'admin')
            ->get(route('admin.blocked-registry.index', ['search' => 'listed@example.com']))
            ->assertOk();

        $this->assertTrue(BlockedRegistryAccessLog::where('action', 'search')->where('admin_id', $admin->id)->exists());
    }
}
