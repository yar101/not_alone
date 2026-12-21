<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LegalOtpLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'user_id',
        'purpose',
        'email',
        'code_hash',
        'expires_at',
        'attempts',
        'verified_at',
        'ip_address',
        'user_agent',
        'created_at',
    ];

    protected $hidden = [
        'code_hash',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'verified_at' => 'datetime',
        'created_at' => 'datetime',
        'attempts' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }
}
