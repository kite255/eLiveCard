<?php

namespace App\Services;

use App\Models\ContributionCampaign;
use App\Models\ContributionPayment;
use App\Models\ContributionRecipient;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContributionPaymentService
{
    public static function canManage(ContributionCampaign $campaign, ?User $actor): bool
    {
        return $actor && $actor->is_active && $actor->canSendMessages()
            && ($actor->isSuperAdmin() || $campaign->created_by === $actor->id
                || ($campaign->event && $actor->canManageEvent($campaign->event)));
    }

    public static function canReverse(ContributionCampaign $campaign, ?User $actor): bool
    {
        return self::canManage($campaign, $actor)
            && ($actor->isSuperAdmin() || $campaign->created_by === $actor->id
                || ($campaign->event && $actor->ownsEvent($campaign->event)));
    }

    public function record(ContributionRecipient $recipient, User $actor, array $input): ContributionPayment
    {
        $data = Validator::make($input, [
            'amount' => ['required', 'integer', 'min:1', 'max:'.ContributionCampaign::MAX_PLEDGE_AMOUNT],
            'method' => ['required', Rule::in(array_keys(ContributionPayment::methods()))],
            'payment_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'reference' => ['nullable', 'string', 'max:100'],
            'request_key' => ['required', 'uuid'],
        ])->validate();

        $reference = $data['method'] === 'cash' ? null : trim($data['reference'] ?? '');
        $reference = $reference === '' ? null : $reference;
        $referenceKey = $reference === null ? null : hash('sha256', Str::upper($reference));

        return DB::transaction(function () use ($recipient, $actor, $data, $reference, $referenceKey): ContributionPayment {
            $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($recipient->contribution_campaign_id);
            abort_unless(self::canManage($campaign, $actor), 403);
            abort_unless($campaign->acceptsPledges(), 403);
            $locked = $campaign->recipients()->lockForUpdate()->findOrFail($recipient->id);

            $existing = ContributionPayment::query()->where('request_key', $data['request_key'])->first();
            if ($existing) {
                if ((int) $existing->contribution_recipient_id !== (int) $locked->id
                    || $existing->recorded_by !== $actor->id
                    || $existing->amount !== (int) $data['amount']
                    || $existing->method !== $data['method']
                    || $existing->payment_date->toDateString() !== $data['payment_date']
                    || $existing->reference !== $reference) {
                    throw ValidationException::withMessages(['amount' => 'This payment submission has already been used. Reopen the form.']);
                }
                return $existing;
            }

            if ($referenceKey !== null && $campaign->payments()->where('method', $data['method'])
                ->where('reference_key', $referenceKey)->exists()) {
                throw ValidationException::withMessages(['reference' => 'This payment reference is already recorded in this campaign.']);
            }

            $separateApproval = $campaign->payment_verification_mode === ContributionCampaign::PAYMENT_APPROVAL;

            $payment = new ContributionPayment();
            $payment->forceFill([
                'contribution_campaign_id' => $campaign->id,
                'contribution_recipient_id' => $locked->id,
                'amount' => (int) $data['amount'],
                'method' => $data['method'],
                'payment_date' => $data['payment_date'],
                'reference' => $reference,
                'reference_key' => $referenceKey,
                'request_key' => $data['request_key'],
                'requires_separate_approval' => $separateApproval,
                'status' => $separateApproval ? ContributionPayment::STATUS_PENDING : ContributionPayment::STATUS_VERIFIED,
                'recorded_by' => $actor->id,
                'verified_by' => $separateApproval ? null : $actor->id,
                'verified_at' => $separateApproval ? null : now(),
            ])->save();

            return $payment;
        });
    }

    public function verify(ContributionPayment $payment, User $actor): ContributionPayment
    {
        return DB::transaction(function () use ($payment, $actor): ContributionPayment {
            [$campaign, $locked] = $this->lockPayment($payment);
            abort_unless(self::canManage($campaign, $actor), 403);
            abort_unless($campaign->supportsPledges(), 403);
            if ($locked->status === ContributionPayment::STATUS_VERIFIED) {
                return $locked;
            }
            if ($locked->status !== ContributionPayment::STATUS_PENDING) {
                throw ValidationException::withMessages(['payment' => 'Only pending payments can be verified.']);
            }
            if ($locked->requires_separate_approval && $locked->recorded_by === $actor->id) {
                throw ValidationException::withMessages(['payment' => 'A different authorized user must verify this payment.']);
            }

            $locked->forceFill([
                'status' => ContributionPayment::STATUS_VERIFIED,
                'verified_by' => $actor->id,
                'verified_at' => now(),
            ])->save();

            return $locked;
        });
    }

    public function reverse(ContributionPayment $payment, User $actor, mixed $reason): ContributionPayment
    {
        $reason = is_string($reason) ? trim($reason) : $reason;
        $data = Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']])->validate();

        return DB::transaction(function () use ($payment, $actor, $data): ContributionPayment {
            [$campaign, $locked] = $this->lockPayment($payment);
            abort_unless(self::canReverse($campaign, $actor), 403);
            if ($locked->status === ContributionPayment::STATUS_REVERSED) {
                return $locked;
            }
            abort_unless(in_array($locked->status, [ContributionPayment::STATUS_PENDING, ContributionPayment::STATUS_VERIFIED], true), 409);
            $locked->forceFill([
                'status' => ContributionPayment::STATUS_REVERSED,
                'reversed_by' => $actor->id,
                'reversed_at' => now(),
                'reversal_reason' => $data['reason'],
                // Keep the original reference, but allow a corrected entry to reuse it.
                'reference_key' => null,
            ])->save();

            return $locked;
        });
    }

    private function lockPayment(ContributionPayment $payment): array
    {
        $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($payment->contribution_campaign_id);
        $recipient = $campaign->recipients()->lockForUpdate()->findOrFail($payment->contribution_recipient_id);
        $locked = $recipient->payments()->where('contribution_campaign_id', $campaign->id)->lockForUpdate()->findOrFail($payment->id);

        return [$campaign, $locked];
    }
}
