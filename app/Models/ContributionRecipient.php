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

    protected $hidden = ['pledge_token_hash'];

    protected static function booted(): void
    {
        static::updating(function (self $recipient): void {
            if ($recipient->isDirty(['phone', 'contribution_campaign_id'])) {
                $recipient->pledge_token_hash = null;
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
        'contribution_campaign_id' => 'integer',
        'event_id' => 'integer',
        'generated_at' => 'datetime',
        'sent_at' => 'datetime',
        'delivered_at' => 'datetime',
        'read_at' => 'datetime',
        'last_reply_at' => 'datetime',
        'failed_at' => 'datetime',
    ];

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
