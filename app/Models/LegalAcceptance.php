<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Неизменяемый журнал электронных акцептов и согласий (63-ФЗ, 152-ФЗ).
 */
class LegalAcceptance extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'document_type',
        'document_version',
        'document_sha256',
        'accepted_at',
        'ip_address',
        'user_agent',
        'otp_log_id',
        'metadata',
    ];

    protected $casts = [
        'accepted_at' => 'datetime',
        'metadata' => 'array',
    ];

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException('Записи legal_acceptances неизменяемы (append-only).');
        });

        static::deleting(function () {
            throw new \LogicException('Записи legal_acceptances нельзя удалять (append-only).');
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function otpLog(): BelongsTo
    {
        return $this->belongsTo(LegalOtpLog::class, 'otp_log_id');
    }
}
