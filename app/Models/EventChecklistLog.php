<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventChecklistLog extends Model
{
    protected $fillable = [
        'event_checklist_item_id',
        'user_id',
        'action',
        'previous_status',
        'new_status',
        'notes',
    ];

    public function item(): BelongsTo
    {
        return $this->belongsTo(
            EventChecklistItem::class,
            'event_checklist_item_id'
        );
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
