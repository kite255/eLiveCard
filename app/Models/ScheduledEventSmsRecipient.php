<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ScheduledEventSmsRecipient extends Model
{
    protected $fillable = [
        'schedule_id', 'invitee_id', 'phone_snapshot', 'phone_generation',
        'status', 'provider_message_id', 'failure_reason', 'claimed_at',
    ];

    protected $casts = [
        'phone_generation' => 'integer',
        'claimed_at' => 'immutable_datetime',
    ];

    public function resendAuthorization(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ScheduledSmsResendAuthorization::class, 'recipient_id');
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(ScheduledEventSms::class, 'schedule_id');
    }

    public function invitee(): BelongsTo
    {
        return $this->belongsTo(Invitee::class);
    }
}
