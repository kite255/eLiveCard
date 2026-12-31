<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContributionMessageSend extends Model
{
    protected $fillable = [
        'contribution_recipient_id', 'contribution_campaign_id', 'requested_by', 'contribution_reminder_schedule_id',
        'request_key', 'kind', 'language', 'phone', 'status', 'provider_message_id',
        'error', 'sms_body_template', 'submitted_at', 'checked_at', 'channel', 'template_name', 'template_language', 'provider_sender_id', 'template_layout', 'button_base_url',
    ];

    protected $casts = ['submitted_at' => 'datetime', 'checked_at' => 'datetime'];

    public static function kinds(): array
    {
        return [
            'pledge_request' => 'Pledge request',
            'pledge_confirmation' => 'Pledge confirmation',
            'payment_acknowledgement' => 'Payment acknowledgement',
            'outstanding_reminder' => 'Outstanding balance reminder',
            'thank_you' => 'Thank you',
        ];
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ContributionReminderSchedule::class, 'contribution_reminder_schedule_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(ContributionRecipient::class, 'contribution_recipient_id');
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(ContributionCampaign::class, 'contribution_campaign_id');
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }
}
