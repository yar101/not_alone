<?php

namespace App\Models;

use App\Events\WalletBalanceUpdated;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    use HasFactory;

    protected static function booted(): void
    {
        static::updated(function (Wallet $wallet) {
            if ($wallet->wasChanged(['pink_balance', 'pink_held_balance'])) {
                $isIdol = (bool) ($wallet->user?->is_idol ?? false);

                if ($isIdol) {
                    WalletBalanceUpdated::dispatch(
                        $wallet->user_id,
                        (float) $wallet->pink_balance,
                        (float) $wallet->pink_held_balance,
                        $wallet->pink_total_balance,
                    );
                }
            }
        });
    }

    protected $fillable = [
        'user_id',
        'currency',
        'is_active',
    ];

    protected $casts = [
        'pink_balance' => 'decimal:2',
        'pink_held_balance' => 'decimal:2',
        'is_active' => 'boolean',
    ];

    protected $appends = [
        'pink_total_balance',
        'available_for_payout',
    ];

    public function getAvailableForPayoutAttribute(): float
    {
        $pink = (float) $this->pink_balance;
        if ($this->relationLoaded('user')) {
            $debt = (float) ($this->user?->chargeback_debt ?? 0.00);
        } elseif ($this->user_id) {
            $debt = (float) ChargebackClaim::query()
                ->where('idol_id', $this->user_id)
                ->whereIn('status', ['pending', 'open'])
                ->selectRaw('COALESCE(SUM(amount - recovered_amount), 0) as debt')
                ->value('debt');
        } else {
            $debt = 0.00;
        }

        return max(0.00, round($pink - $debt, 2));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function toArray(): array
    {
        $array = parent::toArray();
        $isIdol = $this->relationLoaded('user')
            ? (bool) ($this->user?->is_idol ?? false)
            : ($this->user_id === auth('web')->id() ? (bool) (auth('web')->user()?->is_idol ?? false) : (bool) ($this->user?->is_idol ?? false));
        if (! $isIdol) {
            unset($array['pink_balance'], $array['pink_held_balance'], $array['pink_total_balance'], $array['available_for_payout']);
        }

        return $array;
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class)->latest('id');
    }

    public function getPinkTotalBalanceAttribute(): float
    {
        return (float) bcadd((string) $this->pink_balance, (string) $this->pink_held_balance, 2);
    }

    public function hasSufficientPinkBalance(float|string $amount): bool
    {
        return bccomp((string) $this->pink_balance, (string) $amount, 2) >= 0;
    }
}
