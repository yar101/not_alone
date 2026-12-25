<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProfileChangeRequest extends Model
{
    protected $fillable = [
        'user_id',
        'changed_fields',
        'pending_about',
        'pending_voice_path',
        'pending_avatar_id',
        'status',
        'flagged_fields',
        'field_comments',
        'reviewed_by',
        'reviewed_at',
        'admin_comment',
    ];

    protected function casts(): array
    {
        return [
            'changed_fields' => 'array',
            'flagged_fields' => 'array',
            'field_comments' => 'array',
            'reviewed_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pendingAvatar(): BelongsTo
    {
        return $this->belongsTo(UserAvatar::class, 'pending_avatar_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by');
    }
}
