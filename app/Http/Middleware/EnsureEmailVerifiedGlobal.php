<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Глобальный guard обязательного подтверждения электронной почты (#180/#202).
 * Неподтверждённый пользователь может открыть только ввод OTP-кода, выход, контакты и юрдокументы.
 */
class EnsureEmailVerifiedGlobal
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('admin', 'admin/*')) {
            return $next($request);
        }

        $user = Auth::guard('web')->user();

        if (! $user || $user->hasVerifiedEmail()) {
            return $next($request);
        }

        if ($this->isAllowedPath($request)) {
            return $next($request);
        }

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => 'Необходимо подтвердить электронную почту.',
                'error' => 'email_not_verified',
            ], 403);
        }

        return redirect()->route('verification.notice');
    }

    private function isAllowedPath(Request $request): bool
    {
        return $request->is(
            'verify-email',
            'verify-email/*',
            'email/verification-notification',
            'logout',
            'confirm-password',
            'password',
            'locale/*',
            'terms',
            'agent-offer',
            'tariffs',
            'pep-agreement',
            'privacy',
            'rules',
            'consents/*',
            'payment-info',
            'contacts',
            'help',
            'api/help-center',
            'appeals/*',
            'appeals',
            'marketing/unsubscribe/*',
            'legal/*',
            'up',
            'stub-payments/*',
        );
    }
}
