<?php

namespace App\Services;

use App\Models\ContributionCampaign;
use App\Models\ContributionCampaignMember;
use App\Models\User;
use App\Support\ContributionAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContributionCommitteeService
{
    public function assign(ContributionCampaign $campaign, User $actor, array $input): ContributionCampaignMember
    {
        $data = Validator::make($input, [
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(array_keys(ContributionAccess::roles()))],
        ])->validate();

        return DB::transaction(function () use ($campaign, $actor, $data): ContributionCampaignMember {
            $locked = ContributionCampaign::lockForUpdate()->findOrFail($campaign->id);
            abort_unless(ContributionAccess::allows($locked, $actor, ContributionAccess::COMMITTEE), 403);
            $matches = User::query()->whereRaw('LOWER(email) = ?', [strtolower(trim($data['email']))])->limit(2)->get();
            $user = $matches->count() === 1 ? $matches->first() : null;
            if (! ContributionAccess::eligible($user) || ContributionAccess::owner($locked, $user)) {
                throw ValidationException::withMessages(['email' => 'Choose an active eligible user who is not already a campaign owner.']);
            }
            $member = $locked->committee()->where('user_id', $user->id)->first() ?? new ContributionCampaignMember();
            $member->forceFill([
                'contribution_campaign_id' => $locked->id, 'user_id' => $user->id,
                'role' => $data['role'], 'is_active' => true,
                'granted_by' => $member->granted_by ?? $actor->id, 'updated_by' => $actor->id,
            ])->save();

            return $member;
        });
    }

    public function revoke(ContributionCampaign $campaign, ContributionCampaignMember $member, User $actor): void
    {
        DB::transaction(function () use ($campaign, $member, $actor): void {
            $locked = ContributionCampaign::lockForUpdate()->findOrFail($campaign->id);
            abort_unless(ContributionAccess::allows($locked, $actor, ContributionAccess::COMMITTEE), 403);
            $assignment = $locked->committee()->findOrFail($member->id);
            $assignment->forceFill(['is_active' => false, 'updated_by' => $actor->id])->save();
        });
    }
}
