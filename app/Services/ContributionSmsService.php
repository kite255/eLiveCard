<?php

namespace App\Services;

use App\Jobs\SendContributionSmsJob;
use App\Models\ContributionCampaign;
use App\Models\ContributionMessageSend;
use App\Models\ContributionRecipient;
use App\Models\ContributionReminderSchedule;
use App\Models\User;
use App\Support\ContributionAccess;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ContributionSmsService
{
    public function __construct(private SmsService $sms, private ContributionPledgeService $pledges) {}

    public function enqueue(ContributionRecipient $recipient, User $actor, array $data, ?ContributionReminderSchedule $schedule = null): ContributionMessageSend
    {
        return $this->prepareSend($recipient, $actor, $data, $schedule, true);
    }

    public function sendImmediately(ContributionRecipient $recipient, User $actor, array $data): ContributionMessageSend
    {
        $send = $this->prepareSend($recipient, $actor, $data, null, false);
        $this->process($send->id);
        return $send->fresh();
    }

    private function prepareSend(ContributionRecipient $recipient, User $actor, array $data, ?ContributionReminderSchedule $schedule, bool $dispatch): ContributionMessageSend
    {
        $data = Validator::make($data, [
            'kind' => ['required', Rule::in(array_keys(ContributionMessageSend::kinds()))],
            'language' => ['required', Rule::in(['sw', 'en'])],
            'request_key' => ['required', 'uuid'],
        ])->validate();

        return DB::transaction(function () use ($recipient, $actor, $data, $schedule, $dispatch): ContributionMessageSend {
            if ($schedule) {
                $schedule = ContributionReminderSchedule::query()->lockForUpdate()->findOrFail($schedule->id);
                abort_unless($schedule->status === 'dispatching' && $schedule->maySubmit()
                    && (int) $schedule->contribution_campaign_id === (int) $recipient->contribution_campaign_id
                    && (int) $schedule->created_by === (int) $actor->id
                    && $data['kind'] === 'outstanding_reminder' && $data['language'] === $schedule->language
                    && $data['request_key'] === $schedule->request_key, 403);
            }
            $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($recipient->contribution_campaign_id);
            $record = $campaign->recipients()->lockForUpdate()->findOrFail($recipient->id);
            abort_unless(ContributionAccess::allows($campaign, $actor->fresh(), ContributionAccess::COMMUNICATION), 403);
            $this->checkEligibility($campaign, $record, $data['kind']);
            $phone = $this->checkedPhone($record->phone);

            $existing = $record->messageSends()->where('request_key', $data['request_key'])->first();
            if ($existing) {
                if ($existing->channel !== 'sms' || $existing->kind !== $data['kind'] || $existing->language !== $data['language']) {
                    $this->reject('This request has already been used. Reopen the send action.');
                }
                return $existing;
            }

            if ($record->messageSends()->where('kind', $data['kind'])
                ->whereIn('status', ['queued', 'processing', 'review_required'])->exists()) {
                $this->reject('An earlier message of this type is queued, processing or requires review.');
            }

            $send = $record->messageSends()->create(array_merge($data, [
                'contribution_campaign_id' => $campaign->id,
                'requested_by' => $actor->id,
                'contribution_reminder_schedule_id' => $schedule?->id,
                'channel' => 'sms',
                'phone' => $phone,
                'status' => 'queued',
            ]));
            if ($dispatch) {
                SendContributionSmsJob::dispatch($send->id)->afterCommit();
            }

            return $send;
        });
    }

    public function process(int $id): void
    {
        // A job replay cannot claim a send a second time, even after a timeout.
        if (! ContributionMessageSend::query()->whereKey($id)->where('channel', 'sms')->where('status', 'queued')
            ->update(['status' => 'processing', 'updated_at' => now()])) {
            return;
        }

        $send = ContributionMessageSend::findOrFail($id);
        try {
            $body = DB::transaction(function () use ($send): string {
                if ($send->contribution_reminder_schedule_id) {
                    $schedule = ContributionReminderSchedule::query()->lockForUpdate()->findOrFail($send->contribution_reminder_schedule_id);
                    if (! $schedule->maySubmit()
                        || (int) $schedule->contribution_campaign_id !== (int) $send->contribution_campaign_id
                        || (int) $schedule->created_by !== (int) $send->requested_by) {
                        $this->reject('Scheduled reminder was cancelled, expired or disabled.');
                    }
                }
                $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($send->contribution_campaign_id);
                $recipient = $campaign->recipients()->lockForUpdate()->findOrFail($send->contribution_recipient_id);
                $actor = User::find($send->requested_by);
                abort_unless(ContributionAccess::allows($campaign, $actor, ContributionAccess::COMMUNICATION), 403);
                $this->checkEligibility($campaign, $recipient, $send->kind);
                if ($this->checkedPhone($recipient->phone) !== $send->phone) {
                    $this->reject('Contributor phone changed after queueing.');
                }
                // Log mode never generates or logs a real private link.
                $link = $send->kind === 'pledge_request'
                    ? (config('services.sms.driver', 'log') === 'log'
                        ? '[test link]' : $this->pledges->messagingLink($recipient, $actor))
                    : '';
                return $this->body($send, $campaign, $recipient, $link);
            });
        } catch (Throwable $e) {
            $send->update(['status' => 'skipped', 'error' => $e instanceof ValidationException
                ? $e->validator->errors()->first() : 'Recipient, campaign or authorization no longer available.']);
            return;
        }

        if (config('services.sms.driver', 'log') === 'log') {
            $send->update(['status' => 'logged', 'submitted_at' => now()]);
            return;
        }

        try {
            $result = $this->sms->send($send->phone, $body, 'contribution-'.$send->id.'-'.$send->request_key);
            if (! ($result['success'] ?? false) || ($result['driver'] ?? null) !== 'http') {
                throw new \RuntimeException('Unconfirmed gateway response.');
            }
            $providerId = $result['shoot_id'] ?? $result['message_id'] ?? null;
            if ($providerId === 'contribution-'.$send->id.'-'.$send->request_key) {
                $providerId = null;
            }
            $send->update([
                'status' => 'submitted',
                'provider_message_id' => $providerId,
                'submitted_at' => now(),
            ]);
        } catch (Throwable) {
            // The provider may have accepted the request before a timeout.
            // Never automatically resend or store exception text containing a private link.
            $send->update(['status' => 'review_required', 'error' => 'Gateway outcome uncertain. Verify with the SMS provider before resending.']);
        }
    }

    public function refreshDelivery(ContributionMessageSend $send, User $actor): string
    {
        $send = $send->fresh();
        abort_unless($send && ContributionAccess::allows($send->campaign, $actor->fresh(), ContributionAccess::COMMUNICATION), 403);
        if ($send->channel !== 'sms' || ! config('contribution_messaging.enabled') || ! $send->provider_message_id
            || ! in_array($send->status, ['submitted', 'pending'], true)) {
            $this->reject('This message has no pending provider delivery report.');
        }
        $this->checkedPhone($send->phone);
        if ($send->checked_at && $send->checked_at->gt(now()->subMinute())) {
            $this->reject('Wait one minute before checking the provider again.');
        }
        $send->update(['checked_at' => now()]);
        $response = $this->sms->getDeliveryReport($send->provider_message_id);
        $reports = data_get($response, 'data.data', []);
        if (! ($response['success'] ?? false) || ! is_array($reports)) {
            return 'Report unavailable; submission status unchanged.';
        }
        if (isset($reports['status'])) {
            $reports = [$reports];
        }
        foreach ($reports as $report) {
            if (! is_array($report)) {
                continue;
            }
            $phone = $report['mobile'] ?? $report['phone'] ?? $report['recipient'] ?? null;
            if (! is_string($phone) || ! $this->sms->isTanzanianMobileNumber($phone)
                || $this->sms->formatPhone($phone) !== $send->phone) {
                continue;
            }
            $status = strtolower(trim((string) ($report['status'] ?? $report['provider_status'] ?? '')));
            $status = match ($status) {
                'delivered', 'delivrd', 'delivery_success' => 'delivered',
                'failed', 'undelivered', 'expired', 'rejected' => 'failed',
                'buffered', 'pending', 'queued' => 'pending',
                default => null,
            };
            if ($status) {
                ContributionMessageSend::query()->whereKey($send->id)->whereIn('status', ['submitted', 'pending'])
                    ->update(['status' => $status, 'updated_at' => now()]);
                return 'Provider report: '.$status;
            }
        }
        return 'No matching definitive receipt; submission status unchanged.';
    }

    private function checkedPhone(?string $phone): string
    {
        if (! config('contribution_messaging.enabled')) {
            $this->reject('Contribution SMS is disabled.');
        }
        if (! $this->sms->isTanzanianMobileNumber($phone)) {
            $this->reject('A valid Tanzanian mobile number is required for SMS.');
        }
        $normalized = $this->sms->formatPhone($phone);
        if (! app()->environment('production') || ! config('contribution_messaging.allow_live')
            || parse_url((string) config('app.url'), PHP_URL_HOST) !== 'digital.elive.co.tz') {
            $test = config('contribution_messaging.test_phone');
            if (! $this->sms->isTanzanianMobileNumber($test) || $this->sms->formatPhone($test) !== $normalized) {
                $this->reject('Non-production SMS is restricted to the configured test phone.');
            }
        }
        return $normalized;
    }

    public function eligibleKinds(ContributionCampaign $campaign, ContributionRecipient $recipient): array
    {
        return array_filter(ContributionMessageSend::kinds(), function (string $kind) use ($campaign, $recipient): bool {
            try {
                $this->checkEligibility($campaign, $recipient, $kind);
                return true;
            } catch (ValidationException) {
                return false;
            }
        }, ARRAY_FILTER_USE_KEY);
    }

    public function checkEligibility(ContributionCampaign $campaign, ContributionRecipient $recipient, string $kind): void
    {
        if (! $campaign->acceptsPledges()) {
            $this->reject('SMS requires an active pledge-enabled campaign.');
        }
        $pledged = (int) ($recipient->latestPledge?->amount ?? 0);
        $paid = $recipient->verified_payment_total;
        if ($kind === 'pledge_confirmation' && $pledged <= 0) {
            $this->reject('No pledge has been recorded.');
        }
        if (in_array($kind, ['payment_acknowledgement', 'thank_you'], true) && $paid <= 0) {
            $this->reject('No verified payment has been recorded.');
        }
        if ($kind === 'outstanding_reminder' && $pledged <= $paid) {
            $this->reject('No outstanding pledged balance.');
        }
        if ($kind === 'pledge_request' && $recipient->pledge_link_revoked_at && ! $recipient->pledge_token_hash) {
            $this->reject('The pledge link was revoked. Generate a new link explicitly before sending.');
        }
        if ($kind === 'pledge_request' && $pledged > 0) {
            $this->reject('A pledge already exists. Choose a confirmation or reminder instead.');
        }
    }

    private function body(ContributionMessageSend $send, ContributionCampaign $campaign, ContributionRecipient $recipient, string $link): string
    {
        $name = $recipient->name;
        $title = $campaign->name;
        $pledged = number_format((int) ($recipient->latestPledge?->amount ?? 0));
        $paid = number_format($recipient->verified_payment_total);
        $balance = number_format($recipient->outstanding_amount);
        return $send->language === 'sw'
            ? match ($send->kind) {
                'pledge_request' => "Habari $name, tunaomba ushiriki wako katika $title. Wasilisha ahadi yako hapa: $link Asante.",
                'pledge_confirmation' => "Habari $name, ahadi yako ya TZS $pledged kwa $title imepokelewa. Asante.",
                'payment_acknowledgement' => "Habari $name, tumethibitisha jumla ya michango yako ya TZS $paid kwa $title. Asante.",
                'outstanding_reminder' => "Habari $name, tunakukumbusha kwa heshima salio la ahadi yako kwa $title ni TZS $balance. Asante.",
                'thank_you' => "Habari $name, tunakushukuru kwa mchango wako wa TZS $paid kwa $title.",
            }
            : match ($send->kind) {
                'pledge_request' => "Hello $name, we invite you to support $title. Submit your pledge here: $link Thank you.",
                'pledge_confirmation' => "Hello $name, your pledge of TZS $pledged for $title has been received. Thank you.",
                'payment_acknowledgement' => "Hello $name, we have verified your total contributions of TZS $paid for $title. Thank you.",
                'outstanding_reminder' => "Hello $name, a gentle reminder that your remaining pledge for $title is TZS $balance. Thank you.",
                'thank_you' => "Hello $name, thank you for your contribution of TZS $paid towards $title.",
            };
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['kind' => $message]);
    }
}
