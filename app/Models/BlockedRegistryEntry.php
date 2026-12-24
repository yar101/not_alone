<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockedRegistryEntry extends Model
{
    protected $fillable = [
        'user_id',
        'nickname',
        'email_hash',
        'phone_hash',
        'ip_address',
        'device_fingerprint',
        'rule_reference',
        'blocked_at',
        'expires_at',
        'created_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'blocked_at' => 'datetime',
            'expires_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function createdByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'created_by_admin_id');
    }
}
