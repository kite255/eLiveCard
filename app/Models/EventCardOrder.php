<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EventCardOrder extends Model
{
    protected $fillable = ['event_id', 'quantity', 'pricing_mode', 'unit_price', 'package_price', 'discount', 'agreed_amount', 'created_by'];

    protected $casts = [
        'quantity' => 'integer', 'unit_price' => 'integer', 'package_price' => 'integer',
        'discount' => 'integer', 'agreed_amount' => 'integer',
    ];

    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(EventCardPayment::class);
    }

    public function received(): int
    {
        return (int) ($this->payments_sum_amount ?? $this->payments()->sum('amount'));
    }

    public function balance(): int
    {
        return max(0, $this->agreed_amount - $this->received());
    }

    public function paymentStatus(): string
    {
        $received = $this->received();

        return match (true) {
            $received > $this->agreed_amount => 'Overpaid',
            $received === $this->agreed_amount => $received === 0 ? 'No payment required' : 'Fully paid',
            $received > 0 => 'Partially paid',
            default => 'Unpaid',
        };
    }
}
