<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentIntent extends Model
{
    use HasFactory;

    public const TYPE_ORDER = 'order';

    public const TYPE_CONTENT_PACK = 'content_pack';

    public const TYPE_DONATION = 'donation';

    public const TYPE_AVATAR_FRAME = 'avatar_frame';

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const STATUS_HELD_SAFE_DEAL = 'held_safe_deal';

    public const STATUS_SETTLED = 'settled';

    public const STATUS_REFUND_PENDING = 'refund_pending';

    public const STATUS_REFUNDED = 'refunded';

    public const STATUS_FAILED = 'failed';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'user_id',
        'idol_id',
        'payable_type',
        'payable_id',
        'payload',
        'amount',
        'service_amount',
        'platform_fee',
        'customer_service_fee',
        'idol_fee_covered',
        'gateway_driver',
        'gateway_operation_id',
        'safe_deal_id',
        'payment_method',
        'status',
        'payment_url',
        'paid_at',
        'settled_at',
        'refunded_at',
    ];

    protected $casts = [
        'payload' => 'array',
        'amount' => 'decimal:2',
        'service_amount' => 'decimal:2',
        'platform_fee' => 'decimal:2',
        'customer_service_fee' => 'decimal:2',
        'idol_fee_covered' => 'decimal:2',
        'paid_at' => 'datetime',
        'settled_at' => 'datetime',
        'refunded_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    public function idol(): BelongsTo
    {
        return $this->belongsTo(User::class, 'idol_id')->withTrashed();
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, [
            self::STATUS_SETTLED,
            self::STATUS_REFUNDED,
            self::STATUS_FAILED,
            self::STATUS_EXPIRED,
        ], true);
    }
}
