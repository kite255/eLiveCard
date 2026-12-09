<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventChecklistItem extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_IN_PROGRESS = 'in_progress';
    public const STATUS_COMPLETED = 'completed';
    public const STATUS_NEEDS_ATTENTION = 'needs_attention';
    public const STATUS_NOT_APPLICABLE = 'not_applicable';

    protected $fillable = [
        'event_id',
        'item_key',
        'category',
        'phase',
        'title',
        'description',
        'verification_type',
        'status',
        'priority',
        'is_required',
        'is_custom',
        'assigned_to',
        'completed_by',
        'due_at',
        'completed_at',
        'notes',
        'sort_order',
    ];

    protected $casts = [
        'is_required' => 'boolean',
        'is_custom' => 'boolean',
        'due_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(EventChecklistLog::class);
    }
}
