<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContributionPublicPaymentClaim extends Model
{
    protected $attributes = ['status' => 'pending'];

    protected $fillable = ['contribution_recipient_id', 'request_key', 'amount', 'method', 'payment_date', 'reference'];
    protected $hidden = ['request_key'];
    protected $casts = ['amount' => 'integer', 'payment_date' => 'date', 'reviewed_at' => 'datetime'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(ContributionCampaign::class, 'contribution_campaign_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(ContributionRecipient::class, 'contribution_recipient_id');
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(ContributionPayment::class, 'contribution_payment_id');
    }
}
