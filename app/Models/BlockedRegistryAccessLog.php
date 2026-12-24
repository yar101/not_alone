<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BlockedRegistryAccessLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'admin_id',
        'entry_id',
        'action',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException('Записи blocked_registry_access_logs неизменяемы (append-only).');
        });

        static::deleting(function () {
            throw new \LogicException('Записи blocked_registry_access_logs нельзя удалять (append-only).');
        });
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }
}
