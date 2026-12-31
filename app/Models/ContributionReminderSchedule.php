<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContributionReminderSchedule extends Model
{
    protected $fillable = [
        'contribution_campaign_id', 'created_by', 'request_key', 'language',
        'scheduled_at', 'expires_at', 'status', 'last_recipient_id', 'max_recipient_id',
        'queued_count', 'skipped_count', 'reason',
    ];

    protected $casts = [
        'scheduled_at' => 'datetime', 'expires_at' => 'datetime',
        'last_recipient_id' => 'integer', 'max_recipient_id' => 'integer',
        'queued_count' => 'integer', 'skipped_count' => 'integer',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(ContributionCampaign::class, 'contribution_campaign_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ContributionMessageSend::class);
    }

    public function maySubmit(): bool
    {
        return config('contribution_messaging.enabled')
            && config('contribution_messaging.scheduled_enabled')
            && in_array($this->status, ['dispatching', 'dispatched'], true)
            && $this->scheduled_at->lte(now()) && $this->expires_at->gt(now());
    }
}
