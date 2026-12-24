<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Выдаёт строго необходимую техническую HttpOnly-cookie для защиты от злоупотреблений
 * бесплатными пробными заказами (152-ФЗ — законный интерес и безопасность).
 */
class EnsureDeviceToken
{
    public const COOKIE_NAME = 'na_device_id';

    public const TTL_MINUTES = 525600; // 365 дней

    public static function hashFromRequest(Request $request): ?string
    {
        $raw = $request->cookie(self::COOKIE_NAME) ?? $request->attributes->get(self::COOKIE_NAME);
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $secret = (string) (config('services.legal.blocked_registry_pepper') ?: config('app.key'));

        return hash_hmac('sha256', trim($raw), $secret);
    }

    public function handle(Request $request, Closure $next): Response
    {
        $existing = $request->cookie(self::COOKIE_NAME);
        if (! is_string($existing) || trim($existing) === '') {
            $token = (string) Str::uuid();
            $request->attributes->set(self::COOKIE_NAME, $token);
            Cookie::queue(
                Cookie::make(
                    name: self::COOKIE_NAME,
                    value: $token,
                    minutes: self::TTL_MINUTES,
                    path: '/',
                    domain: null,
                    secure: app()->environment('production') || $request->isSecure(),
                    httpOnly: true,
                    raw: false,
                    sameSite: 'Lax',
                )
            );
        }

        return $next($request);
    }
}
