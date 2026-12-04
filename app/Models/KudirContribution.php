<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class KudirContribution extends Model
{
    protected $fillable = [
        'paid_at',
        'amount',
        'type',
        'document_number',
        'description',
        'admin_id',
    ];

    protected function casts(): array
    {
        return [
            'paid_at' => 'date',
            'amount' => 'decimal:2',
        ];
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class);
    }

    public function getTypeLabelAttribute(): string
    {
        return match ($this->type) {
            'fixed_ip' => 'Фиксированные взносы ИП',
            'one_percent' => '1% свыше 300 000 ₽',
            default => 'Прочие страховые взносы',
        };
    }
}
