<?php

namespace App\Filament\Resources\EventResource\Pages;

use App\Filament\Resources\EventResource;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\MessageTemplate;
use App\Support\EliveMessagePlaceholders;
use App\Services\InviteeInvitationService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\MaxWidth;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

class InviteeResponseTracker extends Page
{
    protected static string $resource = EventResource::class;

    protected static string $view = 'filament.resources.event-resource.pages.invitee-response-tracker';

    public Event $record;

    public string $search = '';

    public string $rsvpFilter = '';

    public string $openFilter = '';

    public string $channelFilter = '';

    public string $messageStatusFilter = '';

    public array $whatsappMessages = [];

    public array $smsMessages = [];

    public array $rsvpStatuses = [];

    public array $confirmedGuests = [];

    public function mount(Event | int | string $record): void
    {
        $this->record = $record instanceof Event
            ? $record
            : Event::query()->findOrFail($record);

        $this->loadInviteeFormDefaults();
    }

    public function getTitle(): string
    {
        return 'Invitee Response Tracker';
    }

    public function getSubheading(): ?string
    {
        return $this->record->name
            ?? $this->record->title
            ?? 'Track delivery, opens, RSVP and invitee replies';
    }

    public function getMaxContentWidth(): MaxWidth|string|null
    {
        return MaxWidth::Full;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('back_to_event')
                ->label('Back to Event')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(fn () => EventResource::getUrl('view', [
                    'record' => $this->record,
                ])),

            $this->composeTrackerReminderAction(),
            $this->composeTrackerThankYouAction(),

            Actions\Action::make('export')
                ->label('Export Responses (Excel)')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn () => $this->exportResponses()),

            Actions\Action::make('refresh')
                ->label('Refresh')
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->action(function (): void {
                    $this->loadInviteeFormDefaults();
                    $this->dispatch('$refresh');

                    Notification::make()
                        ->title('Tracker refreshed')
                        ->success()
                        ->send();
                }),
        ];
    }

    public function canComposeScheduledSms(): bool
    {
        return config('scheduled_sms.enabled', false)
            && (auth()->user()?->canSendMessages() ?? false)
            && (auth()->user()?->canManageEvent($this->record) ?? false);
    }

    protected function scheduledTrackerIds(string $scope, array $arguments): ?array
    {
        abort_unless($this->canComposeScheduledSms(), 403);
        if (isset($arguments['invitee'])) {
            abort_unless($scope === 'individual', 422);

            return [$this->findInviteeForCurrentEvent((int) $arguments['invitee'])->id];
        }
        abort_unless(in_array($scope, ['filtered', 'all'], true), 422);

        return $scope === 'all' ? null : $this->invitees->modelKeys();
    }

    public function composeTrackerReminderAction(): Actions\Action
    {
        return Actions\Action::make('composeTrackerReminder')
            ->label('Reminder SMS')->icon('heroicon-o-bell')
            ->visible(fn (): bool => $this->canComposeScheduledSms())
            ->modalHeading('Compose Reminder SMS')->modalSubmitActionLabel(fn (): string => \App\Filament\Support\ScheduledSmsResendFields::submitLabel(end($this->mountedActionsData) ?: []))
            ->form(fn (array $arguments): array => $this->scheduledSmsFields(false, $arguments))
            ->action(fn (array $data, array $arguments) => $this->saveScheduledSms($data, false, $arguments));
    }

    public function composeTrackerThankYouAction(): Actions\Action
    {
        return Actions\Action::make('composeTrackerThankYou')
            ->label('Thank You SMS')->icon('heroicon-o-heart')
            ->visible(fn (): bool => $this->canComposeScheduledSms())
            ->modalHeading('Compose Thank You SMS')->modalSubmitActionLabel(fn (): string => \App\Filament\Support\ScheduledSmsResendFields::submitLabel(end($this->mountedActionsData) ?: []))
            ->form(fn (array $arguments): array => $this->scheduledSmsFields(true, $arguments))
            ->action(fn (array $data, array $arguments) => $this->saveScheduledSms($data, true, $arguments));
    }

    protected function scheduledSmsFields(bool $thankYou, array $arguments = []): array
    {
        $individual = isset($arguments['invitee']);

        return [
            \Filament\Forms\Components\Select::make('target_scope')
                ->label('Apply to')
                ->options($individual ? ['individual' => 'This invitee'] : ['filtered' => 'Current filtered results', 'all' => 'All event invitees'])
                ->default($individual ? 'individual' : 'filtered')->required()->live(),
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
                ->content(function (\Filament\Forms\Get $get) use ($arguments): string {
                    abort_unless($this->canComposeScheduledSms(), 403);
                    $preview = app(\App\Services\ScheduledEventSmsService::class)->preview(
                        auth()->user(), $this->record, (string) $get('purpose'),
                        (string) $get('audience'), (string) $get('message'),
                        $this->scheduledTrackerIds((string) $get('target_scope'), $arguments),
                        resend: \App\Filament\Support\ScheduledSmsResendFields::isResend($get),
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
            return \App\Support\DefaultSmsTemplates::resolve($purpose, (int) $this->record->id);
        }

        return (string) (MessageTemplate::query()->where('channel', 'sms')
            ->where('type', $purpose === 'custom_reminder' ? 'custom' : $purpose)
            ->where('status', MessageTemplate::STATUS_ACTIVE)
            ->where(fn ($query) => $query->where('event_id', $this->record->id)->orWhereNull('event_id'))
            ->orderByRaw('CASE WHEN event_id = ? THEN 0 ELSE 1 END', [$this->record->id])
            ->latest('id')->value('content') ?? '');
    }

    protected function saveScheduledSms(array $data, bool $thankYou, array $arguments): void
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
            $this->scheduledTrackerIds((string) ($data['target_scope'] ?? ''), $arguments),
            resendReason: \App\Filament\Support\ScheduledSmsResendFields::reason($data),
            resendConfirmed: \App\Filament\Support\ScheduledSmsResendFields::confirmed($data),
        );

        Notification::make()->success()->title($timing === 'later' ? 'SMS scheduled' : 'SMS request saved')
            ->body($schedule->recipients()->count().' recipients recorded. Delivery is not yet confirmed.')
            ->send();
    }

    public function loadInviteeFormDefaults(): void
    {
        Invitee::query()
            ->where('event_id', $this->record->id)
            ->select(['id', 'rsvp_status', 'confirmed_guests'])
            ->get()
            ->each(function (Invitee $invitee): void {
                $this->whatsappMessages[$invitee->id] ??= '';
                $this->smsMessages[$invitee->id] ??= '';
                $this->rsvpStatuses[$invitee->id] = $invitee->rsvp_status ?: 'pending';
                $this->confirmedGuests[$invitee->id] = (int) ($invitee->confirmed_guests ?? 0);
            });
    }

    public function getInviteesProperty(): Collection
    {
        $delivery = app(\App\Services\InvitationWhatsAppDeliveryStatusService::class);

        return Invitee::query()
            ->select('invitees.*')
            ->selectRaw('('.$delivery->expression().') as tracker_whatsapp_status')
            ->selectRaw('('.$delivery->timestampExpression().') as tracker_whatsapp_at')
            ->addSelect([
                'tracker_personal_message' => \App\Models\MessageLog::query()->select('message')
                    ->whereColumn('invitee_id', 'invitees.id')->whereColumn('event_id', 'invitees.event_id')
                    ->where('channel', 'whatsapp')->where('type', 'message_reply')
                    ->latest('id')->limit(1),
                'tracker_personal_at' => \App\Models\MessageLog::query()->select('created_at')
                    ->whereColumn('invitee_id', 'invitees.id')->whereColumn('event_id', 'invitees.event_id')
                    ->where('channel', 'whatsapp')->where('type', 'message_reply')
                    ->latest('id')->limit(1),
                'tracker_location_at' => \App\Models\MessageLog::query()->select('created_at')
                    ->whereColumn('invitee_id', 'invitees.id')->whereColumn('event_id', 'invitees.event_id')
                    ->where('channel', 'whatsapp')->where('type', 'location_request')
                    ->latest('id')->limit(1),
            ])
            ->with([
                'event',
                'cardType',
                'latestMeaningfulReply',
                'conversations' => fn ($query) => $query->latest()->limit(5),
            ])
            ->where('event_id', $this->record->id)
            ->when($this->search !== '', function ($query): void {
                $query->where(function ($query): void {
                    $query->where('name', 'like', '%' . $this->search . '%')
                        ->orWhere('phone', 'like', '%' . $this->search . '%')
                        ->orWhere('serial_number', 'like', '%' . $this->search . '%')
                        ->orWhere('short_code', 'like', '%' . $this->search . '%');
                });
            })
            ->when($this->rsvpFilter !== '', function ($query): void {
                match ($this->rsvpFilter) {
                    'pending' => $query->where(function ($query): void {
                        $query->whereNull('rsvp_status')
                            ->orWhere('rsvp_status', 'pending');
                    }),

                    'attending' => $query->where('rsvp_status', 'attending'),

                    'not_attending' => $query->whereIn('rsvp_status', [
                        'not_attending',
                        'declined',
                    ]),

                    'maybe' => $query->where('rsvp_status', 'maybe'),

                    default => null,
                };
            })
            ->when($this->openFilter !== '', function ($query): void {
                match ($this->openFilter) {
                    'opened' => $query->whereNotNull('first_opened_at'),

                    'not_opened' => $query->whereNull('first_opened_at'),

                    'recent_opens' => $query
                        ->whereNotNull('last_opened_at')
                        ->where('last_opened_at', '>=', now()->subDay()),

                    default => null,
                };
            })
            ->when($this->channelFilter !== '', function ($query): void {
                $query->where('last_message_channel', $this->channelFilter);
            })
            ->when($this->messageStatusFilter !== '', function ($query): void {
                match ($this->messageStatusFilter) {
                    'not_sent' => $query->where(function ($query): void {
                        $query->where(function ($query): void {
                            $query->whereNull('last_message_status')
                                ->orWhere('last_message_status', 'not_sent');
                        })
                            ->where(function ($query): void {
                                $query->whereNull('sms_status')
                                    ->orWhere('sms_status', 'not_sent');
                            })
                            ->where(function ($query): void {
                                $query->whereNull('invitation_sms_status')
                                    ->orWhere('invitation_sms_status', 'not_sent');
                            });
                    }),

                    'queued' => $query->where(function ($query): void {
                        $query->whereIn('last_message_status', [
                            'pending',
                            'queued',
                        ])
                            ->orWhereIn('sms_status', [
                                'pending',
                                'queued',
                            ])
                            ->orWhereIn('invitation_sms_status', [
                                'pending',
                                'queued',
                            ]);
                    }),

                    'sending' => $query->where(function ($query): void {
                        $query->whereIn('last_message_status', [
                            'processing',
                            'sending',
                        ])
                            ->orWhereIn('sms_status', [
                                'processing',
                                'sending',
                            ])
                            ->orWhereIn('invitation_sms_status', [
                                'processing',
                                'sending',
                            ]);
                    }),

                    'sent' => $query->where(function ($query): void {
                        $query->whereIn('last_message_status', [
                            'accepted',
                            'submitted',
                            'sent',
                            'success',
                        ])
                            ->orWhereIn('sms_status', [
                                'accepted',
                                'submitted',
                                'sent',
                                'success',
                            ])
                            ->orWhereIn('invitation_sms_status', [
                                'accepted',
                                'submitted',
                                'sent',
                                'success',
                            ]);
                    }),

                    'delivered' => $query->where(function ($query): void {
                        $query->where('last_message_status', 'delivered')
                            ->orWhere('sms_status', 'delivered')
                            ->orWhere('invitation_sms_status', 'delivered');
                    }),

                    'read' => $query->where('last_message_status', 'read'),

                    'replied' => $query->where(function ($query): void {
                        $query->where('last_message_status', 'replied')
                            ->orWhereNotNull('last_reply_message');
                    }),

                    'failed' => $query->where(function ($query): void {
                        $query->whereIn('last_message_status', [
                            'failed',
                            'error',
                            'rejected',
                            'undelivered',
                            'expired',
                        ])
                            ->orWhereIn('sms_status', [
                                'failed',
                                'error',
                                'rejected',
                                'undelivered',
                                'expired',
                            ])
                            ->orWhereIn('invitation_sms_status', [
                                'failed',
                                'error',
                                'rejected',
                                'undelivered',
                                'expired',
                            ]);
                    }),

                    default => null,
                };
            })
            ->latest()
            ->get();
    }

    public function getStatsProperty(): array
    {
        $baseQuery = Invitee::query()
            ->where('event_id', $this->record->id);

        $total = (clone $baseQuery)->count();

        $delivery = app(\App\Services\InvitationWhatsAppDeliveryStatusService::class);
        $smsSubmitted = ['submitted', 'accepted', 'sent', 'logged', 'delivered', 'read'];
        $smsSent = (clone $baseQuery)->whereIn('invitation_sms_status', $smsSubmitted)->count();
        $whatsappSent = (clone $baseQuery)->whereRaw($delivery->submittedExpression())->count();

        $sent = (clone $baseQuery)->where(function ($query) use ($delivery, $smsSubmitted): void {
            $query->whereIn('invitation_sms_status', $smsSubmitted)
                ->orWhereRaw('('.$delivery->submittedExpression().')');
        })->count();

        $opened = (clone $baseQuery)
            ->whereNotNull('first_opened_at')
            ->count();

        $notOpened = max($total - $opened, 0);

        $recentOpens = (clone $baseQuery)
            ->whereNotNull('last_opened_at')
            ->where('last_opened_at', '>=', now()->subDay())
            ->count();

        $attending = (clone $baseQuery)
            ->where('rsvp_status', 'attending')
            ->count();

        $notAttending = (clone $baseQuery)
            ->where('rsvp_status', 'not_attending')
            ->count();

        $pending = (clone $baseQuery)
            ->where(function ($query): void {
                $query->whereNull('rsvp_status')
                    ->orWhere('rsvp_status', 'pending');
            })
            ->count();

        $failed = (clone $baseQuery)->where(function ($query) use ($delivery): void {
            $query->whereIn('invitation_sms_status', ['failed', 'error', 'rejected', 'undelivered', 'expired'])
                ->orWhereRaw('('.$delivery->expression().") = 'failed'");
        })->count();

        $replied = (clone $baseQuery)
            ->where(function ($query): void {
                $query->where('last_message_status', 'replied')
                    ->orWhereNotNull('last_reply_message');
            })
            ->count();

        return [
            'total' => $total,

            'sent' => $sent,
            'sms_sent' => $smsSent,
            'whatsapp_sent' => $whatsappSent,

            'opened' => $opened,
            'not_opened' => $notOpened,
            'recent_opens' => $recentOpens,
            'open_rate' => $total > 0 ? round(($opened / $total) * 100) : 0,

            'replied' => $replied,
            'attending' => $attending,
            'not_attending' => $notAttending,
            'pending' => $pending,
            'failed' => $failed,
            'response_rate' => $total > 0 ? round((($attending + $notAttending) / $total) * 100) : 0,
        ];
    }

    public function replyWhatsApp(int $inviteeId): void
    {
        $user = auth()->user();
        abort_unless($this->canResendInvitations() && $user
            && ($user->isSuperAdmin() || $user->isEventAdmin()), 403);

        $invitee = $this->findInviteeForCurrentEvent($inviteeId);
        $message = trim((string) ($this->whatsappMessages[$inviteeId] ?? ''));

        try {
            app(\App\Services\InviteeWhatsAppReplyService::class)->send($invitee, $message, (int) $user->id);
        } catch (\Illuminate\Validation\ValidationException $error) {
            Notification::make()->title('WhatsApp reply not sent')
                ->body(collect($error->errors())->flatten()->first() ?? 'Check the reply and messaging window.')
                ->danger()->send();
            return;
        } catch (Throwable $error) {
            report($error);
            Notification::make()->title('WhatsApp reply not confirmed')
                ->body('Check configuration and message history before retrying.')->danger()->send();
            return;
        }

        $this->whatsappMessages[$inviteeId] = '';
        $this->dispatch('$refresh');
        Notification::make()->title('WhatsApp reply accepted')
            ->body('Provider acceptance does not confirm delivery.')->success()->send();
    }

    public function replySms(int $inviteeId): void
    {
        abort_unless($this->canResendInvitations(), 403);
        // No simulated success: personal SMS replies need an explicitly
        // approved sending workflow before this action can submit messages.
        Notification::make()->title('Personal SMS reply unavailable')
            ->body('Use the invitation SMS actions. No reply was sent.')->warning()->send();
    }

    public function resendSmsInvitation(int $inviteeId): void
    {
        $this->resendInvitation($inviteeId, 'sms');
    }

    public function resendWhatsAppInvitation(int $inviteeId): void
    {
        $this->resendInvitation($inviteeId, 'whatsapp');
    }

    public function canResendInvitations(): bool
    {
        $user = auth()->user();

        return $user && $user->canSendMessages() && $user->canAccessEvent($this->record);
    }

    protected function resendInvitation(int $inviteeId, string $channel): void
    {
        abort_unless($this->canResendInvitations(), 403);

        $invitee = $this->findInviteeForCurrentEvent($inviteeId);
        $result = app(InviteeInvitationService::class)->sendImmediately(
            $this->record,
            $invitee,
            $channel,
            'Manual resend from the Invitee Response Tracker.',
        );

        $label = $channel === 'whatsapp' ? 'WhatsApp' : 'SMS';
        $notification = Notification::make()
            ->title($label.' resend to '.$invitee->name)
            ->body($result['message']);

        match ($result['status']) {
            'submitted' => $notification->success(),
            'logged', 'skipped' => $notification->warning(),
            default => $notification->danger(),
        };

        $notification->send();
    }

    public function exportResponses(): \Symfony\Component\HttpFoundation\BinaryFileResponse
    {
        abort_unless(auth()->user()?->canManageEvent($this->record), 403);

        $fileName = 'invitee-responses-'
            .str($this->record->name ?? $this->record->title ?? 'event')->slug()
            .'-'.now()->format('Y-m-d-His').'.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(
            new \App\Exports\EventRsvpExport((int) $this->record->id, $this->invitees->modelKeys()),
            $fileName,
        );
    }

    private function safeCsvReply(?string $reply): ?string
    {
        // Prevent spreadsheet formula execution from untrusted guest text.
        return $reply !== null && preg_match('/^[\\s]*[=+@-]/u', $reply)
            ? "'".$reply : $reply;
    }

    protected function findInviteeForCurrentEvent(int $inviteeId): Invitee
    {
        return Invitee::query()
            ->with(['event', 'cardType'])
            ->where('event_id', $this->record->id)
            ->findOrFail($inviteeId);
    }

    public function updateRsvp(int $inviteeId): void
    {
        $invitee = $this->findInviteeForCurrentEvent($inviteeId);

        $status = $this->rsvpStatuses[$inviteeId] ?? 'pending';
        $confirmedGuests = (int) ($this->confirmedGuests[$inviteeId] ?? 0);
        $allowedGuests = (int) ($invitee->allowed_guests ?? 1);

        if ($confirmedGuests < 0) {
            $confirmedGuests = 0;
        }

        if ($confirmedGuests > $allowedGuests) {
            $confirmedGuests = $allowedGuests;
        }

        if ($status === 'not_attending') {
            $confirmedGuests = 0;
        }

        if ($status === 'attending' && $confirmedGuests < 1) {
            $confirmedGuests = 1;
        }

        $invitee->update([
            'rsvp_status' => $status,
            'confirmed_guests' => $confirmedGuests,
            'rsvp_confirmed_at' => now(),
        ]);

        $this->confirmedGuests[$inviteeId] = $confirmedGuests;
        $this->loadInviteeFormDefaults();
        $this->dispatch('$refresh');

        Notification::make()
            ->title('RSVP updated')
            ->success()
            ->send();
    }

    public function filterOpened(): void
    {
        $this->openFilter = 'opened';
        $this->dispatch('$refresh');
    }

    public function filterNotOpened(): void
    {
        $this->openFilter = 'not_opened';
        $this->dispatch('$refresh');
    }

    public function filterRecentOpens(): void
    {
        $this->openFilter = 'recent_opens';
        $this->dispatch('$refresh');
    }

    public function clearFilters(): void
    {
        $this->search = '';
        $this->rsvpFilter = '';
        $this->openFilter = '';
        $this->channelFilter = '';
        $this->messageStatusFilter = '';
        $this->dispatch('$refresh');
    }
}
