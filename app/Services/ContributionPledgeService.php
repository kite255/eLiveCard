<?php

namespace App\Services;

use App\Models\ContributionCampaign;
use App\Models\ContributionPledge;
use App\Models\ContributionRecipient;
use App\Models\User;
use App\Support\ContributionPledgeSettings;
use App\Support\ContributionAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ContributionPledgeService
{
    public const TOKEN_PATTERN = '(?:[A-Za-z0-9_-]{16}|[a-f0-9]{64})';

    // 12 random bytes = 96 bits, encoded into 16 URL-safe characters.
    private static function newToken(): string
    {
        return rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
    }

    public function issueLink(ContributionRecipient $recipient, User $actor): string
    {
        return DB::transaction(function () use ($recipient, $actor): string {
            [$campaign, $locked] = $this->lockRecipient($recipient);
            abort_unless(ContributionAccess::allows($campaign, $actor, ContributionAccess::LINKS), 403);
            abort_unless($campaign->supportsPledges(), 404);

            $token = self::newToken();
            $locked->forceFill(['pledge_token_hash' => hash('sha256', $token), 'pledge_token_secret' => $token, 'pledge_link_revoked_at' => null])->save();

            return route('contribution.pledge.show', ['token' => $token]);
        });
    }

    public function copyLink(ContributionRecipient $recipient, User $actor): string
    {
        return DB::transaction(function () use ($recipient, $actor): string {
            [$campaign, $locked] = $this->lockRecipient($recipient);
            abort_unless(ContributionAccess::allows($campaign, $actor, ContributionAccess::LINKS), 403);
            abort_unless($campaign->supportsPledges(), 404);
            $token = $locked->pledge_token_secret;
            if (! $locked->pledge_token_hash || ! $token || ! hash_equals($locked->pledge_token_hash, hash('sha256', $token))) {
                throw ValidationException::withMessages(['link' => 'No copyable pledge link. Generate or regenerate the link first.']);
            }

            return route('contribution.pledge.show', ['token' => $token]);
        });
    }

    // Reuse an existing link rather than invalidating a previously sent SMS.
    public function messagingLink(ContributionRecipient $recipient, User $actor): string
    {
        return DB::transaction(function () use ($recipient, $actor): string {
            [$campaign, $locked] = $this->lockRecipient($recipient);
            abort_unless(ContributionAccess::allows($campaign, $actor, ContributionAccess::COMMUNICATION), 403);
            abort_unless($campaign->acceptsPledges(), 404);

            if ($locked->pledge_link_revoked_at && ! $locked->pledge_token_hash) {
                throw ValidationException::withMessages(['kind' => 'The pledge link was revoked. Generate a new link explicitly before sending.']);
            }

            if ($locked->pledge_token_hash) {
                $token = $locked->pledge_token_secret;
                if (! $token || ! hash_equals($locked->pledge_token_hash, hash('sha256', $token))) {
                    throw ValidationException::withMessages(['kind' => 'Regenerate the existing private link before sending.']);
                }
            } else {
                $token = self::newToken();
                $locked->forceFill(['pledge_token_hash' => hash('sha256', $token), 'pledge_token_secret' => $token])->save();
            }

            return route('contribution.pledge.show', ['token' => $token]);
        });
    }

    public function revokeLink(ContributionRecipient $recipient, User $actor): void
    {
        DB::transaction(function () use ($recipient, $actor): void {
            [$campaign, $locked] = $this->lockRecipient($recipient);
            abort_unless(ContributionAccess::allows($campaign, $actor, ContributionAccess::LINKS), 403);
            $locked->forceFill(['pledge_token_hash' => null, 'pledge_token_secret' => null, 'pledge_link_revoked_at' => now()])->save();
            $locked->messageSends()->where(function ($query): void {
                $query->where('kind', 'pledge_request')->orWhere(fn ($card) => $card->where('kind', ContributionCardSendService::KIND)->where('template_layout', 'image_button'))
                    ->orWhere(fn ($sms) => $sms->where('kind', 'custom')->where('channel', 'sms')->where('sms_body_template', 'like', '%#PLEDGE_LINK#%'));
            })->where('status', 'queued')
                ->update(['status' => 'skipped', 'error' => 'Pledge link revoked before sending.', 'updated_at' => now()]);
        });
    }

    public function findPublicRecipient(string $token): ContributionRecipient
    {
        abort_unless(preg_match('/^'.self::TOKEN_PATTERN.'$/D', $token), 404);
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

    public function recordAdmin(ContributionRecipient $recipient, User $actor, mixed $amount, mixed $revision, ?string $reason = null): ContributionPledge
    {
        return DB::transaction(function () use ($recipient, $actor, $amount, $revision, $reason): ContributionPledge {
            [$campaign, $locked] = $this->lockRecipient($recipient);
            abort_unless(ContributionAccess::allows($campaign, $actor, ContributionAccess::PLEDGES), 403);
            abort_unless($campaign->acceptsPledges(), 404);

            $reason = $reason === null ? null : trim($reason);
            \Illuminate\Support\Facades\Validator::make(['reason' => $reason], ['reason' => ['nullable', 'string', 'max:500']])->validate();
            $before = $locked->pledges()->latest('id')->first();
            $pledge = $this->append($campaign, $locked, $amount, $revision, 'admin', $actor->id, $reason);
            if ($before && $before->id !== $pledge->id) {
                AuditLogService::record(action: 'contribution.pledge_adjusted', subject: $locked,
                    eventId: $campaign->event_id, description: 'Administrative pledge adjustment.',
                    oldValues: ['amount' => $before->amount], newValues: ['amount' => $pledge->amount, 'revision_id' => $pledge->id, 'reason' => $reason],
                    userId: $actor->id);
            }
            return $pledge;
        });
    }

    public function cancelAdmin(ContributionRecipient $recipient, User $actor, mixed $revision): ContributionPledge
    {
        $revision = \Illuminate\Support\Facades\Validator::make(['revision' => $revision], [
            'revision' => ['required', 'integer', 'min:1'],
        ])->validate()['revision'];

        return DB::transaction(function () use ($recipient, $actor, $revision): ContributionPledge {
            [$campaign, $locked] = $this->lockRecipient($recipient);
            abort_unless(ContributionAccess::allows($campaign, $actor, ContributionAccess::PLEDGES), 403);
            abort_unless($campaign->acceptsPledges(), 404);

            $latest = $locked->pledges()->orderByDesc('id')->first();
            if (! $latest || (string) $latest->id !== (string) $revision || $latest->amount <= 0) {
                throw ValidationException::withMessages(['revision' => 'The pledge has changed or has already been cancelled. Reload the contributor.']);
            }

            // Keep the previous revisions and all payment records intact.
            $cancelled = $locked->pledges()->create([
                'amount' => 0,
                'source' => 'cancelled',
                'recorded_by' => $actor->id,
            ]);
            AuditLogService::record(action: 'contribution.pledge_cancelled', subject: $locked,
                eventId: $campaign->event_id, description: 'Pledge withdrawn; payments retained.',
                oldValues: ['amount' => $latest->amount], newValues: ['amount' => 0, 'revision_id' => $cancelled->id],
                userId: $actor->id);

            return $cancelled;
        });
    }

    private function lockRecipient(ContributionRecipient $recipient): array
    {
        $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($recipient->contribution_campaign_id);
        $locked = $campaign->recipients()->lockForUpdate()->findOrFail($recipient->id);

        return [$campaign, $locked];
    }

    private function append(ContributionCampaign $campaign, ContributionRecipient $recipient, mixed $amount, mixed $revision, string $source, ?int $actor, ?string $reason = null): ContributionPledge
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
            'reason' => $reason,
        ]);
    }
}
