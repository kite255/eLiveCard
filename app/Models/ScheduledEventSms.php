<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ScheduledEventSms extends Model
{
    protected $table = 'scheduled_event_sms';

    protected $fillable = [
        'event_id', 'created_by', 'request_key', 'purpose', 'audience',
        'message', 'send_mode', 'scheduled_at', 'status', 'claimed_at', 'completed_at',
    ];

    // Preserve explicit offsets when binding PostgreSQL timestamptz values.
    protected $dateFormat = 'Y-m-d H:i:sP';

    protected $casts = [
        'scheduled_at' => 'immutable_datetime',
        'claimed_at' => 'immutable_datetime',
        'completed_at' => 'immutable_datetime',
    ];

    public const MODE_NORMAL = 'normal';
    public const MODE_RESEND = 'resend';

    public const PURPOSES = ['custom_reminder', 'rsvp_pending_reminder', 'attending_reminder', 'event_day_reminder', 'thank_you'];
    public const AUDIENCES = ['pending_rsvp', 'attending', 'checked_in', 'all_active'];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(ScheduledEventSmsRecipient::class, 'schedule_id');
    }
}
