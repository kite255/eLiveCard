<?php

namespace App\Services;

use App\Jobs\SendContributionWhatsAppJob;
use App\Models\ContributionCampaign;
use App\Models\ContributionMessageSend;
use App\Models\ContributionRecipient;
use App\Models\User;
use App\Support\ContributionAccess;
use App\Support\WhatsAppPhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ContributionWhatsAppService
{
    public function __construct(
        private WhatsAppApiCloudService $whatsapp,
        private ContributionPledgeService $pledges,
        private ContributionSmsService $eligibility,
        private ContributionWhatsAppImageService $images,
    ) {}

    public function enqueue(ContributionRecipient $recipient, User $actor, array $data): ContributionMessageSend
    {
        return $this->prepareSend($recipient, $actor, $data, true);
    }

    public function sendImmediately(ContributionRecipient $recipient, User $actor, array $data): ContributionMessageSend
    {
        $send = $this->prepareSend($recipient, $actor, $data, false);
        $this->process($send->id);
        return $send->fresh();
    }

    private function prepareSend(ContributionRecipient $recipient, User $actor, array $data, bool $dispatch): ContributionMessageSend
    {
        $data = Validator::make($data, [
            'kind' => ['required', Rule::in(array_keys(ContributionMessageSend::kinds()))],
            'language' => ['required', Rule::in(['sw', 'en'])],
            'request_key' => ['required', 'uuid'],
        ])->validate();

        return DB::transaction(function () use ($recipient, $actor, $data, $dispatch): ContributionMessageSend {
            $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($recipient->contribution_campaign_id);
            $record = $campaign->recipients()->lockForUpdate()->findOrFail($recipient->id);
            abort_unless(ContributionAccess::allows($campaign, $actor->fresh(), ContributionAccess::COMMUNICATION), 403);
            $this->eligibility->checkEligibility($campaign, $record, $data['kind']);
            $phone = $this->checkedPhone($record->phone);
            [$template, $language, $sender, $layout, $buttonBase] = $this->definition($campaign, $data['kind'], $data['language']);

            $existing = $record->messageSends()->where('request_key', $data['request_key'])->first();
            if ($existing) {
                if ($existing->channel !== 'whatsapp' || $existing->kind !== $data['kind'] || $existing->language !== $data['language']) {
                    $this->reject('This request has already been used. Reopen the send action.');
                }
                return $existing;
            }
            if ($record->messageSends()->where(function ($query) use ($data): void {
                $query->where('kind', $data['kind']);
                if ($data['kind'] === 'pledge_request') {
                    $query->orWhere(fn ($card) => $card->where('kind', ContributionCardSendService::KIND)->where('template_layout', 'image_button'));
                }
            })->whereIn('status', ['queued', 'processing', 'review_required'])->exists()) {
                $this->reject('An earlier message of this type is queued, processing or requires review.');
            }

            $send = $record->messageSends()->create(array_merge($data, [
                'contribution_campaign_id' => $campaign->id, 'requested_by' => $actor->id,
                'phone' => $phone, 'status' => 'queued', 'channel' => 'whatsapp',
                'template_name' => $template, 'template_language' => $language, 'provider_sender_id' => $sender,
                'template_layout' => $layout, 'button_base_url' => $buttonBase,
            ]));
            if ($dispatch) {
                SendContributionWhatsAppJob::dispatch($send->id)->afterCommit();
            }
            return $send;
        });
    }

    public function process(int $id): void
    {
        if (! ContributionMessageSend::query()->whereKey($id)->where('channel', 'whatsapp')->where('kind', '!=', ContributionCardSendService::KIND)->where('status', 'queued')
            ->update(['status' => 'processing', 'updated_at' => now()])) {
            return;
        }
        $send = ContributionMessageSend::findOrFail($id);

        try {
            [$parameters, $imageUrl, $buttonSuffix] = DB::transaction(function () use ($send): array {
                $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($send->contribution_campaign_id);
                $recipient = $campaign->recipients()->lockForUpdate()->findOrFail($send->contribution_recipient_id);
                $actor = User::find($send->requested_by);
                abort_unless(ContributionAccess::allows($campaign, $actor, ContributionAccess::COMMUNICATION), 403);
                $this->eligibility->checkEligibility($campaign, $recipient, $send->kind);
                if ($this->checkedPhone($recipient->phone) !== $send->phone) {
                    $this->reject('Contributor phone changed after queueing.');
                }
                [$template, $language, $sender, $layout, $buttonBase] = $this->definition($campaign, $send->kind, $send->language);
                if ($template !== $send->template_name || $language !== $send->template_language || $sender !== $send->provider_sender_id
                    || $layout !== ($send->template_layout ?? 'body') || $buttonBase !== $send->button_base_url) {
                    $this->reject('The WhatsApp template or sender changed after queueing.');
                }

                $clean = fn (string $text): string => trim(preg_replace('/\s+/u', ' ', $text) ?? '');
                $body = [$clean($recipient->name), $clean($campaign->name)];
                if ($layout === 'image_button') {
                    if (config('contribution_messaging.whatsapp_mode') === 'log') {
                        return [$body, null, null]; // no private token or actual media is sent
                    }
                    $image = $this->images->imageUrl($campaign, $recipient);
                    $link = $this->pledges->messagingLink($recipient, $actor);
                    if (! str_starts_with($link, $buttonBase)) {
                        $this->reject('The pledge link does not match the approved button URL base.');
                    }
                    $suffix = substr($link, strlen($buttonBase));
                    if (! preg_match('/^'.ContributionPledgeService::TOKEN_PATTERN.'$/D', $suffix)) {
                        $this->reject('Invalid pledge button token.');
                    }
                    return [$body, $image, $suffix];
                }

                $body[] = match ($send->kind) {
                    'pledge_confirmation' => number_format((int) $recipient->latestPledge?->amount),
                    'payment_acknowledgement', 'thank_you' => number_format($recipient->verified_payment_total),
                    'outstanding_reminder' => number_format($recipient->outstanding_amount),
                };
                return [$body, null, null];
            });
        } catch (Throwable $e) {
            $send->update(['status' => 'skipped', 'error' => $e instanceof ValidationException
                ? $e->validator->errors()->first() : 'Recipient, campaign or authorization no longer available.']);
            return;
        }

        if (config('contribution_messaging.whatsapp_mode') === 'log') {
            $send->update(['status' => 'logged', 'submitted_at' => now()]);
            return;
        }

        try {
            $id = $this->whatsapp->submitContributionManagementTemplate(
                '+'.$send->phone, $send->template_name, $send->template_language, $parameters, $imageUrl, $buttonSuffix,
            );
            $send->update(['status' => 'submitted', 'provider_message_id' => $id, 'submitted_at' => now()]);
        } catch (Throwable) {
            $send->update(['status' => 'review_required', 'error' => 'WhatsApp outcome uncertain. Verify with Meta before resending.']);
        }
    }

    private function checkedPhone(?string $phone): string
    {
        if (! config('contribution_messaging.whatsapp_enabled')) {
            $this->reject('Contribution WhatsApp messaging is disabled.');
        }
        $phone = WhatsAppPhone::normalize((string) $phone);
        if (! $phone) {
            $this->reject('Enter a valid WhatsApp number.');
        }
        if (! app()->environment('production') || ! config('contribution_messaging.whatsapp_allow_live')
            || parse_url((string) config('app.url'), PHP_URL_HOST) !== 'digital.elive.co.tz') {
            $allowed = WhatsAppPhone::normalize((string) config('contribution_messaging.whatsapp_test_phone'));
            if (! $allowed || $allowed !== $phone) {
                $this->reject('WhatsApp test messaging is restricted to the configured test phone.');
            }
        }
        return ltrim($phone, '+');
    }

    /** Preview template parameters without submitting, generating links, or exposing provider credentials. */
    public function outstandingReminderPreview(ContributionCampaign $campaign, ContributionRecipient $recipient, string $language): string
    {
        try {
            [$template, $code] = $this->definition($campaign, 'outstanding_reminder', $language);
            $label = "Approved template: {$template} ({$code}).";
        } catch (ValidationException) {
            $label = 'WhatsApp template or delivery configuration is not ready.';
        }

        $clean = fn (string $text): string => trim(preg_replace('/\\s+/u', ' ', $text) ?? '');
        return $label.' Parameter 1: '.$clean($recipient->name).' · Parameter 2: '.$clean($campaign->name)
            .' · Parameter 3: '.number_format($recipient->outstanding_amount)
            .'. Meta supplies the approved message wording; values are checked again before sending.';
    }

    /** Resolve the same assigned pledge-request template for a personalized card. */
    public function pledgeCardDefinition(ContributionCampaign $campaign, ContributionRecipient $recipient, string $language): array
    {
        if (! $campaign->acceptsPledges() || ! in_array($language, ['sw', 'en'], true)) {
            $this->reject('Choose a valid language for an active pledge-enabled campaign.');
        }
        if ($recipient->pledge_link_revoked_at && ! $recipient->pledge_token_hash) {
            $this->reject('The pledge link was revoked. Generate a new link explicitly before sending.');
        }
        $phone = $this->checkedPhone($recipient->phone);
        [$name, $code, $sender, $layout, $base] = $this->definition($campaign, 'pledge_request', $language);
        if ($sender !== null) {
            try {
                \App\Support\WhatsAppStagingRecipient::ensureAllowed($phone);
            } catch (\Throwable) {
                $this->reject('Staging WhatsApp sending is restricted to the configured test phone.');
            }
        }

        return [$phone, $name, $code, $layout, $sender, $base];
    }

    /** @return array{string, string, string|null, string, string|null} */
    private function definition(ContributionCampaign $campaign, string $kind, string $language): array
    {
        $assigned = ContributionWhatsAppTemplateRegistry::assignment($campaign, $kind.'_'.$language);
        $template = $assigned?->name ?? (string) config("contribution_messaging.whatsapp_templates.{$kind}.{$language}");
        $code = $assigned?->language_code ?? (string) config("contribution_messaging.whatsapp_languages.{$language}");
        if (! preg_match('/^[a-z0-9_]{1,255}$/D', $template) || ! preg_match('/^[a-z]{2}(?:_[A-Z]{2})?$/D', $code)) {
            $this->reject('Configure the exact approved WhatsApp template and language first.');
        }
        $layout = $kind === 'pledge_request' ? 'image_button' : 'body';
        $buttonBase = $layout === 'image_button' ? ($assigned?->button_base_url ?? (string) config('contribution_messaging.whatsapp_pledge_button_base')) : null;
        if ($buttonBase !== null && ! preg_match('#^https://[A-Za-z0-9.-]+/p/$#D', $buttonBase)) {
            $this->reject('Configure the approved HTTPS pledge button base, ending in /p/.');
        }
        $mode = config('contribution_messaging.whatsapp_mode');
        if ($mode === 'log') {
            return [$template, $code, null, $layout, $buttonBase];
        }
        if ($buttonBase !== null) {
            $probe = 'AbCdEf0123456789';
            if (route('contribution.pledge.show', ['token' => $probe]) !== $buttonBase.$probe) {
                $this->reject('The approved pledge button base must match this environment. Use a separate staging template.');
            }
            if ($template === 'contribution_request_sw' && $buttonBase !== 'https://digital.elive.co.tz/p/') {
                $this->reject('The approved production template cannot use a staging button base.');
            }
        }
        $sender = trim((string) config('services.whatsapp.phone_number_id'));
        if ($mode !== 'live' || ! config('services.whatsapp.enabled') || config('services.whatsapp.driver') !== 'meta_cloud_api'
            || blank(config('services.whatsapp.access_token')) || $sender === ''
            || ! filter_var(config('services.whatsapp.verify_webhook_signature', true), FILTER_VALIDATE_BOOL) || blank(config('services.whatsapp.app_secret'))) {
            $this->reject('WhatsApp Cloud API and signed delivery callbacks must be configured.');
        }
        return [$template, $code, $sender, $layout, $buttonBase];
    }

    /** Called only from the existing signed webhook handler. Returns true for known contribution IDs. */
    public function applyDeliveryStatus(array $status, array $sourceMetadata): bool
    {
        $id = $status['id'] ?? null;
        if (! is_string($id) || $id === '' || strlen($id) > 255) {
            return false;
        }

        return DB::transaction(function () use ($id, $status, $sourceMetadata): bool {
            $matches = ContributionMessageSend::query()->where('channel', 'whatsapp')
                ->where('provider_message_id', $id)->limit(2)->lockForUpdate()->get();
            if ($matches->isEmpty()) {
                return false;
            }
            if ($matches->count() !== 1) {
                return true;
            }
            $send = $matches->first();
            $fromSender = (string) ($sourceMetadata['phone_number_id'] ?? '');
            $phone = WhatsAppPhone::normalize('+'.ltrim((string) ($status['recipient_id'] ?? ''), '+'));
            if (! filter_var(config('services.whatsapp.verify_webhook_signature', true), FILTER_VALIDATE_BOOL)
                || blank(config('services.whatsapp.app_secret'))
                || ! $phone || ltrim($phone, '+') !== $send->phone
                || blank($send->provider_sender_id) || $fromSender !== $send->provider_sender_id
                || $fromSender !== (string) config('services.whatsapp.phone_number_id')) {
                return true;
            }
            $incoming = (string) ($status['status'] ?? '');
            $order = ['submitted' => 0, 'sent' => 1, 'failed' => 1, 'delivered' => 2, 'read' => 3];
            if (! in_array($incoming, ['sent', 'failed', 'delivered', 'read'], true)
                || ! array_key_exists($send->status, $order) || $order[$incoming] < $order[$send->status]
                || ($send->status === 'failed' && $incoming === 'sent')) {
                return true;
            }
            $send->update([
                'status' => $incoming, 'checked_at' => now(),
                'error' => $incoming === 'failed' ? 'Meta reported a delivery failure.' : null,
            ]);
            if ($send->kind === ContributionCardSendService::KIND && $send->template_layout === 'image_button') {
                // Combined cards use the private outbox, not the raw legacy payload log.
                $updates = ['whatsapp_status' => $incoming];
                if ($incoming === 'delivered') {
                    $updates['delivered_at'] = now();
                } elseif ($incoming === 'read') {
                    $updates['read_at'] = now();
                } elseif ($incoming === 'failed') {
                    $updates += ['send_status' => ContributionRecipient::STATUS_FAILED, 'failed_at' => now(),
                        'last_error' => 'Meta reported a delivery failure.'];
                }
                ContributionRecipient::query()->whereKey($send->contribution_recipient_id)
                    ->where('provider_message_id', $id)->update($updates);
                return true;
            }
            return $send->kind !== ContributionCardSendService::KIND; // Let legacy card receipt tracking update the card and log as well.
        });
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['kind' => $message]);
    }
}
