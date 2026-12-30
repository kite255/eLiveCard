<?php

namespace App\Services;

use App\Models\GeneratedCard;
use App\Models\Invitee;
use App\Models\MessageTemplate;
use App\Models\ContributionRecipient;
use App\Support\WhatsAppPhone;
use Carbon\Carbon;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class WhatsAppApiCloudService
{
    public function sendInvitation(
        Invitee $invitee,
        string $languageCode = MessageTemplate::LANGUAGE_ENGLISH,
        ?int $messageTemplateId = null,
    ): array {
        $invitee->loadMissing([
            'event',
            'cardType',
        ]);

        $event = $invitee->event;

        if (! $event) {
            throw new RuntimeException(
                'The selected invitee is not attached to an event.'
            );
        }

        if (blank($invitee->phone)) {
            throw new RuntimeException(
                'The selected invitee does not have a phone number.'
            );
        }

        if (blank($invitee->short_code)) {
            throw new RuntimeException(
                'The invitee does not have a short code required for WhatsApp RSVP and location buttons.'
            );
        }

        $languageCode = $this->normalizeLanguage($languageCode);

        $messageTemplate = $messageTemplateId
            ? MessageTemplate::query()
                ->whereKey($messageTemplateId)
                ->where('channel', MessageTemplate::CHANNEL_WHATSAPP)
                ->where('type', MessageTemplate::TYPE_INVITATION)
                ->where('status', MessageTemplate::STATUS_ACTIVE)
                ->where('whatsapp_language_code', $languageCode)
                ->where(function ($query) use ($event): void {
                    $query
                        ->where('event_id', $event->id)
                        ->orWhereNull('event_id');
                })
                ->first()
            : MessageTemplate::activeWhatsappTemplate(
                eventId: (int) $event->id,
                type: MessageTemplate::TYPE_INVITATION,
                language: $languageCode,
            );

        if (WhatsAppPurposeRouter::enabled()) {
            $configured = WhatsAppPurposeRouter::template('invitation');
            if (! $configured || ($messageTemplateId && (int) $configured->id !== $messageTemplateId)) {
                throw new RuntimeException('The configured invitation template is unavailable or the queued selection is outdated.');
            }
            $messageTemplate = $configured;
            $languageCode = $configured->whatsapp_language_code;
        }

        if (! $messageTemplate) {
            throw new RuntimeException(
                "No active {$this->languageLabel($languageCode)} WhatsApp invitation template was found."
            );
        }

        if (blank($messageTemplate->whatsapp_template_name)) {
            throw new RuntimeException(
                'The selected WhatsApp invitation template does not have a Meta template name.'
            );
        }

        $imageUrl = $this->resolveCardImageUrl($invitee);

        if (blank($imageUrl)) {
            throw new RuntimeException(
                'The WhatsApp invitation template requires an image header, but no public invitation-card image was found.'
            );
        }

        /*
         * Meta invitation template:
         *
         * HEADER
         * Image
         *
         * BODY
         * {{1}} Invitee name
         * {{2}} Event name
         * {{3}} Card type
         * {{4}} Venue
         * {{5}} Event time
         *
         * BUTTON 0
         * Attending / Nitahudhuria
         *
         * BUTTON 1
         * Not Attending / Sitahudhuria
         *
         * BUTTON 2
         * LOCATION / ENEO
         * https://digital.elive.co.tz/l/{{1}}
         *
         * For the URL button, Meta expects only the dynamic suffix:
         * $invitee->short_code
         */
        /*
         * Controlled invitation payload.
         *
         * The image header and five body parameters have already been accepted
         * by Meta. Restore only the dynamic LOCATION / ENEO URL parameter here.
         *
         * The approved Meta button URL is:
         * https://digital.elive.co.tz/l/{{1}}
         *
         * Therefore the runtime parameter must be only the invitee short code,
         * for example: AF1GAK
         *
         * Quick-reply runtime payloads remain intentionally omitted for now.
         */
        $components = [
            $this->imageHeaderComponent($imageUrl),

            [
                'type' => 'body',
                'parameters' => [
                    $this->textParameter(
                        $invitee->name
                    ),

                    $this->textParameter(
                        $event->title
                            ?? $event->name
                            ?? 'Event'
                    ),

                    $this->textParameter(
                        $invitee->cardType?->name
                            ?? $invitee->card_type
                            ?? 'Invitation'
                    ),

                    $this->textParameter(
                        $event->venue_name
                            ?? $event->venue
                            ?? 'Venue will be communicated'
                    ),

                    $this->textParameter(
                        $this->formatEventTime($event)
                    ),
                ],
            ],

        ];

        $definition = config('whatsapp_templates.invitation');
        $quickReplyLocation = ($definition['buttons'][2] ?? null) === 'QUICK_REPLY'
            && $messageTemplate->whatsapp_template_name === ($definition['name'] ?? null)
            && $languageCode === ($definition['language'] ?? null);

        if ($quickReplyLocation) {
            foreach (['rsvp_attending', 'rsvp_not_attending', 'location'] as $index => $action) {
                $components[] = $this->quickReplyButtonComponent(
                    index: $index,
                    payload: $action.':'.$invitee->short_code,
                );
            }
        } else {
            $components[] = $this->urlButtonComponent(index: 2, value: (string) $invitee->short_code);
        }

        return $this->sendTemplate(
            phone: (string) $invitee->phone,
            templateName: (string) $messageTemplate->whatsapp_template_name,
            languageCode: $languageCode,
            components: $components,
            invitee: $invitee,
            messageType: MessageTemplate::TYPE_INVITATION,
        );
    }

    public function sendEnglishInvitation(
        Invitee $invitee
    ): array {
        return $this->sendInvitation(
            invitee: $invitee,
            languageCode: MessageTemplate::LANGUAGE_ENGLISH,
        );
    }

    public function sendSwahiliInvitation(
        Invitee $invitee
    ): array {
        return $this->sendInvitation(
            invitee: $invitee,
            languageCode: MessageTemplate::LANGUAGE_SWAHILI,
        );
    }

    public function sendContributionCard(
        Invitee $invitee,
        string $languageCode = MessageTemplate::LANGUAGE_SWAHILI
    ): array {
        $invitee->loadMissing([
            'event',
            'cardType',
        ]);

        $event = $invitee->event;

        if (! $event) {
            throw new RuntimeException(
                'The selected invitee is not attached to an event.'
            );
        }

        if (blank($invitee->phone)) {
            throw new RuntimeException(
                'The selected invitee does not have a phone number.'
            );
        }

        $languageCode = $this->normalizeLanguage($languageCode);

        $messageTemplate = MessageTemplate::activeWhatsappTemplate(
            eventId: (int) $event->id,
            type: MessageTemplate::TYPE_CONTRIBUTION,
            language: $languageCode,
        );

        if (WhatsAppPurposeRouter::enabled()) {
            $messageTemplate = WhatsAppPurposeRouter::template('contribution');
            $languageCode = $messageTemplate?->whatsapp_language_code ?? $languageCode;
        }

        if (! $messageTemplate) {
            throw new RuntimeException(
                "No active {$this->languageLabel($languageCode)} WhatsApp contribution-card template was found."
            );
        }

        if (blank($messageTemplate->whatsapp_template_name)) {
            throw new RuntimeException(
                'The selected WhatsApp contribution-card template does not have a Meta template name.'
            );
        }

        $imageUrl = $this->resolveCardImageUrl($invitee);

        if (blank($imageUrl)) {
            throw new RuntimeException(
                'The WhatsApp contribution-card template requires an image header, but no public card image was found.'
            );
        }

        /*
         * contribution_card_sw:
         *
         * HEADER: image
         * BODY {{1}}: invitee name
         * No buttons
         */
        $components = [
            $this->imageHeaderComponent($imageUrl),

            [
                'type' => 'body',
                'parameters' => [
                    $this->textParameter(
                        $invitee->name
                    ),
                ],
            ],
        ];

        return $this->sendTemplate(
            phone: (string) $invitee->phone,
            templateName: (string) $messageTemplate->whatsapp_template_name,
            languageCode: $languageCode,
            components: $components,
            invitee: $invitee,
            messageType: MessageTemplate::TYPE_CONTRIBUTION,
        );
    }

    public function sendSwahiliContributionCard(
        Invitee $invitee
    ): array {
        return $this->sendContributionCard(
            invitee: $invitee,
            languageCode: MessageTemplate::LANGUAGE_SWAHILI,
        );
    }

    public function sendContributionRecipient(ContributionRecipient $recipient, ?array $template = null): array
    {
        $recipient->loadMissing('campaign.event');
        $campaign = $recipient->campaign;

        if (! $campaign || ! $campaign->supportsCards()) {
            throw new RuntimeException('Contribution cards are not enabled for this campaign.');
        }

        if (blank($recipient->generated_card_path)
            || ! Storage::disk('public')->exists($recipient->generated_card_path)) {
            throw new RuntimeException('Generate this committee member’s contribution card before sending it.');
        }

        $imageUrl = Storage::disk('public')->url($recipient->generated_card_path);

        if (! str_starts_with($imageUrl, 'http://') && ! str_starts_with($imageUrl, 'https://')) {
            $imageUrl = url($imageUrl);
        }

        [$templateName, $languageCode, $includeName] = $template ?? $this->contributionCardDefinition($campaign);
        $components = [$this->imageHeaderComponent($imageUrl)];

        // contribution_plain has a static body: Meta rejects unexpected body parameters.
        if ($includeName) {
            $components[] = [
                'type' => 'body',
                'parameters' => [$this->textParameter($recipient->name)],
            ];
        }

        return $this->sendTemplate(
            phone: $recipient->phone,
            templateName: $templateName,
            languageCode: $languageCode,
            components: $components,
            messageType: MessageTemplate::TYPE_CONTRIBUTION,
            contributionRecipient: $recipient,
        );
    }

    public function contributionCardDefinition(\App\Models\ContributionCampaign $campaign): array
    {
        $templateName = $campaign->whatsapp_template_name ?: 'contribution_card_sw';
        $languageCode = $templateName === config('whatsapp_templates.contribution.name')
            ? config('whatsapp_templates.contribution.language')
            : ($campaign->whatsapp_language_code ?: MessageTemplate::LANGUAGE_SWAHILI);
        $assigned = ContributionWhatsAppTemplateRegistry::assignment($campaign, 'card');
        if ($assigned) {
            $templateName = $assigned->name;
            $languageCode = $assigned->language_code;
        } elseif (WhatsAppPurposeRouter::enabled()) {
            $configured = WhatsAppPurposeRouter::template('contribution');
            if (! $configured) {
                throw new RuntimeException('The configured contribution template is unavailable.');
            }
            $templateName = $configured->whatsapp_template_name;
            $languageCode = $configured->whatsapp_language_code;
        }
        return [$templateName, $languageCode, $assigned ? $assigned->body_parameters === 1 : $templateName !== 'contribution_plain'];
    }

    public function sendText(
        string $phone,
        string $message,
        ?Invitee $invitee = null
    ): array {
        if (blank(trim($message))) {
            throw new RuntimeException(
                'The WhatsApp text message cannot be empty.'
            );
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->normalizePhone($phone),
            'type' => 'text',
            'text' => [
                'preview_url' => true,
                'body' => trim($message),
            ],
        ];

        return $this->send(
            payload: $payload,
            invitee: $invitee,
            messageType: 'text',
            templateName: null,
            messageBody: trim($message),
            contributionRecipient: null,
        );
    }

    // Submit a contribution-management template without writing legacy card or
    // invitation logs. The contribution outbox owns the submission and receipt state.
    public function submitContributionManagementTemplate(string $phone, string $templateName, string $languageCode, array $parameters, ?string $imageUrl = null, ?string $buttonSuffix = null): string
    {
        $this->validateConfiguration();
        $recipient = $this->normalizePhone($phone);
        \App\Support\WhatsAppStagingRecipient::ensureAllowed($recipient);
        if (($imageUrl === null) !== ($buttonSuffix === null)) {
            throw new RuntimeException('Pledge request requires both the image and URL button.');
        }
        $components = [];
        if ($imageUrl !== null) {
            $components[] = $this->imageHeaderComponent($imageUrl);
        }
        $components[] = ['type' => 'body', 'parameters' => array_map(
            fn (string $value): array => $this->textParameter($value), $parameters
        )];
        if ($buttonSuffix !== null) {
            $components[] = ['type' => 'button', 'sub_type' => 'url', 'index' => '0',
                'parameters' => [$this->textParameter($buttonSuffix)]];
        }
        $payload = [
            'messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => $recipient,
            'type' => 'template',
            'template' => ['name' => $templateName, 'language' => ['code' => $languageCode], 'components' => $components],
        ];

        // One POST only. Do not log the rendered template or raw provider response:
        // it may contain the contributor's private pledge link.
        $response = Http::withToken((string) config('services.whatsapp.access_token'))
            ->acceptJson()->asJson()
            ->connectTimeout((int) config('services.whatsapp.connect_timeout', 10))
            ->timeout((int) config('services.whatsapp.timeout', 30))
            ->post($this->messagesEndpoint(), $payload);
        $id = trim((string) $response->json('messages.0.id'));
        if (! $response->successful() || $id === '' || strlen($id) > 255) {
            throw new RuntimeException('WhatsApp contribution submission was not confirmed.');
        }
        return $id;
    }

    public function sendTemplate(
        string $phone,
        string $templateName,
        string $languageCode = MessageTemplate::LANGUAGE_ENGLISH,
        array $components = [],
        ?Invitee $invitee = null,
        string $messageType = 'template',
        ?ContributionRecipient $contributionRecipient = null,
    ): array {
        $templateName = trim($templateName);
        $languageCode = $this->normalizeLanguage(
            $languageCode
        );

        if ($templateName === '') {
            throw new RuntimeException(
                'The WhatsApp template name is required.'
            );
        }

        $template = [
            'name' => $templateName,
            'language' => [
                'code' => $languageCode,
            ],
        ];

        if ($components !== []) {
            $template['components'] = $components;
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->normalizePhone($phone),
            'type' => 'template',
            'template' => $template,
        ];

        return $this->send(
            payload: $payload,
            invitee: $invitee,
            messageType: $messageType,
            templateName: $templateName,
            messageBody: null,
            contributionRecipient: $contributionRecipient,
        );
    }

    protected function send(
        array $payload,
        ?Invitee $invitee,
        string $messageType,
        ?string $templateName,
        ?string $messageBody,
        ?ContributionRecipient $contributionRecipient,
    ): array {
        $this->validateConfiguration();

        $recipient = (string) (
            $payload['to'] ?? ''
        );

        if ($recipient === '') {
            throw new RuntimeException(
                'A valid WhatsApp recipient phone number is required.'
            );
        }

        \App\Support\WhatsAppStagingRecipient::ensureAllowed($recipient);

        // Log only the template structure, not phone numbers, image URLs, or tokens.
        if ($contributionRecipient) {
            Log::info('Contribution WhatsApp template payload structure', [
                'contribution_recipient_id' => $contributionRecipient->id,
                'template_name' => $templateName,
                'language' => data_get($payload, 'template.language.code'),
                'components' => collect(data_get($payload, 'template.components', []))
                    ->map(fn (array $component): array => [
                        'type' => $component['type'] ?? null,
                        'parameter_count' => count($component['parameters'] ?? []),
                        'parameter_types' => array_column($component['parameters'] ?? [], 'type'),
                    ])->all(),
            ]);
        }

        $pendingLogId = $this->createMessageLog(
            invitee: $invitee,
            recipient: $recipient,
            messageType: $messageType,
            templateName: $templateName,
            messageBody: $messageBody,
            requestPayload: $payload,
            contributionRecipient: $contributionRecipient,
        );

        try {
            $response = Http::withToken(
                (string) config(
                    'services.whatsapp.access_token'
                )
            )
                ->acceptJson()
                ->asJson()
                ->connectTimeout(
                    (int) config(
                        'services.whatsapp.connect_timeout',
                        10
                    )
                )
                ->timeout(
                    (int) config(
                        'services.whatsapp.timeout',
                        30
                    )
                )
                // Invitation POSTs are not idempotent. A lost response can hide
                // a successful Meta submission; do not automatically replay it.
                ->retry(
                    times: in_array($messageType, ['invitation', 'contribution'], true) ? 1 : (int) config('services.whatsapp.retry_times', 2),
                    sleepMilliseconds: (int) config('services.whatsapp.retry_delay', 500),
                    throw: false,
                )
                ->post(
                    $this->messagesEndpoint(),
                    $payload
                );

            $responseData = $response->json();

            if (! is_array($responseData)) {
                $responseData = [
                    'raw_body' => $response->body(),
                ];
            }

            if (! $response->successful()) {
                $this->handleFailedResponse(
                    response: $response,
                    responseData: $responseData,
                    invitee: $invitee,
                    messageLogId: $pendingLogId,
                    recipient: $recipient,
                    messageType: $messageType,
                    templateName: $templateName,
                );
            }

            $providerMessageId = trim(
                (string) data_get(
                    $responseData,
                    'messages.0.id',
                    ''
                )
            );

            if ($contributionRecipient && $providerMessageId === '') {
                throw new RuntimeException('WhatsApp contribution card submission was not confirmed.');
            }

            $this->markMessageSubmitted(
                messageLogId: $pendingLogId,
                providerMessageId: $providerMessageId,
                responseData: $responseData,
            );

            $this->updateInviteeAfterSubmission(
                invitee: $invitee,
                providerMessageId: $providerMessageId,
            );

            $this->updateContributionRecipientAfterSubmission(
                recipient: $contributionRecipient,
                providerMessageId: $providerMessageId,
            );

            AuditLogService::record(
                action: 'whatsapp_message.submitted',
                subject: $invitee ?? $contributionRecipient,
                eventId: $invitee?->event_id ?? $contributionRecipient?->event_id,
                description: 'A WhatsApp message was accepted for processing by Meta.',
                metadata: [
                    'recipient' => $recipient,
                    'message_type' => $messageType,
                    'template_name' => $templateName,
                    'provider_message_id' => $providerMessageId,
                ],
            );

            return $responseData;
        } catch (Throwable $exception) {
            $this->markMessageFailed(
                messageLogId: $pendingLogId,
                errorMessage: $exception->getMessage(),
                responseData: null,
            );

            $this->updateInviteeAfterFailure(
                invitee: $invitee,
                errorMessage: $exception->getMessage(),
            );

            $this->updateContributionRecipientAfterFailure(
                recipient: $contributionRecipient,
                errorMessage: $exception->getMessage(),
            );

            Log::error(
                'WhatsApp Cloud API request failed.',
                [
                    'invitee_id' => $invitee?->id,
                    'event_id' => $invitee?->event_id,
                    'contribution_recipient_id' => $contributionRecipient?->id,
                    'recipient' => $recipient,
                    'message_type' => $messageType,
                    'template_name' => $templateName,
                    'error' => $exception->getMessage(),
                    'exception' => $exception::class,
                ]
            );

            throw $exception;
        }
    }

    protected function handleFailedResponse(
        Response $response,
        array $responseData,
        ?Invitee $invitee,
        ?int $messageLogId,
        string $recipient,
        string $messageType,
        ?string $templateName,
    ): never {
        $errorMessage = (string) (
            data_get(
                $responseData,
                'error.error_data.details'
            )
            ?? data_get(
                $responseData,
                'error.message'
            )
            ?? 'WhatsApp Cloud API rejected the message.'
        );

        $errorCode = data_get(
            $responseData,
            'error.code'
        );

        $this->markMessageFailed(
            messageLogId: $messageLogId,
            errorMessage: $errorMessage,
            responseData: $responseData,
        );

        $this->updateInviteeAfterFailure(
            invitee: $invitee,
            errorMessage: $errorMessage,
        );

        Log::error(
            'WhatsApp Cloud API rejected a message.',
            [
                'status_code' => $response->status(),
                'invitee_id' => $invitee?->id,
                'event_id' => $invitee?->event_id,
                'recipient' => $recipient,
                'message_type' => $messageType,
                'template_name' => $templateName,
                'error_code' => $errorCode,
                'error_message' => $errorMessage,
                'response' => $responseData,
            ]
        );

        throw new RuntimeException(
            filled($errorCode)
                ? "WhatsApp error {$errorCode}: {$errorMessage}"
                : $errorMessage
        );
    }

    protected function imageHeaderComponent(
        string $imageUrl
    ): array {
        return [
            'type' => 'header',
            'parameters' => [
                [
                    'type' => 'image',
                    'image' => [
                        'link' => $imageUrl,
                    ],
                ],
            ],
        ];
    }

    protected function quickReplyButtonComponent(
        int $index,
        string $payload
    ): array {
        return [
            'type' => 'button',
            'sub_type' => 'quick_reply',
            'index' => (string) $index,
            'parameters' => [
                [
                    'type' => 'payload',
                    'payload' => $payload,
                ],
            ],
        ];
    }

    protected function urlButtonComponent(
        int $index,
        string $value
    ): array {
        return [
            'type' => 'button',
            'sub_type' => 'url',
            'index' => (string) $index,
            'parameters' => [
                [
                    'type' => 'text',
                    'text' => $value,
                ],
            ],
        ];
    }

    protected function normalizeLanguage(
        string $languageCode
    ): string {
        $languageCode = strtolower(
            trim($languageCode)
        );

        return match ($languageCode) {
            'sw',
            'sw_tz' =>
                MessageTemplate::LANGUAGE_SWAHILI,

            'en',
            'en_us',
            'en_gb' =>
                MessageTemplate::LANGUAGE_ENGLISH,

            default => throw new RuntimeException(
                "Unsupported WhatsApp template language: {$languageCode}"
            ),
        };
    }

    protected function languageLabel(
        string $languageCode
    ): string {
        return MessageTemplate::languages()[$languageCode]
            ?? strtoupper($languageCode);
    }

    protected function messagesEndpoint(): string
    {
        $version = trim(
            (string) config(
                'services.whatsapp.api_version',
                'v25.0'
            )
        );

        $phoneNumberId = trim(
            (string) config(
                'services.whatsapp.phone_number_id'
            )
        );

        $baseUrl = rtrim(
            (string) config(
                'services.whatsapp.base_url',
                'https://graph.facebook.com'
            ),
            '/'
        );

        return "{$baseUrl}/{$version}/{$phoneNumberId}/messages";
    }

    protected function validateConfiguration(): void
    {
        if (! (bool) config(
            'services.whatsapp.enabled',
            false
        )) {
            throw new RuntimeException(
                'WhatsApp sending is disabled. Set WHATSAPP_ENABLED=true.'
            );
        }

        $driver = trim(
            (string) config(
                'services.whatsapp.driver',
                'log'
            )
        );

        if ($driver !== 'meta_cloud_api') {
            throw new RuntimeException(
                'WhatsApp Cloud API is not active. Set WHATSAPP_DRIVER=meta_cloud_api.'
            );
        }

        $missing = [];

        foreach ([
            'access_token',
            'phone_number_id',
        ] as $key) {
            if (
                blank(
                    config(
                        "services.whatsapp.{$key}"
                    )
                )
            ) {
                $missing[] =
                    "services.whatsapp.{$key}";
            }
        }

        if ($missing !== []) {
            throw new RuntimeException(
                'WhatsApp configuration is incomplete: '
                .implode(', ', $missing)
            );
        }
    }

    protected function normalizePhone(
        string $phone
    ): string {
        $normalized = WhatsAppPhone::normalize($phone);

        if ($normalized === null) {
            throw new RuntimeException('Enter a Tanzanian mobile number or a WhatsApp number with its country code.');
        }

        return ltrim($normalized, '+');
    }

    protected function resolveCardImageUrl(
        Invitee $invitee
    ): ?string {
        $generatedCard = GeneratedCard::query()
            ->where(
                'invitee_id',
                $invitee->id
            )
            ->whereNotNull('file_path')
            ->where(
                function ($query): void {
                    $query
                        ->whereIn(
                            'status',
                            [
                                GeneratedCard::STATUS_GENERATED,
                                GeneratedCard::STATUS_SENT,
                            ]
                        )
                        ->orWhereNull(
                            'status'
                        );
                }
            )
            ->latest('generated_at')
            ->latest('id')
            ->first();

        $path = trim(
            (string) (
                $generatedCard?->file_path
                ?? ''
            )
        );

        if ($path !== '') {
            if (
                str_starts_with(
                    $path,
                    'https://'
                )
                || str_starts_with(
                    $path,
                    'http://'
                )
            ) {
                return $path;
            }

            $path = ltrim(
                $path,
                '/'
            );

            if (
                str_starts_with(
                    $path,
                    'storage/'
                )
            ) {
                return url(
                    '/'.$path
                );
            }

            return url(
                Storage::disk(
                    'public'
                )->url($path)
            );
        }

        $inviteeCardUrl = trim(
            (string) (
                $invitee->generated_card_url
                ?? ''
            )
        );

        if ($inviteeCardUrl !== '') {
            return $inviteeCardUrl;
        }

        $fallbackUrl = trim(
            (string) config(
                'services.whatsapp.default_invitation_image_url',
                ''
            )
        );

        return $fallbackUrl !== ''
            ? $fallbackUrl
            : null;
    }

    protected function formatEventTime(
        object $event
    ): string {
        $value =
            $event->start_time
            ?? $event->event_time
            ?? null;

        if (blank($value)) {
            return 'Time will be communicated';
        }

        try {
            return Carbon::parse(
                $value
            )->format('H:i');
        } catch (Throwable) {
            return (string) $value;
        }
    }

    protected function textParameter(
        string|int|float|null $value
    ): array {
        return [
            'type' => 'text',
            'text' => filled($value)
                ? trim((string) $value)
                : '-',
        ];
    }

    protected function createMessageLog(
        ?Invitee $invitee,
        string $recipient,
        string $messageType,
        ?string $templateName,
        ?string $messageBody,
        array $requestPayload,
        ?ContributionRecipient $contributionRecipient,
    ): ?int {
        if (! Schema::hasTable('message_logs')) {
            return null;
        }

        $columns = Schema::getColumnListing(
            'message_logs'
        );

        $now = now();

        $row = [
            'event_id' => $invitee?->event_id ?? $contributionRecipient?->event_id,
            'invitee_id' => $invitee?->id,
            'contribution_recipient_id' => $contributionRecipient?->id,
            'channel' => 'whatsapp',
            'type' => $messageType,
            'message_type' => $messageType,
            'recipient' => $recipient,
            'phone' => $recipient,
            'to' => $recipient,
            'message' => $messageBody,
            'body' => $messageBody,
            'template_name' => $templateName,
            'status' => 'pending',
            'provider' => 'WhatsApp Cloud API',
            'provider_name' => 'WhatsApp Cloud API',
            'provider_status' => 'pending',

            'request_payload' => json_encode(
                $requestPayload,
                JSON_UNESCAPED_SLASHES
            ),

            'meta' => json_encode(
                [
                    'template_name' => $templateName,
                    'message_type' => $messageType,
                ],
                JSON_UNESCAPED_SLASHES
            ),

            'created_at' => $now,
            'updated_at' => $now,
        ];

        $insertable = Arr::only(
            $row,
            $columns
        );

        if ($insertable === []) {
            return null;
        }

        return (int) DB::table(
            'message_logs'
        )->insertGetId(
            $insertable
        );
    }

    protected function markMessageSubmitted(
        ?int $messageLogId,
        string $providerMessageId,
        array $responseData,
    ): void {
        if (
            ! $messageLogId
            || ! Schema::hasTable(
                'message_logs'
            )
        ) {
            return;
        }

        $columns = Schema::getColumnListing(
            'message_logs'
        );

        $update = [
            'status' => 'submitted',
            'provider_status' => 'accepted',
            'provider_message_id' => $providerMessageId,
            'message_id' => $providerMessageId,
            'wamid' => $providerMessageId,
            'external_message_id' => $providerMessageId,

            'provider_response' => json_encode(
                $responseData,
                JSON_UNESCAPED_SLASHES
            ),

            'response' => json_encode(
                $responseData,
                JSON_UNESCAPED_SLASHES
            ),

            'sent_at' => now(),
            'updated_at' => now(),
        ];

        DB::table('message_logs')
            ->where(
                'id',
                $messageLogId
            )
            ->update(
                Arr::only(
                    $update,
                    $columns
                )
            );
    }

    protected function markMessageFailed(
        ?int $messageLogId,
        string $errorMessage,
        ?array $responseData,
    ): void {
        if (
            ! $messageLogId
            || ! Schema::hasTable(
                'message_logs'
            )
        ) {
            return;
        }

        $columns = Schema::getColumnListing(
            'message_logs'
        );

        $encodedResponse = $responseData !== null
            ? json_encode(
                $responseData,
                JSON_UNESCAPED_SLASHES
            )
            : null;

        $update = [
            'status' => 'failed',
            'provider_status' => 'failed',
            'error_message' => $errorMessage,
            'error' => $errorMessage,
            'provider_response' => $encodedResponse,
            'response' => $encodedResponse,
            'failed_at' => now(),
            'updated_at' => now(),
        ];

        DB::table('message_logs')
            ->where(
                'id',
                $messageLogId
            )
            ->update(
                Arr::only(
                    $update,
                    $columns
                )
            );
    }

    protected function updateInviteeAfterSubmission(
        ?Invitee $invitee,
        string $providerMessageId,
    ): void {
        if (! $invitee) {
            return;
        }

        $columns = Schema::getColumnListing(
            $invitee->getTable()
        );

        $updates = [
            'last_message_channel' => 'whatsapp',
            'last_message_status' => 'submitted',
            'message_status' => 'submitted',
            'whatsapp_status' => 'submitted',
            'whatsapp_message_id' => $providerMessageId,
            'whatsapp_error' => null,
        ];

        $invitee
            ->forceFill(
                Arr::only(
                    $updates,
                    $columns
                )
            )
            ->saveQuietly();
    }

    protected function updateInviteeAfterFailure(
        ?Invitee $invitee,
        string $errorMessage,
    ): void {
        if (! $invitee) {
            return;
        }

        $columns = Schema::getColumnListing(
            $invitee->getTable()
        );

        $updates = [
            'last_message_channel' => 'whatsapp',
            'last_message_status' => 'failed',
            'message_status' => 'failed',
            'whatsapp_status' => 'failed',
            'whatsapp_error' => $errorMessage,
            'failed_at' => now(),
        ];

        $invitee
            ->forceFill(
                Arr::only(
                    $updates,
                    $columns
                )
            )
            ->saveQuietly();
    }

    protected function updateContributionRecipientAfterSubmission(
        ?ContributionRecipient $recipient,
        string $providerMessageId,
    ): void {
        if (! $recipient) {
            return;
        }

        $recipient->forceFill([
            'send_status' => ContributionRecipient::STATUS_SENT,
            'whatsapp_status' => 'submitted',
            'provider_message_id' => $providerMessageId,
            'sent_at' => now(),
            'failed_at' => null,
            'last_error' => null,
        ])->saveQuietly();
    }

    protected function updateContributionRecipientAfterFailure(
        ?ContributionRecipient $recipient,
        string $errorMessage,
    ): void {
        if (! $recipient) {
            return;
        }

        $recipient->forceFill([
            'send_status' => ContributionRecipient::STATUS_FAILED,
            'whatsapp_status' => ContributionRecipient::STATUS_FAILED,
            'failed_at' => now(),
            'last_error' => Str::limit($errorMessage, 1000),
        ])->saveQuietly();
    }
}
