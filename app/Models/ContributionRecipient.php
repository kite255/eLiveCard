<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ContributionRecipient extends Model
{
    public const STATUS_NOT_SENT = 'not_sent';
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_GENERATED = 'generated';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';

    protected $hidden = ['pledge_token_hash', 'pledge_token_secret'];

    protected static function booted(): void
    {
        static::updating(function (self $recipient): void {
            if ($recipient->isDirty('contribution_campaign_id') && ($recipient->pledges()->exists() || $recipient->payments()->exists() || $recipient->messageSends()->exists() || $recipient->publicPaymentClaims()->exists())) {
                throw \Illuminate\Validation\ValidationException::withMessages(['contribution_campaign_id' => 'Contributors with financial or messaging history cannot be reassigned.']);
            }
            if ($recipient->isDirty('name') && filled($recipient->generated_card_path) && $recipient->campaign?->include_member_name) {
                $recipient->generation_status = self::STATUS_PENDING;
            }
            if ($recipient->isDirty(['phone', 'contribution_campaign_id'])) {
                $recipient->pledge_token_hash = null;
                $recipient->pledge_token_secret = null;
                $recipient->phone_verified_at = null;
            }
        });
    }

    protected $fillable = [
        'contribution_campaign_id',
        'event_id',
        'name',
        'phone',
        'generated_card_path',
        'generation_status',
        'send_status',
        'whatsapp_status',
        'provider_message_id',
        'last_error',
        'last_reply_message',
        'generated_at',
        'sent_at',
        'delivered_at',
        'read_at',
        'last_reply_at',
        'failed_at',
    ];

    protected $casts = [
        'public_registered_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'contribution_campaign_id' => 'integer',
        'event_id' => 'integer',
        'pledge_token_secret' => 'encrypted',
        'pledge_link_revoked_at' => 'datetime',
        'generated_at' => 'datetime',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'read_at' => 'datetime',
        'last_reply_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

    public function messageSends(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ContributionMessageSend::class);
    }

    public function latestSmsSend(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ContributionMessageSend::class)->ofMany(['id' => 'max'],
            fn (\Illuminate\Database\Eloquent\Builder $query) => $query->where('channel', 'sms'));
    }

    public function latestWhatsAppSend(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ContributionMessageSend::class)->ofMany(['id' => 'max'],
            fn (\Illuminate\Database\Eloquent\Builder $query) => $query->where('channel', 'whatsapp'));
    }

    public function publicPaymentClaims(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ContributionPublicPaymentClaim::class);
    }

    public function payments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ContributionPayment::class);
    }

    public function verifiedPayments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->payments()->where('status', ContributionPayment::STATUS_VERIFIED);
    }

    public function getVerifiedPaymentTotalAttribute(): int
    {
        return (int) (array_key_exists('verified_payments_sum_amount', $this->attributes)
            ? $this->attributes['verified_payments_sum_amount']
            : $this->verifiedPayments()->sum('amount'));
    }

    public function getOutstandingAmountAttribute(): int
    {
        return max(0, (int) ($this->latestPledge?->amount ?? 0) - $this->verified_payment_total);
    }

    public function getContributionStatusAttribute(): string
    {
        $pledged = (int) ($this->latestPledge?->amount ?? 0);
        $paid = $this->verified_payment_total;

        return match (true) {
            $this->latestPledge?->source === 'cancelled' => 'Cancelled',
            $pledged === 0 && $paid === 0 => 'No pledge',
            $pledged === 0 => 'Direct contribution',
            $paid === 0 => 'Unpaid',
            $paid < $pledged => 'Partially paid',
            $paid === $pledged => 'Fully paid',
            default => 'Exceeded pledge',
        };
    }

    public function pledges(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(ContributionPledge::class);
    }

    public function latestPledge(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ContributionPledge::class)->latestOfMany();
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(ContributionCampaign::class, 'contribution_campaign_id');
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function getGeneratedCardUrlAttribute(): ?string
    {
        return filled($this->generated_card_path)
            ? Storage::disk('public')->url($this->generated_card_path)
            : null;
    }
}
