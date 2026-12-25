<?php

namespace App\Services;

use App\Models\EmailVerificationOtp;
use App\Models\User;
use App\Notifications\EmailVerificationOtpNotification;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class EmailVerificationOtpService
{
    public const TTL_MINUTES = 10;

    public const MAX_ATTEMPTS = 5;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public function secondsUntilResend(User $user): int
    {
        $last = EmailVerificationOtp::where('user_id', $user->id)
            ->where('email', $user->email)
            ->latest('sent_at')
            ->first();

        if (! $last || ! $last->sent_at) {
            return 0;
        }

        $elapsed = (int) $last->sent_at->diffInSeconds(now(), false);

        return max(0, self::RESEND_COOLDOWN_SECONDS - $elapsed);
    }

    public function send(User $user, bool $enforceCooldown = true): EmailVerificationOtp
    {
        if ($enforceCooldown) {
            $wait = $this->secondsUntilResend($user);
            if ($wait > 0) {
                throw ValidationException::withMessages([
                    'code' => "Повторная отправка кода доступна через {$wait} сек.",
                ]);
            }
        }

        // Invalidate previous active codes
        EmailVerificationOtp::where('user_id', $user->id)
            ->whereNull('verified_at')
            ->delete();

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $otp = EmailVerificationOtp::create([
            'user_id' => $user->id,
            'email' => $user->email,
            'code_hash' => Hash::make($code),
            'attempts' => 0,
            'sent_at' => now(),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
        ]);

        $user->notify(new EmailVerificationOtpNotification($code, self::TTL_MINUTES));

        return $otp;
    }

    public function verify(User $user, string $code): bool
    {
        $normalized = preg_replace('/\D+/', '', $code) ?? '';
        if (strlen($normalized) !== 6) {
            throw ValidationException::withMessages([
                'code' => 'Введите 6-значный код подтверждения.',
            ]);
        }

        $otp = EmailVerificationOtp::where('user_id', $user->id)
            ->where('email', $user->email)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $otp) {
            throw ValidationException::withMessages([
                'code' => 'Активный код подтверждения не найден. Запросите новый код.',
            ]);
        }

        if ($otp->expires_at->isPast()) {
            throw ValidationException::withMessages([
                'code' => 'Срок действия кода истёк. Запросите новый код.',
            ]);
        }

        if ($otp->attempts >= self::MAX_ATTEMPTS) {
            throw ValidationException::withMessages([
                'code' => 'Превышено число попыток. Запросите новый код.',
            ]);
        }

        if (! Hash::check($normalized, $otp->code_hash)) {
            $otp->increment('attempts');

            throw ValidationException::withMessages([
                'code' => 'Неверный код подтверждения.',
            ]);
        }

        $otp->update(['verified_at' => now()]);

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
        }

        return true;
    }
}
