<?php

namespace App\Services;

use App\Jobs\SendContributionCardJob;
use App\Models\ContributionCampaign;
use App\Models\ContributionMessageSend;
use App\Models\ContributionRecipient;
use App\Models\User;
use App\Support\ContributionAccess;
use App\Support\WhatsAppPhone;
use App\Support\WhatsAppStagingRecipient;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

class ContributionCardSendService
{
    public const KIND = 'contribution_card';

    public function __construct(private WhatsAppApiCloudService $whatsapp, private ContributionWhatsAppService $messages, private ContributionPledgeService $pledges) {}

    public static function previouslySubmitted(ContributionRecipient $recipient): bool
    {
        return filled($recipient->sent_at) || in_array($recipient->whatsapp_status, ['submitted', 'sent', 'delivered', 'read', 'replied'], true)
            || in_array($recipient->send_status, ['submitted', 'sent', 'delivered', 'read'], true);
    }

    public function request(ContributionRecipient $recipient, User $actor, string $key, bool $resend = false, bool $queue = false, string $language = 'sw'): ContributionMessageSend
    {
        Validator::make(['request_key' => $key, 'language' => $language], ['request_key' => ['required', 'uuid'], 'language' => ['required', 'in:sw,en']])->validate();
        $send = DB::transaction(function () use ($recipient, $actor, $key, $resend, $queue, $language): ContributionMessageSend {
            $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($recipient->contribution_campaign_id);
            $record = $campaign->recipients()->lockForUpdate()->findOrFail($recipient->id);
            abort_unless(ContributionAccess::allows($campaign, $actor->fresh(), ContributionAccess::CARDS), 403);
            $existing = $record->messageSends()->where('request_key', $key)->first();
            if ($existing) {
                if ($existing->kind !== self::KIND || $existing->channel !== 'whatsapp') {
                    $this->reject('Request already used. Reopen the action.');
                }
                return $existing;
            }
            if ($campaign->supportsPledges()) {
                abort_unless(ContributionAccess::allows($campaign, $actor->fresh(), ContributionAccess::COMMUNICATION), 403);
            }
            [$phone, $name, $templateLanguage, $layout, $sender, $base] = $this->definition($campaign, $record, $language);
            if ($record->messageSends()->where(function ($query) use ($layout): void {
                $query->where('kind', self::KIND);
                if ($layout === 'image_button') {
                    $query->orWhere(fn ($message) => $message->where('kind', 'pledge_request')->where('channel', 'whatsapp'));
                }
            })->whereIn('status', ['queued', 'processing', 'review_required'])->exists()) {
                $this->reject('A card request is pending or requires review. Open Message History.');
            }
            if (self::previouslySubmitted($record) && ! $resend) {
                $this->reject('Card previously submitted. Use Resend Card.');
            }
            if ($record->whatsapp_status === 'failed' && ! $resend
                && ! $record->messageSends()->where('kind', self::KIND)->where('status', 'failed')->exists()) {
                $this->reject('Legacy card failure: verify delivery before using Resend Card.');
            }
            $send = $record->messageSends()->create([
                'contribution_campaign_id' => $campaign->id, 'requested_by' => $actor->id,
                'request_key' => $key, 'kind' => self::KIND, 'language' => $layout === 'image_button' ? $language : (str_starts_with($templateLanguage, 'sw') ? 'sw' : 'en'),
                'phone' => $phone, 'status' => 'queued', 'channel' => 'whatsapp',
                'template_name' => $name, 'template_language' => $templateLanguage, 'template_layout' => $layout, 'button_base_url' => $base,
                'provider_sender_id' => $sender,
            ]);
            if ($queue) {
                SendContributionCardJob::dispatch($record->id, sendId: $send->id)->afterCommit();
            }
            return $send;
        });

        if (! $queue) {
            $this->process($send->id);
        }
        return $send->fresh();
    }

    public function process(int $id): void
    {
        if (! ContributionMessageSend::query()->whereKey($id)->where('kind', self::KIND)
            ->where('status', 'queued')->update(['status' => 'processing', 'updated_at' => now()])) {
            return;
        }
        $send = ContributionMessageSend::findOrFail($id);
        try {
            [$recipient, $template, $imageUrl, $suffix, $body] = DB::transaction(function () use ($send): array {
                $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($send->contribution_campaign_id);
                $recipient = $campaign->recipients()->lockForUpdate()->findOrFail($send->contribution_recipient_id);
                abort_unless(ContributionAccess::allows($campaign, User::find($send->requested_by), ContributionAccess::CARDS), 403);
                $actor = User::find($send->requested_by);
                if ($campaign->supportsPledges()) {
                    abort_unless(ContributionAccess::allows($campaign, $actor, ContributionAccess::COMMUNICATION), 403);
                }
                [$phone, $name, $language, $layout, $sender, $base] = $this->definition($campaign, $recipient, $send->language);
                if ([$phone, $name, $language, $layout, $sender, $base] !== [$send->phone, $send->template_name, $send->template_language, $send->template_layout, $send->provider_sender_id, $send->button_base_url]) {
                    $this->reject('Recipient phone, template or sender changed after queueing.');
                }
                if ($layout !== 'image_button' || $sender === null) {
                    return [$recipient, [$name, $language, $layout === 'image_name'], null, null, []];
                }

                $link = $this->pledges->messagingLink($recipient, $actor);
                if (! str_starts_with($link, $base)) {
                    $this->reject('The private pledge link does not match the approved button URL base.');
                }
                $suffix = substr($link, strlen($base));
                if (! preg_match('/^'.ContributionPledgeService::TOKEN_PATTERN.'$/D', $suffix)) {
                    $this->reject('Invalid pledge button token.');
                }
                $imageUrl = Storage::disk('public')->url($recipient->generated_card_path);
                if (! str_starts_with($imageUrl, 'http://') && ! str_starts_with($imageUrl, 'https://')) {
                    $imageUrl = url($imageUrl);
                }
                $clean = fn (string $text): string => trim(preg_replace('/\s+/u', ' ', $text) ?? '');
                return [$recipient, [$name, $language, false], $imageUrl, $suffix, [$clean($recipient->name), $clean($campaign->name)]];
            });
        } catch (Throwable $exception) {
            $send->update(['status' => 'skipped', 'error' => $exception instanceof ValidationException
                ? $exception->validator->errors()->first() : 'Campaign, recipient or sending authorization is no longer available.']);
            return;
        }

        if ($send->template_layout === 'image_button' && $send->provider_sender_id === null) {
            $send->update(['status' => 'logged', 'submitted_at' => now()]);
            return;
        }

        try {
            if ($send->template_layout === 'image_button') {
                $providerId = $this->whatsapp->submitContributionManagementTemplate(
                    '+'.$send->phone, $send->template_name, $send->template_language, $body, $imageUrl, $suffix,
                );
                DB::transaction(function () use ($send, $recipient, $providerId): void {
                    $send->update(['status' => 'submitted', 'provider_message_id' => $providerId, 'submitted_at' => now()]);
                    $recipient->forceFill([
                        'send_status' => ContributionRecipient::STATUS_SENT, 'whatsapp_status' => 'submitted',
                        'provider_message_id' => $providerId, 'sent_at' => now(), 'failed_at' => null,
                        'delivered_at' => null, 'read_at' => null, 'last_error' => null,
                    ])->saveQuietly();
                });
                return;
            }
            $response = $this->whatsapp->sendContributionRecipient($recipient, $template);
            $providerId = trim((string) data_get($response, 'messages.0.id'));
            if ($providerId === '' || strlen($providerId) > 255) {
                throw new \RuntimeException('Submission not confirmed.');
            }
            $send->update(['status' => 'submitted', 'provider_message_id' => $providerId, 'submitted_at' => now()]);
        } catch (Throwable) {
            $send->update(['status' => 'review_required', 'error' => 'Card submission outcome uncertain. Verify with the provider before resending.']);
        }
    }

    private function definition(ContributionCampaign $campaign, ContributionRecipient $recipient, string $language): array
    {
        if (! $campaign->supportsCards() || $campaign->status !== ContributionCampaign::STATUS_ACTIVE) {
            $this->reject('Card delivery requires an active card-enabled campaign.');
        }
        if ($recipient->generation_status !== ContributionRecipient::STATUS_GENERATED || blank($recipient->generated_card_path)
            || ! Storage::disk('public')->exists($recipient->generated_card_path)) {
            $this->reject('Generate the contribution card first.');
        }
        if ($campaign->supportsPledges()) {
            return $this->messages->pledgeCardDefinition($campaign, $recipient, $language);
        }
        $phone = WhatsAppPhone::normalize($recipient->phone);
        $sender = (string) config('services.whatsapp.phone_number_id');
        if (! $phone || ! config('services.whatsapp.enabled') || $sender === '' || blank(config('services.whatsapp.access_token'))) {
            $this->reject('WhatsApp sending is disabled, unconfigured, or the phone number is invalid.');
        }
        try {
            WhatsAppStagingRecipient::ensureAllowed($phone);
            [$name, $language, $includeName] = $this->whatsapp->contributionCardDefinition($campaign);
        } catch (Throwable) {
            $this->reject('The approved card template or permitted test recipient is unavailable.');
        }
        return [ltrim($phone, '+'), (string) $name, (string) $language, $includeName ? 'image_name' : 'image_static', $sender, null];
    }

    private function reject(string $message): never
    {
        throw ValidationException::withMessages(['card' => $message]);
    }
}
