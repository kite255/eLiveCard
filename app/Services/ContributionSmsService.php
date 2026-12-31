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
            'kind' => ['required', Rule::in(array_keys(self::smsKinds()))],
            'language' => ['required', Rule::in(['sw', 'en'])],
            'request_key' => ['required', 'uuid'],
            'sms_body_template' => ['nullable', 'string', 'max:600'],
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
            $data['sms_body_template'] = $this->validatedTemplate($campaign, $record, $data['kind'], $data['language'], $data['sms_body_template'] ?? null);
            $phone = $this->checkedPhone($record->phone);

            $existing = $record->messageSends()->where('request_key', $data['request_key'])->first();
            if ($existing) {
                if ($existing->channel !== 'sms' || $existing->kind !== $data['kind'] || $existing->language !== $data['language']
                    || ($existing->sms_body_template ?? self::defaultTemplate($existing->kind, $existing->language)) !== $data['sms_body_template']) {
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
                $template = $this->validatedTemplate($campaign, $recipient, $send->kind, $send->language, $send->sms_body_template);
                $link = str_contains($template, '#PLEDGE_LINK#')
                    ? (config('services.sms.driver', 'log') === 'log'
                        ? '[test link]' : $this->pledges->messagingLink($recipient, $actor))
                    : '';
                return $this->renderTemplate($template, $campaign, $recipient, $link);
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

    public function eligibleKinds(ContributionCampaign $campaign, ContributionRecipient $recipient, bool $includeCustom = false): array
    {
        return array_filter($includeCustom ? self::smsKinds() : ContributionMessageSend::kinds(), function (string $kind) use ($campaign, $recipient): bool {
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
        if ($kind === 'custom') {
            if ($campaign->status !== ContributionCampaign::STATUS_ACTIVE) {
                $this->reject('Custom SMS requires an active campaign.');
            }
            return;
        }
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

    public static function smsKinds(): array
    {
        return ContributionMessageSend::kinds() + ['custom' => 'Custom SMS'];
    }

    public static function campaignKinds(ContributionCampaign $campaign): array
    {
        return $campaign->acceptsPledges() ? self::smsKinds() : ['custom' => 'Custom SMS'];
    }

    public static function defaultTemplate(?string $kind, ?string $language): string
    {
        return $language === 'en'
            ? match ($kind) {
                'pledge_request' => 'Hello #NAME#, we invite you to support #CAMPAIGN_NAME#. Submit your pledge here: #PLEDGE_LINK# Thank you.',
                'pledge_confirmation' => 'Hello #NAME#, your pledge of TZS #PLEDGED_AMOUNT# for #CAMPAIGN_NAME# has been received. Thank you.',
                'payment_acknowledgement' => 'Hello #NAME#, we have verified your total contributions of TZS #PAID_AMOUNT# for #CAMPAIGN_NAME#. Thank you.',
                'outstanding_reminder' => 'Hello #NAME#, a gentle reminder that your remaining pledge for #CAMPAIGN_NAME# is TZS #OUTSTANDING_AMOUNT#. Thank you.',
                'thank_you' => 'Hello #NAME#, thank you for your contribution of TZS #PAID_AMOUNT# towards #CAMPAIGN_NAME#.',
                default => '',
            }
            : match ($kind) {
                'pledge_request' => 'Habari #NAME#, tunaomba ushiriki wako katika #CAMPAIGN_NAME#. Wasilisha ahadi yako hapa: #PLEDGE_LINK# Asante.',
                'pledge_confirmation' => 'Habari #NAME#, ahadi yako ya TZS #PLEDGED_AMOUNT# kwa #CAMPAIGN_NAME# imepokelewa. Asante.',
                'payment_acknowledgement' => 'Habari #NAME#, tumethibitisha jumla ya michango yako ya TZS #PAID_AMOUNT# kwa #CAMPAIGN_NAME#. Asante.',
                'outstanding_reminder' => 'Habari #NAME#, tunakukumbusha kwa heshima salio la ahadi yako kwa #CAMPAIGN_NAME# ni TZS #OUTSTANDING_AMOUNT#. Asante.',
                'thank_you' => 'Habari #NAME#, tunakushukuru kwa mchango wako wa TZS #PAID_AMOUNT# kwa #CAMPAIGN_NAME#.',
                default => '',
            };
    }

    public function validatedTemplate(ContributionCampaign $campaign, ContributionRecipient $recipient, string $kind, string $language, ?string $input): string
    {
        $template = trim($input ?? '') ?: self::defaultTemplate($kind, $language);
        if ($template === '' || mb_strlen($template) > 600) {
            throw ValidationException::withMessages(['sms_body_template' => 'Enter an SMS of 1 to 600 characters.']);
        }
        $allowed = ['#NAME#', '#CAMPAIGN_NAME#'];
        if ($campaign->supportsPledges()) {
            $allowed = array_merge($allowed, ['#PLEDGED_AMOUNT#', '#PAID_AMOUNT#', '#OUTSTANDING_AMOUNT#']);
            if (in_array($kind, ['pledge_request', 'custom'], true)) {
                $allowed[] = '#PLEDGE_LINK#';
            }
        }
        preg_match_all('/#[A-Za-z][A-Za-z0-9_]*#/', $template, $matches);
        if (array_diff($matches[0], $allowed)) {
            throw ValidationException::withMessages(['sms_body_template' => 'Use only the supported placeholders for this message type.']);
        }
        if (preg_match('#https?://[^\s]+/p/[A-Za-z0-9_-]+#i', $template)) {
            throw ValidationException::withMessages(['sms_body_template' => 'Use #PLEDGE_LINK# rather than pasting a private pledge URL.']);
        }
        if ($kind === 'pledge_request' && ! str_contains($template, '#PLEDGE_LINK#')) {
            throw ValidationException::withMessages(['sms_body_template' => 'Pledge requests must include #PLEDGE_LINK#.']);
        }
        if (str_contains($template, '#PLEDGE_LINK#') && (! $campaign->acceptsPledges()
            || ($recipient->pledge_link_revoked_at && ! $recipient->pledge_token_hash))) {
            throw ValidationException::withMessages(['sms_body_template' => 'The pledge link is unavailable or revoked. Generate it explicitly before sending.']);
        }

        return $template;
    }

    public function renderTemplate(string $template, ContributionCampaign $campaign, ContributionRecipient $recipient, string $link = '[private pledge link]'): string
    {
        return strtr($template, [
            '#NAME#' => $recipient->name,
            '#CAMPAIGN_NAME#' => $campaign->name,
            '#PLEDGED_AMOUNT#' => number_format((int) ($recipient->latestPledge?->amount ?? 0)),
            '#PAID_AMOUNT#' => number_format($recipient->verified_payment_total),
            '#OUTSTANDING_AMOUNT#' => number_format($recipient->outstanding_amount),
            '#PLEDGE_LINK#' => $link,
        ]);
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['kind' => $message]);
    }
}
