<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContributionPayment extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_VERIFIED = 'verified';
    public const STATUS_REVERSED = 'reversed';

    protected $hidden = ['reference_key', 'request_key'];

    protected $casts = [
        'amount' => 'integer',
        'payment_date' => 'date',
        'requires_separate_approval' => 'boolean',
        'recorded_by' => 'integer',
        'verified_by' => 'integer',
        'reversed_by' => 'integer',
        'verified_at' => 'datetime',
        'reversed_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (): void {
            throw new \LogicException('Contribution payment records must be reversed, not deleted.');
        });

        static::updating(function (self $payment): void {
            if ($payment->isDirty([
                'contribution_campaign_id', 'contribution_recipient_id', 'amount', 'method',
                'payment_date', 'reference', 'request_key', 'requires_separate_approval', 'recorded_by',
            ])) {
                throw new \LogicException('Original contribution payment details are immutable.');
            }

            if ($payment->isDirty('status')) {
                $original = $payment->getOriginal('status');
                $valid = ($original === self::STATUS_PENDING && $payment->status === self::STATUS_VERIFIED)
                    || (in_array($original, [self::STATUS_PENDING, self::STATUS_VERIFIED], true) && $payment->status === self::STATUS_REVERSED);
                if (! $valid) {
                    throw new \LogicException('Invalid contribution payment status transition.');
                }
            }
        });
    }

    public static function methods(): array
    {
        return [
            'cash' => 'Cash',
            'mpesa' => 'M-Pesa',
            'airtel_money' => 'Airtel Money',
            'mixx' => 'Mixx by Yas',
            'halopesa' => 'HaloPesa',
            'bank_transfer' => 'Bank Transfer',
            'other' => 'Other',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(ContributionCampaign::class, 'contribution_campaign_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(ContributionRecipient::class, 'contribution_recipient_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }
}
