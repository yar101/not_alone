<?php

namespace Tests\Feature;

use App\Contracts\PaymentGatewayInterface;
use App\Http\Controllers\MarketingUnsubscribeController;
use App\Models\Admin;
use App\Models\BlockedRegistryAccessLog;
use App\Models\BlockedRegistryEntry;
use App\Models\LegalAcceptance;
use App\Models\TaxIdCooldown;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\LegalOtpNotification;
use App\Services\BlockedRegistryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Mockery;
use Tests\TestCase;

class LegalComplianceHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_idol_application_requires_separate_pd_idol_consent(): void
    {
        Storage::fake();

        $applicant = User::factory()->create([
            'is_idol' => false,
            'email_verified_at' => now(),
            'idol_quiz_passed_at' => now(),
        ]);

        $this->actingAs($applicant)
            ->post(route('idol.apply.store'), [
                'face_photo' => UploadedFile::fake()->image('face.jpg'),
            ])
            ->assertSessionHasErrors(['accept_pd_idol']);

        $this->actingAs($applicant)
            ->post(route('idol.apply.store'), [
                'face_photo' => UploadedFile::fake()->image('face.jpg'),
                'accept_pd_idol' => true,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('idol.apply'));

        $this->assertTrue(
            LegalAcceptance::where('user_id', $applicant->id)
                ->where('document_type', 'consent_pd_idol')
                ->exists()
        );
    }

    public function test_spread_consent_requires_full_name_and_granular_categories_and_hides_full_name_on_public_profile(): void
    {
        Notification::fake();

        $idol = User::factory()->create([
            'is_idol' => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($idol)->postJson(route('profile.idol_onboarding.legal.send_otp'))->assertOk();
        $code = null;
        Notification::assertSentTo($idol, LegalOtpNotification::class, function (LegalOtpNotification $n) use (&$code) {
            $code = $n->code;

            return true;
        });

        // Missing full_name and spread_categories
        $this->actingAs($idol)
            ->post(route('profile.idol_onboarding.legal.accept'), [
                'accept_agent_offer' => true,
                'accept_pd_spread' => true,
                'otp_code' => $code,
            ])
            ->assertSessionHasErrors(['full_name', 'spread_categories']);

        // Valid payload
        $this->actingAs($idol)
            ->post(route('profile.idol_onboarding.legal.accept'), [
                'accept_agent_offer' => true,
                'accept_pd_spread' => true,
                'full_name' => 'Петрова Мария Ивановна',
                'spread_categories' => [
                    'profile' => true,
                    'activity' => true,
                    'images' => false,
                    'voice' => false,
                ],
                'spread_prohibit_transfer' => true,
                'spread_conditions' => 'Только для просмотра на сайте',
                'otp_code' => $code,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $acceptance = LegalAcceptance::where('user_id', $idol->id)
            ->where('document_type', 'consent_pd_spread')
            ->firstOrFail();

        $this->assertSame('Петрова Мария Ивановна', Crypt::decryptString($acceptance->metadata['full_name_encrypted']));

        // Public profile must expose anonymized notice and must NOT expose full_name
        $this->get(route('profile.show', $idol))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->where('pdSpreadNotice.conditions', 'Только для просмотра на сайте')
                ->where('pdSpreadNotice.prohibit_transfer_to_third_parties', true)
                ->missing('pdSpreadNotice.full_name')
                ->missing('pdSpreadNotice.full_name_encrypted')
            );
    }

    public function test_blocked_registry_records_on_ban_logs_access_removes_on_unban_and_prunes_expired(): void
    {
        $admin = Admin::create([
            'name' => 'BanAdmin',
            'email' => 'banadmin@example.com',
            'password' => bcrypt('StrongPass123!'),
        ]);

        $user = User::factory()->create([
            'email' => 'violator@example.com',
            'payout_phone' => '+79991234567',
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.users.ban', $user), [
                'reason' => 'п. 2.9 Правил',
            ])
            ->assertRedirect();

        $entry = BlockedRegistryEntry::where('user_id', $user->id)->firstOrFail();
        $this->assertNotSame('violator@example.com', $entry->email_hash);
        $this->assertSame(64, strlen($entry->email_hash));
        $this->assertNotNull($entry->phone_hash);
        $this->assertSame(now()->addYears(3)->toDateString(), $entry->expires_at->toDateString());
        $this->assertTrue(app(BlockedRegistryService::class)->isBlockedHash('violator@example.com'));
        $this->assertTrue(BlockedRegistryAccessLog::where('action', 'create')->where('entry_id', $entry->id)->exists());

        // Access logs must be append-only
        $log = BlockedRegistryAccessLog::firstOrFail();
        $caught = false;
        try {
            $log->update(['action' => 'tampered']);
        } catch (\LogicException) {
            $caught = true;
        }
        $this->assertTrue($caught);

        // Unban removes entry
        $this->actingAs($admin, 'admin')
            ->delete(route('admin.users.unban', $user))
            ->assertRedirect();

        $this->assertDatabaseMissing('blocked_registry_entries', ['id' => $entry->id]);
        $this->assertTrue(BlockedRegistryAccessLog::where('action', 'remove_on_unban')->exists());

        // Expired entry cleanup
        $expired = BlockedRegistryEntry::create([
            'user_id' => null,
            'nickname' => 'OldUser',
            'email_hash' => app(BlockedRegistryService::class)->hashIdentifier('old@example.com'),
            'rule_reference' => 'п. 2.1',
            'blocked_at' => now()->subYears(4),
            'expires_at' => now()->subDay(),
        ]);

        $this->artisan('legal:cleanup-blocked-registry')->assertSuccessful();
        $this->assertDatabaseMissing('blocked_registry_entries', ['id' => $expired->id]);
    }

    public function test_marketing_one_click_unsubscribe_requires_valid_signature(): void
    {
        $user = User::factory()->create(['marketing_unsubscribed_at' => null]);

        // Forged URL rejected
        $this->get('/marketing/unsubscribe/'.$user->id)->assertForbidden();

        // Signed GET shows confirm page without mutating state
        $confirmUrl = MarketingUnsubscribeController::signedUrlFor($user);
        $this->get($confirmUrl)->assertOk();
        $this->assertNull($user->fresh()->marketing_unsubscribed_at);

        // Signed POST revokes consent (RFC 8058)
        $submitUrl = URL::signedRoute('marketing.unsubscribe.submit', ['user' => $user->id]);
        $this->post($submitUrl, [], ['List-Unsubscribe' => 'One-Click'])
            ->assertOk()
            ->assertJson(['unsubscribed' => true]);

        $this->assertNotNull($user->fresh()->marketing_unsubscribed_at);
        $this->assertTrue(
            LegalAcceptance::where('user_id', $user->id)
                ->where('document_type', 'consent_marketing_revoked')
                ->exists()
        );
    }

    public function test_profile_destroy_performs_closing_payout_below_2300_and_100_and_sets_inn_cooldown(): void
    {
        $password = 'StrongPass123!';
        $idol = User::factory()->create([
            'is_idol' => true,
            'password' => bcrypt($password),
            'inn' => '770708389300',
            'tax_status' => 'self_employed',
            'tax_verified_at' => now(),
            'payout_phone' => '+79990001122',
            'sbp_bank_id' => '100000000004',
            'is_payout_ready' => true,
        ]);

        Wallet::create(['user_id' => $idol->id, 'is_active' => true])
            ->forceFill(['pink_balance' => 42.50, 'pink_held_balance' => 0.00])
            ->save();

        // Without explicit confirmation it must fail
        $this->actingAs($idol)
            ->delete(route('settings.destroy'), ['password' => $password])
            ->assertSessionHasErrors('password');
        $this->assertNotSoftDeleted($idol);

        $mockGateway = Mockery::mock(PaymentGatewayInterface::class);
        $mockGateway->shouldReceive('checkSelfEmployedStatus')
            ->once()
            ->andReturn(['is_self_employed' => true, 'status' => 'active', 'limit_exceeded' => false]);
        $mockGateway->shouldReceive('executePayout')
            ->once()
            ->withArgs(fn ($u, $amount) => $u->id === $idol->id && abs($amount - 42.50) < 0.001)
            ->andReturn(['operation_id' => 'gw_closing_1', 'status' => 'settled']);
        $this->app->instance(PaymentGatewayInterface::class, $mockGateway);

        $this->actingAs($idol)
            ->delete(route('settings.destroy'), [
                'password' => $password,
                'confirm_closing_payout' => true,
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/');

        $this->assertSoftDeleted($idol);
        $this->assertEquals(0.00, (float) $idol->wallet->fresh()->pink_balance);

        $cooldown = TaxIdCooldown::where('inn', '770708389300')->firstOrFail();
        $this->assertSame('profile_closed', $cooldown->reason);
        $this->assertTrue($cooldown->cooldown_until->isAfter(now()->addDays(364)));
    }

    public function test_legal_audit_command_passes_default_and_fails_strict_with_todos(): void
    {
        $this->artisan('legal:audit')->assertSuccessful();
        $this->artisan('legal:audit --strict')->assertFailed();
    }
}
