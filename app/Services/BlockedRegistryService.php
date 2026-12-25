<?php

namespace App\Services;

use App\Models\BlockedRegistryAccessLog;
use App\Models\BlockedRegistryEntry;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Закрытый Реестр заблокированных (п. 10.3 Оферты, п. 7 ч. 1 ст. 6 № 152-ФЗ).
 * Хранит ограниченный набор хэшированных идентификаторов на 3 года без переписки, аудио и фото.
 */
class BlockedRegistryService
{
    public const RETENTION_YEARS = 3;

    public function hashIdentifier(string $value): string
    {
        $secret = (string) (config('services.legal.blocked_registry_pepper') ?: config('app.key'));

        return hash_hmac('sha256', mb_strtolower(trim($value)), $secret);
    }

    public function recordBan(
        User $user,
        string $ruleReference,
        ?int $adminId = null,
        ?Request $request = null,
        ?string $deviceFingerprint = null
    ): BlockedRegistryEntry {
        $emailHash = $this->hashIdentifier((string) $user->email);
        $phoneHash = $user->payout_phone ? $this->hashIdentifier((string) $user->payout_phone) : null;

        $entry = BlockedRegistryEntry::updateOrCreate(
            ['user_id' => $user->id],
            [
                'nickname' => $user->name,
                'email_hash' => $emailHash,
                'phone_hash' => $phoneHash,
                'ip_address' => $this->resolveUserIp($user),
                'device_fingerprint' => $deviceFingerprint ?: $user->last_device_fingerprint,
                'rule_reference' => mb_substr($ruleReference, 0, 255),
                'blocked_at' => now(),
                'expires_at' => now()->addYears(self::RETENTION_YEARS),
                'created_by_admin_id' => $adminId,
            ]
        );

        $this->logAccess('create', $adminId, $entry->id, $request);

        $this->issueBanAppealAndNotify($user, $ruleReference);

        return $entry;
    }

    public function issueBanAppealAndNotify(User $user, string $ruleReference): \App\Models\BanAppeal
    {
        $plainToken = \Illuminate\Support\Str::random(48);
        $appeal = \App\Models\BanAppeal::create([
            'user_id' => $user->id,
            'token_hash' => \App\Models\BanAppeal::hashToken($plainToken),
            'rule_reference' => mb_substr($ruleReference, 0, 255),
            'status' => 'awaiting_submission',
            'expires_at' => now()->addDays(\App\Models\BanAppeal::APPEAL_WINDOW_DAYS),
        ]);

        $fundsStatus = $user->is_idol
            ? 'расчёты по завершённым сделкам и остаток средств рассматриваются по агентской оферте после проверки обстоятельств блокировки'
            : 'оплаченные активные заказы подлежат разбору через поддержку; возвраты производятся на исходный способ оплаты';

        $appealUrl = route('appeals.create', ['token' => $plainToken]);

        try {
            $user->notify(new \App\Notifications\UserBannedNotification(
                $ruleReference,
                ($user->banned_at ?? now())->format('d.m.Y H:i'),
                $user->banned_until,
                $fundsStatus,
                $appealUrl,
            ));
        } catch (\Throwable) {
            // Do not break ban flow if mail queue fails
        }

        return $appeal;
    }

    public function removeByUser(User $user, ?int $adminId = null, ?Request $request = null): int
    {
        $entryIds = BlockedRegistryEntry::where('user_id', $user->id)->pluck('id');
        if ($entryIds->isEmpty()) {
            return 0;
        }

        $deleted = BlockedRegistryEntry::whereIn('id', $entryIds)->delete();

        foreach ($entryIds as $entryId) {
            $this->logAccess('remove_on_unban', $adminId, $entryId, $request);
        }

        return $deleted;
    }

    public function pruneExpired(): int
    {
        $entryIds = BlockedRegistryEntry::where('expires_at', '<=', now())->pluck('id');
        if ($entryIds->isEmpty()) {
            return 0;
        }

        $deleted = BlockedRegistryEntry::whereIn('id', $entryIds)->delete();

        $this->logAccess('expire_cleanup', null, null, null);

        return $deleted;
    }

    public function isBlockedHash(?string $email, ?string $phone = null): bool
    {
        $query = BlockedRegistryEntry::where('expires_at', '>', now());

        $hasCondition = false;
        $query->where(function ($sub) use ($email, $phone, &$hasCondition) {
            if ($email) {
                $sub->orWhere('email_hash', $this->hashIdentifier($email));
                $hasCondition = true;
            }
            if ($phone) {
                $sub->orWhere('phone_hash', $this->hashIdentifier($phone));
                $hasCondition = true;
            }
        });

        return $hasCondition && $query->exists();
    }

    public function resolveUserIp(User $user): ?string
    {
        if (! empty($user->last_ip)) {
            return $user->last_ip;
        }

        try {
            $sessionIp = DB::table('sessions')
                ->where('user_id', $user->id)
                ->orderByDesc('last_activity')
                ->value('ip_address');

            return $sessionIp ?: null;
        } catch (\Throwable) {
            return null;
        }
    }

    public function logAccess(string $action, ?int $adminId = null, ?int $entryId = null, ?Request $request = null): BlockedRegistryAccessLog
    {
        return BlockedRegistryAccessLog::create([
            'admin_id' => $adminId,
            'entry_id' => $entryId,
            'action' => $action,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'created_at' => now(),
        ]);
    }
}
