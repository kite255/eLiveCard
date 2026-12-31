<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContributionPledge extends Model
{
    protected $fillable = ['amount', 'source', 'recorded_by', 'reason'];

    protected $casts = ['amount' => 'integer', 'recorded_by' => 'integer'];

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(ContributionRecipient::class, 'contribution_recipient_id');
    }
}
