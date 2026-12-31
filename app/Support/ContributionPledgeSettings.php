<?php

namespace App\Support;

use App\Models\ContributionCampaign;
use Illuminate\Support\Facades\Validator;

class ContributionPledgeSettings
{
    /**
     * Persist optional settings consistently, including when disabled controls
     * are not submitted by Filament. Amounts use whole TZS, never floats.
     */
    public static function validateAndNormalize(ContributionCampaign $campaign): void
    {
        $attributes = $campaign->getAttributes();
        $minimumEnabled = (bool) $campaign->minimum_pledge_enabled;
        $quickEnabled = (bool) $campaign->quick_pledge_amounts_enabled;
        $minimum = $minimumEnabled ? ($attributes['minimum_pledge_amount'] ?? null) : null;
        $quick = $quickEnabled ? $campaign->quick_pledge_amounts : null;
        $max = ContributionCampaign::MAX_PLEDGE_AMOUNT;

        $data = Validator::make([
            'target_amount' => $attributes['target_amount'] ?? null,
            'minimum_pledge_amount' => $minimum,
            'quick_pledge_amounts' => $quick,
        ], [
            'target_amount' => ['nullable', 'integer', 'min:1', 'max:'.$max],
            'minimum_pledge_amount' => [$minimumEnabled ? 'required' : 'nullable', 'integer', 'min:1', 'max:'.$max],
            'quick_pledge_amounts' => [$quickEnabled ? 'required' : 'nullable', 'array', 'list', 'min:1', 'max:6'],
            'quick_pledge_amounts.*' => ['required', 'integer', 'min:1', 'max:'.$max, 'distinct'],
        ])->validate();

        $minimum = $data['minimum_pledge_amount'] === null ? null : (int) $data['minimum_pledge_amount'];
        $quick = $data['quick_pledge_amounts'] === null ? null : array_map('intval', $data['quick_pledge_amounts']);

        if ($quick !== null && $minimum !== null) {
            Validator::make(['quick_pledge_amounts' => $quick], [
                'quick_pledge_amounts.*' => ['min:'.$minimum, 'integer'],
            ])->validate();
        }

        $campaign->minimum_pledge_amount = $minimum;
        $campaign->quick_pledge_amounts = $quick;
    }

    /**
     * Shared server-side validation for future public and administrative
     * pledge submission paths. Presets are suggestions, never an allowlist.
     */
    public static function validateAmount(ContributionCampaign $campaign, mixed $amount): int
    {
        $validated = Validator::make(['amount' => $amount], [
            'amount' => [
                'required',
                'integer',
                'min:'.$campaign->effectiveMinimumPledgeAmount(),
                'max:'.ContributionCampaign::MAX_PLEDGE_AMOUNT,
            ],
        ])->validate();

        return (int) $validated['amount'];
    }
}
