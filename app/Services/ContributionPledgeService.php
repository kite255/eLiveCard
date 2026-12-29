<?php

namespace App\Services;

use App\Models\ContributionCampaign;
use App\Models\ContributionPledge;
use App\Models\ContributionRecipient;
use App\Models\User;
use App\Support\ContributionPledgeSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContributionPledgeService
{
    public function issueLink(ContributionRecipient $recipient, User $actor): string
    {
        return DB::transaction(function () use ($recipient, $actor): string {
            [$campaign, $locked] = $this->lockRecipient($recipient);
            $this->authorizeManager($campaign, $actor);
            abort_unless($campaign->supportsPledges(), 404);

            $token = bin2hex(random_bytes(32));
            $locked->forceFill(['pledge_token_hash' => hash('sha256', $token)])->save();

            return route('contribution.pledge.show', ['token' => $token]);
        });
    }

    public function revokeLink(ContributionRecipient $recipient, User $actor): void
    {
        DB::transaction(function () use ($recipient, $actor): void {
            [$campaign, $locked] = $this->lockRecipient($recipient);
            $this->authorizeManager($campaign, $actor);
            $locked->forceFill(['pledge_token_hash' => null])->save();
        });
    }

    public function findPublicRecipient(string $token): ContributionRecipient
    {
        $recipient = ContributionRecipient::query()
            ->with(['campaign', 'latestPledge'])
            ->where('pledge_token_hash', hash('sha256', $token))
            ->firstOrFail();

        abort_unless($recipient->campaign?->acceptsPledges(), 404);

        return $recipient;
    }

    public function recordPublic(string $token, mixed $amount, mixed $revision): ContributionPledge
    {
        $recipient = $this->findPublicRecipient($token);

        return DB::transaction(function () use ($recipient, $token, $amount, $revision): ContributionPledge {
            [$campaign, $locked] = $this->lockRecipient($recipient);
            abort_unless($campaign->acceptsPledges() && $locked->pledge_token_hash
                && hash_equals($locked->pledge_token_hash, hash('sha256', $token)), 404);

            return $this->append($campaign, $locked, $amount, $revision, 'public', null);
        });
    }

    public function recordAdmin(ContributionRecipient $recipient, User $actor, mixed $amount, mixed $revision): ContributionPledge
    {
        return DB::transaction(function () use ($recipient, $actor, $amount, $revision): ContributionPledge {
            [$campaign, $locked] = $this->lockRecipient($recipient);
            $this->authorizeManager($campaign, $actor);
            abort_unless($campaign->acceptsPledges(), 404);

            return $this->append($campaign, $locked, $amount, $revision, 'admin', $actor->id);
        });
    }

    private function lockRecipient(ContributionRecipient $recipient): array
    {
        $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($recipient->contribution_campaign_id);
        $locked = $campaign->recipients()->lockForUpdate()->findOrFail($recipient->id);

        return [$campaign, $locked];
    }

    private function authorizeManager(ContributionCampaign $campaign, User $actor): void
    {
        abort_unless($actor->is_active && $actor->canSendMessages()
            && ($actor->isSuperAdmin() || $campaign->created_by === $actor->id
                || ($campaign->event && $actor->canManageEvent($campaign->event))), 403);
    }

    private function append(ContributionCampaign $campaign, ContributionRecipient $recipient, mixed $amount, mixed $revision, string $source, ?int $actor): ContributionPledge
    {
        $amount = ContributionPledgeSettings::validateAmount($campaign, $amount);
        $revision = \Illuminate\Support\Facades\Validator::make(['revision' => $revision], [
            'revision' => ['required', 'integer', 'min:0'],
        ])->validate()['revision'];
        $latest = $recipient->pledges()->orderByDesc('id')->first();

        if ($latest && $latest->amount === $amount) {
            return $latest;
        }

        if ((string) ($latest?->id ?? 0) !== (string) $revision) {
            throw ValidationException::withMessages(['amount' => 'This pledge has changed. Reload the page and try again.']);
        }

        return $recipient->pledges()->create([
            'amount' => $amount,
            'source' => $source,
            'recorded_by' => $actor,
        ]);
    }
}
