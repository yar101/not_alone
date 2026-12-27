<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IdolGuideSection extends Model
{
    protected $fillable = [
        'slug',
        'audience',
        'title',
        'description',
        'icon',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(IdolGuideItem::class, 'section_id')->orderBy('sort_order');
    }

    public function activeItems(): HasMany
    {
        return $this->hasMany(IdolGuideItem::class, 'section_id')
            ->where('is_active', true)
            ->orderBy('sort_order');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeForAudience(Builder $query, bool $isIdol): Builder
    {
        $allowed = $isIdol ? ['all', 'client', 'idol'] : ['all', 'client'];

        return $query->whereIn('audience', $allowed);
    }
}
