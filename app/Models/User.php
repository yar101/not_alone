<?php

namespace App\Models;

use App\Services\EmailVerificationOtpService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\HasPushSubscriptions;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory;

    use HasPushSubscriptions;
    use Notifiable;
    use SoftDeletes;

    protected $fillable = [
        'name',
        'gender',
        'birth_date',
        'show_age',
        'is_profile_public',
        'about',
        'voice_path',
        'avatar_path',
        'active_frame_id',
        'timezone',
        'profile_checklist_snoozed_until',
        'email',
        'locale',
        'password',
        'is_idol',
        'idol_welcome_shown_at',
        'disallow_idol_messages',
        'rating',
        'idol_quiz_cooldown_until',
        'idol_quiz_passed_at',
        'is_banned',
        'banned_at',
        'banned_until',
        'ban_reason',
        'banned_by',
        'remember_token',
        'last_ip',
        'last_device_fingerprint',
        'tax_status',
        'inn',
        'tax_verified_at',
        'payout_phone',
        'sbp_bank_id',
        'payout_requisites_changed_at',
        'is_payout_ready',
        'idol_status_revoked_at',
        'marketing_unsubscribed_at',
        'pd_spread_notice',
    ];

    protected $hidden = [
        'password',
        'remember_token',
        'birth_date',
        'inn',
        'payout_phone',
        'sbp_bank_id',
        'last_ip',
        'last_device_fingerprint',
    ];

    protected $appends = ['age', 'avatar_url'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'birth_date' => 'date',
            'show_age' => 'boolean',
            'is_profile_public' => 'boolean',
            'profile_checklist_snoozed_until' => 'datetime',
            'is_idol' => 'boolean',
            'idol_welcome_shown_at' => 'datetime',
            'disallow_idol_messages' => 'boolean',
            'idol_quiz_cooldown_until' => 'datetime',
            'idol_quiz_passed_at' => 'datetime',
            'rating' => 'float',
            'is_banned' => 'boolean',
            'banned_at' => 'datetime',
            'banned_until' => 'datetime',
            'tax_verified_at' => 'datetime',
            'payout_requisites_changed_at' => 'datetime',
            'is_payout_ready' => 'boolean',
            'idol_status_revoked_at' => 'datetime',
            'marketing_unsubscribed_at' => 'datetime',
            'pd_spread_notice' => 'array',
        ];
    }

    public function isActiveBanned(): bool
    {
        if (! $this->is_banned) {
            return false;
        }

        return $this->banned_until === null || $this->banned_until->isFuture();
    }

    public function getAgeAttribute(): ?int
    {
        return $this->birth_date?->age;
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar_path ? Storage::url($this->avatar_path) : null;
    }

    public function traits(): BelongsToMany
    {
        return $this->belongsToMany(PersonalityTrait::class, 'user_traits', 'user_id', 'trait_id')
            ->orderBy('sort_order');
    }

    public function interests(): BelongsToMany
    {
        return $this->belongsToMany(Interest::class, 'user_interests', 'user_id', 'interest_id')
            ->with('category')
            ->orderBy('sort_order');
    }

    public function languages(): HasMany
    {
        return $this->hasMany(UserLanguage::class)->orderBy('language_code');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class)->latest();
    }

    public function idolQuizSessions(): HasMany
    {
        return $this->hasMany(IdolQuizSession::class);
    }

    public function idolApplication()
    {
        return $this->hasOne(IdolApplication::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class);
    }

    public function ratingLogs(): HasMany
    {
        return $this->hasMany(IdolRatingLog::class);
    }

    public function bannedBy(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'banned_by');
    }

    public function ordersAsIdol(): HasMany
    {
        return $this->hasMany(Order::class, 'idol_id');
    }

    public function ordersAsCustomer(): HasMany
    {
        return $this->hasMany(Order::class, 'customer_id');
    }

    public function avatarFrames(): BelongsToMany
    {
        return $this->belongsToMany(AvatarFrame::class, 'user_avatar_frames')
            ->withPivot('acquired_at')
            ->withTimestamps();
    }

    public function activeFrame(): BelongsTo
    {
        return $this->belongsTo(AvatarFrame::class, 'active_frame_id');
    }

    public function conversationParticipants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function chatBlocksGiven(): HasMany
    {
        return $this->hasMany(ChatBlock::class, 'blocker_id');
    }

    public function chatBlocksReceived(): HasMany
    {
        return $this->hasMany(ChatBlock::class, 'blocked_id');
    }

    public function strikes(): HasMany
    {
        return $this->hasMany(UserStrike::class);
    }

    public function activeStrikesCount(): int
    {
        return $this->strikes()->where('expires_at', '>', now())->count();
    }

    public function contentPacks(): HasMany
    {
        return $this->hasMany(ContentPack::class);
    }

    public function contentPackPurchases(): HasMany
    {
        return $this->hasMany(ContentPackPurchase::class);
    }

    public function donationsSent(): HasMany
    {
        return $this->hasMany(Donation::class, 'donor_id');
    }

    public function donationsReceived(): HasMany
    {
        return $this->hasMany(Donation::class, 'idol_id');
    }

    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'follower_id', 'idol_id')->withTimestamps();
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'follows', 'idol_id', 'follower_id')->withTimestamps();
    }

    public function follow(int $userId): void
    {
        $this->following()->syncWithoutDetaching([$userId]);
    }

    public function unfollow(int $userId): void
    {
        $this->following()->detach($userId);
    }

    public function isFollowing(int $userId): bool
    {
        return $this->following()->where('idol_id', $userId)->exists();
    }

    public function hasUnreadMessages(): bool
    {
        return $this->hasUnreadConversation();
    }

    public function hasUnreadDirect(): bool
    {
        return $this->hasUnreadConversation(orderOnly: false);
    }

    public function hasUnreadOrders(): bool
    {
        return $this->hasUnreadConversation(orderOnly: true);
    }

    public function hasUnreadMine(): bool
    {
        return $this->hasUnreadConversation(orderOnly: true, role: 'customer');
    }

    public function hasUnreadIncoming(): bool
    {
        return $this->hasUnreadConversation(orderOnly: true, role: 'idol');
    }

    private function hasUnreadConversation(?bool $orderOnly = null, ?string $role = null): bool
    {
        return $this->conversationParticipants()
            ->where('has_unread', true)
            ->when($orderOnly === true, fn ($q) => $q->whereHas('conversation', fn ($c) => $c->whereNotNull('order_id')))
            ->when($orderOnly === false, fn ($q) => $q->whereHas('conversation', fn ($c) => $c->whereNull('order_id')))
            ->when($role === 'customer', fn ($q) => $q->whereHas('conversation', fn ($c) => $c->whereHas('order', fn ($o) => $o->where('customer_id', $this->id))))
            ->when($role === 'idol', fn ($q) => $q->whereHas('conversation', fn ($c) => $c->whereHas('order', fn ($o) => $o->where('idol_id', $this->id))))
            ->exists();
    }

    public function sendEmailVerificationNotification(): void
    {
        app(EmailVerificationOtpService::class)->send($this, false);
    }

    public function avatars(): HasMany
    {
        return $this->hasMany(UserAvatar::class)->orderByDesc('is_active')->orderByDesc('id');
    }

    public function profileChangeRequests(): HasMany
    {
        return $this->hasMany(ProfileChangeRequest::class)->orderByDesc('id');
    }

    public function anonymize(): void
    {
        foreach ($this->avatars()->get() as $av) {
            if ($av->path) {
                Storage::delete($av->path);
            }
            $av->delete();
        }
        foreach ($this->profileChangeRequests()->get() as $pcr) {
            if ($pcr->pending_voice_path) {
                Storage::delete($pcr->pending_voice_path);
            }
            $pcr->delete();
        }
        if ($this->avatar_path) {
            Storage::delete($this->avatar_path);
        }
        if ($this->voice_path) {
            Storage::delete($this->voice_path);
        }

        $this->traits()->detach();
        $this->interests()->detach();
        $this->languages()->delete();
        $this->avatarFrames()->detach();
        $this->followers()->detach();
        $this->following()->detach();
        ChatBlock::where('blocker_id', $this->id)->orWhere('blocked_id', $this->id)->delete();
        $this->services()->update(['is_active' => false]);
        $this->contentPacks()->update(['hidden_at' => now()]);

        $this->fill([
            'name' => 'Удалённый пользователь',
            'email' => 'deleted_'.$this->id.'@deleted.ru',
            'password' => bcrypt(Str::random(40)),
            'avatar_path' => null,
            'active_frame_id' => null,
            'voice_path' => null,
            'about' => null,
            'birth_date' => null,
            'timezone' => null,
            'rating' => 0,
            'is_banned' => false,
            'banned_at' => null,
            'banned_until' => null,
            'ban_reason' => null,
            'banned_by' => null,
            'gender' => null,
            'show_age' => false,
            'is_profile_public' => false,
            'pd_spread_notice' => null,
        ]);

        $this->save();
    }

    public function wallet(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Wallet::class);
    }

    public function walletTransactions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function paymentIntents(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(PaymentIntent::class);
    }

    public function chargebackClaims(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ChargebackClaim::class, 'idol_id');
    }

    public function taxIdCooldown(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(TaxIdCooldown::class);
    }

    public function getChargebackDebtAttribute(): float
    {
        return (float) $this->chargebackClaims()
            ->whereIn('status', ['pending', 'open'])
            ->selectRaw('COALESCE(SUM(amount - recovered_amount), 0) as debt')
            ->value('debt');
    }

    public function isSelfEmployedVerified(): bool
    {
        return $this->tax_status === 'self_employed' && ! is_null($this->tax_verified_at);
    }

    public function getOrCreateWallet(): Wallet
    {
        return $this->wallet ?? $this->wallet()->firstOrCreate([], [
            'currency' => 'RUB',
            'is_active' => true,
        ]);
    }
}
