<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Wallet;
use App\Notifications\EmailVerificationOtpNotification;
use App\Notifications\VerifyEmailNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EmailOtpVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_user_is_blocked_globally_and_can_verify_via_otp(): void
    {
        Notification::fake();

        $this->post('/register', [
            'name' => 'OtpUser123',
            'gender' => 'male',
            'birth_date' => '1997-04-10',
            'email' => 'otpuser@example.com',
            'password' => 'StrongPass123!',
            'password_confirmation' => 'StrongPass123!',
            'is_adult' => true,
            'accept_terms' => true,
            'accept_pd' => true,
        ])->assertRedirect(route('verification.notice'));

        $user = User::where('email', 'otpuser@example.com')->firstOrFail();
        $this->assertNull($user->email_verified_at);

        // Global guard blocks conversations and settings
        $this->actingAs($user)->get(route('conversations.index'))->assertRedirect(route('verification.notice'));
        $this->actingAs($user)->getJson(route('conversations.index'))->assertStatus(403);
        // Wallet must NOT be created for unverified users
        $this->actingAs($user)->get(route('verification.notice'))->assertOk();
        $this->assertFalse(Wallet::where('user_id', $user->id)->exists());

        // Capture OTP code from notification and ensure legacy link email is NOT sent
        $sentCode = null;
        Notification::assertSentToTimes($user, EmailVerificationOtpNotification::class, 1);
        Notification::assertNotSentTo($user, VerifyEmailNotification::class);
        Notification::assertSentTo($user, EmailVerificationOtpNotification::class, function ($n) use (&$sentCode) {
            $sentCode = $n->code;

            return strlen($n->code) === 6;
        });

        // Wrong code rejected
        $this->actingAs($user)
            ->post(route('verification.otp.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        // Correct code verifies email
        $this->actingAs($user)
            ->post(route('verification.otp.verify'), ['code' => $sentCode])
            ->assertRedirect();

        $this->assertNotNull($user->fresh()->email_verified_at);
    }

    public function test_prune_unverified_users_command_deletes_only_old_unprotected_accounts(): void
    {
        $oldUnverified = User::factory()->unverified()->create(['email' => 'stale@example.com']);
        $oldUnverified->timestamps = false;
        $oldUnverified->forceFill(['created_at' => now()->subHours(26)])->save();
        $oldUnverified->getOrCreateWallet();

        $recentUnverified = User::factory()->unverified()->create(['email' => 'fresh@example.com']);
        $verified = User::factory()->create(['email' => 'verified@example.com']);
        $verified->timestamps = false;
        $verified->forceFill(['created_at' => now()->subHours(48)])->save();

        $this->artisan('users:prune-unverified')->assertSuccessful();

        $this->assertDatabaseMissing('users', ['email' => 'stale@example.com']);
        $this->assertDatabaseHas('users', ['email' => 'fresh@example.com']);
        $this->assertDatabaseHas('users', ['email' => 'verified@example.com']);
    }
}
