<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\EmailVerificationOtpService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationNotificationController extends Controller
{
    /**
     * Send a new email verification OTP code.
     */
    public function store(Request $request, EmailVerificationOtpService $otpService): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(route('profile', absolute: false));
        }

        $otpService->send($user, true);

        return back()->with('status', 'otp-sent');
    }

    /**
     * Verify email using 6-digit OTP code.
     */
    public function verifyOtp(Request $request, EmailVerificationOtpService $otpService): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return redirect()->intended(route('profile', absolute: false));
        }

        $data = $request->validate([
            'code' => ['required', 'string', 'max:12'],
        ]);

        $otpService->verify($user, $data['code']);

        return redirect()->intended(route('profile', absolute: false).'?verified=1');
    }
}
