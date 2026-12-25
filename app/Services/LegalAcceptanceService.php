<?php

namespace App\Services;

use App\Models\LegalAcceptance;
use App\Models\LegalOtpLog;
use App\Models\User;
use App\Notifications\LegalOtpNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;

/**
 * Сервис работы с юридическими документами, неизменяемыми акцептами и бесплатным email OTP для ПЭП (63-ФЗ).
 */
class LegalAcceptanceService
{
    public const DOCUMENT_VERSION = 'v1.0';

    public const OTP_TTL_MINUTES = 10;

    public const OTP_MAX_ATTEMPTS = 5;

    /**
     * Реестр публичных документов (ключ => файл в docs/legal/public/).
     *
     * @return array<string, array{file: string, title: string, version: string}>
     */
    public const DOCUMENTS = [
        'terms' => [
            'file' => '01_terms_and_offer.md',
            'title' => 'Пользовательское соглашение и Публичная оферта',
            'version' => self::DOCUMENT_VERSION,
        ],
        'agent_offer' => [
            'file' => '02_agent_offer_idols.md',
            'title' => 'Агентский договор-оферта для Айдолов',
            'version' => self::DOCUMENT_VERSION,
        ],
        'tariffs' => [
            'file' => '03_tariffs_and_payouts.md',
            'title' => 'Тарифное приложение и условия выплат',
            'version' => self::DOCUMENT_VERSION,
        ],
        'pep_agreement' => [
            'file' => '04_pep_agreement.md',
            'title' => 'Соглашение об использовании ПЭП',
            'version' => self::DOCUMENT_VERSION,
        ],
        'privacy' => [
            'file' => '05_privacy_policy.md',
            'title' => 'Политика обработки персональных данных',
            'version' => self::DOCUMENT_VERSION,
        ],
        'consent_pd' => [
            'file' => '06a_consent_pd.md',
            'title' => 'Согласие на обработку персональных данных',
            'version' => self::DOCUMENT_VERSION,
        ],
        'consent_pd_idol' => [
            'file' => '06e_consent_pd_idol.md',
            'title' => 'Согласие на обработку ПДн кандидата и Айдола (НПД)',
            'version' => self::DOCUMENT_VERSION,
        ],
        'consent_pd_spread' => [
            'file' => '06b_consent_pd_spread.md',
            'title' => 'Согласие на распространение персональных данных (ст. 10.1 152-ФЗ)',
            'version' => self::DOCUMENT_VERSION,
        ],
        'consent_marketing' => [
            'file' => '06c_consent_marketing.md',
            'title' => 'Согласие на рекламные и информационные рассылки (38-ФЗ)',
            'version' => self::DOCUMENT_VERSION,
        ],
        'rules' => [
            'file' => '07_platform_rules.md',
            'title' => 'Правила площадки, модерации и арбитража',
            'version' => self::DOCUMENT_VERSION,
        ],
    ];

    public function getDocumentHash(string $documentType): string
    {
        $meta = self::DOCUMENTS[$documentType] ?? null;
        if (! $meta) {
            return hash('sha256', $documentType.':'.self::DOCUMENT_VERSION);
        }

        $path = base_path('docs/legal/public/'.$meta['file']);
        if (! File::exists($path)) {
            return hash('sha256', $meta['file'].':'.$meta['version']);
        }

        return hash_file('sha256', $path);
    }

    public function getArchiveManifest(): array
    {
        $path = base_path('docs/legal/archive/manifest.json');
        if (! File::exists($path)) {
            return ['documents' => []];
        }

        $decoded = json_decode(File::get($path), true);

        return is_array($decoded) && isset($decoded['documents']) ? $decoded : ['documents' => []];
    }

    /**
     * @return array<int, array{version: string, effective_from: string, effective_to: ?string, sha256: string, summary: ?string}>
     */
    public function getArchiveEntries(string $documentType): array
    {
        $manifest = $this->getArchiveManifest();
        $entries = $manifest['documents'][$documentType]['archive'] ?? [];

        return array_values(array_map(fn (array $e) => [
            'version' => (string) ($e['version'] ?? ''),
            'effective_from' => (string) ($e['effective_from'] ?? ''),
            'effective_to' => $e['effective_to'] ?? null,
            'sha256' => (string) ($e['sha256'] ?? ''),
            'summary' => $e['summary'] ?? null,
        ], $entries));
    }

    public function getDocumentVersionMeta(string $documentType): array
    {
        $manifest = $this->getArchiveManifest();
        $entry = $manifest['documents'][$documentType] ?? [];

        return [
            'version' => (string) ($entry['current_version'] ?? (self::DOCUMENTS[$documentType]['version'] ?? self::DOCUMENT_VERSION)),
            'effective_from' => $entry['effective_from'] ?? null,
        ];
    }

    public function getArchivedDocumentContent(string $documentType, string $version): ?array
    {
        $meta = self::DOCUMENTS[$documentType] ?? null;
        if (! $meta) {
            return null;
        }

        $manifest = $this->getArchiveManifest();
        $archive = $manifest['documents'][$documentType]['archive'] ?? [];
        $matched = null;
        foreach ($archive as $item) {
            if (($item['version'] ?? null) === $version) {
                $matched = $item;
                break;
            }
        }

        if (! $matched || empty($matched['file'])) {
            return null;
        }

        $archiveRoot = realpath(base_path('docs/legal/archive'));
        $filePath = $archiveRoot ? realpath($archiveRoot.'/'.ltrim((string) $matched['file'], '/')) : false;

        if (! $archiveRoot || ! $filePath || ! str_starts_with($filePath, $archiveRoot.DIRECTORY_SEPARATOR) || ! File::exists($filePath)) {
            return null;
        }

        return [
            'type' => $documentType,
            'title' => $meta['title'],
            'version' => (string) $matched['version'],
            'effective_from' => $matched['effective_from'] ?? null,
            'effective_to' => $matched['effective_to'] ?? null,
            'sha256' => (string) ($matched['sha256'] ?? hash_file('sha256', $filePath)),
            'markdown' => File::get($filePath),
            'is_archived' => true,
        ];
    }

    public function getDocumentContent(string $documentType): ?array
    {
        $meta = self::DOCUMENTS[$documentType] ?? null;
        if (! $meta) {
            return null;
        }

        $path = base_path('docs/legal/public/'.$meta['file']);
        if (! File::exists($path)) {
            return null;
        }

        return [
            'type' => $documentType,
            'title' => $meta['title'],
            'version' => $meta['version'],
            'sha256' => hash_file('sha256', $path),
            'markdown' => File::get($path),
        ];
    }

    public function recordAcceptance(
        User $user,
        string $documentType,
        ?Request $request = null,
        ?int $otpLogId = null,
        ?array $metadata = null
    ): LegalAcceptance {
        $meta = self::DOCUMENTS[$documentType] ?? ['version' => self::DOCUMENT_VERSION];

        return LegalAcceptance::create([
            'user_id' => $user->id,
            'document_type' => $documentType,
            'document_version' => $meta['version'],
            'document_sha256' => $this->getDocumentHash($documentType),
            'accepted_at' => now(),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'otp_log_id' => $otpLogId,
            'metadata' => $metadata,
        ]);
    }

    public function hasAccepted(User $user, string $documentType, ?string $version = null): bool
    {
        return LegalAcceptance::where('user_id', $user->id)
            ->where('document_type', $documentType)
            ->when($version, fn ($q) => $q->where('document_version', $version))
            ->exists();
    }

    /**
     * Отозвать согласие на рекламные рассылки (ч. 1 ст. 18 № 38-ФЗ) с append-only фиксацией.
     */
    public function revokeMarketingConsent(User $user, ?Request $request = null): void
    {
        if ($user->marketing_unsubscribed_at === null) {
            $user->forceFill(['marketing_unsubscribed_at' => now()])->save();
        }

        LegalAcceptance::create([
            'user_id' => $user->id,
            'document_type' => 'consent_marketing_revoked',
            'document_version' => self::DOCUMENT_VERSION,
            'document_sha256' => $this->getDocumentHash('consent_marketing'),
            'accepted_at' => now(),
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent(),
            'otp_log_id' => null,
            'metadata' => ['source' => 'one_click_unsubscribe'],
        ]);
    }

    /**
     * Отправить одноразовый 6-значный код ПЭП на подтверждённый email пользователя (без SMS).
     */
    public function sendEmailOtp(User $user, string $purpose, Request $request): LegalOtpLog
    {
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        $otpLog = LegalOtpLog::create([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'email' => $user->email,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::OTP_TTL_MINUTES),
            'attempts' => 0,
            'ip_address' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'created_at' => now(),
        ]);

        $user->notify(new LegalOtpNotification($code, self::OTP_TTL_MINUTES));

        return $otpLog;
    }

    /**
     * Проверить одноразовый код ПЭП (email OTP).
     *
     * @throws \DomainException
     */
    public function verifyEmailOtp(User $user, string $purpose, string $code): LegalOtpLog
    {
        $otpLog = LegalOtpLog::where('user_id', $user->id)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->latest('id')
            ->first();

        if (! $otpLog) {
            throw new \DomainException('Сначала запросите код подтверждения на ваш email.');
        }

        if ($otpLog->expires_at->isPast()) {
            throw new \DomainException('Срок действия кода истёк. Запросите новый код.');
        }

        if ($otpLog->attempts >= self::OTP_MAX_ATTEMPTS) {
            throw new \DomainException('Превышено количество попыток ввода кода. Запросите новый код.');
        }

        if (! Hash::check(trim($code), $otpLog->code_hash)) {
            $otpLog->increment('attempts');
            throw new \DomainException('Неверный код подтверждения.');
        }

        $otpLog->forceFill(['verified_at' => now()])->save();

        return $otpLog;
    }
}
