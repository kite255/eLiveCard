<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EventCardPayment extends Model
{
    protected $fillable = ['event_card_order_id', 'amount', 'method', 'payment_date', 'reference', 'request_key', 'recorded_by'];
    protected $casts = ['amount' => 'integer', 'payment_date' => 'date'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(EventCardOrder::class, 'event_card_order_id');
    }
}
