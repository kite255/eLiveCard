<?php

namespace App\Filament\Resources\EventResource\Pages;

use App\Filament\Resources\EventResource;
use App\Jobs\GenerateInviteeCardJob;
use App\Jobs\SendInvitationSmsJob;
use App\Jobs\SendEventSmsJob;
use App\Jobs\SendInvitationWhatsAppJob;
use App\Models\MessageLog;
use Illuminate\Support\Facades\Cache;
use App\Models\MessageTemplate;
use App\Services\SmsService;
use App\Support\EliveMessagePlaceholders;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class SendEventMessage extends Page
{
    use InteractsWithRecord;

    protected static string $resource = EventResource::class;

    protected static string $view = 'filament.resources.event-resource.pages.send-event-message';

    public string $messageCenterTab = 'overview';

    public int $schedulePage = 1;

    public function selectMessageCenterTab(string $tab): void
    {
        abort_unless(in_array($tab, ['overview', 'scheduled'], true), 404);
        if ($tab === 'scheduled') {
            abort_unless($this->canComposeScheduledSms(), 403);
        }
        $this->messageCenterTab = $tab;
        $this->schedulePage = 1;
    }

    public function changeSchedulePage(int $page): void
    {
        abort_unless($this->canComposeScheduledSms(), 403);
        $this->schedulePage = max(1, $page);
    }

    public function getScheduledMessagesProperty(): \Illuminate\Pagination\LengthAwarePaginator
    {
        abort_unless($this->canComposeScheduledSms(), 403);

        return \App\Models\ScheduledEventSms::query()
            ->where('event_id', $this->record->id)
            ->withCount([
                'recipients',
                'recipients as submitted_count' => fn ($q) => $q->where('status', 'submitted'),
                'recipients as logged_count' => fn ($q) => $q->where('status', 'logged'),
                'recipients as skipped_count' => fn ($q) => $q->where('status', 'skipped'),
                'recipients as review_count' => fn ($q) => $q->where('status', 'review_required'),
            ])
            ->orderByDesc('id')->paginate(15, ['*'], 'schedulePage', max(1, $this->schedulePage));
    }

    protected function findScheduledMessage(array $arguments): \App\Models\ScheduledEventSms
    {
        abort_unless($this->canComposeScheduledSms(), 403);

        return \App\Models\ScheduledEventSms::query()
            ->where('event_id', $this->record->id)->findOrFail((int) ($arguments['schedule'] ?? 0));
    }

    public function editScheduledSmsAction(): Action
    {
        return Action::make('editScheduledSms')->label('Edit')->icon('heroicon-o-pencil-square')
            ->visible(fn (): bool => $this->canComposeScheduledSms())
            ->fillForm(function (array $arguments): array {
                $schedule = $this->findScheduledMessage($arguments);
                return ['message' => $schedule->message, 'scheduled_at' => $schedule->scheduled_at->setTimezone(config('app.timezone'))->format('Y-m-d H:i:s')];
            })
            ->form(fn (array $arguments): array => [
                \Filament\Forms\Components\Textarea::make('message')->required()->maxLength(5000)->rows(5)
                    ->disabled($this->findScheduledMessage($arguments)->send_mode === 'resend')
                    ->dehydrated()
                    ->helperText($this->findScheduledMessage($arguments)->send_mode === 'resend'
                        ? 'Cancel and create a new resend to change the authorized message.' : null),
                \Filament\Forms\Components\DateTimePicker::make('scheduled_at')
                    ->label('Scheduled Date and Time (EAT)')->timezone('Africa/Dar_es_Salaam')
                    ->seconds(false)->required()->minDate(fn () => now()),
            ])
            ->action(function (array $data, array $arguments): void {
                $schedule = $this->findScheduledMessage($arguments);
                $due = \Illuminate\Support\Carbon::parse($data['scheduled_at'], config('app.timezone'));
                if ($due->isPast()) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['scheduled_at' => 'Choose a future date and time.']);
                }
                app(\App\Services\ScheduledEventSmsService::class)->reschedule(auth()->user(), $this->record, $schedule->id, $due, $data['message']);
                Notification::make()->success()->title('Schedule updated')->send();
            });
    }

    public function cancelScheduledSmsAction(): Action
    {
        return Action::make('cancelScheduledSms')->label('Cancel')->color('danger')->requiresConfirmation()
            ->visible(fn (): bool => $this->canComposeScheduledSms())
            ->modalDescription('Cancel this pending campaign. No pending recipients will be sent.')
            ->action(function (array $arguments): void {
                $schedule = $this->findScheduledMessage($arguments);
                app(\App\Services\ScheduledEventSmsService::class)->cancel(auth()->user(), $this->record, $schedule->id);
                Notification::make()->success()->title('Schedule cancelled')->send();
            });
    }

    public function sendScheduledSmsNowAction(): Action
    {
        return Action::make('sendScheduledSmsNow')->label('Send Now')->requiresConfirmation()
            ->visible(fn (): bool => $this->canComposeScheduledSms())
            ->modalDescription('Make this pending campaign due immediately. The scheduler will process its recorded recipients.')
            ->action(function (array $arguments): void {
                $schedule = $this->findScheduledMessage($arguments);
                app(\App\Services\ScheduledEventSmsService::class)->makeDueNow(auth()->user(), $this->record, $schedule->id);
                Notification::make()->success()->title('SMS request ready for processing')->body('Delivery is not yet confirmed.')->send();
            });
    }

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);
    }

    public function getTitle(): string
    {
        return 'Message Center';
    }

    public function getHeading(): string
    {
        return 'Message Center';
    }

    public function getSubheading(): ?string
    {
        return 'Send invitations, reminders, thank-you messages, generate missing cards, and monitor delivery for this event.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToEvent')
                ->label('Back to Event')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(fn (): string => EventResource::getUrl('view', ['record' => $this->record])),

            Action::make('openInvitees')
                ->label('Open Invitees')
                ->icon('heroicon-o-users')
                ->color('primary')
                ->url(fn (): string => EventResource::getUrl('view', ['record' => $this->record])),

            Action::make('generateMissingCards')
                ->label('Generate Missing Cards')
                ->icon('heroicon-o-qr-code')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Generate Missing Cards')
                ->modalDescription('This will queue card generation only for invitees who do not already have generated cards.')
                ->modalSubmitActionLabel('Generate Cards')
                ->disabled(fn (): bool => $this->missingCardsCount === 0)
                ->action(fn () => $this->generateMissingCards()),

            Action::make('sendSmsInvitations')
                ->label('Send SMS Invitations')
                ->icon('heroicon-o-paper-airplane')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Send SMS Invitations')
                ->modalDescription('Select eligible invitation SMS recipients. Shared phone numbers are skipped.')
                ->modalSubmitActionLabel('Send SMS')
                ->form([
                    \Filament\Forms\Components\Radio::make('recipient_scope')->label('Send To')
                        ->options(['not_sent' => 'Not Yet Sent SMS', 'failed_whatsapp' => 'Failed WhatsApp', 'whatsapp_sent' => 'WhatsApp Sent'])
                        ->default('not_sent')->required()->live(),
                    \Filament\Forms\Components\Placeholder::make('eligible_recipients')->label('Eligible Recipients')
                        ->content(fn (\Filament\Forms\Get $get): string => (string) $this->smsScopeCount((string) ($get('recipient_scope') ?: 'not_sent'))),
                ])
                ->action(fn (array $data) => $this->sendSmsInvitations($data['recipient_scope'])),

            Action::make('sendWhatsappInvitations')
                ->label('Send WhatsApp')
                ->icon('heroicon-o-chat-bubble-left-right')
                ->color('success')
                ->requiresConfirmation()
                ->modalHeading('Send WhatsApp Invitations')
                ->modalDescription('This will queue real WhatsApp invitations for background delivery using WhatsApp Cloud API.')
                ->modalSubmitActionLabel('Queue WhatsApp')
                ->disabled(fn (): bool => $this->unsentEligibleWhatsappInviteesCount === 0)
                ->action(fn () => $this->sendWhatsappInvitations()),

            Action::make('retryFailedWhatsapp')
                ->label('Retry Failed WhatsApp')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->visible(fn (): bool => (auth()->user()?->canSendMessages() ?? false)
                    && (auth()->user()?->canManageEvent($this->record) ?? false))
                ->requiresConfirmation()
                ->modalHeading('Retry Failed WhatsApp Messages')
                ->modalDescription('Retry eligible failed invitations across previous and current templates using the active invitation template. Accepted and uncertain submissions are excluded.')
                ->modalSubmitActionLabel('Retry Failed')
                ->action(fn () => $this->retryFailedWhatsapp()),

            Action::make('sendFailedWhatsappSms')
                ->label('SMS Fallback for Failed WhatsApp')
                ->icon('heroicon-o-arrow-path')
                ->color('warning')
                ->requiresConfirmation()
                ->modalHeading('Send SMS to failed WhatsApp recipients')
                ->modalDescription('Queue one invitation SMS per eligible invitee whose latest WhatsApp invitation failed. Pending, submitted, delivered, or read WhatsApp messages are excluded. Existing SMS invitations will not be resent.')
                ->modalSubmitActionLabel('Queue Fallback SMS')
                ->disabled(fn (): bool => $this->failedWhatsappSmsEligibleCount === 0)
                ->action(fn () => $this->sendFailedWhatsappSms()),

            Action::make('composeScheduledReminder')
                ->label('Reminder SMS')
                ->icon('heroicon-o-bell-alert')
                ->visible(fn (): bool => $this->canComposeScheduledSms())
                ->form(fn (): array => $this->scheduledSmsFields(false))
                ->modalHeading('Compose Reminder SMS')
                ->modalSubmitActionLabel(fn (): string => \App\Filament\Support\ScheduledSmsResendFields::submitLabel(end($this->mountedActionsData) ?: []))
                ->action(fn (array $data) => $this->saveScheduledSms($data, false)),

            Action::make('composeScheduledThankYou')
                ->label('Thank You SMS')
                ->icon('heroicon-o-heart')
                ->visible(fn (): bool => $this->canComposeScheduledSms())
                ->form(fn (): array => $this->scheduledSmsFields(true))
                ->modalHeading('Compose Thank You SMS')
                ->modalSubmitActionLabel(fn (): string => \App\Filament\Support\ScheduledSmsResendFields::submitLabel(end($this->mountedActionsData) ?: []))
                ->action(fn (array $data) => $this->saveScheduledSms($data, true)),

            Action::make('sendRsvpReminderSms')
                ->visible(fn (): bool => ! config('scheduled_sms.enabled', false))
                ->label('RSVP Reminder')
                ->icon('heroicon-o-bell-alert')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Send RSVP Reminder SMS')
                ->modalDescription('Queue reminder SMS for invitees whose RSVP is still pending.')
                ->modalSubmitActionLabel('Send Reminder')
                ->disabled(fn (): bool => $this->pendingRsvpCount === 0)
                ->action(fn () => $this->sendRsvpReminderSms()),

            Action::make('sendEventDayReminderSms')
                ->visible(fn (): bool => ! config('scheduled_sms.enabled', false))
                ->label('Event Day Reminder')
                ->icon('heroicon-o-calendar-days')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Send Event Day Reminder SMS')
                ->modalDescription('Queue final reminder SMS for invitees who are attending.')
                ->modalSubmitActionLabel('Send Final Reminder')
                ->disabled(fn (): bool => $this->attendingCount === 0)
                ->action(fn () => $this->sendEventDayReminderSms()),

            Action::make('sendThankYouSms')
                ->visible(fn (): bool => ! config('scheduled_sms.enabled', false))
                ->label('Thank You SMS')
                ->icon('heroicon-o-heart')
                ->color('primary')
                ->requiresConfirmation()
                ->modalHeading('Send Thank You SMS')
                ->modalDescription('Queue thank-you SMS for checked-in invitees only.')
                ->modalSubmitActionLabel('Send Thank You')
                ->disabled(fn (): bool => $this->checkedInInviteesCount === 0)
                ->action(fn () => $this->sendThankYouSms()),
        ];
    }

    protected function canComposeScheduledSms(): bool
    {
        return config('scheduled_sms.enabled', false)
            && (auth()->user()?->canSendMessages() ?? false)
            && (auth()->user()?->canManageEvent($this->record) ?? false);
    }

    protected function scheduledSmsFields(bool $thankYou): array
    {
        return [
            \Filament\Forms\Components\Hidden::make('request_key')
                ->default(fn (): string => (string) \Illuminate\Support\Str::uuid()),
            \Filament\Forms\Components\Select::make('purpose')
                ->label('Message Type')
                ->options($thankYou ? ['thank_you' => 'Thank You'] : [
                    'custom_reminder' => 'Customized Reminder',
                    'rsvp_pending_reminder' => 'RSVP Pending Reminder',
                    'attending_reminder' => 'One Day Before Reminder',
                    'event_day_reminder' => 'Event Day Reminder',
                ])
                ->default($thankYou ? 'thank_you' : 'custom_reminder')
                ->required()->live()
                ->afterStateUpdated(function ($state, \Filament\Forms\Set $set): void {
                    $set('message', $this->scheduledSmsTemplate((string) $state));
                    $set('audience', match ($state) {
                        'thank_you' => 'checked_in',
                        'rsvp_pending_reminder' => 'pending_rsvp',
                        'attending_reminder', 'event_day_reminder' => 'attending',
                        default => 'all_active',
                    });
                }),
            \Filament\Forms\Components\Select::make('audience')
                ->label('Recipients')
                ->options(fn (\Filament\Forms\Get $get): array => match ($get('purpose')) {
                    'rsvp_pending_reminder' => ['pending_rsvp' => 'Pending RSVP'],
                    'attending_reminder', 'event_day_reminder' => ['attending' => 'Confirmed Attending'],
                    default => ['all_active' => 'All Active Invitees', 'pending_rsvp' => 'Pending RSVP',
                        'attending' => 'Confirmed Attending', 'checked_in' => 'Checked-in Guests'],
                })
                ->default($thankYou ? 'checked_in' : 'all_active')->required()->live(),
            \Filament\Forms\Components\Placeholder::make('audience_warning')
                ->label('Attendance warning')
                ->content('This audience may include guests who did not attend.')
                ->visible(fn (\Filament\Forms\Get $get): bool => $thankYou && $get('audience') !== 'checked_in'),
            \Filament\Forms\Components\Textarea::make('message')->label('Message')
                ->default(fn (): string => $this->scheduledSmsTemplate($thankYou ? 'thank_you' : 'custom_reminder'))
                ->helperText(EliveMessagePlaceholders::shortHelperText())
                ->required()->maxLength(5000)->rows(5)->live(onBlur: true),
            ...\App\Filament\Support\ScheduledSmsResendFields::make(),
            \Filament\Forms\Components\Placeholder::make('recipient_preview')
                ->label('Recipient and SMS estimate')
                ->content(function (\Filament\Forms\Get $get): string {
                    abort_unless($this->canComposeScheduledSms(), 403);
                    $preview = app(\App\Services\ScheduledEventSmsService::class)->preview(
                        auth()->user(), $this->record, (string) $get('purpose'),
                        (string) $get('audience'), (string) $get('message'),
                        null, resend: \App\Filament\Support\ScheduledSmsResendFields::isResend($get),
                    );
                    return number_format($preview['recipients']).' eligible recipients · approximately '
                        .number_format($preview['segments']).' SMS segments. Eligibility and provider encoding may change before sending.';
                }),
            \App\Filament\Support\ScheduledSmsTestFields::make($this->record),
            \Filament\Forms\Components\Radio::make('timing')->label('Sending Time')
                ->options(['now' => 'Send Now', 'later' => 'Schedule for Later'])
                ->default('now')->required()->live(),
            \Filament\Forms\Components\DateTimePicker::make('scheduled_at')
                ->label('Scheduled Date and Time (EAT)')
                ->timezone('Africa/Dar_es_Salaam')->seconds(false)
                ->minDate(fn () => now())
                ->visible(fn (\Filament\Forms\Get $get): bool => $get('timing') === 'later')
                ->required(fn (\Filament\Forms\Get $get): bool => $get('timing') === 'later'),
        ];
    }

    protected function scheduledSmsTemplate(string $purpose): string
    {
        if (array_key_exists($purpose, \App\Support\DefaultSmsTemplates::ORIGINALS)) {
            return \App\Support\DefaultSmsTemplates::resolve($purpose, $this->record->id);
        }

        return (string) (MessageTemplate::query()->where('channel', 'sms')
            ->where('type', $purpose === 'custom_reminder' ? 'custom' : $purpose)
            ->where('status', MessageTemplate::STATUS_ACTIVE)
            ->where(fn ($query) => $query->where('event_id', $this->record->id)->orWhereNull('event_id'))
            ->orderByRaw('CASE WHEN event_id = ? THEN 0 ELSE 1 END', [$this->record->id])
            ->latest('id')->value('content') ?? '');
    }

    protected function saveScheduledSms(array $data, bool $thankYou): void
    {
        abort_unless($this->canComposeScheduledSms(), 403);
        $purpose = $data['purpose'] ?? '';
        abort_unless($thankYou ? $purpose === 'thank_you' : in_array($purpose, [
            'custom_reminder', 'rsvp_pending_reminder', 'attending_reminder', 'event_day_reminder',
        ], true), 422);
        $timing = $data['timing'] ?? '';
        if (! in_array($timing, ['now', 'later'], true)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['timing' => 'Confirm the message and choose a sending time.']);
        }

        $due = $timing === 'later'
            ? \Illuminate\Support\Carbon::parse($data['scheduled_at'], config('app.timezone'))
            : now();
        if ($timing === 'later' && $due->isPast()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['scheduled_at' => 'Choose a future date and time.']);
        }

        $schedule = app(\App\Services\ScheduledEventSmsService::class)->create(
            auth()->user(), $this->record, (string) $data['request_key'], $purpose,
            (string) $data['audience'], (string) $data['message'], $due,
            resendReason: \App\Filament\Support\ScheduledSmsResendFields::reason($data),
            resendConfirmed: \App\Filament\Support\ScheduledSmsResendFields::confirmed($data),
        );

        Notification::make()->success()->title($timing === 'later' ? 'SMS scheduled' : 'SMS request saved')
            ->body($schedule->recipients()->count().' recipients recorded. Delivery is not yet confirmed.')
            ->send();
    }

    public function retryFailedWhatsapp(): void
    {
        abort_unless((auth()->user()?->canSendMessages() ?? false)
            && (auth()->user()?->canManageEvent($this->record) ?? false), 403);

        $result = app(\App\Services\WhatsAppFailedRetryService::class)->retry($this->record);

        if (isset($result['error'])) {
            Notification::make()->title('WhatsApp retry unavailable')
                ->body($result['error'])->danger()->send();

            return;
        }

        $notification = Notification::make()->title('WhatsApp retry requests processed')
            ->body("Queued: {$result['queued']}; Skipped: {$result['skipped']}; Failed: {$result['failed']}.");
        if ($result['failed'] > 0 || $result['queued'] === 0) {
            $notification->warning()->send();
        } else {
            $notification->success()->send();
        }
    }

    public function generateMissingCards(): void
    {
        $invitees = $this->record
            ->invitees()
            ->whereDoesntHave('generatedCards', fn (Builder $query): Builder => $query->where('status', 'generated'))
            ->get();

        if ($invitees->isEmpty()) {
            Notification::make()
                ->title('No missing cards')
                ->body('All invitees already have generated cards.')
                ->warning()
                ->send();

            return;
        }

        foreach ($invitees as $invitee) {
            GenerateInviteeCardJob::dispatch($invitee->id);
        }

        Notification::make()
            ->title('Card generation queued')
            ->body($invitees->count() . ' invitee card(s) queued.')
            ->success()
            ->send();
    }

    public function sendSmsInvitations(string $scope = 'not_sent'): void
    {
        abort_unless((auth()->user()?->canSendMessages() ?? false)
            && (auth()->user()?->canManageEvent($this->record) ?? false), 403);

        abort_unless(in_array($scope, ['not_sent', 'failed_whatsapp', 'whatsapp_sent'], true), 422);
        $recipients = app(\App\Services\SmsInvitationRecipientsService::class);
        $sender = app(\App\Services\InviteeInvitationService::class);
        $shared = app(\App\Services\SharedInviteePhoneService::class);
        $sharedPhones = array_fill_keys(array_keys($shared->groups($this->record)), true);
        $counts = ['queued' => 0, 'skipped' => 0, 'failed' => 0];

        $recipients->candidateQuery($this->record)->chunkById(200, function ($invitees) use ($scope, $recipients, $sender, $shared, $sharedPhones, &$counts): void {
            foreach ($invitees as $invitee) {
                $phone = $shared->normalize($invitee->phone);
                if (($phone !== null && isset($sharedPhones[$phone])) || ! $recipients->eligible($invitee, $scope)) {
                    $counts['skipped']++;
                    continue;
                }
                try {
                    $result = $sender->send($this->record, $invitee, 'sms');
                    $status = $result['status'] ?? 'failed';
                    $counts[array_key_exists($status, $counts) ? $status : 'failed']++;
                } catch (Throwable $error) {
                    report($error);
                    $counts['failed']++;
                }
            }
        });

        Notification::make()->title('SMS invitation requests processed')
            ->body("Queued: {$counts['queued']}. Skipped: {$counts['skipped']}. Failed: {$counts['failed']}. Queue acceptance does not confirm delivery.")
            ->color($counts['failed'] > 0 || $counts['queued'] === 0 ? 'warning' : 'success')->send();
    }

    public function smsScopeCount(string $scope): int
    {
        $recipients = app(\App\Services\SmsInvitationRecipientsService::class);
        $shared = app(\App\Services\SharedInviteePhoneService::class);
        $phones = array_fill_keys(array_keys($shared->groups($this->record)), true);
        return $recipients->candidateQuery($this->record)->get()->filter(function ($invitee) use ($scope, $recipients, $shared, $phones): bool {
            $phone = $shared->normalize($invitee->phone);
            return ($phone === null || ! isset($phones[$phone])) && $recipients->eligible($invitee, $scope);
        })->count();
    }

    public function sendWhatsappInvitations(): void
    {
        abort_unless((auth()->user()?->canSendMessages() ?? false)
            && (auth()->user()?->canManageEvent($this->record) ?? false), 403);

        if (! (bool) config('services.whatsapp.enabled', false)) {
            Notification::make()
                ->title('WhatsApp not configured')
                ->body('Set WHATSAPP_ENABLED=true and configure the WhatsApp Cloud API credentials.')
                ->danger()
                ->send();

            return;
        }

        if (
            config('services.whatsapp.driver') !== 'meta_cloud_api'
            || blank(config('services.whatsapp.access_token'))
            || blank(config('services.whatsapp.phone_number_id'))
        ) {
            Notification::make()
                ->title('WhatsApp configuration incomplete')
                ->body('Set WHATSAPP_DRIVER=meta_cloud_api, WHATSAPP_ACCESS_TOKEN, and WHATSAPP_PHONE_NUMBER_ID.')
                ->danger()
                ->send();

            return;
        }

        $template = app(\App\Services\InviteeInvitationService::class)->template($this->record, 'whatsapp');
        if (! $template || ! Schema::hasTable('whatsapp_template_sends')) {
            Notification::make()->title('WhatsApp invitation unavailable')
                ->body('Configure an active invitation template and run the tracking migrations.')
                ->danger()->send();
            return;
        }

        $counts = ['queued' => 0, 'skipped' => 0, 'failed' => 0];
        $delivery = app(\App\Services\InvitationWhatsAppDeliveryStatusService::class);
        $queue = app(\App\Services\WhatsAppInvitationQueueService::class);

        $this->unsentWhatsAppInvitationQuery()
            ->chunkById(100, function ($invitees) use ($delivery, $queue, $template, &$counts): void {
                foreach ($invitees as $invitee) {
                    try {
                        $status = DB::transaction(function () use ($invitee, $delivery, $queue, $template): string {
                            $current = \App\Models\Invitee::query()->whereKey($invitee->id)
                                ->where('event_id', $this->record->id)
                                ->lockForUpdate()->first();
                            if (! $current || $current->card_status !== \App\Models\Invitee::CARD_STATUS_ACTIVE
                                || blank($current->short_code) || blank(\App\Support\WhatsAppPhone::normalize((string) $current->phone))
                                || (int) $current->invitation_phone_generation !== (int) $invitee->invitation_phone_generation
                                || ! \App\Models\Invitee::query()->whereKey($current->id)
                                    ->whereRaw('('.$delivery->expression().") = 'not_sent'")
                                    ->whereRaw('NOT ('.$delivery->submittedExpression().')')
                                    ->whereRaw('NOT ('.$delivery->inFlightExpression().')')->exists()) {
                                return 'skipped';
                            }
                            return $queue->queue($current, $template)['status'];
                        });
                        $counts[array_key_exists($status, $counts) ? $status : 'failed']++;
                    } catch (Throwable $error) {
                        report($error);
                        $counts['failed']++;
                    }
                }
            });

        Notification::make()->title('WhatsApp invitation requests processed')
            ->body("Queued: {$counts['queued']}. Skipped: {$counts['skipped']}. Failed: {$counts['failed']}. Delivery is not yet confirmed.")
            ->color($counts['failed'] > 0 || $counts['queued'] === 0 ? 'warning' : 'success')->send();
    }

    /**
     * An older failed attempt is not a fallback candidate if a newer
     * WhatsApp invitation is pending or has been submitted/delivered.
     * A failed status must come from the persisted provider/log status;
     * we never infer that the number is unregistered on WhatsApp.
     */
    protected function latestFailedWhatsappInvitationLogs(): \Illuminate\Support\Collection
    {
        $invitationTypes = ['invitation', 'event_invitation', 'whatsapp_invitation'];

        $latestIds = MessageLog::query()
            ->selectRaw('MAX(id)')
            ->where('event_id', $this->record->id)
            ->where('channel', MessageLog::CHANNEL_WHATSAPP)
            ->whereIn('type', $invitationTypes)
            ->whereNotNull('invitee_id')
            ->groupBy('invitee_id');

        return MessageLog::query()
            ->whereIn('id', $latestIds)
            ->where('status', MessageLog::STATUS_FAILED)
            ->orderByDesc('id')
            ->get();
    }

    protected function failedWhatsappSmsRecipients(): \Illuminate\Support\Collection
    {
        $failedLogs = $this->latestFailedWhatsappInvitationLogs()
            ->keyBy('invitee_id');

        if ($failedLogs->isEmpty()) {
            return collect();
        }

        return $this->eligibleInviteesQuery()
            ->whereIn('id', $failedLogs->keys()->all())
            ->where('card_status', \App\Models\Invitee::CARD_STATUS_ACTIVE)
            ->where('whatsapp_status', 'failed')
            ->whereDoesntHave('smsLogs', function (Builder $query): void {
                $query->where('event_id', $this->record->id)
                    ->whereIn('sms_type', ['invitation', 'invitation_card'])
                    ->whereIn('status', ['queued', 'pending', 'sending', 'sent', 'logged', 'accepted', 'delivered']);
            })
            ->get()
            ->map(function ($invitee) use ($failedLogs) {
                $invitee->setRelation('failedWhatsappLog', $failedLogs->get($invitee->id));

                return $invitee;
            });
    }

    public function getFailedWhatsappSmsEligibleCountProperty(): int
    {
        return $this->failedWhatsappSmsRecipients()->count();
    }

    public function getFailedWhatsappSmsPreviewProperty(): \Illuminate\Support\Collection
    {
        return $this->failedWhatsappSmsRecipients()->take(10);
    }

    public function sendFailedWhatsappSms(): void
    {
        $queued = 0;
        $skipped = 0;

        foreach ($this->failedWhatsappSmsRecipients() as $invitee) {
            // An atomic, short-lived claim protects against rapid double-clicks
            // and concurrent administrative fallback actions.
            $claim = Cache::lock(
                'whatsapp-sms-fallback-'.$this->record->id.'-'.$invitee->id,
                600
            );

            if (! $claim->get()) {
                $skipped++;
                continue;
            }

            $dispatched = false;
            try {
                // Re-evaluate the latest WhatsApp status before dispatch.
                $latest = MessageLog::query()
                    ->where('event_id', $this->record->id)
                    ->where('invitee_id', $invitee->id)
                    ->where('channel', MessageLog::CHANNEL_WHATSAPP)
                    ->whereIn('type', ['invitation', 'event_invitation', 'whatsapp_invitation'])
                    ->latest('id')
                    ->first();

                if (! $latest || $latest->status !== MessageLog::STATUS_FAILED
                    || $invitee->fresh()?->whatsapp_status !== 'failed'
                    || $invitee->smsLogs()
                        ->where('event_id', $this->record->id)
                        ->whereIn('sms_type', ['invitation', 'invitation_card'])
                        ->whereIn('status', ['queued', 'pending', 'sending', 'sent', 'logged', 'accepted', 'delivered'])
                        ->exists()) {
                    $skipped++;
                    continue;
                }

                SendInvitationSmsJob::dispatch(
                    eventId: $this->record->id,
                    inviteeId: $invitee->id,
                    phoneGeneration: (int) $invitee->invitation_phone_generation,
                );
                $dispatched = true;
                $queued++;
            } finally {
                // Only retain the temporary claim after a successful dispatch.
                // Failed or skipped attempts must remain recoverable.
                if (! $dispatched) {
                    $claim->release();
                }
            }
        }

        Notification::make()
            ->title('WhatsApp fallback SMS queued')
            ->body($queued.' invitation SMS job(s) queued. '.$skipped.' skipped. SMS delivery is not yet confirmed.')
            ->color($queued > 0 ? 'success' : 'warning')
            ->send();
    }

    public function sendRsvpReminderSms(): void
    {
        $template = \App\Support\DefaultSmsTemplates::resolve('rsvp_pending_reminder', $this->record->id);

        $invitees = $this->basicSmsInviteesQuery()
            ->where(function ($query): void {
                $query
                    ->whereNull('rsvp_status')
                    ->orWhere('rsvp_status', '')
                    ->orWhere('rsvp_status', 'pending');
            })
            ->get();

        $result = $this->sendBulkSms(
            invitees: $invitees,
            template: $template,
            smsType: 'rsvp_pending_reminder',
            duplicateTypes: ['rsvp_pending_reminder'],
        );

        $this->notifyBulkSmsResult('RSVP reminder SMS completed', $result);
    }

    public function sendEventDayReminderSms(): void
    {
        $template = \App\Support\DefaultSmsTemplates::resolve('event_day_reminder', $this->record->id);

        $invitees = $this->basicSmsInviteesQuery()
            ->where('rsvp_status', 'attending')
            ->get();

        $result = $this->sendBulkSms(
            invitees: $invitees,
            template: $template,
            smsType: 'event_day_reminder',
            duplicateTypes: ['event_day_reminder'],
        );

        $this->notifyBulkSmsResult('Event day reminder SMS completed', $result);
    }

    public function sendThankYouSms(): void
    {
        $template = \App\Support\DefaultSmsTemplates::resolve('thank_you', $this->record->id);

        $invitees = $this->basicSmsInviteesQuery()
            ->where(function ($query): void {
                $query
                    ->whereNotNull('checked_in_at')
                    ->orWhere('checked_in_count', '>', 0);
            })
            ->get();

        $result = $this->sendBulkSms(
            invitees: $invitees,
            template: $template,
            smsType: 'thank_you_sms',
            duplicateTypes: ['thank_you_sms'],
        );

        $this->notifyBulkSmsResult('Thank you SMS completed', $result);
    }

    /**
     * Queue one job per invitee so bulk sends do not block the admin request.
     * Actual submitted/delivered totals belong to SMS logs, not this response.
     */
    protected function sendBulkSms($invitees, string $template, string $smsType, array $duplicateTypes = []): array
    {
        $queued = 0;
        $skipped = 0;

        foreach ($invitees as $invitee) {
            if (! $this->record->fresh()?->allowsSms($smsType)) {
                $skipped++;
                continue;
            }
            if ($this->hasAlreadyReceivedSms($invitee, $duplicateTypes)) {
                $skipped++;
                continue;
            }

            SendEventSmsJob::dispatch(
                eventId: $this->record->id,
                inviteeId: $invitee->id,
                message: $template,
                smsType: $smsType,
            );
            $queued++;
        }

        return [
            'queued' => $queued,
            'skipped' => $skipped,
        ];
    }

    protected function notifyBulkSmsResult(string $title, array $result): void
    {
        Notification::make()
            ->title(str_replace('completed', 'queued', $title))
            ->body($result['queued'].' SMS job(s) queued; '.$result['skipped'].' skipped. Delivery is not yet confirmed.')
            ->color($result['queued'] > 0 ? 'success' : 'warning')
            ->send();
    }

    protected function hasAlreadyReceivedSms($invitee, array $types): bool
    {
        if ($types === [] || ! method_exists($invitee, 'smsLogs')) {
            return false;
        }

        return $invitee->smsLogs()
            ->where('event_id', $this->record->id)
            ->whereIn('sms_type', $types)
            ->whereIn('status', ['logged', 'accepted', 'sent', 'delivered'])
            ->exists();
    }

    protected function eligibleInviteesQuery(): Builder
    {
        return $this->record
            ->invitees()
            ->getQuery()
            ->with(['event', 'cardType'])
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->whereNotNull('short_code')
            ->where('short_code', '!=', '')
            ->whereHas(
                'generatedCards',
                fn (Builder $query): Builder => $query->where('status', 'generated')
            );
    }

    protected function basicSmsInviteesQuery(): Builder
    {
        return $this->record
            ->invitees()
            ->getQuery()
            ->with(['event', 'cardType'])
            ->whereNotNull('phone')
            ->where('phone', '!=', '');
    }

    public function getInviteesCountProperty(): int
    {
        return $this->record->invitees()->count();
    }

    public function getGeneratedCardsCountProperty(): int
    {
        return $this->record->generatedCards()->where('status', 'generated')->count();
    }

    public function getMissingCardsCountProperty(): int
    {
        return $this->record->invitees()->whereDoesntHave('generatedCards', fn (Builder $query): Builder => $query->where('status', 'generated'))->count();
    }

    public function getEligibleSmsInviteesCountProperty(): int
    {
        return $this->eligibleInviteesQuery()->count();
    }

    public function getUnsentEligibleSmsInviteesCountProperty(): int
    {
        return $this->smsScopeCount('not_sent');
    }

    private function unsentWhatsAppInvitationQuery(): Builder
    {
        $delivery = app(\App\Services\InvitationWhatsAppDeliveryStatusService::class);
        return $this->eligibleInviteesQuery()
            ->where('card_status', \App\Models\Invitee::CARD_STATUS_ACTIVE)
            ->whereRaw('('.$delivery->expression().") = 'not_sent'")
            ->whereRaw('NOT ('.$delivery->submittedExpression().')')
            ->whereRaw('NOT ('.$delivery->inFlightExpression().')');
    }

    public function getUnsentEligibleWhatsappInviteesCountProperty(): int
    {
        if (! Schema::hasTable('whatsapp_template_sends')
            || ! app(\App\Services\InviteeInvitationService::class)->template($this->record, 'whatsapp')) {
            return 0;
        }

        return $this->unsentWhatsAppInvitationQuery()->count();
    }

    public function getAttendingCountProperty(): int
    {
        return $this->record->invitees()->where('rsvp_status', 'attending')->count();
    }

    public function getPendingRsvpCountProperty(): int
    {
        return $this->record->invitees()
            ->where(fn ($query) => $query->whereNull('rsvp_status')->orWhere('rsvp_status', '')->orWhere('rsvp_status', 'pending'))
            ->count();
    }

    public function getNotAttendingCountProperty(): int
    {
        return $this->record->invitees()->where('rsvp_status', 'not_attending')->count();
    }

    public function getCheckedInInviteesCountProperty(): int
    {
        return $this->record->invitees()
            ->where(function ($query): void {
                $query
                    ->whereNotNull('checked_in_at')
                    ->orWhere('checked_in_count', '>', 0);
            })
            ->count();
    }

    public function getSentSmsCountProperty(): int
    {
        return method_exists($this->record, 'smsLogs')
            ? $this->record->smsLogs()->whereIn('status', ['sent', 'logged', 'accepted', 'delivered'])->count()
            : 0;
    }

    public function getQueuedSmsCountProperty(): int
    {
        return method_exists($this->record, 'smsLogs')
            ? $this->record->smsLogs()->whereIn('status', ['queued', 'pending', 'sending'])->count()
            : 0;
    }

    public function getFailedSmsCountProperty(): int
    {
        return method_exists($this->record, 'smsLogs') ? $this->record->smsLogs()->where('status', 'failed')->count() : 0;
    }

    public function getSentMessagesCountProperty(): int
    {
        return method_exists($this->record, 'messageLogs')
            ? $this->record->messageLogs()->whereIn('status', ['sent', 'accepted', 'delivered', 'read'])->count()
            : 0;
    }

    public function getFailedMessagesCountProperty(): int
    {
        return method_exists($this->record, 'messageLogs')
            ? $this->record->messageLogs()->where('status', 'failed')->count()
            : 0;
    }

    public function getEventNameProperty(): string
    {
        return $this->record->title ?? $this->record->name ?? 'Event';
    }

    public function getEventDateProperty(): string
    {
        return $this->record->event_date ? $this->record->event_date->format('d M Y') : '-';
    }

    public function getEventVenueProperty(): string
    {
        return $this->record->venue_name ?? $this->record->venue ?? $this->record->venue_address ?? '-';
    }
}
