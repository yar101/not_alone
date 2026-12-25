<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BanAppeal extends Model
{
    public const APPEAL_WINDOW_DAYS = 30;

    public const REVIEW_SLA_BUSINESS_DAYS = 10;

    public const REGISTRY_REMOVAL_BUSINESS_DAYS = 3;

    protected $fillable = [
        'user_id',
        'token_hash',
        'rule_reference',
        'reason_text',
        'status',
        'expires_at',
        'submitted_at',
        'sla_due_at',
        'admin_id',
        'admin_comment',
        'resolved_at',
        'registry_removal_due_at',
    ];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'submitted_at' => 'datetime',
            'sla_due_at' => 'datetime',
            'resolved_at' => 'datetime',
            'registry_removal_due_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public static function hashToken(string $plainToken): string
    {
        return hash('sha256', $plainToken);
    }
}
