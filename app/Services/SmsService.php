<?php

namespace App\Services;

use App\Models\Invitee;
use App\Support\EliveMessagePlaceholders;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

class SmsService
{
    /**
     * Send the main invitation/private card link SMS.
     */
    public function sendInvitation(Invitee $invitee, ?string $customMessage = null): array
    {
        $invitee->loadMissing(['event', 'cardType']);

        $templateMessage = filled($customMessage)
            ? $customMessage
            : $this->buildInvitationMessage($invitee);

        $message = EliveMessagePlaceholders::render(\App\Support\SmsSwahiliSpelling::normalize($templateMessage), $invitee);

        return $this->sendToInvitee(
            invitee: $invitee,
            message: $message,
            type: 'invitation_card',
            successCallback: 'markInvitationSmsAsSent',
            failedCallback: 'markInvitationSmsAsFailed',
        );
    }

    /**
     * Alias used by Filament actions that send the invitee private card page.
     */
    public function sendCardLink(Invitee $invitee, ?string $customMessage = null): array
    {
        return $this->sendInvitation($invitee, $customMessage);
    }

    /**
     * Send RSVP pending reminder SMS.
     */
    public function sendRsvpPendingReminder(Invitee $invitee, ?string $customMessage = null): array
    {
        $invitee->loadMissing(['event', 'cardType']);

        $templateMessage = filled($customMessage)
            ? $customMessage
            : $this->buildRsvpPendingReminderMessage($invitee);

        $message = EliveMessagePlaceholders::render(\App\Support\SmsSwahiliSpelling::normalize($templateMessage), $invitee);

        return $this->sendToInvitee(
            invitee: $invitee,
            message: $message,
            type: 'rsvp_pending_reminder',
            successCallback: 'markReminderSmsAsSent',
            failedCallback: 'markReminderSmsAsFailed',
        );
    }

    /**
     * Send reminder to invitees who already confirmed attendance.
     */
    public function sendAttendingReminder(Invitee $invitee, ?string $customMessage = null): array
    {
        $invitee->loadMissing(['event', 'cardType']);

        $templateMessage = filled($customMessage)
            ? $customMessage
            : $this->buildAttendingReminderMessage($invitee);

        $message = EliveMessagePlaceholders::render(\App\Support\SmsSwahiliSpelling::normalize($templateMessage), $invitee);

        return $this->sendToInvitee(
            invitee: $invitee,
            message: $message,
            type: 'attending_reminder',
            successCallback: 'markReminderSmsAsSent',
            failedCallback: 'markReminderSmsAsFailed',
        );
    }

    /**
     * Send event-day final reminder SMS.
     */
    public function sendEventDayReminder(Invitee $invitee, ?string $customMessage = null): array
    {
        $invitee->loadMissing(['event', 'cardType']);

        $templateMessage = filled($customMessage)
            ? $customMessage
            : $this->buildEventDayReminderMessage($invitee);

        $message = EliveMessagePlaceholders::render(\App\Support\SmsSwahiliSpelling::normalize($templateMessage), $invitee);

        return $this->sendToInvitee(
            invitee: $invitee,
            message: $message,
            type: 'event_day_reminder',
            successCallback: 'markFinalSmsAsSent',
            failedCallback: 'markFinalSmsAsFailed',
        );
    }

    /**
     * Generic custom SMS method for admin actions and message templates.
     */
    public function sendCustomMessage(Invitee $invitee, string $message, string $type = 'custom_sms'): array
    {
        $invitee->loadMissing(['event', 'cardType']);

        $renderedMessage = EliveMessagePlaceholders::render(\App\Support\SmsSwahiliSpelling::normalize($message), $invitee);

        return $this->sendToInvitee(
            invitee: $invitee,
            message: $renderedMessage,
            type: $type,
        );
    }

    /**
     * Only a persisted, unconsumed authorization can bypass the first-send
     * claim. Use the campaign's stored message and recipient, never caller
     * supplied phone or text.
     */
    public function sendAuthorizedScheduledResend(\App\Models\ScheduledEventSmsRecipient $recipient): array
    {
        if (! app(ScheduledSmsResendAuthorization::class)->consume($recipient)) {
            return ['success' => false, 'status' => 'skipped', 'error' => 'Resend authorization unavailable.'];
        }

        $recipient->refresh();
        $schedule = $recipient->schedule;
        $invitee = $recipient->invitee;
        if (! $schedule || ! $invitee || ! config('scheduled_sms.enabled', false)
            || (int) $invitee->event_id !== (int) $schedule->event_id
            || ! $this->isTanzanianMobileNumber($invitee->phone)
            || $this->formatPhone($invitee->phone) !== $recipient->phone_snapshot
            || (int) $invitee->invitation_phone_generation !== $recipient->phone_generation) {
            return ['success' => false, 'status' => 'skipped', 'error' => 'Recipient changed after authorization.'];
        }

        return $this->sendToInvitee(
            invitee: $invitee,
            message: EliveMessagePlaceholders::render($schedule->message, $invitee),
            type: $schedule->purpose,
            authorizedResend: true,
            scheduledRecipient: $recipient,
        );
    }

    public function sendScheduledMessage(\App\Models\ScheduledEventSmsRecipient $recipient): array
    {
        $recipient->refresh();
        $schedule = $recipient->schedule;
        if (! $schedule || $schedule->send_mode !== 'normal' || $recipient->resendAuthorization()->exists()) {
            return ['success' => false, 'status' => 'skipped', 'error' => 'Invalid campaign mode.'];
        }
        $invitee = $this->freshScheduledInvitee($recipient);
        if (! $invitee) {
            return ['success' => false, 'status' => 'skipped', 'error' => 'Recipient eligibility changed.'];
        }
        return $this->sendToInvitee($invitee, EliveMessagePlaceholders::render($schedule->message, $invitee),
            $schedule->purpose, scheduledRecipient: $recipient);
    }

    private function freshScheduledInvitee(\App\Models\ScheduledEventSmsRecipient $recipient): ?Invitee
    {
        $recipient->refresh();
        $schedule = $recipient->schedule;
        $event = $schedule?->event;
        $actor = $schedule?->creator;
        if (! config('scheduled_sms.enabled', false) || ! $schedule || ! $event || ! $actor
            || $schedule->status !== 'processing' || $recipient->status !== 'sending'
            || ! $actor->canSendMessages() || ! $actor->canManageEvent($event)
            || in_array($event->status, [\App\Models\Event::STATUS_DRAFT, \App\Models\Event::STATUS_CANCELLED], true)) {
            return null;
        }
        $invitee = app(ScheduledEventSmsService::class)->audienceQuery($event, $schedule->audience)
            ->whereKey($recipient->invitee_id)->first();
        if (! $invitee || ! $this->isTanzanianMobileNumber($invitee->phone)
            || $this->formatPhone($invitee->phone) !== $recipient->phone_snapshot
            || (int) $invitee->invitation_phone_generation !== $recipient->phone_generation) {
            return null;
        }
        if (Invitee::query()->where('event_id', $event->id)->whereKeyNot($invitee->id)
            ->whereNotNull('phone')->select(['id', 'phone'])->lazyById(500)
            ->contains(fn (Invitee $other): bool => $this->isTanzanianMobileNumber($other->phone)
                && $this->formatPhone($other->phone) === $recipient->phone_snapshot)) {
            return null;
        }
        return $invitee;
    }

    /**
     * Recover only a persisted, verified local-only automatic thank-you attempt.
     * The recovery service consumes the original claim before any provider call.
     */
    public function recoverLoggedThankYou(int $eventId, int $inviteeId, int $originalLogId): array
    {
        $recovery = app(LoggedThankYouRecovery::class);
        $log = $recovery->reserve($eventId, $inviteeId, $originalLogId, $this);
        if (! $log) {
            return ['success' => false, 'status' => 'skipped'];
        }

        try {
            $result = $this->sendToInvitee(
                invitee: $log->invitee,
                message: (string) $log->message,
                type: 'thank_you',
                recoveryLog: $log,
            );
        } catch (Throwable $exception) {
            report($exception);
            $result = ['success' => false, 'status' => 'review_required'];
        }

        $submitted = $recovery->finish($log, $result);

        return ['success' => $submitted, 'status' => $submitted ? 'sent' : 'review_required'];
    }

    protected function sendToInvitee(
        Invitee $invitee,
        string $message,
        string $type,
        ?string $successCallback = null,
        ?string $failedCallback = null,
        bool $authorizedResend = false,
        ?\App\Models\ScheduledEventSmsRecipient $scheduledRecipient = null,
        ?\App\Models\SmsLog $recoveryLog = null,
    ): array {
        $invitee->loadMissing(['event', 'cardType']);

        if ($recoveryLog && ($type !== 'thank_you'
            || ! app(LoggedThankYouRecovery::class)->canSubmit($recoveryLog, $invitee, $this))) {
            return ['success' => false, 'status' => 'skipped', 'error' => 'Recovery eligibility changed.'];
        }

        if (! $invitee->event()->first()?->allowsSms($type)) {
            return ['success' => false, 'status' => 'skipped', 'error' => 'SMS disabled for this event.'];
        }

        // SMS is Tanzania-only in eLive Card. Keep international contacts for WhatsApp.
        if (! $this->isTanzanianMobileNumber($invitee->phone)) {
            throw new \InvalidArgumentException('SMS is available only for Tanzanian mobile numbers. Use WhatsApp for international contacts.');
        }

        $phone = $this->formatPhone($invitee->phone);
        $message = trim($message);
        $reference = 'elive_' . $type . '_' . $invitee->id . '_' . Str::upper(Str::random(8));

        if (blank($message)) {
            throw new \Exception('SMS message is empty.');
        }

        if (! $authorizedResend && config('scheduled_sms.enabled', false)
            && in_array($type, ScheduledSmsDeliveryEvidence::REMINDER_TYPES, true)
            && ! app(ScheduledSmsDeliveryEvidence::class)->claim($invitee, $type)) {
            return [
                'success' => false,
                'status' => 'skipped',
                'type' => $type,
                'error' => 'A prior reminder attempt already exists.',
            ];
        }

        $thankYouClaim = ! $recoveryLog && ! $authorizedResend && config('scheduled_sms.enabled', false)
            && in_array($type, ['thank_you', 'thank_you_sms'], true);
        if ($thankYouClaim && ! app(ScheduledSmsDeliveryEvidence::class)->claimThankYou($invitee)) {
            return ['success' => false, 'status' => 'skipped', 'type' => $type,
                'error' => 'A prior thank-you attempt already exists.'];
        }

        $schedule = $scheduledRecipient?->schedule;
        $auditContext = $schedule ? [
            'schedule_id' => $schedule->id,
            'scheduled_recipient_id' => $scheduledRecipient->id,
            'campaign_reference' => $schedule->request_key,
            'send_mode' => $schedule->send_mode,
            'send_source' => 'manual',
        ] : [];
        if ($recoveryLog) {
            $auditContext['recovery_original_sms_log_id'] = (int) $recoveryLog->id;
        }
        $auditOldValues = $invitee->only([
            'message_status',
            'sms_status',
            'sms_message_id',
            'sms_sent_at',
            'sms_error',
            'invitation_sms_status',
            'reminder_sms_status',
            'final_sms_status',
            'last_message_channel',
        ]);

        AuditLogService::record(
            action: 'sms.send_attempted',
            subject: $invitee,
            eventId: $invitee->event_id,
            description: 'SMS sending was attempted for the invitee.',
            metadata: $auditContext + [
                'sms_type' => $type,
                'recipient' => $phone,
                'reference' => $reference,
                'provider' => $this->smsProvider(),
                'driver' => config('services.sms.driver', env('SMS_DRIVER', 'log')),
                'message_length' => mb_strlen($message),
            ],
            userId: $schedule?->created_by,
        );

        if (! $invitee->event()->first()?->allowsSms($type)) {
            return ['success' => false, 'status' => 'skipped', 'error' => 'SMS disabled before submission.'];
        }

        // Recheck after durable claims and audit, immediately before submission.
        // Always send to the approved snapshot, never a newly edited phone.
        if ($scheduledRecipient && ! $this->freshScheduledInvitee($scheduledRecipient)) {
            return ['success' => false, 'status' => 'skipped', 'error' => 'Recipient changed before submission.'];
        }

        if ($recoveryLog && ! app(LoggedThankYouRecovery::class)->canSubmit($recoveryLog, $invitee, $this)) {
            return ['success' => false, 'status' => 'skipped', 'error' => 'Recovery eligibility changed before submission.'];
        }

        try {
            $response = $this->send(
                phone: $phone,
                message: $message,
                reference: $reference,
            );

            $messageId = $this->extractMessageId($response, $reference);
            $isLogDriver = ($response['driver'] ?? null) === 'log';
            $status = $isLogDriver ? 'logged' : 'sent';

            if ($isLogDriver) {
                $this->markInviteeSmsAsLogged($invitee, $messageId, $type);
            } else {
                $this->markInviteeSmsAsSent($invitee, $messageId, $successCallback, $type);
            }

            $freshInvitee = $invitee->fresh(['event', 'cardType']) ?? $invitee;

            $this->recordCommunicationLog(
                invitee: $freshInvitee,
                type: $type,
                channel: 'sms',
                recipient: $phone,
                message: $message,
                status: $status,
                providerMessageId: $messageId,
                errorMessage: null,
                response: $response,
                provider: $response['provider'] ?? $this->smsProvider(),
                providerStatus: $response['provider_status'] ?? $status,
                scheduledRecipient: $scheduledRecipient,
            );

            AuditLogService::messageSent(
                subject: $freshInvitee,
                eventId: $freshInvitee->event_id,
                description: $isLogDriver
                    ? 'SMS was recorded using the log driver.'
                    : 'SMS was accepted by the provider.',
                oldValues: $auditOldValues,
                newValues: $freshInvitee->only([
                    'message_status',
                    'sms_status',
                    'sms_message_id',
                    'sms_sent_at',
                    'sms_error',
                    'invitation_sms_status',
                    'reminder_sms_status',
                    'final_sms_status',
                    'last_message_channel',
                ]),
                metadata: $auditContext + [
                    'sms_type' => $type,
                    'recipient' => $phone,
                    'reference' => $reference,
                    'provider_message_id' => $messageId,
                    'provider' => $response['provider'] ?? $this->smsProvider(),
                    'provider_status' => $response['provider_status'] ?? $status,
                    'driver' => $response['driver'] ?? null,
                    'logged_only' => $isLogDriver,
                ],
                userId: $schedule?->created_by,
            );

            if ($thankYouClaim) {
                app(ScheduledSmsDeliveryEvidence::class)->finishThankYou($invitee, ['success' => true, 'status' => $status]);
            }

            return array_merge($response, [
                'success' => true,
                'status' => $status,
                'type' => $type,
                'channel' => 'sms',
                'recipient' => $phone,
                'message_id' => $messageId,
                'notification_title' => $isLogDriver ? 'SMS logged' : 'SMS submitted',
                'notification_body' => $isLogDriver
                    ? 'SMS was logged only because SMS_DRIVER=log. Message ID: ' . $messageId
                    : 'SMS accepted by the provider; delivery is not yet confirmed. Message ID: ' . $messageId,
            ]);
        } catch (Throwable $e) {
            $this->markInviteeSmsAsFailed($invitee, $e->getMessage(), $failedCallback, $type);

            $this->recordCommunicationLog(
                invitee: $invitee,
                type: $type,
                channel: 'sms',
                recipient: $phone,
                message: $message,
                status: 'failed',
                providerMessageId: $reference,
                errorMessage: $e->getMessage(),
                response: null,
                provider: $this->smsProvider(),
                providerStatus: 'failed',
                scheduledRecipient: $scheduledRecipient,
            );

            $freshInvitee = $invitee->fresh(['event', 'cardType']) ?? $invitee;

            AuditLogService::record(
                action: 'sms.failed',
                subject: $freshInvitee,
                eventId: $freshInvitee->event_id,
                description: 'SMS sending failed.',
                oldValues: $auditOldValues,
                newValues: $freshInvitee->only([
                    'message_status',
                    'sms_status',
                    'sms_message_id',
                    'sms_sent_at',
                    'sms_error',
                    'invitation_sms_status',
                    'reminder_sms_status',
                    'final_sms_status',
                    'last_message_channel',
                ]),
                metadata: $auditContext + [
                    'sms_type' => $type,
                    'recipient' => $phone,
                    'reference' => $reference,
                    'provider' => $this->smsProvider(),
                    'error' => $e->getMessage(),
                    'exception' => $e::class,
                    'failure_category' => $this->classifySmsFailure($e->getMessage()),
                ],
                userId: $schedule?->created_by,
            );

            Log::error('eLive Card SMS failed', [
                'invitee_id' => $invitee->id,
                'event_id' => $invitee->event_id,
                'phone' => $phone,
                'type' => $type,
                'reference' => $reference,
                'error' => $e->getMessage(),
            ]);

            if ($thankYouClaim) {
                app(ScheduledSmsDeliveryEvidence::class)->finishThankYou($invitee, ['success' => false]);
            }

            return [
                'success' => false,
                'status' => 'failed',
                'type' => $type,
                'channel' => 'sms',
                'recipient' => $phone,
                'message_id' => $reference,
                'error' => $e->getMessage(),
                'notification_title' => 'SMS failed',
                'notification_body' => $e->getMessage(),
            ];
        }
    }

    /**
     * Low-level SMS sender. Uses log driver for local testing and http driver for real sending.
     */
    public function sendContributionRegistrationOtp(string $phone, string $code): void
    {
        $this->sendSensitiveContributionSms($phone, 'eLive Card: Namba yako ya uthibitisho ni '.$code.'. Inatumika kwa dakika 5. Usimpe mtu mwingine.');
    }

    public function sendContributionRegistrationAcknowledgement(string $phone, string $url): void
    {
        $this->sendSensitiveContributionSms($phone, 'eLive Card: Asante, taarifa zako zimepokelewa. Hifadhi kiungo chako binafsi: '.$url.'. Usimpe mtu mwingine.');
    }

    private function sendSensitiveContributionSms(string $phone, string $message): void
    {
        if ((config('contribution_messaging.public_sms_driver') ?: config('services.sms.driver')) !== 'http') {
            throw new \RuntimeException('Registration SMS delivery is unavailable.');
        }
        $apiUrl = $this->resolveSmsApiUrl();
        $apiKey = config('services.sms.api_key') ?: config('services.elive_sms.api_key');
        $apiSecret = config('services.sms.api_secret') ?: config('services.elive_sms.api_secret');
        $senderId = config('services.sms.sender_id');
        if (blank($apiUrl) || blank($apiKey) || blank($apiSecret) || blank($senderId)) {
            throw new \RuntimeException('Registration SMS delivery is unavailable.');
        }

        // Never log an OTP, provider response body, or an exception containing request data.
        try {
            $response = Http::timeout((int) config('services.sms.timeout', 30))
                ->acceptJson()->asJson()->withHeaders($this->smsAuthHeaders((string) $apiKey, (string) $apiSecret))
                ->post($apiUrl, $this->smsPayload((string) $senderId, $phone,
                    $message,
                    (string) Str::uuid()));
            if ($response->failed() || ! $this->providerAccepted($response->json() ?? [])) {
                throw new \RuntimeException('Registration SMS delivery is unavailable.');
            }
        } catch (\Throwable) {
            throw new \RuntimeException('Registration SMS delivery is unavailable.');
        }
    }

    public function send(string $phone, string $message, ?string $reference = null): array
    {
        $driver = config('services.sms.driver', env('SMS_DRIVER', 'log'));
        $provider = $this->smsProvider();

        if ($driver === 'log') {
            Log::info('eLive Card SMS logged only', [
                'to' => $phone,
                'message' => $message,
                'reference' => $reference,
            ]);

            AuditLogService::system(
                action: 'sms.log_driver_used',
                description: 'SMS was processed with the log driver and was not sent to a provider.',
                metadata: [
                    'recipient' => $phone,
                    'reference' => $reference,
                    'provider' => $provider,
                    'message_length' => mb_strlen($message),
                ],
            );

            return [
                'success' => true,
                'driver' => 'log',
                'provider' => $provider,
                'message_id' => $reference,
                'provider_message' => 'SMS logged only. Set SMS_DRIVER=http to send real SMS.',
                'response' => null,
            ];
        }

        if ($driver !== 'http') {
            throw new \Exception('Unsupported SMS driver: ' . $driver);
        }

        $apiUrl = $this->resolveSmsApiUrl();
        $apiKey = config('services.sms.api_key')
            ?: config('services.elive_sms.api_key')
            ?: env('SMS_API_KEY')
            ?: env('ELIVE_SMS_API_KEY');

        $apiSecret = config('services.sms.api_secret')
            ?: config('services.elive_sms.api_secret')
            ?: env('SMS_API_SECRET')
            ?: env('ELIVE_SMS_API_SECRET');
        $senderId = config('services.sms.sender_id', env('SMS_SENDER_ID', 'eLiveCard'));
        $timeout = (int) config('services.sms.timeout', env('SMS_TIMEOUT', 30));

        if (blank($apiUrl)) {
            throw new \Exception('SMS_API_URL is not configured.');
        }

        if (blank($apiKey)) {
            throw new \Exception('SMS_API_KEY is not configured.');
        }

        if (blank($apiSecret)) {
            throw new \Exception('SMS_API_SECRET is not configured.');
        }

        if (blank($senderId)) {
            throw new \Exception('SMS_SENDER_ID is not configured.');
        }

        $payload = $this->smsPayload(
            senderId: (string) $senderId,
            phone: $phone,
            message: $message,
            reference: $reference,
        );

        Log::info('Sending eLive Card SMS request', [
            'url' => $apiUrl,
            'provider' => $provider,
            'senderId' => $senderId,
            'contacts' => $phone,
            'reference' => $reference,
        ]);

        $response = Http::timeout($timeout)
            ->acceptJson()
            ->asJson()
            ->withHeaders($this->smsAuthHeaders((string) $apiKey, (string) $apiSecret))
            ->post($apiUrl, $payload);

        $body = $response->body();
        $data = $response->json() ?? [];

        Log::info('eLive Card SMS provider response', [
            'status' => $response->status(),
            'json' => $data,
            'body' => Str::limit($body, 1000),
            'reference' => $reference,
        ]);

        if ($response->failed()) {
            throw new \Exception('SMS sending failed. HTTP ' . $response->status() . ': ' . Str::limit($body, 500));
        }

        if (! $this->providerAccepted($data)) {
            AuditLogService::system(
                action: 'sms.provider_rejected',
                description: 'SMS provider rejected the message.',
                metadata: [
                    'recipient' => $phone,
                    'reference' => $reference,
                    'provider' => $provider,
                    'http_status' => $response->status(),
                    'response' => $data,
                ],
            );

            throw new \Exception('SMS provider rejected the message: ' . Str::limit(json_encode($data), 500));
        }

        AuditLogService::system(
            action: 'sms.provider_accepted',
            description: 'SMS provider accepted the message.',
            metadata: [
                'recipient' => $phone,
                'reference' => $reference,
                'provider' => $provider,
                'http_status' => $response->status(),
                'provider_message_id' => data_get($data, 'data.shootId')
                    ?? data_get($data, 'data.shoot_id')
                    ?? data_get($data, 'shootId')
                    ?? data_get($data, 'shoot_id')
                    ?? data_get($data, 'data.messageId')
                    ?? data_get($data, 'message_id')
                    ?? data_get($data, 'id'),
            ],
        );

        return [
            'success' => true,
            'driver' => 'http',
            'provider' => $provider,
            'shoot_id' => data_get($data, 'data.shootId')
                ?? data_get($data, 'data.shoot_id')
                ?? data_get($data, 'shootId')
                ?? data_get($data, 'shoot_id'),
            'message_id' => data_get($data, 'data.shootId')
                ?? data_get($data, 'data.shoot_id')
                ?? data_get($data, 'shootId')
                ?? data_get($data, 'shoot_id')
                ?? data_get($data, 'data.messageId')
                ?? data_get($data, 'message_id')
                ?? data_get($data, 'id')
                ?? $reference,
            'valid_contacts' => data_get($data, 'data.validContacts'),
            'invalid_contacts' => data_get($data, 'data.invalidContacts'),
            'duplicated_contacts' => data_get($data, 'data.duplicatedContacts'),
            'message_size' => data_get($data, 'data.messageSize'),
            'provider_status' => 'sent',
            'provider_message' => data_get($data, 'message'),
            'response' => $data,
        ];
    }

    /**
     * Provider payload. This includes messageType because the live gateway rejected requests without it.
     */
    protected function smsPayload(string $senderId, string $phone, string $message, ?string $reference = null): array
    {
        return array_filter([
            'senderId' => $senderId,
            'messageType' => 'text',
            'type' => 'text',
            'contacts' => $phone,
            'message' => $message,
            'reference' => $reference,
        ], static fn ($value) => filled($value));
    }

    /**
     * Resolve SMS send endpoint from either SMS_API_URL or base URL.
     *
     * Supported base URL formats:
     * - https://message.elive.co.tz
     * - https://message.elive.co.tz/api/v1/vendor/message
     */
    protected function resolveSmsApiUrl(): ?string
    {
        $apiUrl = config('services.sms.api_url') ?: env('SMS_API_URL');

        if (filled($apiUrl)) {
            return rtrim((string) $apiUrl, '/');
        }

        return rtrim($this->smsMessageBaseUrl(), '/') . '/send';
    }

    /**
     * Send supported auth header styles because deployments may use different names.
     */
    protected function smsAuthHeaders(string $apiKey, string $apiSecret): array
    {
        return [
            'api_key' => $apiKey,
            'api_secret' => $apiSecret,
            'api-key' => $apiKey,
            'api-secret' => $apiSecret,
            'Api-Key' => $apiKey,
            'Api-Secret' => $apiSecret,
            'X-API-KEY' => $apiKey,
            'X-API-SECRET' => $apiSecret,
            'Content-Type' => 'application/json',
        ];
    }

    protected function providerAccepted(array $data): bool
    {
        $success = $data['success'] ?? null;
        $status = Str::lower((string) ($data['status'] ?? ''));
        $message = Str::lower((string) ($data['message'] ?? ''));
        $code = (string) ($data['code'] ?? data_get($data, 'data.code', ''));

        if ($success === true || $success === 1 || $success === 'true' || $success === '1') {
            return true;
        }

        if (in_array($status, ['success', 'sent', 'queued', 'ok', 'accepted'], true)) {
            return true;
        }

        if (in_array($code, ['200', '201', '202'], true)) {
            return true;
        }

        if (str_contains($message, 'success') || str_contains($message, 'queued') || str_contains($message, 'accepted')) {
            return true;
        }

        return filled(data_get($data, 'data.shootId'))
            || filled(data_get($data, 'data.shoot_id'))
            || filled(data_get($data, 'shootId'))
            || filled(data_get($data, 'shoot_id'))
            || filled(data_get($data, 'data.messageId'));
    }

    protected function extractMessageId(array $response, string $reference): string
    {
        return (string) (
            $response['shoot_id']
            ?? $response['message_id']
            ?? data_get($response, 'response.data.shootId')
            ?? data_get($response, 'response.data.shoot_id')
            ?? data_get($response, 'response.shootId')
            ?? data_get($response, 'response.shoot_id')
            ?? data_get($response, 'response.data.messageId')
            ?? $reference
        );
    }

    protected function smsProvider(): string
    {
        return (string) config('services.sms.provider', env('SMS_PROVIDER', 'eLive SMS'));
    }

    protected function markInviteeSmsAsLogged(Invitee $invitee, string $messageId, string $type): void
    {
        $updates = [
            'message_status' => 'logged',
            'last_message_channel' => 'sms',
            'sms_status' => 'logged',
            'sms_message_id' => $messageId,
        ];

        $updates = array_merge($updates, $this->typeStatusUpdates($type, 'logged', $messageId));

        $this->safeUpdateInvitee($invitee, $updates);
    }

    protected function markInviteeSmsAsSent(Invitee $invitee, string $messageId, ?string $callback = null, ?string $type = null): void
    {
        if ($callback && method_exists($invitee, $callback)) {
            $invitee->{$callback}($messageId);
            $invitee->refresh();
            return;
        }

        if (method_exists($invitee, 'markSmsAsSent')) {
            $invitee->markSmsAsSent($messageId);
            $invitee->refresh();
            return;
        }

        $updates = [
            'message_status' => 'sent',
            'last_message_channel' => 'sms',
            'sms_status' => 'sent',
            'sms_message_id' => $messageId,
            'sent_at' => now(),
            'sms_sent_at' => now(),
        ];

        $updates = array_merge($updates, $this->typeStatusUpdates($type, 'sent', $messageId));

        $this->safeUpdateInvitee($invitee, $updates);
    }

    protected function markInviteeSmsAsFailed(Invitee $invitee, string $error, ?string $callback = null, ?string $type = null): void
    {
        if ($callback && method_exists($invitee, $callback)) {
            $invitee->{$callback}($error);
            $invitee->refresh();
            return;
        }

        if (method_exists($invitee, 'markSmsAsFailed')) {
            $invitee->markSmsAsFailed($error);
            $invitee->refresh();
            return;
        }

        $updates = [
            'message_status' => 'failed',
            'sms_status' => 'failed',
            'sms_error' => $error,
        ];

        $updates = array_merge($updates, $this->typeStatusUpdates($type, 'failed', null, $error));

        $this->safeUpdateInvitee($invitee, $updates);
    }

    protected function typeStatusUpdates(?string $type, string $status, ?string $messageId = null, ?string $error = null): array
    {
        $now = now();

        return match ($type) {
            'invitation_card' => [
                'invitation_sms_status' => $status,
                'invitation_sms_message_id' => $messageId,
                'invitation_sms_error' => $error,
                'invitation_sms_sent_at' => in_array($status, ['sent', 'logged'], true) ? $now : null,
            ],
            'rsvp_pending_reminder', 'attending_reminder' => [
                'reminder_sms_status' => $status,
                'reminder_sms_message_id' => $messageId,
                'reminder_sms_error' => $error,
                'reminder_sms_sent_at' => in_array($status, ['sent', 'logged'], true) ? $now : null,
            ],
            'event_day_reminder' => [
                'final_sms_status' => $status,
                'final_sms_message_id' => $messageId,
                'final_sms_error' => $error,
                'final_sms_sent_at' => in_array($status, ['sent', 'logged'], true) ? $now : null,
            ],
            default => [],
        };
    }

    protected function safeUpdateInvitee(Invitee $invitee, array $updates): void
    {
        $filtered = [];

        foreach ($updates as $column => $value) {
            if (Schema::hasColumn($invitee->getTable(), $column)) {
                $filtered[$column] = $value;
            }
        }

        if ($filtered !== []) {
            $invitee->forceFill($filtered)->saveQuietly();
            $invitee->refresh();
        }
    }

    protected function recordCommunicationLog(
        Invitee $invitee,
        string $type,
        string $channel,
        string $recipient,
        string $message,
        string $status,
        ?string $providerMessageId = null,
        ?string $errorMessage = null,
        ?array $response = null,
        ?string $provider = null,
        ?string $providerStatus = null,
        ?\App\Models\ScheduledEventSmsRecipient $scheduledRecipient = null,
    ): void {
        $this->recordTableLog(
            table: 'message_logs',
            invitee: $invitee,
            type: $type,
            channel: $channel,
            recipient: $recipient,
            message: $message,
            status: $status,
            providerMessageId: $providerMessageId,
            errorMessage: $errorMessage,
            response: $response,
            provider: $provider,
            providerStatus: $providerStatus,
            scheduledRecipient: $scheduledRecipient,
        );

        $this->recordTableLog(
            table: 'sms_logs',
            invitee: $invitee,
            type: $type,
            channel: $channel,
            recipient: $recipient,
            message: $message,
            status: $status,
            providerMessageId: $providerMessageId,
            errorMessage: $errorMessage,
            response: $response,
            provider: $provider,
            providerStatus: $providerStatus,
            scheduledRecipient: $scheduledRecipient,
        );
    }

    protected function recordTableLog(
        string $table,
        Invitee $invitee,
        string $type,
        string $channel,
        string $recipient,
        string $message,
        string $status,
        ?string $providerMessageId = null,
        ?string $errorMessage = null,
        ?array $response = null,
        ?string $provider = null,
        ?string $providerStatus = null,
        ?\App\Models\ScheduledEventSmsRecipient $scheduledRecipient = null,
    ): void {
        if (! Schema::hasTable($table)) {
            return;
        }

        $now = now();
        $columns = Schema::getColumnListing($table);
        $encodedResponse = $response ? json_encode($response) : null;

        $schedule = $scheduledRecipient?->schedule;
        $actorId = $schedule?->created_by ?? Auth::id();
        $row = [
            'event_id' => $invitee->event_id,
            'invitee_id' => $invitee->id,
            'type' => $type,
            'sms_type' => $type,
            'message_type' => $type,
            'channel' => $channel,
            'recipient' => $recipient,
            'phone' => $recipient,
            'to' => $recipient,
            'message' => $message,
            'body' => $message,
            'status' => $status,
            'provider' => $provider,
            'provider_name' => $provider,
            'provider_status' => $providerStatus ?? $status,
            'provider_message_id' => $providerMessageId,
            'shoot_id' => $providerMessageId,
            'message_id' => $providerMessageId,
            'error_message' => $errorMessage,
            'error' => $errorMessage,
            'send_source' => $schedule ? 'manual' : 'system',
            'sent_by' => $actorId,
            'sent_by_user_id' => $actorId,
            'user_id' => $actorId,
            'batch_id' => $schedule?->request_key,
            'sent_at' => in_array($status, ['sent', 'logged', 'delivered', 'read'], true) ? $now : null,
            'delivered_at' => $status === 'delivered' ? $now : null,
            'read_at' => $status === 'read' ? $now : null,
            'failed_at' => in_array($status, ['failed', 'undelivered', 'expired', 'rejected'], true) ? $now : null,
            'provider_request' => $encodedResponse,
            'provider_response' => $encodedResponse,
            'response' => $encodedResponse,
            'meta' => $encodedResponse,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $insertable = Arr::only($row, $columns);

        if (in_array('status', $columns, true) && blank($insertable['status'] ?? null)) {
            $insertable['status'] = $status;
        }

        DB::table($table)->insert($insertable);
    }


    /**
     * Fetch the actual SMS delivery report from eLive SMS provider using the shootId.
     *
     * Important:
     * Some providers may accept SMS successfully, but their delivery-report endpoint
     * may be unavailable or wrongly documented. This method must not crash the UI/job.
     * It returns a structured response instead.
     */
    public function getDeliveryReport(string $shootId, bool $auditRoutineLookup = true): array
    {
        $shootId = trim($shootId);

        if ($auditRoutineLookup) {
            AuditLogService::system(
                action: 'sms.delivery_report_requested',
                description: 'SMS delivery report lookup was requested.',
                metadata: [
                    'shoot_id' => $shootId,
                ],
            );
        } else {
            Log::debug('Scheduled SMS delivery report lookup');
        }

        if (blank($shootId)) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'SMS shootId is missing.',
                'shoot_id' => $shootId,
                'url' => null,
                'data' => null,
            ];
        }

        $apiKey = config('services.elive_sms.api_key')
            ?: config('services.sms.api_key')
            ?: env('ELIVE_SMS_API_KEY')
            ?: env('SMS_API_KEY');

        $apiSecret = config('services.elive_sms.api_secret')
            ?: config('services.sms.api_secret')
            ?: env('ELIVE_SMS_API_SECRET')
            ?: env('SMS_API_SECRET');

        if (blank($apiKey) || blank($apiSecret)) {
            return [
                'success' => false,
                'status' => 422,
                'message' => 'SMS API key or API secret is not configured.',
                'shoot_id' => $shootId,
                'url' => null,
                'data' => null,
            ];
        }

        $url = $this->deliveryReportUrl($shootId);

        try {
            $response = Http::timeout((int) config('services.elive_sms.timeout', config('services.sms.timeout', env('SMS_TIMEOUT', 30))))
                ->acceptJson()
                ->withHeaders($this->smsAuthHeaders((string) $apiKey, (string) $apiSecret))
                ->get($url);
        } catch (Throwable $exception) {
            Log::warning('eLive SMS delivery report request exception', [
                'shoot_id' => $shootId,
                'url' => $url,
                'error' => $exception->getMessage(),
            ]);

            AuditLogService::system(
                action: 'sms.delivery_report_failed',
                description: 'SMS delivery report request failed.',
                metadata: [
                    'shoot_id' => $shootId,
                    'url' => $url,
                    'error' => $exception->getMessage(),
                    'exception' => $exception::class,
                ],
            );

            return [
                'success' => false,
                'status' => 0,
                'message' => $exception->getMessage(),
                'shoot_id' => $shootId,
                'url' => $url,
                'data' => null,
            ];
        }

        $data = $response->json();

        Log::info('eLive SMS delivery report response', [
            'shoot_id' => $shootId,
            'url' => $url,
            'http_status' => $response->status(),
            'response' => $data,
            'body' => $response->failed() ? Str::limit($response->body(), 500) : null,
        ]);

        if (! $response->successful()) {
            return [
                'success' => false,
                'status' => $response->status(),
                'message' => $data['message'] ?? Str::limit($response->body(), 500),
                'shoot_id' => $shootId,
                'url' => $url,
                'data' => $data,
            ];
        }

        AuditLogService::system(
            action: 'sms.delivery_report_fetched',
            description: 'SMS delivery report was fetched successfully.',
            metadata: [
                'shoot_id' => $shootId,
                'url' => $url,
                'http_status' => $response->status(),
                'provider_response' => $data,
            ],
        );

        return [
            'success' => true,
            'status' => $response->status(),
            'message' => $data['message'] ?? 'SMS delivery report fetched.',
            'shoot_id' => $shootId,
            'url' => $url,
            'data' => $data,
        ];
    }

    /**
     * Fetch delivery report by shootId and update sms_logs/message_logs with actual provider status.
     *
     * If the provider delivery endpoint fails, the SMS must remain "sent" because
     * the original send API already accepted/submitted the message.
     */
    public function refreshDeliveryReport(string $shootId, bool $auditRoutineLookup = true): array
    {
        $reportResponse = $this->getDeliveryReport($shootId, $auditRoutineLookup);

        if (! ($reportResponse['success'] ?? false)) {
            $this->markDeliveryReportUnavailable(
                shootId: $shootId,
                message: $reportResponse['message'] ?? 'Delivery report unavailable.',
                response: $reportResponse,
                auditRoutineLookup: $auditRoutineLookup,
            );

            return $reportResponse;
        }

        $data = $reportResponse['data'] ?? [];

        $reports = $data['data'] ?? [];

        if (is_array($reports) && Arr::isAssoc($reports)) {
            $reports = [$reports];
        }

        if (! is_array($reports) || $reports === []) {
            $reports = [];
            $providerStatus = $data['provider_status']
                ?? $data['messageStatus']
                ?? $data['message_status']
                ?? $data['status']
                ?? null;

            // A generic request success does not confirm delivery of the SMS.
            if (is_string($providerStatus) && ! in_array(strtolower(trim($providerStatus)), ['', 'success', 'ok'], true)) {
                $reports = [array_merge($data, ['status' => $providerStatus])];
            }
        }

        $reports = array_filter($reports ?? [], static fn ($report): bool => is_array($report) && $report !== []);

        if ($reports === []) {
            $reportResponse['success'] = false;
            $reportResponse['message'] = 'The provider returned no SMS delivery receipt.';
            $this->markDeliveryReportUnavailable($shootId, $reportResponse['message'], $reportResponse, $auditRoutineLookup);

            return $reportResponse;
        }

        foreach ($reports as $report) {
            $this->updateDeliveryReportLogs($shootId, $report);
        }

        return $reportResponse;
    }

    /**
     * Check the current SMS balance from eLive SMS provider.
     */
    public function getBalance(): ?int
    {
        $apiKey = config('services.sms.api_key')
            ?: config('services.elive_sms.api_key')
            ?: env('SMS_API_KEY')
            ?: env('ELIVE_SMS_API_KEY');

        $apiSecret = config('services.sms.api_secret')
            ?: config('services.elive_sms.api_secret')
            ?: env('SMS_API_SECRET')
            ?: env('ELIVE_SMS_API_SECRET');

        if (blank($apiKey) || blank($apiSecret)) {
            return null;
        }

        $response = Http::timeout((int) config('services.sms.timeout', env('SMS_TIMEOUT', 30)))
            ->acceptJson()
            ->withHeaders($this->smsAuthHeaders((string) $apiKey, (string) $apiSecret))
            ->get($this->balanceUrl());

        if ($response->failed()) {
            Log::warning('Failed to fetch eLive SMS balance', [
                'http_status' => $response->status(),
                'body' => Str::limit($response->body(), 500),
            ]);

            return null;
        }

        return (int) (
            $response->json('data.totalSms')
            ?? $response->json('data.total_sms')
            ?? $response->json('totalSms')
            ?? $response->json('total_sms')
            ?? 0
        );
    }

    /**
     * Keep SMS as sent when the provider delivery endpoint is unavailable.
     *
     * Important:
     * - Do NOT mark the SMS as failed because the original send API accepted it.
     * - Do NOT overwrite provider_response because it contains the original send response/shootId.
     * - Store the delivery-report error only in error/provider_status fields.
     */
    protected function markDeliveryReportUnavailable(string $shootId, string $message, array $response = [], bool $auditRoutineLookup = true): void
    {
        $now = now();
        $encodedResponse = json_encode($response);

        // Keep manual requests and the first unavailable state for a scheduled SMS.
        // Repeated background failures remain visible in the SMS log and scheduler output.
        $firstUnavailable = ! $auditRoutineLookup && filled($shootId)
            && Schema::hasTable('sms_logs')
            && Schema::hasColumn('sms_logs', 'provider_status')
            && DB::table('sms_logs')->where('provider_message_id', $shootId)
                ->where(function ($query): void {
                    $query->whereNull('provider_status')
                        ->orWhere('provider_status', '!=', 'delivery_report_unavailable');
                })
                ->where(function ($query): void {
                    $query->whereNull('status')->orWhereNotIn('status', [
                        'delivered', 'read', 'failed', 'undelivered', 'expired', 'rejected',
                    ]);
                })->exists();

        if ($auditRoutineLookup || $firstUnavailable) {
            AuditLogService::system(
                action: 'sms.delivery_report_unavailable',
                description: 'SMS delivery report was unavailable; the original sent status was preserved.',
                metadata: [
                    'shoot_id' => $shootId,
                    'message' => $message,
                    'response' => $response,
                ],
            );
        }

        foreach (['message_logs', 'sms_logs'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $columns = Schema::getColumnListing($table);

            $update = [
                'provider_status' => 'delivery_report_unavailable',
                'delivery_status' => 'delivery_report_unavailable',
                'delivery_report_status' => 'unavailable',
                'delivery_report_error' => $message,
                'delivery_report_response' => $encodedResponse,
                'delivery_report_checked_at' => $now,
                'error_message' => $message,
                'error' => $message,
                'updated_at' => $now,
            ];

            /*
             * Keep the display status honest:
             * - If the SMS is still sent/queued/sending/unknown, keep or set it to sent.
             * - Keep a previously confirmed terminal result if only the lookup failed.
             */
            if (in_array('status', $columns, true)) {
                $update['status'] = 'sent';
            }

            $safeUpdate = Arr::only($update, $columns);

            if ($safeUpdate === []) {
                continue;
            }

            DB::table($table)
                ->where(function ($query) use ($columns, $shootId) {
                    if (in_array('provider_message_id', $columns, true)) {
                        $query->orWhere('provider_message_id', $shootId);
                    }

                    if (in_array('message_id', $columns, true)) {
                        $query->orWhere('message_id', $shootId);
                    }

                    if (in_array('shoot_id', $columns, true)) {
                        $query->orWhere('shoot_id', $shootId);
                    }
                })
                ->where(function ($query) use ($columns): void {
                    if (in_array('status', $columns, true)) {
                        $query->whereNull('status')->orWhereNotIn('status', [
                            'delivered', 'read', 'failed', 'undelivered', 'expired', 'rejected',
                        ]);
                    }
                })
                ->update($safeUpdate);
        }
    }

    protected function updateDeliveryReportLogs(string $shootId, array $report): void
    {
        /*
         * Example eLive provider report:
         * status: Operator Submitted
         * statusCode: ACK
         *
         * This means the SMS was accepted/submitted by the operator.
         * It is NOT a handset delivery confirmation, so our internal status stays "sent".
         */
        $providerStatus = trim((string) (
            $report['status']
            ?? $report['provider_status']
            ?? $report['messageStatus']
            ?? $report['message_status']
            ?? 'unknown'
        ));

        $providerStatusCode = trim((string) (
            $report['statusCode']
            ?? $report['status_code']
            ?? $report['code']
            ?? ''
        ));

        $status = $this->normalizeProviderDeliveryStatus($providerStatus, $providerStatusCode);
        $now = now();
        $reportTime = $this->providerReportTime($report) ?? $now;

        AuditLogService::system(
            action: 'sms.delivery_status_updated',
            description: 'SMS delivery status was updated from the provider report.',
            metadata: [
                'shoot_id' => $shootId,
                'provider_status' => $providerStatus,
                'provider_status_code' => $providerStatusCode,
                'normalized_status' => $status,
                'mobile' => $report['mobile'] ?? $report['phone'] ?? $report['recipient'] ?? null,
                'report_time' => $reportTime?->toDateTimeString(),
                'report' => $report,
            ],
        );

        $update = [
            'status' => $status,
            'provider_status' => $providerStatus,
            'provider_response' => json_encode($report),
            'response' => json_encode($report),
            'delivery_report_checked_at' => $now,
            'updated_at' => $now,
        ];

        if ($status === 'sent') {
            $update['sent_at'] = DB::raw('COALESCE(sent_at, CURRENT_TIMESTAMP)');
            $update['delivered_at'] = null;
            $update['failed_at'] = null;
            $update['error_message'] = null;
            $update['error'] = null;
        }

        if ($status === 'delivered') {
            $update['delivered_at'] = $reportTime;
            $update['failed_at'] = null;
            $update['error_message'] = null;
            $update['error'] = null;
        }

        if ($status === 'read') {
            $update['read_at'] = $reportTime;
            $update['failed_at'] = null;
            $update['error_message'] = null;
            $update['error'] = null;
        }

        if (in_array($status, ['failed', 'undelivered', 'expired', 'rejected'], true)) {
            $update['failed_at'] = $reportTime;
            $update['error_message'] = $report['explanation']
                ?? $report['message']
                ?? 'SMS was not delivered.';
            $update['error'] = $update['error_message'];
        }

        if ($status === 'unknown') {
            /*
             * The provider returned a report, so remove old route errors.
             * Keep provider_status visible for manual/provider review.
             */
            $update['error_message'] = null;
            $update['error'] = null;
            $update['failed_at'] = null;
        }

        // Provider responses can use +255, 255, 0-prefixed numbers, spaces,
        // or hyphens. Match by the actual provider shoot ID first, and use a
        // normalized phone only to disambiguate when a shoot ID has multiple
        // recipients. Do not silently fail to update a unique receipt.
        $mobile = $report['mobile'] ?? $report['phone'] ?? $report['recipient'] ?? null;
        $normalizedMobile = $this->normalizeDeliveryReportPhone($mobile);
        $terminalStatuses = ['delivered', 'read', 'failed', 'undelivered', 'expired', 'rejected'];

        foreach (['message_logs', 'sms_logs'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $columns = Schema::getColumnListing($table);
            $safeUpdate = Arr::only($update, $columns);

            if ($safeUpdate === [] || ! in_array('id', $columns, true)) {
                continue;
            }

            $referenceColumns = array_values(array_intersect(
                ['provider_message_id', 'message_id', 'shoot_id'],
                $columns,
            ));

            if ($referenceColumns === []) {
                continue;
            }

            $matching = DB::table($table)
                ->where(function ($query) use ($referenceColumns, $shootId): void {
                    foreach ($referenceColumns as $column) {
                        $query->orWhere($column, $shootId);
                    }
                })
                ->get(array_values(array_unique(array_merge(
                    ['id', 'status'],
                    array_intersect(['phone', 'recipient', 'to'], $columns),
                ))));

            if ($matching->isEmpty()) {
                Log::warning('SMS delivery receipt has no matching local record', [
                    'table' => $table,
                    'shoot_id' => $shootId,
                ]);
                continue;
            }

            $targets = $matching;
            if ($normalizedMobile !== '' && $matching->count() > 1) {
                $targets = $matching->filter(function ($row) use ($normalizedMobile): bool {
                    foreach (['phone', 'recipient', 'to'] as $column) {
                        if (isset($row->{$column})
                            && $this->normalizeDeliveryReportPhone($row->{$column}) === $normalizedMobile) {
                            return true;
                        }
                    }

                    return false;
                });
            }

            if ($targets->isEmpty()) {
                Log::warning('SMS receipt mobile does not match multi-recipient shoot ID', [
                    'table' => $table,
                    'shoot_id' => $shootId,
                ]);
                continue;
            }

            foreach ($targets as $target) {
                // A delayed submitted/unknown response must never erase a
                // previously confirmed delivered or failed status.
                if (in_array((string) $target->status, $terminalStatuses, true)
                    && ! in_array($status, $terminalStatuses, true)) {
                    continue;
                }

                DB::table($table)
                    ->where('id', $target->id)
                    ->when(
                        ! in_array($status, $terminalStatuses, true),
                        fn ($query) => $query->whereNotIn('status', $terminalStatuses),
                    )
                    ->update($safeUpdate);
            }
        }
    }

    protected function normalizeDeliveryReportPhone(mixed $phone): string
    {
        $digits = preg_replace('/\\D+/', '', (string) $phone) ?? '';

        // Tanzania domestic and international forms: 07..., 2557..., +2557...
        if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            return '255'.substr($digits, 1);
        }

        if (strlen($digits) === 9) {
            return '255'.$digits;
        }

        return $digits;
    }

    protected function normalizeProviderDeliveryStatus(?string $providerStatus, ?string $providerStatusCode = null): string
    {
        $status = Str::of((string) $providerStatus)
            ->lower()
            ->trim()
            ->replace(['-', ' '], '_')
            ->toString();

        $statusCode = Str::of((string) $providerStatusCode)
            ->lower()
            ->trim()
            ->replace(['-', ' '], '_')
            ->toString();

        return match (true) {
            in_array($status, [
                'delivered',
                'delivery_success',
                'success',
                'delivrd',
            ], true) => 'delivered',

            // Provider Buffered means awaiting delivery, not handset-delivered.
            // Check before ACK so an acknowledgement cannot override Buffered.
            in_array($status, ['buffered', 'buffer', 'buffering'], true) => 'pending',

            in_array($status, [
                'operator_submitted',
                'operator_submit',
                'submitted',
                'sent',
                'senderid',
                'accepted',
                'message_submit',
                'submitted_successfully',
                'submit_sm',
            ], true),
            in_array($statusCode, [
                'ack',
                'sent',
                'submitted',
                'accepted',
                'submit_sm',
            ], true) => 'sent',

            in_array($status, [
                'delivery_report_unavailable',
                'report_unavailable',
            ], true) => 'sent',

            in_array($status, [
                'queued',
                'queue',
            ], true) => 'queued',

            in_array($status, [
                'sending',
                'processing',
            ], true) => 'sending',

            in_array($status, [
                'failed',
                'failure',
                'nack',
            ], true),
            in_array($statusCode, [
                'nack',
                'failed',
            ], true) => 'failed',

            in_array($status, [
                'undelivered',
                'undeliv',
                'not_delivered',
            ], true) => 'undelivered',

            in_array($status, [
                'expired',
                'expd',
            ], true) => 'expired',

            in_array($status, [
                'rejected',
                'reject',
                'rejectd',
            ], true) => 'rejected',

            $status === 'read' => 'read',

            default => 'unknown',
        };
    }

    protected function providerReportTime(array $report): ?Carbon
    {
        $time = $report['deliveryTime']
            ?? $report['deliveredAt']
            ?? $report['deliveryAt']
            ?? $report['sentAt']
            ?? $report['updatedAt']
            ?? null;

        if (blank($time)) {
            return null;
        }

        foreach (['d-m-Y H:i:s', 'd-m-Y H:i', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
            try {
                return Carbon::createFromFormat($format, (string) $time);
            } catch (Throwable) {
                // Try next format.
            }
        }

        try {
            return Carbon::parse($time);
        } catch (Throwable) {
            return null;
        }
    }

    protected function deliveryReportUrl(string $shootId): string
    {
        /*
         * Correct eLive provider endpoint:
         * GET /api/v1/vendor/message/deliver/{shootId}
         *
         * Keep it configurable in .env:
         * ELIVE_SMS_DELIVERY_REPORT_PATH=/deliver/{shootId}
         */
        $path = (string) (
            config('services.elive_sms.delivery_report_path')
            ?: env('ELIVE_SMS_DELIVERY_REPORT_PATH', '/deliver/{shootId}')
        );

        $path = '/' . ltrim($path, '/');
        $path = str_replace('{shootId}', rawurlencode($shootId), $path);

        if (! str_contains($path, rawurlencode($shootId))) {
            $path = rtrim($path, '/') . '/' . rawurlencode($shootId);
        }

        return rtrim($this->smsMessageBaseUrl(), '/') . $path;
    }

    protected function balanceUrl(): string
    {
        return rtrim($this->smsMessageBaseUrl(), '/') . '/balance';
    }

    /**
     * Returns the provider message API base URL ending with /api/v1/vendor/message.
     */
    protected function smsMessageBaseUrl(): string
    {
        $baseUrl = config('services.sms.base_url')
            ?: config('services.elive_sms.base_url')
            ?: env('SMS_BASE_URL')
            ?: env('ELIVE_SMS_BASE_URL')
            ?: 'https://message.elive.co.tz';

        $baseUrl = rtrim((string) $baseUrl, '/');

        return Str::endsWith($baseUrl, '/api/v1/vendor/message')
            ? $baseUrl
            : $baseUrl . '/api/v1/vendor/message';
    }

    protected function smsBaseUrl(): string
    {
        return Str::before($this->smsMessageBaseUrl(), '/api/v1/vendor/message');
    }

    public function buildInvitationMessage(Invitee $invitee): string
    {
        return \App\Support\DefaultSmsTemplates::resolve('invitation', (int) $invitee->event_id);
    }

    public function buildRsvpPendingReminderMessage(Invitee $invitee): string
    {
        return \App\Support\DefaultSmsTemplates::resolve('rsvp_pending_reminder', (int) $invitee->event_id);
    }

    public function buildAttendingReminderMessage(Invitee $invitee): string
    {
        return \App\Support\DefaultSmsTemplates::resolve('attending_reminder', (int) $invitee->event_id);
    }

    public function buildEventDayReminderMessage(Invitee $invitee): string
    {
        return \App\Support\DefaultSmsTemplates::resolve('event_day_reminder', (int) $invitee->event_id);
    }

    public function replacePlaceholders(string $message, Invitee $invitee): string
    {
        return EliveMessagePlaceholders::render($message, $invitee);
    }

    protected function eventName(Invitee $invitee): string
    {
        return $invitee->event?->title
            ?? $invitee->event?->name
            ?? $invitee->event?->event_name
            ?? 'your event';
    }

    protected function eventVenue(Invitee $invitee): string
    {
        return $invitee->event?->venue_name
            ?? $invitee->event?->venue
            ?? $invitee->event?->venue_address
            ?? 'the event venue';
    }

    protected function eventDate(Invitee $invitee): string
    {
        $eventDate = $invitee->event?->event_date
            ?? $invitee->event?->date
            ?? null;

        return $eventDate
            ? Carbon::parse($eventDate)->format('d M Y')
            : 'TBA';
    }

    protected function eventTime(Invitee $invitee): string
    {
        $eventTime = $invitee->event?->start_time
            ?? $invitee->event?->event_time
            ?? $invitee->event?->time
            ?? null;

        return $eventTime
            ? Carbon::parse($eventTime)->format('h:i A')
            : 'TBA';
    }

    protected function privateInvitationLink(Invitee $invitee): string
    {
        if (filled($invitee->private_invitation_url)) {
            return $invitee->private_invitation_url;
        }

        if (filled($invitee->short_code)) {
            return route('invitee.page', $invitee->short_code);
        }

        if (filled($invitee->qr_token)) {
            return url('/i/' . $invitee->qr_token);
        }

        return url('/');
    }

    protected function rsvpLink(Invitee $invitee): string
    {
        if (method_exists($invitee, 'rsvpUrl')) {
            return $invitee->rsvpUrl();
        }

        if (filled($invitee->rsvp_url)) {
            return $invitee->rsvp_url;
        }

        if (filled($invitee->rsvp_token)) {
            return url('/rsvp/' . $invitee->rsvp_token);
        }

        return $this->privateInvitationLink($invitee);
    }

    /**
     * Normalize Tanzanian local numbers and international E.164-style numbers
     * for the SMS provider. This checks syntax, not provider country coverage.
     *
     * @throws \InvalidArgumentException
     */
    /**
     * Sending policy: SMS is only allowed for Tanzanian mobile destinations.
     * Formatting alone may accept E.164 international numbers for other purposes.
     */
    public function isTanzanianMobileNumber(?string $phone): bool
    {
        try {
            $digits = $this->formatPhone($phone);

            return (bool) preg_match('/^255[67]\\d{8}$/', $digits);
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    public function formatPhone(?string $phone): string
    {
        $input = trim((string) $phone);

        if ($input === '') {
            throw new \InvalidArgumentException('Invitee phone number is missing.');
        }

        // Phone separators are allowed, but letters, extensions and symbols
        // must never be silently stripped into a different destination.
        if (! preg_match('/^\\+?[0-9\\s().-]+$/', $input)) {
            throw new \InvalidArgumentException('Invalid phone number.');
        }

        $digits = preg_replace('/\\D+/', '', $input);

        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }

        // Tanzania-only local notation: 07..., 06..., or 7... / 6....
        if (preg_match('/^0[67]\\d{8}$/', $digits)) {
            $digits = '255' . substr($digits, 1);
        } elseif (preg_match('/^[67]\\d{8}$/', $digits) && ! str_starts_with($input, '+')) {
            $digits = '255' . $digits;
        } elseif (preg_match('/^2550[67]\\d{8}$/', $digits)) {
            $digits = '255' . substr($digits, 4);
        }

        // E.164 permits 8-15 digits in total and may not start with zero.
        // The provider still decides whether a destination country is supported.
        if (! preg_match('/^[1-9]\\d{7,14}$/', $digits)) {
            throw new \InvalidArgumentException('Invalid phone number.');
        }

        return $digits;
    }

    protected function classifySmsFailure(string $message): string
    {
        $message = Str::lower($message);

        return match (true) {
            str_contains($message, 'insufficient credit'),
            str_contains($message, 'insufficient balance'),
            str_contains($message, 'low balance') => 'insufficient_credit',

            str_contains($message, 'invalid tanzania phone'),
            str_contains($message, 'phone number is missing'),
            str_contains($message, 'invalid phone') => 'invalid_phone',

            str_contains($message, 'timeout'),
            str_contains($message, 'timed out') => 'provider_timeout',

            str_contains($message, 'not configured'),
            str_contains($message, 'api key'),
            str_contains($message, 'api secret'),
            str_contains($message, 'sender_id'),
            str_contains($message, 'sender id') => 'configuration_error',

            str_contains($message, 'rejected') => 'provider_rejected',

            str_contains($message, 'http 401'),
            str_contains($message, 'http 403'),
            str_contains($message, 'unauthorized'),
            str_contains($message, 'forbidden') => 'authentication_error',

            str_contains($message, 'http 429'),
            str_contains($message, 'rate limit') => 'rate_limited',

            default => 'unknown',
        };
    }

}
