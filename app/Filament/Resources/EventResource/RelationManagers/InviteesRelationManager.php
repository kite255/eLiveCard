<?php

namespace App\Filament\Resources\EventResource\RelationManagers;

use App\Exports\EventInviteesExport;
use App\Exports\EventRsvpExport;
use App\Jobs\GenerateInviteeCardJob;
use App\Jobs\SendInvitationSmsJob;
use App\Jobs\SendInvitationWhatsAppJob;
use App\Models\CardType;
use App\Models\GeneratedCard;
use App\Models\Invitee;
use App\Models\MessageTemplate;
use App\Services\AuditLogService;
use App\Services\MessageTemplateRenderer;
use App\Services\SmsService;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use App\Support\WhatsAppPhone;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\IOFactory;
use SimpleSoftwareIO\QrCode\Facades\QrCode;
use Throwable;

class InviteesRelationManager extends RelationManager
{
    protected static string $relationship = 'invitees';

    protected static ?string $title = 'Invitees';

    protected static ?string $modelLabel = 'Invitee';

    protected static ?string $pluralModelLabel = 'Invitees';

    protected static ?string $recordTitleAttribute = 'name';

    private const RSVP_OPTIONS = [
        Invitee::RSVP_PENDING => 'Pending',
        Invitee::RSVP_ATTENDING => 'Attending',
        Invitee::RSVP_NOT_ATTENDING => 'Not Attending',
        Invitee::RSVP_MAYBE => 'Maybe',
    ];

    private const CARD_STATUS_OPTIONS = [
        Invitee::CARD_STATUS_PENDING => 'Pending',
        Invitee::CARD_STATUS_ACTIVE => 'Active',
        Invitee::CARD_STATUS_CANCELLED => 'Cancelled',
        Invitee::CARD_STATUS_BLOCKED => 'Blocked',
        Invitee::CARD_STATUS_USED => 'Used',
    ];

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return static::userCanAccessOwnerRecord(auth()->user(), $ownerRecord)
            && static::userCanManageInvitees(auth()->user());
    }

    protected static function userCanAccessOwnerRecord($user, Model $ownerRecord): bool
    {
        if (! $user) {
            return false;
        }

        if (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin()) {
            return true;
        }

        if (
            method_exists($user, 'isEventAdmin')
            && $user->isEventAdmin()
            && (int) ($ownerRecord->user_id ?? 0) === (int) $user->id
        ) {
            return true;
        }

        if (method_exists($user, 'canAccessEvent')) {
            return (bool) $user->canAccessEvent($ownerRecord);
        }

        return $user->can('view', $ownerRecord);
    }

    protected static function userCanManageInvitees($user): bool
    {
        if (! $user) {
            return false;
        }

        if (method_exists($user, 'canManageInvitees')) {
            return $user->canManageInvitees();
        }

        return (method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
            || (method_exists($user, 'isEventAdmin') && $user->isEventAdmin());
    }

    protected function canManageInviteesForOwner(): bool
    {
        return static::userCanAccessOwnerRecord(auth()->user(), $this->getOwnerRecord())
            && static::userCanManageInvitees(auth()->user());
    }

    /**
     * Show optional table information only when the event has actual data.
     * The query is event-scoped and does not depend on pagination or filters.
     */
    protected function eventHasInviteeColumnValue(string $column): bool
    {
        if (! in_array($column, ['table_number'], true)) {
            return false;
        }

        return Invitee::query()
            ->where('event_id', $this->getOwnerRecord()->getKey())
            ->whereNotNull($column)
            ->where($column, '<>', '')
            ->exists();
    }

    protected function canGenerateCardsForOwner(): bool
    {
        $user = auth()->user();

        if (! static::userCanAccessOwnerRecord($user, $this->getOwnerRecord())) {
            return false;
        }

        if (method_exists($user, 'canGenerateCards')) {
            return $user->canGenerateCards();
        }

        return static::userCanManageInvitees($user);
    }

    protected function canSendMessagesForOwner(): bool
    {
        $user = auth()->user();

        if (! static::userCanAccessOwnerRecord($user, $this->getOwnerRecord())) {
            return false;
        }

        return method_exists($user, 'canSendMessages')
            ? $user->canSendMessages()
            : static::userCanManageInvitees($user);
    }

    protected function canViewReportsForOwner(): bool
    {
        $user = auth()->user();

        if (! static::userCanAccessOwnerRecord($user, $this->getOwnerRecord())) {
            return false;
        }

        return method_exists($user, 'canViewReports')
            ? $user->canViewReports()
            : static::userCanManageInvitees($user);
    }

    protected function canDeleteInviteesForOwner(): bool
    {
        $user = auth()->user();

        return $user
            && method_exists($user, 'isSuperAdmin')
            && $user->isSuperAdmin();
    }

    protected function brandedNotification(): Notification
    {
        return Notification::make()
            ->icon('heroicon-o-check-badge')
            ->iconColor('primary')
            ->color('primary')
            ->duration(6000);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Invitee Information')
                    ->description('Add and manage invitees for this event.')
                    ->schema([
                        Forms\Components\TextInput::make('name')
                            ->label('Full Name')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Enter invitee full name')
                            ->dehydrateStateUsing(
                                fn (?string $state): string =>
                                    trim(preg_replace('/\s+/', ' ', (string) $state) ?? '')
                            )
                            ->helperText('The invitee name must be unique within this event. Phone numbers may be shared.'),

                        Forms\Components\TextInput::make('phone')
                            ->label('Phone Number')
                            ->tel()
                            ->required()
                            ->maxLength(30)
                            ->placeholder('Example: 0711111111')
                            ->helperText('Use 0712345678 or include the country code for international WhatsApp numbers, for example +254712345678. Phone numbers may be shared.'),

                        Forms\Components\TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->maxLength(255)
                            ->placeholder('name@example.com'),

                        Forms\Components\Select::make('card_type_id')
                            ->label('Card Type')
                            ->options(fn () => CardType::where('event_id', $this->getOwnerRecord()->id)
                                ->where('is_active', true)
                                ->orderBy('name')
                                ->pluck('name', 'id'))
                            ->searchable()
                            ->preload()
                            ->live()
                            ->required()
                            ->afterStateUpdated(function ($state, callable $set) {
                                $cardType = CardType::find($state);

                                if ($cardType) {
                                    $set('allowed_guests', $cardType->allowed_people ?? 1);
                                }
                            }),

                        Forms\Components\TextInput::make('allowed_guests')
                            ->label('Allowed Guests')
                            ->numeric()
                            ->minValue(1)
                            ->default(1)
                            ->required()
                            ->helperText('This is normally filled from the selected card type.'),

                        Forms\Components\TextInput::make('category')
                            ->label('Category')
                            ->maxLength(100)
                            ->placeholder('Example: Family, Friend, Committee'),

                        Forms\Components\TextInput::make('table_number')
                            ->label('Table Number')
                            ->maxLength(50)
                            ->placeholder('Example: A1'),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('RSVP and Card Status')
                    ->description('Control invitation status and RSVP result.')
                    ->schema([
                        Forms\Components\Select::make('rsvp_status')
                            ->label('RSVP Status')
                            ->options(self::RSVP_OPTIONS)
                            ->default(Invitee::RSVP_PENDING)
                            ->required(),

                        Forms\Components\TextInput::make('confirmed_guests')
                            ->label('Confirmed Guests')
                            ->numeric()
                            ->minValue(0)
                            ->default(0),

                        Forms\Components\Select::make('card_status')
                            ->label('Card Status')
                            ->options(self::CARD_STATUS_OPTIONS)
                            ->default(Invitee::CARD_STATUS_ACTIVE)
                            ->required(),
                    ])
                    ->columns(3),

                Forms\Components\Section::make('System Generated Details')
                    ->description('These details are generated automatically by the system.')
                    ->schema([
                        Forms\Components\TextInput::make('serial_number')
                            ->label('Serial Number')
                            ->disabled()
                            ->dehydrated(false),

                        Forms\Components\TextInput::make('short_code')
                            ->label('Short Code')
                            ->disabled()
                            ->dehydrated(false),

                        Forms\Components\TextInput::make('qr_code_path')
                            ->label('QR Code Path')
                            ->disabled()
                            ->dehydrated(false),

                        Forms\Components\TextInput::make('checked_in_count')
                            ->label('Checked-in Guests')
                            ->disabled()
                            ->dehydrated(false),

                        Forms\Components\DateTimePicker::make('checked_in_at')
                            ->label('Checked In At')
                            ->disabled()
                            ->dehydrated(false),
                    ])
                    ->columns(3)
                    ->collapsed()
                    ->visibleOn('edit'),
            ]);
    }

    /** Render-only data, never persisted in Livewire state or used to authorize sends. */
    protected ?array $inviteeDisplayData = null;

    /** Formatted SMS receipts for the current table render only. */
    protected array $inviteeSmsDisplayStates = [];

    protected function inviteeDisplayData(): array
    {
        if ($this->inviteeDisplayData !== null) {
            return $this->inviteeDisplayData;
        }

        $records = $this->getTableRecords();
        $rows = $records instanceof \Illuminate\Database\Eloquent\Collection
            ? $records
            : collect($records->items());
        $ids = $rows->pluck('id')->all();
        $event = $this->getOwnerRecord();
        $sms = collect();
        $whatsapp = collect();

        if ($ids !== [] && Schema::hasTable('sms_logs')) {
            $latestIds = DB::table('sms_logs as receipt')
                ->join('invitees as recipient', 'recipient.id', '=', 'receipt.invitee_id')
                ->where('receipt.event_id', $event->getKey())
                ->where('recipient.event_id', $event->getKey())
                ->whereIn('receipt.invitee_id', $ids)
                ->whereIn('receipt.sms_type', [\App\Models\SmsLog::TYPE_INVITATION, \App\Models\SmsLog::TYPE_INVITATION_CARD])
                ->where(function ($query): void {
                    $query->whereNull('recipient.invitation_phone_changed_at')
                        ->orWhereRaw('receipt.id > COALESCE(recipient.invitation_sms_reset_log_id, 0)');
                })
                ->groupBy('receipt.invitee_id')
                ->selectRaw('MAX(receipt.id)');
            $sms = \App\Models\SmsLog::query()->whereIn('id', $latestIds)->get()->keyBy('invitee_id');
        }

        return $this->inviteeDisplayData = [
            'ids' => array_fill_keys($ids, true),
            'sms' => $sms,
            'whatsapp' => $whatsapp,
        ];
    }

    protected function displaySmsStatus(Invitee $record): array
    {
        $data = $this->inviteeDisplayData();
        $service = app(\App\Services\InvitationSmsDeliveryStatusService::class);
        if (! isset($data['ids'][$record->id])) {
            return $service->forInvitee($record);
        }
        return $this->inviteeSmsDisplayStates[$record->id] ??= $service->fromLog(
            $record,
            $data['sms']->get($record->id),
        );
    }

    protected function displayWhatsAppStatus(Invitee $record): ?string
    {
        if ($record->getAttribute('report_whatsapp_status') !== null) {
            return $record->getAttribute('report_whatsapp_status');
        }
        $service = app(\App\Services\InvitationWhatsAppDeliveryStatusService::class);
        return Invitee::query()->whereKey($record->id)
            ->selectRaw('('.$service->expression().') AS current_status')->first()?->current_status;
    }

    protected function failedWhatsAppRetryCount(?array $ids = null): int
    {
        $event = $this->getOwnerRecord();
        if (! app(\App\Services\InviteeInvitationService::class)->template($event, 'whatsapp')) {
            return 0;
        }
        $count = 0;
        app(\App\Services\WhatsAppFailedRetryService::class)->eligibleQuery($event)
            ->when($ids !== null, fn ($query) => $query->whereKey($ids))
            ->with('latestGeneratedCard')
            ->chunkById(100, function ($records) use (&$count, $ids): void {
                foreach ($records as $record) {
                    if (filled(WhatsAppPhone::normalize((string) $record->phone))
                        && ($ids === null || $this->generatedCardFileExists($record))) {
                        $count++;
                    }
                }
            });
        return $count;
    }

    protected function selectedMessagingEligibleCount(string $channel, bool $resend = false): int
    {
        $event = $this->getOwnerRecord();
        $template = app(\App\Services\InviteeInvitationService::class)->template($event, $channel);
        $ids = $this->getSelectedTableRecords()->modelKeys();
        if (! $template || empty($ids)) {
            return 0;
        }

        $query = Invitee::query()->where('event_id', $event->id)->whereKey($ids)
            ->where('card_status', Invitee::CARD_STATUS_ACTIVE)
            ->whereNotNull('phone')->where('phone', '!=', '')
            ->whereNotNull('short_code')->where('short_code', '!=', '')
            ->with(['latestGeneratedCard', 'event', 'cardType']);

        if ($channel === 'whatsapp') {
            $delivery = app(\App\Services\InvitationWhatsAppDeliveryStatusService::class);
            $query->whereRaw('NOT ('.$delivery->inFlightExpression().')');
            if ($resend) {
                $query->whereRaw('('.$delivery->expression().") IN ('submitted','sent','delivered','read')")
                    ->whereRaw($delivery->submittedExpression())
                    ->whereNotExists(function ($claim) use ($template): void {
                        $claim->selectRaw('1')->from('whatsapp_template_sends as ws')
                            ->whereColumn('ws.event_id', 'invitees.event_id')
                            ->whereColumn('ws.invitee_id', 'invitees.id')
                            ->whereColumn('ws.phone_generation', 'invitees.invitation_phone_generation')
                            ->where('ws.message_template_id', $template->id)
                            ->whereNotIn('ws.status', ['submitted', 'sent', 'delivered', 'read']);
                    });
            } else {
                $query->whereRaw('('.$delivery->expression().") = 'not_sent'")
                    ->whereRaw('NOT ('.$delivery->submittedExpression().')');
            }

            return $query->get()->filter(fn (Invitee $record): bool =>
                filled(WhatsAppPhone::normalize((string) $record->phone))
                && $this->generatedCardFileExists($record))->count();
        }

        $sms = app(\App\Services\SmsInvitationRecipientsService::class);
        $gateway = app(\App\Services\SmsService::class);
        return $query->get()->filter(function (Invitee $record) use ($sms, $gateway, $resend, $template): bool {
            if (! $gateway->isTanzanianMobileNumber($record->phone)) {
                return false;
            }
            $message = \App\Support\EliveMessagePlaceholders::render((string) $template->content, $record);
            if (trim($message) === '' || preg_match('/#[A-Z_]+#/', $message)) {
                return false;
            }
            if (! $resend) {
                return $sms->eligible($record, \App\Services\SmsInvitationRecipientsService::SCOPE_NOT_SENT);
            }
            return $this->displayHasInvitationSubmission($record, 'sms')
                && ! ($record->last_message_channel === 'sms'
                    && in_array((string) $record->last_message_status, ['queued', 'pending', 'sending', 'processing'], true))
                && ! in_array((string) $record->invitation_sms_status, ['queued', 'pending', 'sending', 'processing'], true);
        })->count();
    }

    // Bulk selection is maintained by Filament in the browser. Do not evaluate
    // selected-record eligibility while building the initial action menu.
    // Compute it when the confirmation is mounted, after selection reaches Livewire.
    protected function selectedMessagingConfirmation(string $channel, bool $resend = false): string
    {
        $total = count($this->getSelectedTableRecords()->modelKeys());
        $eligible = $this->selectedMessagingEligibleCount($channel, $resend);
        return "{$total} selected; {$eligible} currently eligible; ".max(0, $total - $eligible)
            .' excluded. Eligibility is checked again before queueing. Messaging charges may apply.';
    }

    protected function selectedFailedWhatsAppRetryCount(): int
    {
        return $this->failedWhatsAppRetryCount($this->getSelectedTableRecords()->modelKeys());
    }

    protected function refreshInviteeDelivery(Invitee $record): array
    {
        $record->refresh();
        $service = app(\App\Services\InvitationSmsDeliveryStatusService::class);
        $state = $service->forInvitee($record);
        $log = $state['log'];
        $verified = false;
        $detail = 'No SMS provider reference available.';
        if ($log && filled($log->provider_message_id)) {
            try {
                $response = app(\App\Services\SmsService::class)->refreshDeliveryReport((string) $log->provider_message_id);
                $verified = (bool) ($response['success'] ?? false);
                $detail = $verified ? 'SMS provider report checked.' : 'SMS provider report unavailable.';
            } catch (Throwable $error) {
                report($error);
                $detail = 'SMS provider report could not be retrieved.';
            }
        }
        $record->refresh();
        $state = $service->forInvitee($record);
        return [
            'whatsapp' => ucfirst((string) ($this->displayWhatsAppStatus($record) ?? 'unknown')),
            'sms' => $state['label'],
            'verified' => $verified,
            'detail' => $detail,
        ];
    }

    protected function whatsappActionStatus(Invitee $record): string
    {
        $service = app(\App\Services\InvitationWhatsAppDeliveryStatusService::class);
        return Invitee::query()->whereKey($record->id)->where('event_id', $record->event_id)
            ->selectRaw("CASE WHEN ".$service->inFlightExpression()." THEN 'queued' WHEN ".$service->submittedExpression()." AND (".$service->expression().") = 'not_sent' THEN 'submitted' ELSE (".$service->expression().") END AS action_status")
            ->first()?->action_status ?? 'unknown';
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('name')
            ->searchPlaceholder('Search name, phone, serial number or card type')
            ->searchDebounce('500ms')
            ->striped()
            ->paginated(fn (): array => $this->allowedInviteePageSizes())
            ->defaultPaginationPageOption(25)
            ->emptyStateHeading('No invitees yet')
            ->emptyStateDescription('Add invitees manually or import them from Excel for this event.')
            ->emptyStateIcon('heroicon-o-users')
            ->defaultSort('created_at', 'desc')
            ->modifyQueryUsing(
                fn (Builder $query): Builder => $query->select('invitees.*')
                    ->selectRaw('('.app(\App\Services\InvitationWhatsAppDeliveryStatusService::class)->expression().') AS report_whatsapp_status')
                    ->selectRaw('CASE WHEN '.app(\App\Services\InvitationWhatsAppDeliveryStatusService::class)->inFlightExpression().' THEN 1 ELSE 0 END AS whatsapp_in_flight')
                    ->selectRaw('CASE WHEN '.app(\App\Services\InvitationWhatsAppDeliveryStatusService::class)->submittedExpression().' THEN 1 ELSE 0 END AS whatsapp_ever_submitted')
                    ->selectRaw('('.app(\App\Services\InvitationWhatsAppDeliveryStatusService::class)->timestampExpression().') AS report_whatsapp_status_at')
                    ->with(['cardType', 'latestGeneratedCard', 'latestPersonalMessage', 'latestMeaningfulReply'])
            )
            ->columns([
                Tables\Columns\TextColumn::make('name')
                    ->label('Invitee')
                    ->searchable(query: function (Builder $query, string $search): Builder {
                        return $this->applyInviteeTableSearch($query, $search);
                    })
                    ->sortable()
                    ->weight('bold')
                    ->description(function (Invitee $record): ?string {
                        $record->setRelation('event', $this->getOwnerRecord());
                        $others = app(\App\Services\SharedInviteePhoneService::class)->others($record);
                        $parts = array_filter([$record->phone, $record->email]);
                        if ($others !== []) {
                            $parts[] = 'Shared number · '.(count($others) + 1).' invitees';
                        }

                        return implode(' • ', $parts) ?: null;
                    })
                    ->wrap(),

                Tables\Columns\TextColumn::make('phone')
                    ->label('Phone')
                    ->copyable()
                    ->copyMessage('Phone number copied')
                    ->copyMessageDuration(1500)
                    ->toggleable(isToggledHiddenByDefault: true),


                Tables\Columns\TextColumn::make('cardType.name')
                    ->label('Card Type')
                    ->badge()
                    ->color('primary')
                    ->placeholder('-')
                    ->sortable(),

                Tables\Columns\TextColumn::make('guest_summary')
                    ->label('Guests')
                    ->state(function (Invitee $record): string {
                        $allowed = max(1, (int) $record->allowed_guests);
                        $confirmed = min(
                            $allowed,
                            max(0, (int) $record->confirmed_guests),
                        );

                        return "{$confirmed} / {$allowed}";
                    })
                    ->description(function (Invitee $record): string {
                        $allowed = max(1, (int) $record->allowed_guests);
                        $confirmed = min(
                            $allowed,
                            max(0, (int) $record->confirmed_guests),
                        );
                        $remaining = max(0, $allowed - $confirmed);

                        return "{$remaining} unconfirmed";
                    })
                    ->badge()
                    ->color(function (Invitee $record): string {
                        $allowed = max(1, (int) $record->allowed_guests);
                        $confirmed = min(
                            $allowed,
                            max(0, (int) $record->confirmed_guests),
                        );

                        return ($allowed - $confirmed) === 0
                            ? 'success'
                            : 'gray';
                    })
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('category')
                    ->label('Category')
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('table_number')
                    ->label('Table')
                    ->placeholder('-')
                    ->alignCenter()
                    ->hidden(fn (): bool => ! $this->eventHasInviteeColumnValue('table_number'))
                    ->toggleable(),

                Tables\Columns\TextColumn::make('serial_number')
                    ->label('Serial Number')
                    ->sortable()
                    ->copyable()
                    ->copyMessage('Serial number copied')
                    ->copyMessageDuration(1500)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\IconColumn::make('qr_ready')
                    ->label('QR')
                    ->state(fn (Invitee $record): bool => filled(
                        $record->qr_code_path ?: $record->qr_code
                    ))
                    ->boolean()
                    ->trueIcon('heroicon-o-qr-code')
                    ->falseIcon('heroicon-o-exclamation-triangle')
                    ->trueColor('success')
                    ->falseColor('warning')
                    ->alignCenter()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('rsvp_status')
                    ->label('RSVP')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        Invitee::RSVP_PENDING => 'Pending',
                        Invitee::RSVP_ATTENDING => 'Attending',
                        Invitee::RSVP_NOT_ATTENDING => 'Not Attending',
                        Invitee::RSVP_MAYBE => 'Maybe',
                        default => ucfirst((string) $state),
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        Invitee::RSVP_PENDING => 'warning',
                        Invitee::RSVP_ATTENDING => 'success',
                        Invitee::RSVP_NOT_ATTENDING => 'danger',
                        Invitee::RSVP_MAYBE => 'info',
                        default => 'gray',
                    })
                    ->sortable(),

                // Keep the operational card lifecycle available through column settings;
                // the main table prioritizes generation progress instead.
                Tables\Columns\TextColumn::make('card_status')
                    ->label('Card Lifecycle Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        Invitee::CARD_STATUS_PENDING => 'Pending',
                        Invitee::CARD_STATUS_ACTIVE => 'Active',
                        Invitee::CARD_STATUS_CANCELLED => 'Cancelled',
                        Invitee::CARD_STATUS_BLOCKED => 'Blocked',
                        Invitee::CARD_STATUS_USED => 'Used',
                        null, '' => 'Not Set',
                        default => ucfirst(str_replace('_', ' ', (string) $state)),
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        Invitee::CARD_STATUS_ACTIVE => 'success',
                        Invitee::CARD_STATUS_PENDING => 'warning',
                        Invitee::CARD_STATUS_CANCELLED,
                        Invitee::CARD_STATUS_BLOCKED => 'danger',
                        Invitee::CARD_STATUS_USED => 'info',
                        default => 'gray',
                    })
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('latestGeneratedCard.status')
                    ->label('Generated Card')
                    ->badge()
                    ->default('Not Generated')
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        GeneratedCard::STATUS_PENDING => 'Pending',
                        GeneratedCard::STATUS_GENERATING => 'Generating',
                        GeneratedCard::STATUS_GENERATED => 'Generated',
                        GeneratedCard::STATUS_SENT => 'Sent',
                        GeneratedCard::STATUS_FAILED => 'Failed',
                        default => 'Not Generated',
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        GeneratedCard::STATUS_PENDING => 'gray',
                        GeneratedCard::STATUS_GENERATING => 'warning',
                        GeneratedCard::STATUS_GENERATED => 'success',
                        GeneratedCard::STATUS_SENT => 'info',
                        GeneratedCard::STATUS_FAILED => 'danger',
                        default => 'gray',
                    })
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('latestGeneratedCard.generated_at')
                    ->label('Card Generated')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('checked_in_count')
                    ->label('Check-in')
                    ->alignCenter()
                    ->badge()
                    ->description(fn (Invitee $record): ?string =>
                        $record->checked_in_at
                            ? Carbon::parse($record->checked_in_at)->format('d M, H:i')
                            : null
                    )
                    ->color(fn ($state): string => (int) $state > 0 ? 'success' : 'gray')
                    ->sortable(),

                Tables\Columns\ViewColumn::make('message_status_summary')
                    ->label('Delivery Status')
                    ->view('filament.tables.columns.invitation-delivery-status')
                    ->state(function (Invitee $record): array {
                        $sms = $this->displaySmsStatus($record);
                        $whatsapp = match ($record->report_whatsapp_status) {
                            'queued' => 'Pending',
                            'unknown' => 'Needs Review',
                            'logged_only' => 'Logged Only',
                            default => ucfirst(str_replace('_', ' ', $record->report_whatsapp_status ?? 'not_sent')),
                        };

                        $at = $record->report_whatsapp_status_at
                            ? \Illuminate\Support\Carbon::parse($record->report_whatsapp_status_at)->timezone('Africa/Dar_es_Salaam')
                            : null;

                        // Imported invitees have no delivery outcome until an invitation is attempted.
                        $whatsappLabel = $whatsapp === 'Not Sent'
                            ? ($record->invitation_phone_changed_at ? 'Not Sent — Phone Updated' : '')
                            : $whatsapp;

                        // No SMS log or sending attempt: do not label a new import as unverified.
                        $smsLabel = (string) $sms['label'];
                        if ($smsLabel === 'Unverified') {
                            $smsLabel = $record->last_message_channel === 'sms'
                                ? 'Needs Review'
                                : '';
                        }

                        $whatsappColor = match ($whatsapp) {
                            'Read' => 'info',
                            'Delivered' => 'success',
                            'Pending', 'Submitted' => 'warning',
                            'Failed' => 'danger',
                            default => 'gray',
                        };

                        return [
                            [
                                'name' => 'SMS',
                                'label' => $smsLabel,
                                'color' => (string) $sms['color'],
                                'time' => $sms['status_time'] ? (string) $sms['status_time'] : null,
                            ],
                            [
                                'name' => 'WhatsApp',
                                'label' => $whatsappLabel,
                                'color' => $whatsappColor,
                                'time' => $at ? $at->format('d M Y, H:i') : null,
                            ],
                        ];
                    }),

                Tables\Columns\TextColumn::make('sms_delivery_status')
                    ->label('SMS Delivery')
                    ->state(function (Invitee $record): ?string {
                        $label = (string) $this->displaySmsStatus($record)['label'];
                        return $label === 'Unverified'
                            ? ($record->last_message_channel === 'sms' ? 'Needs Review' : null)
                            : $label;
                    })
                    ->description(function (Invitee $record): ?string {
                        $state = $this->displaySmsStatus($record);
                        if ($state['label'] === 'Unverified' && $record->last_message_channel !== 'sms') {
                            return null;
                        }
                        return ($state['status_time'] ? ($state['status_time_label'].' at '.$state['status_time'].' | ') : '')
                            .$state['description'];
                    })
                    ->color(fn (Invitee $record): string => $this->displaySmsStatus($record)['color'])
                    ->badge()
                    ->wrap()
                    ->tooltip(fn (Invitee $record): ?string => $this->displaySmsStatus($record)['label'] === 'Unverified' ? null : $this->displaySmsStatus($record)['description'])
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('sms_status')
                    ->label('SMS Status')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string =>
                        ucfirst(str_replace('_', ' ', $state ?: 'not_sent'))
                    )
                    ->color(fn (?string $state): string => match ($state) {
                        Invitee::SMS_STATUS_SENT,
                        Invitee::SMS_STATUS_DELIVERED => 'success',
                        Invitee::SMS_STATUS_FAILED => 'danger',
                        Invitee::SMS_STATUS_PENDING => 'warning',
                        default => 'gray',
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('whatsapp_status')
                    ->label('WhatsApp Status')
                    ->state(fn (Invitee $record): ?string => $record->report_whatsapp_status === 'not_sent' && ! $record->invitation_phone_changed_at ? null : ($record->report_whatsapp_status ?? 'unknown'))
                    ->description(function (Invitee $record): ?string {
                        $at = $record->report_whatsapp_status_at
                            ? \Illuminate\Support\Carbon::parse($record->report_whatsapp_status_at)->timezone('Africa/Dar_es_Salaam')
                            : null;
                        return $at ? 'Status at '.$at->format('d M Y, H:i') : null;
                    })
                    ->badge()
                    ->formatStateUsing(fn (?string $state, Invitee $record): string => match ($state) {
                        'not_sent', null, '' => $record->invitation_phone_changed_at
                            ? 'Not Sent — Phone Updated' : '',
                        'sending', 'queued' => 'Pending',
                        'unknown' => 'Needs Review',
                        'logged_only' => 'Logged Only',
                        'submitted' => 'Submitted',
                        'sent' => 'Sent',
                        'delivered' => 'Delivered',
                        'read' => 'Read',
                        'failed' => 'Failed',
                        default => ucfirst(str_replace('_', ' ', (string) $state)),
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'sent', 'delivered', 'read' => 'success',
                        'sending', 'submitted' => 'warning',
                        'failed' => 'danger',
                        default => 'gray',
                    })
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('report_whatsapp_status', $direction))
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('whatsapp_delivered_at')
                    ->label('WhatsApp Delivered')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('whatsapp_read_at')
                    ->label('WhatsApp Read')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('meaningful_reply')
                    ->label('Message/ Reply')
                    ->limit(55)
                    ->wrap()
                    ->placeholder('-')
                    ->description(fn (Invitee $record): ?string => $record->meaningful_reply_at?->format('d M Y H:i'))
                    ->tooltip(fn (?string $state): ?string => $state)
                    ->toggleable(),

                Tables\Columns\TextColumn::make('last_reply_at')
                    ->label('Last Interaction At')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('last_message_channel')
                    ->label('Last Channel')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => match ($state) {
                        'sms' => 'SMS',
                        'whatsapp' => 'WhatsApp',
                        null, '' => '-',
                        default => ucfirst((string) $state),
                    })
                    ->color(fn (?string $state): string => match ($state) {
                        'sms' => 'info',
                        'whatsapp' => 'success',
                        default => 'gray',
                    })
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('whatsapp_sent_at')
                    ->label('WhatsApp Sent At')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('sent_at')
                    ->label('Sent At')
                    ->dateTime('d M Y H:i')
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('created_at')
                    ->label('Added')
                    ->dateTime('d M Y H:i')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('card_type_id')
                    ->label('Card Type')
                    ->options(fn () => CardType::where('event_id', $this->getOwnerRecord()->id)
                        ->orderBy('name')
                        ->pluck('name', 'id')),

                Tables\Filters\SelectFilter::make('rsvp_status')
                    ->label('RSVP Status')
                    ->options(self::RSVP_OPTIONS),

                Tables\Filters\SelectFilter::make('card_status')
                    ->label('Card Status')
                    ->options(self::CARD_STATUS_OPTIONS),

                Tables\Filters\SelectFilter::make('category')
                    ->label('Category')
                    ->options(fn (): array => Invitee::query()
                        ->where('event_id', $this->getOwnerRecord()->getKey())
                        ->whereNotNull('category')
                        ->where('category', '!=', '')
                        ->distinct()
                        ->orderBy('category')
                        ->pluck('category', 'category')
                        ->toArray())
                    ->searchable()
                    ->preload(),

                Tables\Filters\SelectFilter::make('table_number')
                    ->label('Table Number')
                    ->options(fn (): array => Invitee::query()
                        ->where('event_id', $this->getOwnerRecord()->getKey())
                        ->whereNotNull('table_number')
                        ->where('table_number', '!=', '')
                        ->distinct()
                        ->orderBy('table_number')
                        ->pluck('table_number', 'table_number')
                        ->toArray())
                    ->searchable()
                    ->preload(),

                Tables\Filters\TernaryFilter::make('has_phone')
                    ->label('Phone Present')
                    ->queries(
                        true: fn (Builder $query): Builder => $query
                            ->whereNotNull('phone')
                            ->where('phone', '!=', ''),
                        false: fn (Builder $query): Builder => $query
                            ->where(function (Builder $query): void {
                                $query->whereNull('phone')->orWhere('phone', '');
                            }),
                    ),

                Tables\Filters\SelectFilter::make('generated_card_status')
                    ->label('Generated Card Status')
                    ->options([
                        'not_generated' => 'Not Generated',
                        GeneratedCard::STATUS_PENDING => 'Pending',
                        GeneratedCard::STATUS_GENERATING => 'Generating',
                        GeneratedCard::STATUS_GENERATED => 'Generated',
                        GeneratedCard::STATUS_SENT => 'Sent',
                        GeneratedCard::STATUS_FAILED => 'Failed',
                    ])
                    ->query(function ($query, array $data) {
                        $value = $data['value'] ?? null;

                        if (blank($value)) {
                            return $query;
                        }

                        if ($value === 'not_generated') {
                            return $query->whereDoesntHave('latestGeneratedCard');
                        }

                        return $query->whereHas('latestGeneratedCard', fn ($query) => $query->where('status', $value));
                    }),

                Tables\Filters\SelectFilter::make('sms_invitation_delivery')
                    ->label('SMS Delivery')
                    ->options([
                        'delivered' => 'Delivered',
                        'failed' => 'Failed',
                        'submitted' => 'Submitted',
                        'pending' => 'Pending / Queued / Processing',
                        'logged' => 'Logged Only',
                        'unverified' => 'No SMS Record',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;
                        if (blank($value) || ! Schema::hasTable('sms_logs')) {
                            return $query;
                        }

                        $latest = DB::table('sms_logs as invitation_sms')
                            ->select('invitation_sms.status')
                            ->whereColumn('invitation_sms.event_id', 'invitees.event_id')
                            ->whereColumn('invitation_sms.invitee_id', 'invitees.id')
                            ->whereIn('invitation_sms.sms_type', [\App\Models\SmsLog::TYPE_INVITATION, \App\Models\SmsLog::TYPE_INVITATION_CARD])
                            ->where(function ($logs): void {
                                $logs->whereNull('invitees.invitation_phone_changed_at')
                                    ->orWhereColumn('invitation_sms.id', '>', 'invitees.invitation_sms_reset_log_id');
                            })
                            ->orderByDesc('invitation_sms.id')
                            ->limit(1);

                        $queued = static fn ($q) => $q->where('invitees.last_message_channel', 'sms')
                            ->whereIn('invitees.last_message_status', ['queued', 'pending', 'sending', 'processing'])
                            ->where('invitees.sms_status', Invitee::SMS_STATUS_PENDING);

                        $statuses = match ($value) {
                            'delivered' => ['delivered'],
                            'failed' => ['failed', 'rejected', 'undelivered', 'expired'],
                            'submitted' => ['sent', 'submitted', 'accepted'],
                            'pending' => ['queued', 'pending', 'sending', 'processing'],
                            'logged' => ['logged'],
                            default => [],
                        };

                        return $query->where(function (Builder $matches) use ($value, $latest, $queued, $statuses): void {
                            if ($value === 'pending') {
                                $matches->where($queued)->orWhereIn($latest, $statuses);
                                return;
                            }

                            // A newer queued invitation takes precedence over its old receipt.
                            $matches->whereNot(function ($q) use ($queued): void {
                                $q->whereRaw("COALESCE(invitees.last_message_channel, '') = ?", ['sms'])
                                    ->whereIn(DB::raw("COALESCE(invitees.last_message_status, '')"), ['queued', 'pending', 'sending', 'processing'])
                                    ->whereRaw("COALESCE(invitees.sms_status, '') = ?", [Invitee::SMS_STATUS_PENDING]);
                            });

                            if ($value === 'unverified') {
                                $matches->whereNull($latest);
                            } elseif ($statuses !== []) {
                                $matches->whereIn($latest, $statuses);
                            }
                        });
                    }),

                Tables\Filters\SelectFilter::make('whatsapp_status')
                    ->label('WhatsApp Delivery')
                    ->options([
                        'not_sent' => 'Not Sent',
                        'sending' => 'Pending',
                        'submitted' => 'Submitted',
                        'sent' => 'Sent',
                        'delivered' => 'Delivered',
                        'read' => 'Read',
                        'failed' => 'Failed',
                        'unknown' => 'Needs Review',
                        'logged_only' => 'Logged Only',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $value = $data['value'] ?? null;
                        if (blank($value)) {
                            return $query;
                        }

                        $sql = app(\App\Services\InvitationWhatsAppDeliveryStatusService::class)->expression();
                        return $query->whereRaw('('.$sql.') = ?', [$value === 'sending' ? 'queued' : $value]);
                    }),

                Tables\Filters\TernaryFilter::make('check_in_status')
                    ->label('Check-in')
                    ->trueLabel('Checked In')
                    ->falseLabel('Not Checked In')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->where('checked_in_count', '>', 0),
                        false: fn (Builder $query): Builder => $query->where(fn (Builder $q) => $q->whereNull('checked_in_count')->orWhere('checked_in_count', 0)),
                    ),

                Tables\Filters\TernaryFilter::make('invitee_reply')
                    ->label('Message/ Reply')
                    ->trueLabel('Has Reply')
                    ->falseLabel('No Reply')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->hasMeaningfulReply(),
                        false: fn (Builder $query): Builder => $query->whereNot(fn (Builder $q) => $q->hasMeaningfulReply()),
                    ),
            ])
            ->filtersLayout(Tables\Enums\FiltersLayout::AboveContentCollapsible)
            ->filtersFormColumns(3)
            ->deferFilters()
            ->filtersTriggerAction(fn (Tables\Actions\Action $action): Tables\Actions\Action => $action
                ->button()
                ->label('Filters')
                ->icon('heroicon-o-funnel')
                ->color('primary'))
            ->headerActions([
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('add_manual_invitee')
                    ->label('Add Manually')
                    ->visible(fn (): bool => $this->canManageInviteesForOwner())
                    ->icon('heroicon-o-user-plus')
                    ->color('primary')
                    ->modalHeading('Add Invitee Manually')
                    ->modalDescription('Enter guest details. Invitation identifiers are generated automatically.')
                    ->modalSubmitActionLabel('Save Invitee')
                    ->form([
                        Forms\Components\Section::make('Invitee Information')
                            ->description('Contact and invitation details.')
                            ->schema([
                                Forms\Components\TextInput::make('name')
                                    ->label('Full Name')
                                    ->required()
                                    ->maxLength(255)
                                    ->placeholder('Example: Guest Name')
                                    ->dehydrateStateUsing(
                                        fn (?string $state): string =>
                                            trim(preg_replace('/\s+/', ' ', (string) $state) ?? '')
                                    )
                                    ->helperText('Names must currently be unique within this event.'),

                                Forms\Components\TextInput::make('phone')
                                    ->label('Phone Number')
                                    ->tel()
                                    ->required()
                                    ->maxLength(30)
                                    ->placeholder('0712 345 678')
                                    ->helperText('Use 0712345678 or include the country code for international WhatsApp numbers, for example +254712345678.'),

                                Forms\Components\TextInput::make('email')
                                    ->label('Email')
                                    ->email()
                                    ->maxLength(255)
                                    ->placeholder('Optional'),

                                Forms\Components\Select::make('card_type_id')
                                    ->label('Card Type')
                                    ->options(fn () => CardType::where('event_id', $this->getOwnerRecord()->id)
                                        ->where('is_active', true)
                                        ->orderBy('name')
                                        ->pluck('name', 'id'))
                                    ->searchable()
                                    ->preload()
                                    ->live()
                                    ->required()
                                    ->afterStateUpdated(function ($state, callable $set): void {
                                        $cardType = CardType::query()
                                            ->where('event_id', $this->getOwnerRecord()->id)
                                            ->where('is_active', true)
                                            ->find($state);

                                        if ($cardType) {
                                            $set('allowed_guests', $cardType->allowed_people ?? 1);
                                        }
                                    }),

                                Forms\Components\TextInput::make('allowed_guests')
                                    ->label('Allowed Guests')
                                    ->numeric()
                                    ->minValue(1)
                                    ->placeholder('Select a card type first')
                                    ->required()
                                    ->helperText('Automatically filled from card type; editable if needed.'),

                                Forms\Components\TextInput::make('category')
                                    ->label('Category')
                                    ->maxLength(100)
                                    ->datalist(['Family', 'Friends', 'Committee', 'VIP', 'VVIP'])
                                    ->placeholder('Choose a suggestion or type a category'),

                                Forms\Components\TextInput::make('table_number')
                                    ->label('Table Number')
                                    ->maxLength(50)
                                    ->placeholder('e.g. A1, VIP 2'),
                            ])
                            ->columns(2),

                        Forms\Components\Section::make('Advanced Settings')
                            ->description('RSVP, card status and confirmed guests (optional).')
                            ->collapsed()
                            ->schema([
                                Forms\Components\Select::make('rsvp_status')
                                    ->label('RSVP Status')
                                    ->options(self::RSVP_OPTIONS)
                                    ->default(Invitee::RSVP_PENDING)
                                    ->required(),

                                Forms\Components\Select::make('card_status')
                                    ->label('Card Status')
                                    ->options(self::CARD_STATUS_OPTIONS)
                                    ->default(Invitee::CARD_STATUS_ACTIVE)
                                    ->required(),

                                Forms\Components\TextInput::make('confirmed_guests')
                                    ->label('Confirmed Guests')
                                    ->numeric()
                                    ->minValue(0)
                                    ->default(0)
                                    ->required(),
                            ])
                            ->columns(3),
                    ])
                    ->action(function (array $data): void {
                        try {
                            $this->validateNoDuplicateInviteeName($data['name'] ?? null);

                            $preparedData = $this->prepareInviteeData($data);

                            /*
                             * Save the invitee first. Audit logging and card
                             * generation are follow-up operations and must not make
                             * a successful database save appear to have failed.
                             */
                            $invitee = DB::transaction(
                                fn (): Invitee => Invitee::create($preparedData)
                            );

                            try {
                                AuditLogService::created(
                                    subject: $invitee,
                                    eventId: $invitee->event_id,
                                    description: 'Invitee was added manually.',
                                    metadata: [
                                        'source' => 'manual',
                                        'card_type_id' => $invitee->card_type_id,
                                        'allowed_guests' => $invitee->allowed_guests,
                                    ],
                                );
                            } catch (Throwable $auditException) {
                                report($auditException);
                            }

                            try {
                                $this->queueAutomaticCardGeneration($invitee);
                            } catch (Throwable $generationException) {
                                report($generationException);

                                $this->brandedNotification()
                                    ->title('eLive Card • Invitee saved: '.$invitee->name)
                                    ->body('The invitee was saved successfully, but card generation could not be started automatically. Use Generate / Regenerate Card from the invitee menu.')
                                    ->warning()
                                    ->persistent()
                                    ->send();

                                return;
                            }

                            $this->brandedNotification()
                                ->title('eLive Card • Invitee added: '.$invitee->name)
                                ->body('The invitee was saved successfully. Serial number, QR code, private link, and card generation have been started automatically.')
                                ->success()
                                ->send();
                        } catch (ValidationException $exception) {
                            throw $exception;
                        } catch (Throwable $exception) {
                            report($exception);

                            $this->brandedNotification()
                                ->title('eLive Card • Invitee could not be saved')
                                ->body($exception->getMessage())
                                ->danger()
                                ->persistent()
                                ->send();
                        }
                    }),

                Tables\Actions\Action::make('import_excel')
                    ->label('Import Excel')
                    ->visible(fn (): bool => $this->canManageInviteesForOwner())
                    ->icon('heroicon-o-arrow-up-tray')
                    ->color('gray')
                    ->modalHeading('Import Invitees from Excel')
                    ->modalDescription('Upload an Excel file with required columns name, phone, card_type. Valid rows are kept when another row has an error.')
                    ->modalSubmitActionLabel('Import Invitees')
                    ->form([
                        Forms\Components\FileUpload::make('excel_file')
                            ->label('Excel File')
                            ->required()
                            ->storeFiles(false)
                            ->acceptedFileTypes([
                                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                                'application/vnd.ms-excel',
                                'text/csv',
                                'application/csv',
                                'application/octet-stream',
                            ])
                            ->maxSize(10240)
                            ->helperText('Required: name, phone, card_type. Format the phone column as text and include the country code for international WhatsApp numbers. Optional: allowed_guests, email, category, table_number.'),
                    ])
                    ->action(function (array $data): void {
                        $this->importInviteesFromExcel($data['excel_file']);
                    }),

                    Tables\Actions\Action::make('download_sample_excel')
                        ->label('Download Sample Excel')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->icon('heroicon-o-arrow-down-tray')
                        ->url(fn () => route('invitees.sample-excel'))
                        ->openUrlInNewTab(),
                ])
                    ->label('Add Invitee')
                    ->visible(fn (): bool => $this->canManageInviteesForOwner())
                    ->icon('heroicon-o-user-plus')
                    ->button()
                    ->color('primary'),

                Tables\Actions\Action::make('export_invitees')
                    ->label('Export')
                    ->tooltip('Export Invitees')
                    ->visible(fn (): bool => $this->canViewReportsForOwner())
                    ->icon('heroicon-o-arrow-down-tray')
                    ->color('gray')
                    ->form($this->toolbarTargetFields())
                    ->action(function (array $data) {
                        abort_unless($this->canViewReportsForOwner(), 403);
                        $ids = $this->toolbarTargetIds((string) ($data['target_scope'] ?? ''));
                        $event = $this->getOwnerRecord();

                        $eventName = Str::slug((string) ($event->title ?? $event->name ?? 'event-' . $event->id));

                        AuditLogService::exported(
                            subject: $event,
                            eventId: $event->id,
                            description: 'Invitees report was exported.',
                            metadata: [
                                'report' => 'invitees',
                                'format' => 'xlsx',
                            ],
                        );

                        return Excel::download(
                            new EventInviteesExport((int) $event->id, $ids),
                            $eventName . '-invitees-report.xlsx'
                        );
                    }),

                Tables\Actions\Action::make('send_message')
                    ->visible(fn (): bool => $this->canSendMessagesForOwner())
                    ->label('Send SMS')
                    ->tooltip('Send SMS Invitations')
                    ->icon('heroicon-o-envelope')
                    ->color('primary')
                    ->modalHeading('Send SMS Invitations')
                    ->modalDescription('Send SMS invitations to eligible invitees in the current filtered results. Shared phone numbers are skipped.')
                    ->modalSubmitActionLabel('Send SMS')
                    ->form([
                        Forms\Components\Radio::make('recipient_scope')
                            ->label('Send To')
                            ->options([
                                \App\Services\SmsInvitationRecipientsService::SCOPE_NOT_SENT => 'Not Yet Sent SMS',
                                \App\Services\SmsInvitationRecipientsService::SCOPE_FAILED_WHATSAPP => 'Failed WhatsApp',
                                \App\Services\SmsInvitationRecipientsService::SCOPE_WHATSAPP_SENT => 'WhatsApp Sent',
                            ])
                            ->default(\App\Services\SmsInvitationRecipientsService::SCOPE_NOT_SENT)
                            ->required()
                            ->live(),
                        Forms\Components\Placeholder::make('eligible_sms_recipients')
                            ->label('Eligible Recipients')
                            ->content(fn (Forms\Get $get): string => (string) $this->smsEligibleCount(
                                (string) ($get('recipient_scope') ?: \App\Services\SmsInvitationRecipientsService::SCOPE_NOT_SENT),
                                $this->toolbarTargetIds('filtered'),
                            )),
                    ])
                    ->requiresConfirmation()
                    ->action(function (array $data): void {
                        $scope = (string) ($data['recipient_scope'] ?? '');
                        abort_unless(in_array($scope, [
                            \App\Services\SmsInvitationRecipientsService::SCOPE_NOT_SENT,
                            \App\Services\SmsInvitationRecipientsService::SCOPE_FAILED_WHATSAPP,
                            \App\Services\SmsInvitationRecipientsService::SCOPE_WHATSAPP_SENT,
                        ], true), 422);

                        $this->sendSmsInvitationsFromToolbar($scope, 'skip', $this->toolbarTargetIds('filtered'));
                    }),

                Tables\Actions\Action::make('send_whatsapp')
                        ->visible(fn (): bool => $this->canSendMessagesForOwner())
                        ->label('Send WhatsApp')
                    ->tooltip('Send WhatsApp Invitations')
                        ->icon('heroicon-o-chat-bubble-left-right')
                        ->color('success')
                        ->modalHeading('Send WhatsApp Invitations')
                        ->modalSubmitActionLabel('Confirm & Send')
                        ->modalWidth('md')
                        ->modalContent(fn () => view('filament.components.whatsapp-bulk-summary', $this->whatsappBulkSummary($this->toolbarTargetIds('filtered'), 'Filtered invitees')))
                        ->modalSubmitActionLabel('Send Unsent Invitations')
                        ->modalCancelActionLabel('Cancel')
                        ->requiresConfirmation()
                        ->action(function (array $data): void {
                            $templateId = (int) (app(\App\Services\InviteeInvitationService::class)->template($this->getOwnerRecord(), 'whatsapp')?->id ?? 0);
                            $selectedTemplate = $templateId > 0 ? $this->messageTemplateById($templateId, 'whatsapp') : null;

                            if (! $selectedTemplate || $selectedTemplate->type !== MessageTemplate::TYPE_INVITATION) {
                                $this->brandedNotification()
                                    ->title('eLive Card • WhatsApp template not found')
                                    ->body('The configured WhatsApp invitation template is unavailable. Contact the administrator.')
                                    ->danger()
                                    ->send();

                                return;
                            }

                            $this->sendEventMessagesFromToolbar(
                                channel: 'whatsapp',
                                templateType: MessageTemplate::TYPE_INVITATION,
                                recipientScope: 'not_sent',
                                actionTitle: 'WhatsApp invitations processed',
                                messageTemplateId: $selectedTemplate->id,
                                targetIds: $this->toolbarTargetIds('filtered'),
                            );
                        }),

                    Tables\Actions\Action::make('compose_scheduled_reminder')
                        ->visible(fn (): bool => $this->canComposeInviteeSms())
                        ->label('Reminder')->icon('heroicon-o-bell')
                        ->modalHeading('Compose Reminder SMS')->modalSubmitActionLabel(fn (): string => \App\Filament\Support\ScheduledSmsResendFields::submitLabel((end($this->mountedTableActionsData) ?: [])))
                        ->form(fn (): array => $this->inviteeScheduledSmsFields(false, true))
                        ->action(fn (array $data) => $this->saveInviteeScheduledSms($data, false, $this->toolbarTargetIds((string) ($data['target_scope'] ?? '')))),

                    Tables\Actions\Action::make('compose_scheduled_thank_you')
                        ->visible(fn (): bool => $this->canComposeInviteeSms())
                        ->label('Thank You')->icon('heroicon-o-heart')
                        ->modalHeading('Compose Thank You SMS')->modalSubmitActionLabel(fn (): string => \App\Filament\Support\ScheduledSmsResendFields::submitLabel((end($this->mountedTableActionsData) ?: [])))
                        ->form(fn (): array => $this->inviteeScheduledSmsFields(true, true))
                        ->action(fn (array $data) => $this->saveInviteeScheduledSms($data, true, $this->toolbarTargetIds((string) ($data['target_scope'] ?? '')))),

                    Tables\Actions\Action::make('send_reminder')
                        ->visible(fn (): bool => $this->canSendMessagesForOwner() && ! config('scheduled_sms.enabled', false) && ! (bool) $this->getOwnerRecord()->auto_sms_reminders_enabled)
                        ->label('Reminder')
                    ->tooltip('Send Reminder')
                        ->icon('heroicon-o-bell')
                        ->color('primary')
                        ->modalHeading('Send Reminder')
                        ->modalDescription('Choose the SMS reminder type and recipients.')
                        ->modalSubmitActionLabel('Send Reminder')
                        ->form([
                            ...$this->toolbarTargetFields(),
                            Forms\Components\Select::make('template_type')
                                ->label('Reminder Option')
                                ->options([
                                    'rsvp_pending_reminder' => 'RSVP Pending Reminder',
                                    'attending_reminder' => 'One Day Before Reminder',
                                    'event_day_reminder' => 'Event Day Reminder',
                                ])
                                ->default('rsvp_pending_reminder')
                                ->required(),

                            Forms\Components\Select::make('recipient_scope')
                                ->label('Send To')
                                ->options([
                                    'pending_rsvp' => 'Pending RSVP Invitees',
                                    'attending' => 'Attending Invitees',
                                    'all_active' => 'All Active Invitees',
                                ])
                                ->default('pending_rsvp')
                                ->required(),
                        ])
                        ->requiresConfirmation()
                        ->action(function (array $data): void {
                            $this->sendEventMessagesFromToolbar(
                                channel: 'sms',
                                templateType: $data['template_type'],
                                recipientScope: $data['recipient_scope'],
                                actionTitle: 'Reminder messages processed',
                                targetIds: $this->toolbarTargetIds((string) ($data['target_scope'] ?? '')),
                            );
                        }),

                    Tables\Actions\Action::make('thank_you_message')
                        ->visible(fn (): bool => $this->canSendMessagesForOwner() && ! config('scheduled_sms.enabled', false) && $this->getOwnerRecord()->thank_you_mode !== 'automatic')
                        ->label('Thank You')
                    ->tooltip('Send Thank You')
                        ->icon('heroicon-o-heart')
                        ->color('primary')
                        ->modalHeading('Send Thank You Message')
                        ->modalDescription('Send a thank-you SMS now. Configure automatic delivery in Event Settings.')
                        ->modalSubmitActionLabel('Send Thank You')
                        ->form([
                            ...$this->toolbarTargetFields(),
                            Forms\Components\Select::make('recipient_scope')
                                ->label('Send To')
                                ->options([
                                    'all_active' => 'All Invitees (active cards)',
                                    'attending' => 'Confirmed Attending',
                                    'checked_in' => 'Checked-in Guests',
                                ])
                                ->default(fn (): string => $this->getOwnerRecord()->manual_thank_you_scope ?: 'all_active')
                                ->required(),

                            Forms\Components\Placeholder::make('note')
                                ->label('Template Source')
                                ->content('Uses the effective standard thank-you SMS. This action sends immediately.'),
                        ])
                        ->requiresConfirmation()
                        ->action(function (array $data): void {
                            $this->sendEventMessagesFromToolbar(
                                channel: 'sms',
                                templateType: 'thank_you',
                                recipientScope: $data['recipient_scope'],
                                actionTitle: 'Thank you messages processed',
                                targetIds: $this->toolbarTargetIds((string) ($data['target_scope'] ?? '')),
                            );
                        }),


                    Tables\Actions\Action::make('reminder_scheduled')
                        ->visible(fn (): bool => $this->canSendMessagesForOwner() && (bool) $this->getOwnerRecord()->auto_sms_reminders_enabled)
                        ->label(fn (): string => $this->getOwnerRecord()->auto_rsvp_pending_reminder_enabled || $this->getOwnerRecord()->auto_one_day_reminder_enabled || $this->getOwnerRecord()->auto_event_day_reminder_enabled ? 'Reminder Scheduled' : 'Reminder Setup Required')
                        ->icon('heroicon-o-calendar-days')
                        ->color('success')
                        ->outlined()
                        ->modalHeading('Automatic SMS Reminders')
                        ->modalSubmitAction(false)
                        ->modalContent(fn () => view('filament.components.automatic-message-status', [
                            'mode' => 'reminder',
                            'event' => $this->getOwnerRecord()->fresh(),
                        ])),

                    Tables\Actions\Action::make('thank_you_scheduled')
                        ->visible(fn (): bool => $this->canSendMessagesForOwner() && $this->getOwnerRecord()->thank_you_mode === 'automatic')
                        ->label(fn (): string => MessageTemplate::query()->where('channel', 'sms')->where('type', 'thank_you')->where('status', 'active')->where(fn (Builder $query) => $query->where('event_id', $this->getOwnerRecord()->id)->orWhereNull('event_id'))->exists() ? 'Thank You Scheduled' : 'Thank You Setup Required')
                        ->icon('heroicon-o-calendar-days')
                        ->color('success')
                        ->outlined()
                        ->modalHeading('Automatic Thank You SMS')
                        ->modalSubmitAction(false)
                        ->modalContent(fn () => view('filament.components.automatic-message-status', [
                            'mode' => 'thank_you',
                            'event' => $this->getOwnerRecord()->fresh(),
                        ])),

                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('retry_failed_whatsapp')
                        ->visible(fn (): bool => $this->canSendMessagesForOwner() && $this->failedWhatsAppRetryCount() > 0)
                        ->label(fn (): string => 'Retry Failed WhatsApp ('.$this->failedWhatsAppRetryCount().')')
                        ->icon('heroicon-o-arrow-path')
                        ->color('gray')
                        ->modalHeading('Retry Failed WhatsApp Messages')
                        ->modalDescription('Retry eligible failed invitations across previous and current templates using the active invitation template. Accepted and uncertain submissions are excluded.')
                        ->modalSubmitActionLabel('Retry Failed')
                        ->requiresConfirmation()
                        ->action(function (): void {
                            abort_unless($this->canSendMessagesForOwner(), 403);
                            $result = app(\App\Services\WhatsAppFailedRetryService::class)->retry($this->getOwnerRecord());

                            if (isset($result['error'])) {
                                $this->brandedNotification()->title('WhatsApp retry unavailable')
                                    ->body($result['error'])->danger()->send();
                                return;
                            }

                            $notification = $this->brandedNotification()->title('WhatsApp retry requests processed')
                                ->body("Queued: {$result['queued']}; Skipped: {$result['skipped']}; Failed: {$result['failed']}.");
                            if ($result['failed'] > 0 || $result['queued'] === 0) {
                                $notification->warning()->send();
                            } else {
                                $notification->success()->send();
                            }
                        }),

                Tables\Actions\Action::make('generate_missing_cards')
                    ->label('Generate Missing Cards')
                    ->visible(fn (): bool => $this->canGenerateCardsForOwner())
                    ->icon('heroicon-o-sparkles')
                    ->color('warning')
                    ->requiresConfirmation()
                    ->modalHeading('Generate missing invitation cards')
                    ->modalDescription('This will queue card generation only for invitees whose card is missing, failed, or not yet generated.')
                    ->modalSubmitActionLabel('Generate Cards')
                    ->action(function (): void {
                        abort_unless($this->canGenerateCardsForOwner(), 403);
                        $event = $this->getOwnerRecord();

                        $invitees = Invitee::query()
                            ->where('event_id', $event->id)
                            ->where('card_status', Invitee::CARD_STATUS_ACTIVE)
                            ->with(['latestGeneratedCard'])
                            ->get();

                        $queued = 0;
                        $skippedGenerated = 0;
                        $skippedGenerating = 0;
                        $failed = 0;

                        foreach ($invitees as $invitee) {
                            try {
                                if (! $invitee instanceof Invitee) {
                                    continue;
                                }

                                if ($this->isInviteeCardGenerating($invitee)) {
                                    $skippedGenerating++;

                                    continue;
                                }

                                if ($this->inviteeHasUsableGeneratedCard($invitee)) {
                                    $skippedGenerated++;

                                    continue;
                                }

                                $this->prepareGeneratedCardForQueue($invitee);
                                GenerateInviteeCardJob::dispatch($invitee->id);

                                $queued++;
                            } catch (Throwable $e) {
                                $failed++;
                            }
                        }

                        AuditLogService::system(
                            action: 'cards_generate_missing',
                            description: 'Missing invitation card generation was processed.',
                            eventId: $event->id,
                            metadata: [
                                'queued' => $queued,
                                'already_generated' => $skippedGenerated,
                                'already_generating' => $skippedGenerating,
                                'failed' => $failed,
                            ],
                        );

                        $this->brandedNotification()
                            ->title('eLive Card • ' . ($queued > 0 ? 'Card generation started' : 'No missing cards'))
                            ->body("Queued: {$queued}. Already generated/sent: {$skippedGenerated}. Already generating: {$skippedGenerating}. Failed: {$failed}.")
                            ->color($failed > 0 ? 'warning' : ($queued > 0 ? 'success' : 'info'))
                            ->persistent()
                            ->send();
                    }),

                    Tables\Actions\Action::make('export_rsvp')
                    ->label('Export RSVP')
                    ->visible(fn (): bool => $this->canViewReportsForOwner())
                    ->icon('heroicon-o-document-arrow-down')
                    ->color('warning')
                    ->action(function () {
                        $event = $this->getOwnerRecord();

                        $eventName = Str::slug((string) ($event->title ?? $event->name ?? 'event-' . $event->id));

                        AuditLogService::exported(
                            subject: $event,
                            eventId: $event->id,
                            description: 'RSVP report was exported.',
                            metadata: [
                                'report' => 'rsvp',
                                'format' => 'xlsx',
                            ],
                        );

                        return Excel::download(
                            new EventRsvpExport((int) $event->id),
                            $eventName . '-rsvp-report.xlsx'
                        );
                    }),

                    Tables\Actions\Action::make('refresh_status')
                        ->label('Refresh Status')
                        ->icon('heroicon-o-arrow-path')
                        ->action(function (): void {
                            $this->dispatch('$refresh');
                            $this->brandedNotification()
                                ->title('eLive Card • Status refreshed')
                                ->body('Latest saved invitee and card statuses loaded. Provider delivery callbacks may still be pending.')
                                ->success()
                                ->send();
                        }),

                ])
                    ->label('More')
                    ->tooltip('More Actions')
                    ->visible(fn (): bool => $this->canViewReportsForOwner() || $this->canManageInviteesForOwner())
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->button()
                    ->color('gray'),

                Tables\Actions\ActionGroup::make([
                Tables\Actions\Action::make('shared_phone_numbers')
                    ->label('Shared Phone Numbers')
                    ->icon('heroicon-o-users')
                    ->color('gray')
                    ->visible(fn (): bool => $this->canViewReportsForOwner())
                    ->modalHeading('Shared Phone Numbers')
                    ->modalDescription('Find contacts shared by multiple invitees in this event. Each invitee keeps an individual invitation, QR code and RSVP.')
                    ->modalWidth('4xl')
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close')
                    ->extraModalFooterActions([
                        Tables\Actions\Action::make('download_shared_phone_csv')
                            ->label('Download CSV')
                            ->icon('heroicon-o-arrow-down-tray')
                            ->color('primary')
                            ->action(fn () => $this->downloadSharedPhoneNumbers()),
                    ])
                    ->form([
                        Forms\Components\TextInput::make('shared_phone_search')
                            ->label('Search by name or phone')
                            ->placeholder('Enter an invitee name or phone number')
                            ->prefixIcon('heroicon-o-magnifying-glass')
                            ->live(debounce: 350),
                        Forms\Components\Select::make('shared_phone_minimum')
                            ->label('Number of invitees')
                            ->options([2 => '2 or more', 3 => '3 or more', 4 => '4 or more'])
                            ->default(2)
                            ->live(),
                        Forms\Components\Select::make('shared_phone_sort')
                            ->label('Sort by')
                            ->options([
                                'count_desc' => 'Most invitees first',
                                'count_asc' => 'Fewest invitees first',
                                'phone_asc' => 'Phone number (A–Z)',
                                'phone_desc' => 'Phone number (Z–A)',
                            ])
                            ->default('count_desc')
                            ->live(),
                        Forms\Components\Placeholder::make('shared_phone_summary')
                            ->label('Matching shared contacts')
                            ->content(fn (Forms\Get $get): \Illuminate\Support\HtmlString => $this->sharedPhoneReportHtml(
                                (string) ($get('shared_phone_search') ?? ''),
                                (int) ($get('shared_phone_minimum') ?? 2),
                                (string) ($get('shared_phone_sort') ?? 'count_desc'),
                            )),
                    ]),
                    Tables\Actions\Action::make('audit_missing_invitation_sms_logs')
                        ->label('Check Missing SMS Delivery Logs')
                        ->icon('heroicon-o-magnifying-glass')
                        ->color('info')
                        ->visible(fn (): bool => $this->canViewReportsForOwner())
                        ->modalHeading('Invitees without invitation SMS logs')
                        ->modalDescription('Read-only check of invitation SMS logs for this event. An absent log does not prove the message was never sent.')
                        ->modalSubmitAction(false)
                        ->modalWidth('3xl')
                        ->modalContent(function (): \Illuminate\Contracts\View\View {
                            $eventId = $this->getOwnerRecord()->id;
                            $missingQuery = Invitee::query()
                                ->where('event_id', $eventId)
                                ->whereDoesntHave('smsLogs', function (Builder $query) use ($eventId): void {
                                    $query->where('event_id', $eventId)
                                        ->whereIn('sms_type', ['invitation', 'invitation_card']);
                                });

                            return view('filament.resources.event-resource.partials.missing-invitation-sms-logs', [
                                'missingCount' => (clone $missingQuery)->count(),
                                'missingInvitees' => $missingQuery->orderBy('name')
                                    ->limit(20)
                                    ->get(['id', 'name', 'phone']),
                            ]);
                        }),
                ])
                    ->label('Reports & Diagnostics')
                    ->icon('heroicon-o-chart-bar')
                    ->visible(fn (): bool => $this->canViewReportsForOwner())
                    ->button()
                    ->color('gray'),
            ])
            ->actionsPosition(Tables\Enums\ActionsPosition::AfterColumns)
            ->actions([
                // Seven everyday actions. Keep this dropdown brief and readable.
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('compose_individual_reminder')
                        ->label('Reminder SMS')->icon('heroicon-o-bell')
                        ->visible(fn (): bool => $this->canComposeInviteeSms())
                        ->form(fn (): array => $this->inviteeScheduledSmsFields(false, false))
                        ->modalSubmitActionLabel(fn (): string => \App\Filament\Support\ScheduledSmsResendFields::submitLabel((end($this->mountedTableActionsData) ?: [])))
                        ->action(fn (Invitee $record, array $data) => $this->saveInviteeScheduledSms($data, false, [$record->id])),

                    Tables\Actions\Action::make('compose_individual_thank_you')
                        ->label('Thank You SMS')->icon('heroicon-o-heart')
                        ->visible(fn (): bool => $this->canComposeInviteeSms())
                        ->form(fn (): array => $this->inviteeScheduledSmsFields(true, false))
                        ->modalSubmitActionLabel(fn (): string => \App\Filament\Support\ScheduledSmsResendFields::submitLabel((end($this->mountedTableActionsData) ?: [])))
                        ->action(fn (Invitee $record, array $data) => $this->saveInviteeScheduledSms($data, true, [$record->id])),

                    Tables\Actions\Action::make('edit_invitee')
                        ->label('Edit Invitee')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->icon('heroicon-o-pencil-square')
                        ->color('primary')
                        ->modalHeading(fn ($record): string => 'Edit Invitee: ' . $record->name)
                        ->modalSubmitActionLabel('Save Changes')
                        ->fillForm(fn (Invitee $record): array => [
                            'name' => $record->name,
                            'phone' => $record->phone,
                            'email' => $record->email,
                            'card_type_id' => $record->card_type_id,
                            'allowed_guests' => $record->allowed_guests,
                            'category' => $record->category,
                            'table_number' => $record->table_number,
                            'rsvp_status' => $record->rsvp_status,
                            'confirmed_guests' => $record->confirmed_guests,
                            'card_status' => $record->card_status,
                        ])
                        ->form([
                            Forms\Components\Section::make('Invitee Information')
                                ->schema([
                                    Forms\Components\TextInput::make('name')
                                        ->label('Full Name')
                                        ->required()
                                        ->maxLength(255)
                                        ->dehydrateStateUsing(
                                            fn (?string $state): string =>
                                                trim(preg_replace('/\s+/', ' ', (string) $state) ?? '')
                                        )
                                        ->helperText('The name must remain unique within this event. Phone numbers may repeat.'),

                                    Forms\Components\TextInput::make('phone')
                                        ->label('Phone Number')
                                        ->tel()
                                        ->required()
                                        ->maxLength(30),

                                    Forms\Components\TextInput::make('email')
                                        ->label('Email')
                                        ->email()
                                        ->maxLength(255),

                                    Forms\Components\Select::make('card_type_id')
                                        ->label('Card Type')
                                        ->options(fn () => CardType::where('event_id', $this->getOwnerRecord()->id)
                                            ->where('is_active', true)
                                            ->orderBy('name')
                                            ->pluck('name', 'id'))
                                        ->searchable()
                                        ->preload()
                                        ->live()
                                        ->required()
                                        ->afterStateUpdated(function ($state, callable $set) {
                                            $cardType = CardType::find($state);

                                            if ($cardType) {
                                                $set('allowed_guests', $cardType->allowed_people ?? 1);
                                            }
                                        }),

                                    Forms\Components\TextInput::make('allowed_guests')
                                        ->label('Allowed Guests')
                                        ->numeric()
                                        ->minValue(1)
                                        ->required(),

                                    Forms\Components\TextInput::make('category')
                                        ->label('Category')
                                        ->maxLength(100),

                                    Forms\Components\TextInput::make('table_number')
                                        ->label('Table Number')
                                        ->maxLength(50),
                                ])
                                ->columns(2),

                            Forms\Components\Section::make('RSVP and Card Status')
                                ->schema([
                                    Forms\Components\Select::make('rsvp_status')
                                        ->label('RSVP Status')
                                        ->options([
                                            Invitee::RSVP_PENDING => 'Pending',
                                            Invitee::RSVP_ATTENDING => 'Attending',
                                            Invitee::RSVP_NOT_ATTENDING => 'Not Attending',
                                            Invitee::RSVP_MAYBE => 'Maybe',
                                        ])
                                        ->required(),

                                    Forms\Components\TextInput::make('confirmed_guests')
                                        ->label('Confirmed Guests')
                                        ->numeric()
                                        ->minValue(0)
                                        ->required(),

                                    Forms\Components\Select::make('card_status')
                                        ->label('Card Status')
                                        ->options(self::CARD_STATUS_OPTIONS)
                                        ->required(),
                                ])
                                ->columns(3),
                        ])
                        ->action(function (Invitee $record, array $data): void {
                            $this->validateNoDuplicateInviteeName($data['name'] ?? null, $record->id);

                            $data['phone'] = WhatsAppPhone::normalize($data['phone'] ?? null);

                            if (! $data['phone']) {
                                throw ValidationException::withMessages([
                                    'phone' => 'Enter a Tanzanian mobile number or a WhatsApp number with its country code.',
                                ]);
                            }

                            if (! empty($data['card_type_id'])) {
                                $cardType = CardType::find($data['card_type_id']);
                                $data['allowed_guests'] = $cardType?->allowed_people ?? 1;
                            }

                            if (filter_var($data['allowed_guests'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw ValidationException::withMessages([
                'allowed_guests' => 'Allowed guests must be a whole number of at least 1.',
            ]);
        }

        $data['allowed_guests'] = (int) $data['allowed_guests'];
                            $data['confirmed_guests'] = max(0, (int) ($data['confirmed_guests'] ?? 0));

                            if ($data['confirmed_guests'] > $data['allowed_guests']) {
                                $data['confirmed_guests'] = $data['allowed_guests'];
                            }

                            $cardSensitiveFields = [
                                'name',
                                'phone',
                                'card_type_id',
                                'allowed_guests',
                                'category',
                                'table_number',
                            ];

                            $originalData = $record->only($cardSensitiveFields);

                            $auditOldValues = $record->only([
                                'name',
                                'phone',
                                'email',
                                'card_type_id',
                                'allowed_guests',
                                'category',
                                'table_number',
                                'rsvp_status',
                                'confirmed_guests',
                                'card_status',
                            ]);

                            $record->update($data);
                            $record->refresh();

                            AuditLogService::updated(
                                subject: $record,
                                eventId: $record->event_id,
                                description: 'Invitee details were updated.',
                                oldValues: $auditOldValues,
                                newValues: $record->only([
                                    'name',
                                    'phone',
                                    'email',
                                    'card_type_id',
                                    'allowed_guests',
                                    'category',
                                    'table_number',
                                    'rsvp_status',
                                    'confirmed_guests',
                                    'card_status',
                                ]),
                            );

                            $shouldRegenerateCard = collect($cardSensitiveFields)
                                ->contains(fn (string $field): bool => ($originalData[$field] ?? null) != ($record->{$field} ?? null));

                            if ($shouldRegenerateCard) {
                                $this->queueAutomaticCardGeneration($record, true);
                            }

                            $this->brandedNotification()
                                ->title('eLive Card • Invitee updated: '.$record->name)
                                ->body($shouldRegenerateCard
                                    ? 'Card-related details changed, so card regeneration has started automatically.'
                                    : 'Invitee details updated. Card regeneration was not needed.')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\Action::make('open_invitee_page')
                        ->label('Open Invitee Page')
                        ->icon('heroicon-o-eye')
                        ->url(fn ($record) => route('invitee.page', $record->short_code))
                        ->openUrlInNewTab()
                        ->visible(fn ($record): bool => filled($record->short_code)),

                    Tables\Actions\Action::make('reply_whatsapp_message')
                        ->label('Reply on WhatsApp')
                        ->icon('heroicon-o-chat-bubble-left-right')
                        ->color('success')
                        ->visible(function (Invitee $record): bool {
                            $user = auth()->user();

                            return $this->canSendMessagesForOwner()
                                && $user
                                && ((method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
                                    || (method_exists($user, 'isEventAdmin') && $user->isEventAdmin()))
                                && $record->latestPersonalMessage !== null;
                        })
                        ->modalHeading(fn (Invitee $record): string => 'Reply to '.$record->name)
                        ->modalDescription('Send a personal WhatsApp reply from the admin panel. Free-form replies require an inbound message within the last 24 hours. This does not resend an invitation.')
                        ->modalSubmitActionLabel('Send Reply')
                        ->form([
                            Forms\Components\Placeholder::make('incoming_whatsapp_reply')
                                ->label('Invitee message')
                                ->content(fn (Invitee $record): string => (string) ($record->latestPersonalMessage?->message ?: 'No message')),
                            Forms\Components\Placeholder::make('incoming_whatsapp_time')
                                ->label('Received')
                                ->content(fn (Invitee $record): string => $record->latestPersonalMessage?->created_at?->format('d M Y H:i') ?? 'Unknown'),
                            Forms\Components\Textarea::make('reply')
                                ->label('Your reply')
                                ->required()
                                ->maxLength(1000)
                                ->rows(3),
                        ])
                        ->action(function (Invitee $record, array $data): void {
                            $user = auth()->user();
                            abort_unless(
                                $this->canSendMessagesForOwner()
                                    && $user
                                    && ((method_exists($user, 'isSuperAdmin') && $user->isSuperAdmin())
                                        || (method_exists($user, 'isEventAdmin') && $user->isEventAdmin()))
                                    && (int) $record->event_id === (int) $this->getOwnerRecord()->id,
                                403
                            );

                            app(\App\Services\InviteeWhatsAppReplyService::class)->send(
                                invitee: $record,
                                message: (string) ($data['reply'] ?? ''),
                                adminId: (int) $user->id,
                            );

                            $this->brandedNotification()
                                ->title('WhatsApp reply accepted')
                                ->body('WhatsApp accepted the message for sending. Delivery is not yet confirmed.')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\Action::make('send_whatsapp_invitation')
                        ->label('Send WhatsApp Invitation')
                        ->icon('heroicon-o-paper-airplane')
                        ->color('primary')
                        ->visible(fn (Invitee $record): bool => $this->canSendMessagesForOwner()
                            && $record->card_status === Invitee::CARD_STATUS_ACTIVE
                            && filled($record->short_code)
                            && filled(WhatsAppPhone::normalize((string) $record->phone))
                            && ! (bool) $record->whatsapp_in_flight
                            && ! (bool) $record->whatsapp_ever_submitted
                            && ! $this->displayHasInvitationSubmission($record, 'whatsapp')
                            && in_array($this->displayWhatsAppStatus($record), ['not_sent'], true))
                        ->modalHeading('Send WhatsApp Invitation?')
                        ->modalWidth('md')
                        ->modalSubmitActionLabel('Send WhatsApp')
                        ->modalCancelActionLabel('Cancel')
                        ->requiresConfirmation()
                        ->form([
                            Forms\Components\Placeholder::make('whatsapp_send_summary')
                                ->hiddenLabel()
                                ->content(function (Invitee $record) {
                                    $record->loadMissing('cardType');
                                    return view('filament.components.whatsapp-send-summary', [
                                        'recipient' => $record->name,
                                        'phone' => $record->phone,
                                        'cardType' => $record->cardType?->name ?? '—',
                                        'guests' => $record->allowed_guests ?? $record->cardType?->allowed_people ?? 1,
                                        'ready' => $this->generatedCardFileExists($record),
                                    ]);
                                }),
                        ])
                        ->action(function (Invitee $record): void {
                            abort_unless($this->canSendMessagesForOwner()
                                && (int) $record->event_id === (int) $this->getOwnerRecord()->id, 403);
                            $record->refresh();
                            if ($this->whatsappActionStatus($record) !== 'not_sent'
                                || ! $this->generatedCardFileExists($record)) {
                                $this->brandedNotification()->title('WhatsApp invitation not sent')
                                    ->body('Check the invitation status and generate the card first if missing.')->warning()->send();
                                return;
                            }
                            $this->processInviteeInvitation($record, 'whatsapp');
                        }),

                    Tables\Actions\Action::make('send_sms_invitation')
                        ->label('Send SMS Invitation')
                        ->icon('heroicon-o-envelope')
                        ->color('primary')
                        ->visible(fn (Invitee $record): bool => $this->canSendMessagesForOwner()
                            && filled($record->short_code)
                            && ! $this->displayHasInvitationSubmission($record, 'sms'))
                        ->modalHeading(fn (Invitee $record): string => 'Send SMS invitation to '.$record->name)
                        ->modalDescription('Sends this invitation immediately using the active SMS Invitation template. The provider response will appear after submission; accepted does not mean delivered. Already sent or pending invitations are skipped.')
                        ->modalSubmitActionLabel('Send SMS Now')
                        ->requiresConfirmation()
                        ->form([
                            Forms\Components\Placeholder::make('sms_invitation_preview')
                                ->label('Personalized SMS Preview')
                                ->content(fn (Invitee $record): \Illuminate\Support\HtmlString => new \Illuminate\Support\HtmlString(
                                    '<div style="white-space:pre-wrap;word-break:break-word;font-size:0.875rem;">'
                                    .e(app(\App\Services\InviteeInvitationService::class)->preview($record, 'sms'))
                                    .'</div>'
                                )),
                        ])
                        ->action(fn (Invitee $record) => $this->processInviteeInvitation($record, 'sms')),

                    // Show Resend instead of Send after the current phone's invitation
                    // has been submitted. Explicit confirmation authorizes an audited resend.
                    Tables\Actions\Action::make('retry_failed_whatsapp_invitation')
                        ->label('Retry Failed WhatsApp')
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->visible(fn (Invitee $record): bool => $this->canSendMessagesForOwner()
                            && $record->card_status === Invitee::CARD_STATUS_ACTIVE
                            && filled($record->short_code)
                            && filled(WhatsAppPhone::normalize((string) $record->phone))
                            && ! (bool) $record->whatsapp_in_flight
                            && ! (bool) $record->whatsapp_ever_submitted
                            && $this->displayWhatsAppStatus($record) === 'failed'
                            && $this->failedWhatsAppRetryCount([(int) $record->id]) > 0)
                        ->requiresConfirmation()
                        ->modalHeading(fn (Invitee $record): string => 'Retry WhatsApp invitation for '.$record->name.'?')
                        ->modalDescription('Retry only this invitation using the active invitation template. Pending, accepted and uncertain submissions are excluded.')
                        ->modalSubmitActionLabel('Retry WhatsApp')
                        ->action(function (Invitee $record): void {
                            abort_unless($this->canSendMessagesForOwner()
                                && (int) $record->event_id === (int) $this->getOwnerRecord()->id, 403);
                            if (! $this->generatedCardFileExists($record)) {
                                $this->brandedNotification()->title('Invitation card unavailable')
                                    ->body('Generate the invitation card before retrying WhatsApp.')->warning()->send();
                                return;
                            }
                            $result = app(\App\Services\WhatsAppFailedRetryService::class)
                                ->retry($this->getOwnerRecord(), (int) $record->id);

                            $notification = $this->brandedNotification();
                            if (isset($result['error'])) {
                                $notification->title('WhatsApp retry unavailable')->body($result['error'])->danger()->send();
                            } elseif ($result['queued'] === 1) {
                                $notification->title('WhatsApp retry queued')
                                    ->body('Only this invitee was queued. Delivery is not yet confirmed.')->success()->send();
                            } else {
                                $notification->title('WhatsApp retry not queued')
                                    ->body('The invitation is no longer eligible or the request failed. Check its current status.')->warning()->send();
                            }
                        }),

                    $this->resendInvitationAction('whatsapp'),
                    $this->resendInvitationAction('sms'),

                    Tables\Actions\Action::make('refresh_sms_delivery')
                        ->label('Refresh Delivery Status')
                        ->icon('heroicon-o-arrow-path')
                        ->color('info')
                        ->visible(fn (Invitee $record): bool => $this->canSendMessagesForOwner())
                        ->requiresConfirmation()
                        ->modalHeading('Refresh invitation delivery status')
                        ->modalDescription('Check the SMS provider when a reference exists and reload WhatsApp webhook records. No invitations will be sent.')
                        ->action(function (Invitee $record): void {
                            abort_unless($this->canSendMessagesForOwner()
                                && (int) $record->event_id === (int) $this->getOwnerRecord()->id, 403);
                            $result = $this->refreshInviteeDelivery($record);
                            $this->brandedNotification()->title('Invitation delivery status')
                                ->body('WhatsApp: '.$result['whatsapp'].' (webhook records). SMS: '.$result['sms'].'. '.$result['detail'])
                                ->color($result['verified'] ? 'success' : 'warning')->persistent()->send();
                            $this->dispatch('$refresh');
                        }),

                    Tables\Actions\Action::make('update_rsvp')
                        ->label('Update RSVP')
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->modalHeading(fn (Invitee $record): string => 'Update RSVP: '.$record->name)
                        ->modalSubmitActionLabel('Save RSVP')
                        ->fillForm(fn (Invitee $record): array => [
                            'rsvp_status' => $record->rsvp_status ?: Invitee::RSVP_PENDING,
                            'confirmed_guests' => (int) $record->confirmed_guests,
                        ])
                        ->form([
                            Forms\Components\Select::make('rsvp_status')
                                ->label('Response')
                                ->options([
                                    Invitee::RSVP_PENDING => 'Pending',
                                    Invitee::RSVP_ATTENDING => 'Attending',
                                    Invitee::RSVP_NOT_ATTENDING => 'Not Attending',
                                    Invitee::RSVP_MAYBE => 'Maybe',
                                ])
                                ->required()
                                ->live(),
                            Forms\Components\TextInput::make('confirmed_guests')
                                ->label('Confirmed Guests')
                                ->numeric()
                                ->minValue(0)
                                ->helperText('For Attending, enter the number of confirmed guests; limited by the invitation allowance.')
                                ->visible(fn (Forms\Get $get): bool => $get('rsvp_status') === Invitee::RSVP_ATTENDING),
                        ])
                        ->action(function (Invitee $record, array $data): void {
                            abort_unless($this->canManageInviteesForOwner(), 403);
                            $status = (string) $data['rsvp_status'];
                            $allowed = max(1, (int) $record->allowed_guests);
                            $guests = $status === Invitee::RSVP_ATTENDING
                                ? max(1, min($allowed, (int) ($data['confirmed_guests'] ?? 1)))
                                : 0;
                            $previous = $record->only(['rsvp_status', 'rsvp_confirmed_at', 'confirmed_guests']);
                            $record->update([
                                'rsvp_status' => $status,
                                'rsvp_confirmed_at' => $status === Invitee::RSVP_PENDING ? null : now(),
                                'confirmed_guests' => $guests,
                            ]);

                            AuditLogService::updated(
                                subject: $record,
                                eventId: $record->event_id,
                                description: 'Invitee RSVP was updated.',
                                oldValues: $previous,
                                newValues: $record->only(['rsvp_status', 'rsvp_confirmed_at', 'confirmed_guests']),
                            );

                            $this->brandedNotification()
                                ->title('eLive Card • RSVP updated: '.$record->name)
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\Action::make('cancel_invitee')
                        ->label('Cancel Invitee')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->icon('heroicon-o-no-symbol')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Cancel Invitee')
                        ->modalDescription('This keeps the invitee record but blocks the card from being used.')
                        ->action(function (Invitee $record): void {
                            $oldValues = $record->only(['card_status']);

                            $record->update([
                                'card_status' => Invitee::CARD_STATUS_CANCELLED,
                            ]);

                            AuditLogService::updated(
                                subject: $record,
                                eventId: $record->event_id,
                                description: 'Invitee card was cancelled.',
                                oldValues: $oldValues,
                                newValues: $record->only(['card_status']),
                            );

                            $this->brandedNotification()
                                ->title('eLive Card • Invitee cancelled successfully')
                                ->success()
                                ->send();
                        }),
                ])
                    ->label('Manage invitee')
                    ->dropdownWidth(\Filament\Support\Enums\MaxWidth::Medium)
                    ->dropdownMaxHeight('min(70dvh, 32rem)')
                    ->icon('heroicon-m-ellipsis-horizontal')
                    ->color('primary')
                    ->iconButton()
                    ->tooltip('Manage invitee'),

                // Less-used actions stay available without cluttering the main menu.
                Tables\Actions\ActionGroup::make([
                    Tables\Actions\Action::make('advanced_card_section')
                        ->label('CARDS & DETAILS')
                        ->disabled()
                        ->color('gray'),

                    Tables\Actions\ViewAction::make()
                        ->label('View')
                        ->icon('heroicon-o-eye')
                        ->modalHeading(fn ($record): string => 'View Invitee: ' . $record->name),

                    Tables\Actions\Action::make('generate_card')
                        ->label('Generate / Regenerate Card')
                        ->visible(fn (): bool => $this->canGenerateCardsForOwner())
                        ->icon('heroicon-o-photo')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Generate or regenerate invitation card')
                        ->modalDescription('This will generate the personalized card in the background.')
                        ->action(function (Invitee $record): void {
                            if ($record->latestGeneratedCard?->status === GeneratedCard::STATUS_GENERATING) {
                                $this->brandedNotification()
                                    ->title('eLive Card • Card is already generating: '.$record->name)
                                    ->warning()
                                    ->send();

                                return;
                            }

                            $this->queueAutomaticCardGeneration($record, true);

                            AuditLogService::record(
                                action: 'invitee.card_generation_queued',
                                subject: $record,
                                eventId: $record->event_id,
                                description: 'Invitation card generation or regeneration was queued.',
                                metadata: [
                                    'force_regenerate' => true,
                                ],
                            );

                            $this->brandedNotification()
                                ->title('eLive Card • Card generation started: '.$record->name)
                                ->body('Click Refresh Status after a few seconds to update the Card Gen column from Generating to Generated.')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\Action::make('view_generated_card')
                        ->label('View Generated Card')
                        ->icon('heroicon-o-photo')
                        ->color('info')
                        ->url(fn (Invitee $record): ?string => $record->generated_card_url)
                        ->openUrlInNewTab()
                        ->visible(fn (Invitee $record): bool => filled($record->generated_card_url)),

                    Tables\Actions\Action::make('retry_failed_card')
                        ->label('Retry Failed Card')
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->visible(fn (Invitee $record): bool => $this->canGenerateCardsForOwner() && $record->latestGeneratedCard?->status === GeneratedCard::STATUS_FAILED)
                        ->action(function (Invitee $record): void {
                            $this->queueAutomaticCardGeneration($record, true);

                            AuditLogService::record(
                                action: 'invitee.card_generation_retried',
                                subject: $record,
                                eventId: $record->event_id,
                                description: 'Failed invitation card generation was retried.',
                            );

                            $this->brandedNotification()
                                ->title('eLive Card • Card generation restarted: '.$record->name)
                                ->body('Click Refresh Status after a few seconds to update the Card Gen column.')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\Action::make('show_private_link')
                        ->label('Show Private Link')
                        ->icon('heroicon-o-link')
                        ->action(function ($record) {
                            $this->brandedNotification()
                                ->title('eLive Card • Private link: '.$record->name)
                                ->body(route('invitee.page', $record->short_code))
                                ->success()
                                ->persistent()
                                ->send();
                        })
                        ->visible(fn ($record): bool => filled($record->short_code)),



                    Tables\Actions\Action::make('uncheck_invitee')
                        ->label('Uncheck Invitee')
                        ->icon('heroicon-o-arrow-uturn-left')
                        ->color('danger')
                        ->visible(fn (Invitee $record): bool => $this->canManageInviteesForOwner() && (int) $record->checked_in_count > 0)
                        ->requiresConfirmation()
                        ->modalHeading('Uncheck Invitee')
                        ->modalDescription(fn (Invitee $record): string => 'Reverse all '.(int) $record->checked_in_count.' admitted guest(s) for '.$record->name.'. Original scan records are retained as cancelled. RSVP and invitation details are unchanged.')
                        ->modalSubmitActionLabel('Uncheck Invitee')
                        ->fillForm(fn (Invitee $record): array => [
                            'expected_count' => (int) $record->checked_in_count,
                            'expected_latest_id' => (int) \App\Models\CheckIn::query()->where('event_id', $record->event_id)
                                ->where('invitee_id', $record->id)->whereIn('status', ['success', 'checked_in', 'valid', 'partial'])->max('id'),
                        ])
                        ->form([
                            Forms\Components\Hidden::make('expected_count'),
                            Forms\Components\Hidden::make('expected_latest_id'),
                        ])
                        ->action(function (Invitee $record, array $data): void {
                            abort_unless($this->canManageInviteesForOwner(), 403);
                            $result = app(\App\Services\CheckInService::class)->uncheckInvitee(
                                (int) $this->getOwnerRecord()->getKey(), (int) $record->id, auth()->user(),
                                (int) ($data['expected_count'] ?? 0), (int) ($data['expected_latest_id'] ?? 0), 'Administrative reversal',
                            );
                            $this->brandedNotification()
                                ->title($result['success'] ? 'Invitee unchecked' : 'Unable to uncheck invitee')
                                ->body($result['message'])
                                ->color($result['success'] ? 'success' : 'warning')
                                ->send();
                        }),

                    Tables\Actions\Action::make('advanced_rsvp_section')
                        ->label('ADVANCED RSVP')
                        ->disabled()
                        ->color('gray'),

                    Tables\Actions\Action::make('mark_attending')
                        ->label('Mark Attending')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function (Invitee $record): void {
                            $oldValues = $record->only([
                                'rsvp_status',
                                'rsvp_confirmed_at',
                                'confirmed_guests',
                            ]);

                            $record->update([
                                'rsvp_status' => Invitee::RSVP_ATTENDING,
                                'rsvp_confirmed_at' => now(),
                                'confirmed_guests' => max(1, (int) ($record->confirmed_guests ?: 1)),
                            ]);

                            AuditLogService::updated(
                                subject: $record,
                                eventId: $record->event_id,
                                description: 'Invitee RSVP was marked as attending.',
                                oldValues: $oldValues,
                                newValues: $record->only([
                                    'rsvp_status',
                                    'rsvp_confirmed_at',
                                    'confirmed_guests',
                                ]),
                            );

                            $this->brandedNotification()
                                ->title('eLive Card • Invitee marked as attending')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\Action::make('mark_not_attending')
                        ->label('Mark Not Attending')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(function (Invitee $record): void {
                            $oldValues = $record->only([
                                'rsvp_status',
                                'rsvp_confirmed_at',
                                'confirmed_guests',
                            ]);

                            $record->update([
                                'rsvp_status' => Invitee::RSVP_NOT_ATTENDING,
                                'rsvp_confirmed_at' => now(),
                                'confirmed_guests' => 0,
                            ]);

                            AuditLogService::updated(
                                subject: $record,
                                eventId: $record->event_id,
                                description: 'Invitee RSVP was marked as not attending.',
                                oldValues: $oldValues,
                                newValues: $record->only([
                                    'rsvp_status',
                                    'rsvp_confirmed_at',
                                    'confirmed_guests',
                                ]),
                            );

                            $this->brandedNotification()
                                ->title('eLive Card • Invitee marked as not attending')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\Action::make('reset_rsvp')
                        ->label('Reset RSVP')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function (Invitee $record): void {
                            $oldValues = $record->only([
                                'rsvp_status',
                                'rsvp_confirmed_at',
                                'confirmed_guests',
                            ]);

                            $record->update([
                                'rsvp_status' => Invitee::RSVP_PENDING,
                                'rsvp_confirmed_at' => null,
                                'confirmed_guests' => 0,
                            ]);

                            AuditLogService::updated(
                                subject: $record,
                                eventId: $record->event_id,
                                description: 'Invitee RSVP was reset to pending.',
                                oldValues: $oldValues,
                                newValues: $record->only([
                                    'rsvp_status',
                                    'rsvp_confirmed_at',
                                    'confirmed_guests',
                                ]),
                            );

                            $this->brandedNotification()
                                ->title('eLive Card • RSVP reset to pending')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\Action::make('advanced_delete_section')
                        ->label('DELETE')
                        ->disabled()
                        ->color('gray'),

                    Tables\Actions\Action::make('delete_invitee')
                        ->label('Delete Invitee')
                        ->visible(fn (): bool => $this->canDeleteInviteesForOwner())
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Delete Invitee')
                        ->modalDescription('Use this only for test invitees. For real invitees, use Cancel Invitee instead.')
                        ->action(function (Invitee $record): void {
                            try {
                                AuditLogService::deleted(
                                    subject: $record,
                                    eventId: $record->event_id,
                                    description: 'Invitee was deleted.',
                                    metadata: [
                                        'serial_number' => $record->serial_number,
                                        'phone' => $record->phone,
                                    ],
                                );

                                $record->delete();

                                $this->brandedNotification()
                                    ->title('eLive Card • Invitee deleted successfully')
                                    ->success()
                                    ->send();
                            } catch (Throwable $e) {
                                $this->brandedNotification()
                                    ->title('eLive Card • Invitee could not be deleted')
                                    ->body('This invitee may already have related records such as SMS logs, generated cards, RSVP, or check-in records. Use Cancel Invitee instead.')
                                    ->danger()
                                    ->persistent()
                                    ->send();
                            }
                        }),
                ])
                    ->label('More invitee actions')
                    ->dropdownWidth(\Filament\Support\Enums\MaxWidth::Medium)
                    ->dropdownMaxHeight('min(70dvh, 32rem)')
                    ->icon('heroicon-o-cog-6-tooth')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('More invitee actions'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('compose_selected_reminder')
                        ->label('Reminder SMS')->icon('heroicon-o-bell')
                        ->visible(fn (): bool => $this->canComposeInviteeSms())
                        ->form(fn (): array => $this->inviteeScheduledSmsFields(false, false))
                        ->modalSubmitActionLabel(fn (): string => \App\Filament\Support\ScheduledSmsResendFields::submitLabel(($this->mountedTableBulkActionData ?? [])))
                        ->action(fn (Collection $records, array $data) => $this->saveInviteeScheduledSms($data, false, $records->modelKeys())),

                    Tables\Actions\BulkAction::make('compose_selected_thank_you')
                        ->label('Thank You SMS')->icon('heroicon-o-heart')
                        ->visible(fn (): bool => $this->canComposeInviteeSms())
                        ->form(fn (): array => $this->inviteeScheduledSmsFields(true, false))
                        ->modalSubmitActionLabel(fn (): string => \App\Filament\Support\ScheduledSmsResendFields::submitLabel(($this->mountedTableBulkActionData ?? [])))
                        ->action(fn (Collection $records, array $data) => $this->saveInviteeScheduledSms($data, true, $records->modelKeys())),

                    Tables\Actions\BulkAction::make('send_selected_whatsapp_invitations')
                        ->label('Send WhatsApp')
                        ->icon('heroicon-o-chat-bubble-left-right')
                        ->color('success')
                        ->visible(fn (): bool => $this->canSendMessagesForOwner())
                        ->modalHeading('Send WhatsApp invitations to selected invitees')
                        ->modalSubmitActionLabel('Confirm & Send')
                        ->modalWidth('md')
                        ->modalDescription(fn (): string => $this->selectedMessagingConfirmation('whatsapp', false))
                        ->modalSubmitActionLabel('Send Unsent Invitations')
                        ->modalCancelActionLabel('Cancel')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(fn (Collection $records) => $this->processSelectedInvitations($records, 'whatsapp')),

                    Tables\Actions\BulkAction::make('resend_selected_whatsapp_invitations')
                        ->label('Resend WhatsApp')
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->visible(fn (): bool => $this->canSendMessagesForOwner())
                        ->modalHeading('Resend WhatsApp Invitations?')
                        ->modalWidth('md')
                        ->modalDescription(fn (): string => $this->selectedMessagingConfirmation('whatsapp', true))
                        ->modalSubmitActionLabel('Resend Selected')
                        ->modalCancelActionLabel('Cancel')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            abort_unless($this->canSendMessagesForOwner(), 403);
                            $event = $this->getOwnerRecord();
                            $counts = ['queued' => 0, 'skipped' => 0, 'failed' => 0];
                            $service = app(\App\Services\WhatsAppSelectedResendService::class);
                            foreach ($records as $record) {
                                if (! $record instanceof Invitee || (int) $record->event_id !== (int) $event->id
                                    || ! $this->generatedCardFileExists($record)) {
                                    $counts['skipped']++;
                                    continue;
                                }
                                $result = $service->queue($event, $record, 'Selected WhatsApp resend confirmed by administrator.');
                                $counts[$result]++;
                            }
                            $this->brandedNotification()->title('WhatsApp resend requests processed')
                                ->body("Queued: {$counts['queued']}. Skipped: {$counts['skipped']}. Failed: {$counts['failed']}. Queue acceptance does not confirm delivery.")
                                ->color($counts['failed'] > 0 ? 'warning' : 'success')->persistent()->send();
                            $this->dispatch('$refresh');
                        }),

                    Tables\Actions\BulkAction::make('retry_failed_selected_whatsapp')
                        ->label('Retry Failed WhatsApp')
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->visible(fn (): bool => $this->canSendMessagesForOwner())
                        ->requiresConfirmation()
                        ->modalHeading('Retry selected failed WhatsApp invitations')
                        ->modalDescription(fn (): string => $this->getSelectedTableRecords()->count().' selected; '.$this->selectedFailedWhatsAppRetryCount().' eligible for retry. Eligibility is checked again before queueing. Additional charges may apply.')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            abort_unless($this->canSendMessagesForOwner(), 403);
                            $event = $this->getOwnerRecord();
                            $counts = ['queued' => 0, 'skipped' => 0, 'failed' => 0];
                            $service = app(\App\Services\WhatsAppFailedRetryService::class);
                            foreach ($records as $record) {
                                if (! $record instanceof Invitee || (int) $record->event_id !== (int) $event->id
                                    || ! $this->generatedCardFileExists($record)) {
                                    $counts['skipped']++;
                                    continue;
                                }
                                $result = $service->retry($event, (int) $record->id);
                                if (isset($result['error']) || $result['failed'] > 0) {
                                    $counts['failed']++;
                                } elseif ($result['queued'] === 1) {
                                    $counts['queued']++;
                                } else {
                                    $counts['skipped']++;
                                }
                            }
                            $this->brandedNotification()->title('WhatsApp retries processed')
                                ->body("Queued: {$counts['queued']}. Skipped: {$counts['skipped']}. Failed: {$counts['failed']}.")
                                ->color($counts['failed'] > 0 || $counts['queued'] === 0 ? 'warning' : 'success')->persistent()->send();
                            $this->dispatch('$refresh');
                        }),

                    Tables\Actions\BulkAction::make('send_selected_sms_invitations')
                        ->label('Send SMS')
                        ->icon('heroicon-o-envelope')
                        ->color('primary')
                        ->visible(fn (): bool => $this->canSendMessagesForOwner())
                        ->modalHeading('Send SMS invitations to selected invitees')
                        ->modalDescription(fn (): string => $this->selectedMessagingConfirmation('sms', false))
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(fn (Collection $records) => $this->processSelectedInvitations($records, 'sms')),

                    Tables\Actions\BulkAction::make('resend_selected_sms_invitations')
                        ->label('Resend SMS')
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->visible(fn (): bool => $this->canSendMessagesForOwner())
                        ->modalHeading('Resend SMS Invitations')
                        ->modalDescription(fn (): string => $this->selectedMessagingConfirmation('sms', true))
                        ->modalSubmitActionLabel('Resend Selected SMS')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            abort_unless($this->canSendMessagesForOwner(), 403);
                            $event = $this->getOwnerRecord();
                            $counts = ['queued' => 0, 'skipped' => 0, 'failed' => 0];
                            $sender = app(\App\Services\InviteeInvitationService::class);
                            foreach ($records as $record) {
                                if (! $record instanceof Invitee || (int) $record->event_id !== (int) $event->id
                                    || ! $this->displayHasInvitationSubmission($record, 'sms')) {
                                    $counts['skipped']++;
                                    continue;
                                }
                                try {
                                    $result = $sender->forceResendSms($event, $record, 'Selected SMS resend confirmed by administrator.');
                                    $status = $result['status'] ?? 'failed';
                                    $counts[array_key_exists($status, $counts) ? $status : 'failed']++;
                                } catch (Throwable $error) {
                                    report($error);
                                    $counts['failed']++;
                                }
                            }
                            $this->brandedNotification()->title('SMS resend requests processed')
                                ->body("Queued: {$counts['queued']}. Skipped: {$counts['skipped']}. Failed: {$counts['failed']}. Queue acceptance does not confirm delivery.")
                                ->color($counts['failed'] > 0 ? 'warning' : 'success')->persistent()->send();
                            $this->dispatch('$refresh');
                        }),
                    Tables\Actions\BulkAction::make('refresh_selected_delivery')
                        ->label('Refresh Delivery Status')
                        ->icon('heroicon-o-arrow-path')
                        ->color('info')
                        ->visible(fn (): bool => $this->canSendMessagesForOwner())
                        ->requiresConfirmation()
                        ->modalDescription('Reload WhatsApp webhook records and check available SMS provider references for selected invitees only. No messages will be sent.')
                        ->action(function (Collection $records): void {
                            abort_unless($this->canSendMessagesForOwner(), 403);
                            $checked = $verified = $unverified = $failed = 0;
                            foreach ($records as $record) {
                                if (! $record instanceof Invitee || (int) $record->event_id !== (int) $this->getOwnerRecord()->id) {
                                    continue;
                                }
                                try {
                                    $result = $this->refreshInviteeDelivery($record);
                                    $checked++;
                                    if ($result['verified']) {
                                        $verified++;
                                    } else {
                                        $unverified++;
                                    }
                                } catch (Throwable $error) {
                                    report($error);
                                    $failed++;
                                }
                            }
                            $this->brandedNotification()->title('Delivery status refresh completed')
                                ->body("Checked: {$checked}. SMS reports verified: {$verified}. SMS reports unavailable: {$unverified}. Errors: {$failed}. WhatsApp reflects recorded webhooks.")
                                ->color($unverified || $failed ? 'warning' : 'success')->persistent()->send();
                            $this->dispatch('$refresh');
                        }),
                ])->label('Messaging')->icon('heroicon-o-chat-bubble-left-right')->button()->color('gray')->dropdownWidth('xs'),

                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('generate_missing_selected_cards')
                        ->label('Generate Missing Cards')
                        ->visible(fn (): bool => $this->canGenerateCardsForOwner())
                        ->icon('heroicon-o-sparkles')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Generate missing cards for selected invitees')
                        ->modalDescription('This will queue only selected invitees whose cards are missing or failed. Already generated, sent, or currently generating cards will be skipped.')
                        ->modalSubmitActionLabel('Generate Missing Selected')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $queued = 0;
                            $skippedGenerated = 0;
                            $skippedGenerating = 0;
                            $failed = 0;

                            foreach ($records as $record) {
                                try {
                                    if (! $record instanceof Invitee) {
                                        continue;
                                    }

                                    if ($this->isInviteeCardGenerating($record)) {
                                        $skippedGenerating++;
                                        continue;
                                    }

                                    if ($this->inviteeHasUsableGeneratedCard($record)) {
                                        $skippedGenerated++;
                                        continue;
                                    }

                                    $this->prepareGeneratedCardForQueue($record);
                                    GenerateInviteeCardJob::dispatch($record->id);
                                    $queued++;
                                } catch (Throwable $e) {
                                    $failed++;
                                }
                            }

                            AuditLogService::system(
                                action: 'selected_cards_generate_missing',
                                description: 'Missing cards for selected invitees were processed.',
                                eventId: $this->getOwnerRecord()->id,
                                metadata: [
                                    'queued' => $queued,
                                    'already_generated' => $skippedGenerated,
                                    'already_generating' => $skippedGenerating,
                                    'failed' => $failed,
                                ],
                            );

                            $this->brandedNotification()
                                ->title('eLive Card • ' . ($queued > 0 ? 'Missing selected cards queued' : 'No missing selected cards'))
                                ->body("Queued: {$queued}. Already generated/sent: {$skippedGenerated}. Already generating: {$skippedGenerating}. Failed: {$failed}.")
                                ->color($failed > 0 ? 'warning' : ($queued > 0 ? 'success' : 'info'))
                                ->persistent()
                                ->send();
                        }),

                    Tables\Actions\BulkAction::make('regenerate_selected_cards')
                        ->label('Regenerate Cards')
                        ->visible(fn (): bool => $this->canGenerateCardsForOwner())
                        ->icon('heroicon-o-photo')
                        ->color('success')
                        ->requiresConfirmation()
                        ->modalHeading('Regenerate selected invitation cards')
                        ->modalDescription('This will replace/rebuild cards for the selected invitees. Use this only after editing names, card type, table number, or template positions.')
                        ->modalSubmitActionLabel('Regenerate Selected Cards')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $queued = 0;
                            $skippedGenerating = 0;
                            $failed = 0;

                            foreach ($records as $record) {
                                try {
                                    if (! $record instanceof Invitee) {
                                        continue;
                                    }

                                    if ($this->isInviteeCardGenerating($record)) {
                                        $skippedGenerating++;
                                        continue;
                                    }

                                    $this->prepareGeneratedCardForQueue($record);
                                    GenerateInviteeCardJob::dispatch($record->id);
                                    $queued++;
                                } catch (Throwable $e) {
                                    $failed++;
                                }
                            }

                            AuditLogService::system(
                                action: 'selected_cards_regenerated',
                                description: 'Selected invitation cards were queued for regeneration.',
                                eventId: $this->getOwnerRecord()->id,
                                metadata: [
                                    'queued' => $queued,
                                    'already_generating' => $skippedGenerating,
                                    'failed' => $failed,
                                ],
                            );

                            $this->brandedNotification()
                                ->title('eLive Card • Selected card regeneration started')
                                ->body("Queued: {$queued}. Already generating: {$skippedGenerating}. Failed: {$failed}.")
                                ->color($failed > 0 ? 'warning' : 'success')
                                ->persistent()
                                ->send();
                        }),

                    Tables\Actions\BulkAction::make('regenerate_missing_qr_codes')
                        ->label('Generate Missing QR')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->icon('heroicon-o-qr-code')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Regenerate missing QR codes')
                        ->modalDescription('This will regenerate QR code images only for selected invitees whose QR image file is missing from storage. Existing QR images will be skipped.')
                        ->modalSubmitActionLabel('Regenerate QR Codes')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $regenerated = 0;
                            $skipped = 0;
                            $failed = 0;

                            foreach ($records as $record) {
                                try {
                                    if (! $record instanceof Invitee) {
                                        $skipped++;
                                        continue;
                                    }

                                    $qrPath = $record->qr_code_path ?: $record->qr_code;

                                    if (filled($qrPath) && Storage::disk('public')->exists($qrPath)) {
                                        $skipped++;
                                        continue;
                                    }

                                    $this->ensureInviteeQrCode($record);

                                    $record->refresh();

                                    $newQrPath = $record->qr_code_path ?: $record->qr_code;

                                    if (filled($newQrPath) && Storage::disk('public')->exists($newQrPath)) {
                                        $regenerated++;
                                    } else {
                                        $failed++;
                                    }
                                } catch (Throwable $e) {
                                    $failed++;
                                }
                            }

                            AuditLogService::system(
                                action: 'invitee_qr_regeneration',
                                description: 'Selected invitee QR code regeneration was processed.',
                                eventId: $this->getOwnerRecord()->id,
                                metadata: [
                                    'regenerated' => $regenerated,
                                    'skipped' => $skipped,
                                    'failed' => $failed,
                                ],
                            );

                            $this->brandedNotification()
                                ->title('eLive Card • QR regeneration completed')
                                ->body("Regenerated: {$regenerated}. Skipped: {$skipped}. Failed: {$failed}.")
                                ->color($failed > 0 ? 'warning' : 'success')
                                ->persistent()
                                ->send();
                        }),
                ])->label('Cards')->icon('heroicon-o-credit-card')->button()->color('gray')->dropdownWidth('xs'),

                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('mark_selected_attending')
                        ->label('Mark Attending')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->icon('heroicon-o-check-circle')
                        ->color('success')
                        ->requiresConfirmation()
                        ->action(function ($records) {
                            $records->each(function (Invitee $record): void {
                                $oldValues = $record->only([
                                    'rsvp_status',
                                    'rsvp_confirmed_at',
                                    'confirmed_guests',
                                ]);

                                $record->update([
                                    'rsvp_status' => Invitee::RSVP_ATTENDING,
                                    'rsvp_confirmed_at' => now(),
                                    'confirmed_guests' => max(1, (int) ($record->confirmed_guests ?: 1)),
                                ]);

                                AuditLogService::updated(
                                    subject: $record,
                                    eventId: $record->event_id,
                                    description: 'Invitee RSVP was marked as attending in bulk.',
                                    oldValues: $oldValues,
                                    newValues: $record->only([
                                        'rsvp_status',
                                        'rsvp_confirmed_at',
                                        'confirmed_guests',
                                    ]),
                                    metadata: ['bulk_action' => true],
                                );
                            });

                            $this->brandedNotification()
                                ->title('eLive Card • Selected invitees marked as attending')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\BulkAction::make('mark_selected_not_attending')
                        ->label('Mark Not Attending')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->icon('heroicon-o-x-circle')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalDescription('Mark selected invitees as not attending and reset confirmed guests to zero. Checked-in invitees will be skipped.')
                        ->action(function (Collection $records): void {
                            abort_unless($this->canManageInviteesForOwner(), 403);
                            $updated = $skipped = 0;
                            foreach ($records as $record) {
                                if (! $record instanceof Invitee || (int) $record->event_id !== (int) $this->getOwnerRecord()->id) {
                                    $skipped++;
                                    continue;
                                }
                                $changed = DB::transaction(function () use ($record): bool {
                                    $current = Invitee::query()->whereKey($record->id)
                                        ->where('event_id', $this->getOwnerRecord()->id)->lockForUpdate()->first();
                                    if (! $current || $current->checked_in_at || (int) $current->checked_in_count > 0) {
                                        return false;
                                    }
                                    $fields = ['rsvp_status', 'rsvp_confirmed_at', 'confirmed_guests'];
                                    $old = $current->only($fields);
                                    $current->update([
                                        'rsvp_status' => Invitee::RSVP_NOT_ATTENDING,
                                        'rsvp_confirmed_at' => now(),
                                        'confirmed_guests' => 0,
                                    ]);
                                    AuditLogService::updated(subject: $current, eventId: $current->event_id,
                                        description: 'Invitee RSVP marked as not attending in bulk.',
                                        oldValues: $old, newValues: $current->only($fields),
                                        metadata: ['bulk_action' => true]);
                                    return true;
                                });
                                if ($changed) {
                                    $updated++;
                                } else {
                                    $skipped++;
                                }
                            }
                            $this->brandedNotification()->title('RSVP updated')
                                ->body("Not attending: {$updated}. Skipped: {$skipped}.")
                                ->color($skipped ? 'warning' : 'success')->send();
                            $this->dispatch('$refresh');
                        }),

                    Tables\Actions\BulkAction::make('reset_selected_rsvp')
                        ->label('Reset RSVP')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function ($records) {
                            $records->each(function (Invitee $record): void {
                                $oldValues = $record->only([
                                    'rsvp_status',
                                    'rsvp_confirmed_at',
                                    'confirmed_guests',
                                ]);

                                $record->update([
                                    'rsvp_status' => Invitee::RSVP_PENDING,
                                    'rsvp_confirmed_at' => null,
                                    'confirmed_guests' => 0,
                                ]);

                                AuditLogService::updated(
                                    subject: $record,
                                    eventId: $record->event_id,
                                    description: 'Invitee RSVP was reset in bulk.',
                                    oldValues: $oldValues,
                                    newValues: $record->only([
                                        'rsvp_status',
                                        'rsvp_confirmed_at',
                                        'confirmed_guests',
                                    ]),
                                    metadata: ['bulk_action' => true],
                                );
                            });

                            $this->brandedNotification()
                                ->title('eLive Card • Selected RSVP records reset')
                                ->success()
                                ->send();
                        }),
                ])->label('RSVP')->icon('heroicon-o-users')->button()->color('gray')->dropdownWidth('xs'),

                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\BulkAction::make('export_selected_invitees')
                        ->label('Export Selected Invitees')
                        ->icon('heroicon-o-arrow-down-tray')
                        ->visible(fn (): bool => $this->canViewReportsForOwner())
                        ->action(function (Collection $records) {
                            abort_unless($this->canViewReportsForOwner(), 403);
                            $event = $this->getOwnerRecord();
                            $ids = $records->filter(fn ($record): bool => $record instanceof Invitee
                                && (int) $record->event_id === (int) $event->id)->modelKeys();
                            AuditLogService::system(action: 'selected_invitees_exported',
                                description: 'Selected invitee records exported.',
                                eventId: $event->id, metadata: ['count' => count($ids), 'format' => 'xlsx']);
                            return Excel::download(new EventInviteesExport((int) $event->id, $ids),
                                'event-'.$event->id.'-selected-invitees.xlsx');
                        }),

                    Tables\Actions\BulkAction::make('health_check_selected_invitees')
                        ->label('Health Check')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->icon('heroicon-o-shield-check')
                        ->color('info')
                        ->requiresConfirmation()
                        ->modalHeading('Run invitee health check')
                        ->modalDescription('This will check selected invitees for missing QR images, missing generated cards, missing private links, invalid phone numbers, and inactive card status.')
                        ->modalSubmitActionLabel('Run Health Check')
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $total = $records->count();
                            $healthy = 0;
                            $withIssues = 0;

                            $qrMissing = 0;
                            $cardMissing = 0;
                            $linkMissing = 0;
                            $invalidPhone = 0;
                            $inactiveCards = 0;

                            $pendingRsvp = 0;
                            $attendingRsvp = 0;
                            $notAttendingRsvp = 0;

                            $issueLines = [];

                            foreach ($records as $record) {
                                if (! $record instanceof Invitee) {
                                    continue;
                                }

                                $record->loadMissing(['latestGeneratedCard', 'cardType', 'event']);

                                $issues = [];

                                if (! $this->inviteeQrExists($record)) {
                                    $qrMissing++;
                                    $issues[] = 'QR missing';
                                }

                                if (! $this->generatedCardFileExists($record)) {
                                    $cardMissing++;
                                    $issues[] = 'card missing';
                                }

                                if (blank($record->short_code)) {
                                    $linkMissing++;
                                    $issues[] = 'private link missing';
                                }

                                if (blank(WhatsAppPhone::normalize($record->phone))) {
                                    $invalidPhone++;
                                    $issues[] = 'invalid phone';
                                }

                                if ($record->card_status !== Invitee::CARD_STATUS_ACTIVE) {
                                    $inactiveCards++;
                                    $issues[] = 'card not active';
                                }

                                match ($record->rsvp_status) {
                                    Invitee::RSVP_ATTENDING => $attendingRsvp++,
                                    Invitee::RSVP_NOT_ATTENDING => $notAttendingRsvp++,
                                    default => $pendingRsvp++,
                                };

                                if (empty($issues)) {
                                    $healthy++;
                                    continue;
                                }

                                $withIssues++;

                                if (count($issueLines) < 8) {
                                    $issueLines[] = ($record->name ?: 'Invitee #' . $record->id) . ': ' . implode(', ', $issues);
                                }
                            }

                            $body = "Checked: {$total}. Healthy: {$healthy}. With issues: {$withIssues}.\n"
                                . "QR missing: {$qrMissing}. Card missing: {$cardMissing}. Private link missing: {$linkMissing}. Invalid phone: {$invalidPhone}. Inactive cards: {$inactiveCards}.\n"
                                . "RSVP — Pending/Maybe: {$pendingRsvp}. Attending: {$attendingRsvp}. Not attending: {$notAttendingRsvp}.";

                            if (! empty($issueLines)) {
                                $body .= "\n\nFirst issues:\n" . implode("\n", $issueLines);

                                if ($withIssues > count($issueLines)) {
                                    $remaining = $withIssues - count($issueLines);
                                    $body .= "\n...and {$remaining} more.";
                                }
                            }

                            $this->brandedNotification()
                                ->title('eLive Card • ' . ($withIssues > 0 ? 'Invitee health check completed with issues' : 'Invitee health check passed'))
                                ->body($body)
                                ->color($withIssues > 0 ? 'warning' : 'success')
                                ->persistent()
                                ->send();
                        }),

                    Tables\Actions\BulkAction::make('mark_generated_cards_as_sent')
                        ->label('Mark Cards as Sent')
                        ->visible(fn (): bool => $this->canGenerateCardsForOwner())
                        ->icon('heroicon-o-paper-airplane')
                        ->color('info')
                        ->requiresConfirmation()
                        ->deselectRecordsAfterCompletion()
                        ->action(function (Collection $records): void {
                            $marked = 0;
                            $skipped = 0;

                            foreach ($records as $record) {
                                if (! $record->latestGeneratedCard) {
                                    $skipped++;
                                    continue;
                                }

                                $record->latestGeneratedCard->markAsSent();
                                $marked++;
                            }

                            AuditLogService::system(
                                action: 'generated_cards_marked_sent',
                                description: 'Generated cards were marked as sent.',
                                eventId: $this->getOwnerRecord()->id,
                                metadata: [
                                    'marked' => $marked,
                                    'skipped' => $skipped,
                                ],
                            );

                            $this->brandedNotification()
                                ->title('eLive Card • Cards marked as sent')
                                ->body($marked . ' card(s) marked as sent. ' . $skipped . ' skipped because they have no generated card.')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\BulkAction::make('cancel_selected_invitees')
                        ->label('Cancel Invitees')
                        ->visible(fn (): bool => $this->canManageInviteesForOwner())
                        ->icon('heroicon-o-no-symbol')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->action(function ($records) {
                            $records->each(function (Invitee $record): void {
                                $oldValues = $record->only(['card_status']);

                                $record->update([
                                    'card_status' => Invitee::CARD_STATUS_CANCELLED,
                                ]);

                                AuditLogService::updated(
                                    subject: $record,
                                    eventId: $record->event_id,
                                    description: 'Invitee was cancelled in bulk.',
                                    oldValues: $oldValues,
                                    newValues: $record->only(['card_status']),
                                    metadata: ['bulk_action' => true],
                                );
                            });

                            $this->brandedNotification()
                                ->title('eLive Card • Selected invitees cancelled successfully')
                                ->success()
                                ->send();
                        }),

                    Tables\Actions\BulkAction::make('delete_selected_invitees')
                        ->label('Delete Invitees')
                        ->visible(fn (): bool => $this->canDeleteInviteesForOwner())
                        ->icon('heroicon-o-trash')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->action(function ($records) {
                            $deleted = 0;
                            $failed = 0;

                            foreach ($records as $record) {
                                try {
                                    AuditLogService::deleted(
                                        subject: $record,
                                        eventId: $record->event_id,
                                        description: 'Invitee was deleted in bulk.',
                                        metadata: [
                                            'bulk_action' => true,
                                            'serial_number' => $record->serial_number,
                                            'phone' => $record->phone,
                                        ],
                                    );

                                    $record->delete();
                                    $deleted++;
                                } catch (Throwable $e) {
                                    $failed++;
                                }
                            }

                            $this->brandedNotification()
                                ->title('eLive Card • Bulk delete completed')
                                ->body("Deleted: {$deleted}. Failed: {$failed}. If some failed, use Cancel Selected Invitees.")
                                ->success()
                                ->persistent()
                                ->send();
                        }),
                ])->label('More')->icon('heroicon-o-ellipsis-horizontal')->button()->color('gray')->dropdownWidth('xs'),
            ]);
    }



    protected function applyInviteeTableSearch(Builder $query, string $search): Builder
    {
        $search = trim(preg_replace('/\s+/', ' ', $search) ?? '');

        if ($search === '') {
            return $query;
        }

        $lowerSearch = mb_strtolower($search);
        $likeSearch = '%'.$this->escapeLikeValue($lowerSearch).'%';

        $phoneDigits = preg_replace('/\D+/', '', $search) ?? '';
        $phoneCandidates = $this->phoneSearchCandidates($phoneDigits);

        $serialCompact = strtoupper(
            preg_replace('/[^A-Za-z0-9]+/', '', $search) ?? ''
        );
        $serialCandidates = $this->serialSearchCandidates($serialCompact);

        $statusCandidates = $this->statusSearchCandidates($lowerSearch);

        return $query->where(function (Builder $query) use (
            $likeSearch,
            $phoneCandidates,
            $serialCandidates,
            $statusCandidates,
        ): void {
            $query
                ->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$likeSearch])
                ->orWhereRaw("LOWER(COALESCE(email, '')) LIKE ? ESCAPE '!'", [$likeSearch])
                ->orWhereRaw("LOWER(COALESCE(category, '')) LIKE ? ESCAPE '!'", [$likeSearch])
                ->orWhereRaw("LOWER(COALESCE(table_number, '')) LIKE ? ESCAPE '!'", [$likeSearch])
                ->orWhereRaw("LOWER(COALESCE(short_code, '')) LIKE ? ESCAPE '!'", [$likeSearch])
                ->orWhereHas('cardType', function (Builder $cardTypeQuery) use ($likeSearch): void {
                    $cardTypeQuery->whereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$likeSearch]);
                });

            foreach ($phoneCandidates as $phoneCandidate) {
                $query->orWhere('phone', 'like', '%'.$phoneCandidate.'%');
            }

            foreach ($serialCandidates as $serialCandidate) {
                $query->orWhere('serial_number', 'like', '%'.$serialCandidate.'%');
            }

            foreach ($statusCandidates as $column => $values) {
                if (! empty($values)) {
                    $query->orWhereIn($column, $values);
                }
            }
        });
    }

    protected function escapeLikeValue(string $value): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $value);
    }

    protected function phoneSearchCandidates(string $digits): array
    {
        if ($digits === '') {
            return [];
        }

        $candidates = [$digits];

        if (str_starts_with($digits, '00')) {
            $candidates[] = substr($digits, 2);
        }

        if (str_starts_with($digits, '0') && strlen($digits) >= 10) {
            $local = substr($digits, 1);
            $candidates[] = $local;
            $candidates[] = '255'.$local;
        }

        if (strlen($digits) === 9 && preg_match('/^[67]/', $digits)) {
            $candidates[] = '255'.$digits;
            $candidates[] = '0'.$digits;
        }

        if (str_starts_with($digits, '255') && strlen($digits) >= 12) {
            $local = substr($digits, 3);
            $candidates[] = $local;
            $candidates[] = '0'.$local;
        }

        return array_values(array_unique(array_filter($candidates)));
    }

    protected function serialSearchCandidates(string $serialCompact): array
    {
        if ($serialCompact === '') {
            return [];
        }

        $candidates = [$serialCompact];

        if (preg_match('/^\d{6}$/', $serialCompact)) {
            $candidates[] = 'ELV-'.$serialCompact;
            $candidates[] = 'ELV'.$serialCompact;
        }

        if (preg_match('/^ELV(\d{6})$/', $serialCompact, $matches)) {
            $candidates[] = $matches[1];
            $candidates[] = 'ELV-'.$matches[1];
        }

        return array_values(array_unique($candidates));
    }

    protected function statusSearchCandidates(string $search): array
    {
        $search = str_replace(['-', '_'], ' ', $search);

        $matches = [
            'rsvp_status' => [],
            'card_status' => [],
            'sms_status' => [],
            'whatsapp_status' => [],
        ];

        $map = [
            'pending' => [
                'rsvp_status' => [Invitee::RSVP_PENDING],
                'card_status' => [Invitee::CARD_STATUS_PENDING],
                'sms_status' => [Invitee::SMS_STATUS_PENDING],
                'whatsapp_status' => ['sending'],
            ],
            'attending' => [
                'rsvp_status' => [Invitee::RSVP_ATTENDING],
            ],
            'not attending' => [
                'rsvp_status' => [Invitee::RSVP_NOT_ATTENDING],
            ],
            'maybe' => [
                'rsvp_status' => [Invitee::RSVP_MAYBE],
            ],
            'active' => [
                'card_status' => [Invitee::CARD_STATUS_ACTIVE],
            ],
            'cancelled' => [
                'card_status' => [Invitee::CARD_STATUS_CANCELLED],
            ],
            'canceled' => [
                'card_status' => [Invitee::CARD_STATUS_CANCELLED],
            ],
            'blocked' => [
                'card_status' => [Invitee::CARD_STATUS_BLOCKED],
            ],
            'used' => [
                'card_status' => [Invitee::CARD_STATUS_USED],
            ],
            'not sent' => [
                'sms_status' => [Invitee::SMS_STATUS_NOT_SENT],
                'whatsapp_status' => ['not_sent'],
            ],
            'sent' => [
                'sms_status' => [Invitee::SMS_STATUS_SENT],
                'whatsapp_status' => ['sent'],
            ],
            'delivered' => [
                'sms_status' => [Invitee::SMS_STATUS_DELIVERED],
                'whatsapp_status' => ['delivered'],
            ],
            'read' => [
                'whatsapp_status' => ['read'],
            ],
            'failed' => [
                'sms_status' => [Invitee::SMS_STATUS_FAILED],
                'whatsapp_status' => ['failed'],
            ],
            'sending' => [
                'whatsapp_status' => ['sending'],
            ],
            'submitted' => [
                'whatsapp_status' => ['submitted'],
            ],
        ];

        foreach ($map as $keyword => $groups) {
            if (! str_contains($search, $keyword)) {
                continue;
            }

            foreach ($groups as $column => $values) {
                $matches[$column] = array_merge($matches[$column], $values);
            }
        }

        foreach ($matches as $column => $values) {
            $matches[$column] = array_values(array_unique($values));
        }

        return $matches;
    }


    protected ?array $inviteePageSizes = null;

    protected function allowedInviteePageSizes(): array
    {
        if ($this->inviteePageSizes !== null) {
            return $this->inviteePageSizes;
        }

        $sizes = [10, 25, 50, 100, 250];

        // Only the existence of a 501st invitee matters; avoid counting the entire event.
        if (! Invitee::query()->where('event_id', $this->getOwnerRecord()->getKey())
            ->orderBy('id')->offset(500)->limit(1)->exists()) {
            $sizes[] = 'all';
        }

        return $this->inviteePageSizes = $sizes;
    }

    public function getTableRecordsPerPage(): int | string | null
    {
        $value = parent::getTableRecordsPerPage();
        $sizes = $this->allowedInviteePageSizes();

        foreach ($sizes as $size) {
            if ((string) $size === (string) $value) {
                return $size;
            }
        }

        return 25;
    }

    public function flushCachedTableRecords(): void
    {
        $this->inviteeDisplayData = null;
        $this->inviteeSmsDisplayStates = [];
        $this->inviteePageSizes = null;
        parent::flushCachedTableRecords();
    }

    public function updatedTableRecordsPerPage(): void
    {
        $this->tableRecordsPerPage = $this->getTableRecordsPerPage();
        $this->flushCachedTableRecords();
        parent::updatedTableRecordsPerPage();
    }

    /** Null means the whole event; an empty array must never fall back to all. */
    protected function toolbarTargetIds(string $target): ?array
    {
        abort_unless(in_array($target, ['all', 'filtered', 'selected'], true), 422);
        if ($target === 'all') {
            return null;
        }

        $query = $this->getFilteredTableQuery()
            ->where('invitees.event_id', $this->getOwnerRecord()->getKey());

        if ($target === 'selected') {
            $query->whereKey($this->getSelectedTableRecords()->modelKeys());
        }

        return $query->reorder()->pluck('invitees.id')->unique()->values()->all();
    }

    protected function whatsappUnsentQuery(int $templateId, ?array $ids): Builder
    {
        $service = app(\App\Services\InvitationWhatsAppDeliveryStatusService::class);
        return Invitee::query()->where('event_id', $this->getOwnerRecord()->getKey())
            ->where('card_status', Invitee::CARD_STATUS_ACTIVE)
            ->whereNotNull('phone')->where('phone', '!=', '')
            ->whereNotNull('short_code')->where('short_code', '!=', '')
            ->when($ids !== null, fn (Builder $q) => $q->whereKey($ids))
            ->whereRaw('('.$service->expression().") = 'not_sent'")
            ->whereRaw('NOT ('.$service->submittedExpression().')')
            ->whereRaw('NOT ('.$service->inFlightExpression().')');
    }

    /** Preview the same default SMS recipients the simple send action queues. */
    protected function smsEligibleCount(string $scope, ?array $ids): int
    {
        $event = $this->getOwnerRecord();
        if (! in_array($scope, [
            \App\Services\SmsInvitationRecipientsService::SCOPE_NOT_SENT,
            \App\Services\SmsInvitationRecipientsService::SCOPE_FAILED_WHATSAPP,
            \App\Services\SmsInvitationRecipientsService::SCOPE_WHATSAPP_SENT,
        ], true)) {
            return 0;
        }
        $sender = app(\App\Services\InviteeInvitationService::class);
        if (! $sender->template($event, MessageTemplate::CHANNEL_SMS)) {
            return 0;
        }

        $recipients = app(\App\Services\SmsInvitationRecipientsService::class);
        $sharedService = app(\App\Services\SharedInviteePhoneService::class);
        $sharedPhones = array_fill_keys(array_keys($sharedService->groups($event)), true);
        $count = 0;

        $recipients->candidateQuery($event)
            ->when($ids !== null, fn (Builder $query) => $query->whereKey($ids))
            ->chunkById(200, function ($invitees) use ($recipients, $sharedService, $sharedPhones, $scope, &$count): void {
                foreach ($invitees as $invitee) {
                    $normalized = $sharedService->normalize($invitee->phone);
                    if ($normalized !== null && isset($sharedPhones[$normalized])) {
                        continue;
                    }
                    if ($recipients->eligible($invitee, $scope)) {
                        $count++;
                    }
                }
            });

        return $count;
    }

    protected function whatsappUnsentCount(?array $ids): int
    {
        $templateId = (int) (app(\App\Services\InviteeInvitationService::class)->template($this->getOwnerRecord(), 'whatsapp')?->id ?? 0);
        $template = $templateId > 0 ? $this->messageTemplateById($templateId, 'whatsapp') : null;
        if (! $template || $template->type !== MessageTemplate::TYPE_INVITATION
            || ! Schema::hasTable('whatsapp_template_sends')) {
            return 0;
        }

        return $this->whatsappUnsentQuery($templateId, $ids)->with('latestGeneratedCard')->get()
            ->filter(fn (Invitee $invitee): bool => filled(WhatsAppPhone::normalize((string) $invitee->phone)) && $this->generatedCardFileExists($invitee))->count();
    }

    protected function whatsappBulkSummary(?array $ids, string $scope): array
    {
        $query = Invitee::query()->where('event_id', $this->getOwnerRecord()->getKey())
            ->when($ids !== null, fn (Builder $query) => $query->whereKey($ids));
        $total = (clone $query)->count();
        $service = app(\App\Services\InvitationWhatsAppDeliveryStatusService::class);
        $alreadySent = (clone $query)->where(function (Builder $query) use ($service): void {
            $query->whereRaw($service->submittedExpression())
                ->orWhereRaw('('.$service->expression().") IN ('submitted', 'sent', 'delivered', 'read')");
        })->count();
        $eligible = $this->whatsappUnsentCount($ids);

        return [
            'scope' => $scope,
            'total' => $total,
            'eligible' => $eligible,
            'alreadySent' => $alreadySent,
            'excluded' => max(0, $total - $eligible - $alreadySent),
        ];
    }

    protected function canComposeInviteeSms(): bool
    {
        return config('scheduled_sms.enabled', false) && $this->canSendMessagesForOwner()
            && (auth()->user()?->canManageEvent($this->getOwnerRecord()) ?? false);
    }

    protected function inviteeScheduledSmsFields(bool $thankYou, bool $toolbar): array
    {
        return [
            ...($toolbar ? $this->toolbarTargetFields() : []),
            Forms\Components\Hidden::make('request_key')->default(fn (): string => (string) Str::uuid()),
            Forms\Components\Select::make('purpose')->label('Message Type')
                ->options($thankYou ? ['thank_you' => 'Thank You'] : [
                    'custom_reminder' => 'Customized Reminder',
                    'rsvp_pending_reminder' => 'RSVP Pending Reminder',
                    'attending_reminder' => 'One Day Before Reminder',
                    'event_day_reminder' => 'Event Day Reminder',
                ])->default($thankYou ? 'thank_you' : 'custom_reminder')->required()->live()
                ->afterStateUpdated(function ($state, Forms\Set $set): void {
                    $set('message', (string) ($this->activeMessageTemplate('sms', $state === 'custom_reminder' ? 'custom' : $state)?->content ?? ''));
                    $set('audience', match ($state) {
                        'thank_you' => 'checked_in',
                        'rsvp_pending_reminder' => 'pending_rsvp',
                        'attending_reminder', 'event_day_reminder' => 'attending',
                        default => 'all_active',
                    });
                }),
            Forms\Components\Select::make('audience')->label('Recipients')
                ->options(fn (Forms\Get $get): array => match ($get('purpose')) {
                    'rsvp_pending_reminder' => ['pending_rsvp' => 'Pending RSVP'],
                    'attending_reminder', 'event_day_reminder' => ['attending' => 'Confirmed Attending'],
                    default => ['all_active' => 'All Active Invitees', 'attending' => 'Confirmed Attending', 'checked_in' => 'Checked-in Guests', 'pending_rsvp' => 'Pending RSVP'],
                })->default($thankYou ? 'checked_in' : 'all_active')->required()->live(),
            Forms\Components\Placeholder::make('attendance_warning')->label('Attendance warning')
                ->content('This audience may include guests who did not attend.')
                ->visible(fn (Forms\Get $get): bool => $thankYou && $get('audience') !== 'checked_in'),
            Forms\Components\Textarea::make('message')->required()->maxLength(5000)->rows(5)
                ->default(fn (): string => (string) ($this->activeMessageTemplate('sms', $thankYou ? 'thank_you' : 'custom')?->content ?? ''))
                ->helperText(\App\Support\EliveMessagePlaceholders::shortHelperText())->live(onBlur: true),
            ...\App\Filament\Support\ScheduledSmsResendFields::make(),
            Forms\Components\Placeholder::make('recipient_preview')->label('Recipient and SMS estimate')
                ->content(function (Forms\Get $get, ?Invitee $record = null) use ($toolbar): string {
                    abort_unless($this->canComposeInviteeSms(), 403);
                    $ids = $toolbar
                        ? $this->toolbarTargetIds((string) ($get('target_scope') ?: 'filtered'))
                        : ($record ? [$record->id] : $this->toolbarTargetIds('selected'));
                    $preview = app(\App\Services\ScheduledEventSmsService::class)->preview(
                        auth()->user(), $this->getOwnerRecord(), (string) $get('purpose'),
                        (string) $get('audience'), (string) $get('message'), $ids,
                        resend: \App\Filament\Support\ScheduledSmsResendFields::isResend($get),
                    );
                    return number_format($preview['recipients']).' eligible recipients · approximately '
                        .number_format($preview['segments']).' SMS segments. Eligibility and provider encoding may change before sending.';
                }),
            \App\Filament\Support\ScheduledSmsTestFields::make($this->getOwnerRecord()),
            Forms\Components\Radio::make('timing')->label('Sending Time')
                ->options(['now' => 'Send Now', 'later' => 'Schedule for Later'])->default('now')->required()->live(),
            Forms\Components\DateTimePicker::make('scheduled_at')->label('Scheduled Date and Time (EAT)')
                ->timezone('Africa/Dar_es_Salaam')->seconds(false)->minDate(fn () => now())
                ->visible(fn (Forms\Get $get): bool => $get('timing') === 'later')
                ->required(fn (Forms\Get $get): bool => $get('timing') === 'later'),
        ];
    }

    protected function saveInviteeScheduledSms(array $data, bool $thankYou, ?array $ids): void
    {
        abort_unless($this->canComposeInviteeSms(), 403);
        $purpose = $data['purpose'] ?? '';
        abort_unless($thankYou ? $purpose === 'thank_you' : in_array($purpose, [
            'custom_reminder', 'rsvp_pending_reminder', 'attending_reminder', 'event_day_reminder',
        ], true), 422);
        $timing = $data['timing'] ?? '';
        if (! in_array($timing, ['now', 'later'], true)
            || (isset($data['target_scope']) && empty($data['target_confirmed']))) {
            throw ValidationException::withMessages(['confirmed' => 'Confirm the message and recipient selection.']);
        }
        if ($ids === []) {
            throw ValidationException::withMessages(['audience' => 'No invitees selected.']);
        }

        $due = $timing === 'later' ? Carbon::parse($data['scheduled_at'], config('app.timezone')) : now();
        if ($timing === 'later' && $due->isPast()) {
            throw ValidationException::withMessages(['scheduled_at' => 'Choose a future date and time.']);
        }
        $schedule = app(\App\Services\ScheduledEventSmsService::class)->create(
            auth()->user(), $this->getOwnerRecord(), (string) $data['request_key'], $purpose,
            (string) $data['audience'], (string) $data['message'], $due, $ids,
            resendReason: \App\Filament\Support\ScheduledSmsResendFields::reason($data),
            resendConfirmed: \App\Filament\Support\ScheduledSmsResendFields::confirmed($data),
        );

        $this->brandedNotification()->success()->title($timing === 'later' ? 'SMS scheduled' : 'SMS request saved')
            ->body($schedule->recipients()->count().' recipients recorded. Manage this campaign in Message Center → Scheduled Messages.')
            ->send();
    }

    protected function toolbarTargetFields(): array
    {
        return [
            Forms\Components\Select::make('target_scope')
                ->label('Apply to')
                ->options([
                    'filtered' => 'Current filtered/search results (all pages)',
                    'selected' => 'Selected invitees',
                    'all' => 'All invitees in this event',
                ])
                ->default('filtered')
                ->required()
                ->live(),
            Forms\Components\Placeholder::make('target_count')
                ->label('Matching invitees')
                ->content(function (Forms\Get $get): string {
                    $ids = $this->toolbarTargetIds((string) ($get('target_scope') ?: 'filtered'));
                    $count = $ids === null
                        ? Invitee::query()->where('event_id', $this->getOwnerRecord()->getKey())->count()
                        : count($ids);

                    return "{$count} matching invitees before message eligibility checks. Without filters, all event invitees may match.";
                }),
            Forms\Components\Checkbox::make('target_confirmed')
                ->label('I confirm the chosen scope and understand that all matching pages are included.')
                ->accepted()
                ->required(),
        ];
    }

    protected function sendEventMessagesFromToolbar(
        string $channel,
        string $templateType,
        string $recipientScope,
        string $actionTitle,
        ?int $messageTemplateId = null,
        ?array $targetIds = null,
    ): void {
        abort_unless($this->canSendMessagesForOwner(), 403);
        $event = $this->getOwnerRecord();

        $query = Invitee::query()
            ->where('event_id', $event->id)
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->whereNotNull('short_code')
            ->where('short_code', '!=', '');

        if ($targetIds !== null) {
            $query->whereKey($targetIds);
        }

        // Never send bulk WhatsApp messages to cancelled, blocked, or used cards.
        if ($channel === 'whatsapp') {
            $query->where('card_status', Invitee::CARD_STATUS_ACTIVE);
        }

        if ($channel === 'whatsapp') {
            if (! $messageTemplateId || ! Schema::hasTable('whatsapp_template_sends')) {
                $this->brandedNotification()->title('WhatsApp delivery tracking unavailable')
                    ->body('Choose a saved event template and run database migrations before sending.')
                    ->danger()->send();
                return;
            }

            if ($recipientScope === 'not_sent') {
                $query = $this->whatsappUnsentQuery($messageTemplateId, $targetIds);
            } else {
            $query->where(function (Builder $eligible) use ($messageTemplateId, $recipientScope): void {
                if ($recipientScope === 'retry_failed') {
                    $eligible->whereExists(function ($sub) use ($messageTemplateId): void {
                        $sub->selectRaw('1')->from('whatsapp_template_sends as wts')
                            ->whereColumn('wts.invitee_id', 'invitees.id')
                            ->whereColumn('wts.phone_generation', 'invitees.invitation_phone_generation')
                            ->where('wts.message_template_id', $messageTemplateId)
                            ->where('wts.status', 'failed');
                    });
                } else {
                    $eligible->whereNotExists(function ($sub) use ($messageTemplateId): void {
                        $sub->selectRaw('1')->from('whatsapp_template_sends as wts')
                            ->whereColumn('wts.invitee_id', 'invitees.id')
                            ->where('wts.message_template_id', $messageTemplateId);
                    });

                    // Historical WhatsApp messages predate template-specific tracking.
                    // Until migrated, exclude legacy sent recipients to avoid bulk duplicates.
                    $eligible->where(function (Builder $legacy): void {
                        $legacy->whereExists(function ($sub): void {
                            $sub->selectRaw('1')->from('whatsapp_template_sends as previous')
                                ->whereColumn('previous.invitee_id', 'invitees.id')
                                ->whereColumn('previous.phone_generation', 'invitees.invitation_phone_generation');
                        })->orWhere(function (Builder $neverSent): void {
                            $neverSent->whereNull('whatsapp_sent_at')
                                ->where(function (Builder $status): void {
                                    $status->whereNull('whatsapp_status')
                                        ->orWhere('whatsapp_status', '')
                                        ->orWhere('whatsapp_status', 'not_sent');
                                });
                        });
                    });
                }
            });
            }
        } else {
            match ($recipientScope) {
                'not_sent' => $query->where(function ($q): void {
                    $q->whereNull('message_status')->orWhere('message_status', '')
                        ->orWhere('message_status', 'not_sent')
                        ->orWhere('sms_status', Invitee::SMS_STATUS_NOT_SENT);
                }),
                'all_active' => $query->where('card_status', Invitee::CARD_STATUS_ACTIVE),
                'pending_rsvp' => $query->where(function ($q): void {
                    $q->whereNull('rsvp_status')->orWhere('rsvp_status', '')
                        ->orWhere('rsvp_status', Invitee::RSVP_PENDING)
                        ->orWhere('rsvp_status', Invitee::RSVP_MAYBE);
                }),
                'attending' => $query->where('rsvp_status', Invitee::RSVP_ATTENDING),
                'checked_in' => $query->where('checked_in_count', '>', 0),
                'failed_sms' => $query->where('sms_status', Invitee::SMS_STATUS_FAILED),
                default => null,
            };
        }

        $invitees = $query->get();

        if ($invitees->isEmpty()) {
            if ($channel === 'whatsapp' && $messageTemplateId && Schema::hasTable('whatsapp_template_sends')) {
                $counts = DB::table('whatsapp_template_sends')
                    ->join('invitees', 'invitees.id', '=', 'whatsapp_template_sends.invitee_id')
                    ->where('invitees.event_id', $this->getOwnerRecord()->id)
                    ->where('whatsapp_template_sends.message_template_id', $messageTemplateId)
                    ->whereColumn('whatsapp_template_sends.phone_generation', 'invitees.invitation_phone_generation')
                    ->where('invitees.card_status', Invitee::CARD_STATUS_ACTIVE)
                    ->selectRaw('whatsapp_template_sends.status, COUNT(*) as total')
                    ->groupBy('whatsapp_template_sends.status')
                    ->pluck('total', 'status');

                $pending = (int) ($counts['pending'] ?? 0);
                $failed = (int) ($counts['failed'] ?? 0);
                $submitted = (int) ($counts['submitted'] ?? 0);

                $this->brandedNotification()
                    ->title('eLive Card • No new WhatsApp invitations to send')
                    ->body("Already tracked for this template — Pending: {$pending}; Failed: {$failed}; Submitted: {$submitted}. Pending records are not proof of a queued job. Inspect queue and delivery evidence before retrying. Use Retry Failed WhatsApp only for confirmed failed attempts.")
                    ->warning()
                    ->send();

                return;
            }

            $this->brandedNotification()
                ->title('eLive Card • No invitees found')
                ->body('No invitees matched the selected option.')
                ->warning()
                ->send();

            return;
        }

        $template = $this->resolveMessageTemplate($channel, $templateType, $messageTemplateId);

        if (! $template) {
            $this->brandedNotification()
                ->title('eLive Card • Message template not found')
                ->body("No active {$channel} template found for type: {$templateType}. Please create or activate it in the Message Templates tab.")
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        $sent = 0;
        $skipped = 0;
        $failed = 0;
        $failedExamples = [];

        foreach ($invitees as $invitee) {
            if (! $invitee instanceof Invitee) {
                $skipped++;

                continue;
            }

            if ($channel === 'whatsapp' && (blank(WhatsAppPhone::normalize($invitee->phone)) || ($recipientScope === 'not_sent' && ! $this->generatedCardFileExists($invitee)))) {
                $skipped++;

                continue;
            }

            // A new send is claimed by sendInviteeMessageUsingTemplate().
            // Only an explicit failed-only retry reclaims the existing row here.
            // Claiming a new invitee in both places previously left orphaned
            // pending rows and skipped dispatching the WhatsApp job.
            if ($channel === 'whatsapp' && $recipientScope === 'retry_failed') {
                $claimed = DB::table('whatsapp_template_sends')
                    ->where('event_id', $event->id)
                    ->where('invitee_id', $invitee->id)
                    ->where('message_template_id', $template->id)
                    ->where('phone_generation', (int) $invitee->invitation_phone_generation)
                    ->where('status', 'failed')
                    ->update([
                        'status' => 'pending',
                        'attempts' => DB::raw('attempts + 1'),
                        'last_attempt_at' => now(),
                        'updated_at' => now(),
                    ]) === 1;

                if (! $claimed) {
                    $skipped++;
                    continue;
                }
            }

            try {
                $result = $this->sendInviteeMessageUsingTemplate(
                invitee: $invitee,
                channel: $channel,
                templateType: $template->type ?: $templateType,
                notifySkipped: false,
                messageTemplateId: $template->id,
                claimAlreadyAcquired: $channel === 'whatsapp' && $recipientScope === 'retry_failed',
                );
            } catch (Throwable $error) {
                $result = ['status' => 'failed', 'body' => $error->getMessage()];
            }

            if ($channel === 'whatsapp' && ($template->type !== MessageTemplate::TYPE_INVITATION
                || ($result['status'] ?? null) === 'failed')) {
                DB::table('whatsapp_template_sends')
                    ->where('event_id', $event->id)
                    ->where('invitee_id', $invitee->id)
                    ->where('message_template_id', $template->id)
                    ->where('phone_generation', (int) $invitee->invitation_phone_generation)
                    ->where('status', 'pending')
                    ->update([
                        'status' => in_array($result['status'] ?? null, ['sent', 'logged'], true) ? 'submitted' : 'failed',
                        'last_error' => ($result['status'] ?? null) === 'failed'
                            ? mb_substr((string) ($result['body'] ?? 'Sending failed'), 0, 1000) : null,
                        'updated_at' => now(),
                    ]);
            }

            if (in_array($result['status'] ?? null, ['queued', 'sent', 'logged'], true)) {
                $sent++;

                continue;
            }

            if (($result['status'] ?? null) === 'skipped') {
                $skipped++;

                continue;
            }

            $failed++;

            if (count($failedExamples) < 3) {
                $failedExamples[] = ($invitee->name ?: 'Invitee #' . $invitee->id) . ': ' . ($result['body'] ?? 'Failed');
            }
        }

        $body = "Queued/sent/recorded: {$sent}. Skipped: {$skipped}. Failed: {$failed}.";

        if (! empty($failedExamples)) {
            $body .= "\n\nFirst errors:\n" . implode("\n", $failedExamples);
        }

        AuditLogService::system(
            action: 'event_messages_processed',
            description: $actionTitle,
            eventId: $event->id,
            metadata: [
                'channel' => $channel,
                'template_type' => $templateType,
                'recipient_scope' => $recipientScope,
                'message_template_id' => $messageTemplateId,
                'sent_or_recorded' => $sent,
                'skipped' => $skipped,
                'failed' => $failed,
            ],
        );

        $this->brandedNotification()
            ->title('eLive Card • ' . $actionTitle)
            ->body($body)
            ->color($failed > 0 ? 'warning' : 'success')
            ->persistent()
            ->send();
    }

    /**
     * Render the event-scoped, read-only shared-phone review. Names and numbers
     * must be escaped because this placeholder intentionally contains HTML.
     */
    protected function sharedPhoneReportHtml(string $search = '', int $minimumInvitees = 2, string $sort = 'count_desc'): \Illuminate\Support\HtmlString
    {
        abort_unless($this->canViewReportsForOwner(), 403);

        $service = app(\App\Services\SharedInviteePhoneService::class);
        $allGroups = $service->groups($this->getOwnerRecord());
        $groups = $service->filterGroups($allGroups, $search, $minimumInvitees, $sort);
        $totalGroups = count($allGroups);
        $totalInvitees = array_sum(array_map('count', $allGroups));
        $matchingGroups = count($groups);
        $matchingInvitees = array_sum(array_map('count', $groups));
        $visibleGroups = array_slice($groups, 0, 50, true);

        $html = '<div style="display:grid;gap:10px">'
            .'<p><strong>'.$matchingGroups.'</strong> matching shared numbers across '
            .'<strong>'.$matchingInvitees.'</strong> invitees · '
            .$totalGroups.' total shared numbers across '.$totalInvitees.' invitees in the event.</p>';

        if ($visibleGroups === []) {
            $html .= '<p>No shared numbers match these filters. Try another search or select 2 or more invitees.</p>';
        }

        foreach ($visibleGroups as $phone => $members) {
            $html .= '<div style="border:1px solid #9ca3af55;border-radius:8px;padding:12px">'
                .'<strong>'.e($phone).'</strong> · '.count($members).' invitees'
                .'<ul style="margin:6px 0 0 18px;list-style:disc">';
            foreach ($members as $member) {
                $html .= '<li>'.e($member['name']).' (ID '.(int) $member['id'].')</li>';
            }
            $html .= '</ul></div>';
        }

        if ($matchingGroups > count($visibleGroups)) {
            $html .= '<p>Showing the first 50 matching groups. Narrow the filters to see more or download the full CSV.</p>';
        }

        return new \Illuminate\Support\HtmlString($html.'</div>');
    }

    /** Export every shared contact group, regardless of the current preview filters. */
    protected function downloadSharedPhoneNumbers(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        abort_unless($this->canViewReportsForOwner(), 403);

        $event = $this->getOwnerRecord();
        $groups = app(\App\Services\SharedInviteePhoneService::class)->groups($event);

        return response()->streamDownload(static function () use ($groups): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Phone Number', 'Invitee Count', 'Invitee ID', 'Invitee Name']);

            foreach ($groups as $phone => $members) {
                foreach ($members as $member) {
                    $name = (string) $member['name'];
                    if (preg_match('/^[\\s]*[=+\\-@]/u', $name)) {
                        $name = "'".$name;
                    }
                    fputcsv($out, [$phone, count($members), $member['id'], $name]);
                }
            }
            fclose($out);
        }, 'event-'.$event->getKey().'-shared-phone-numbers.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    protected function sendSmsInvitationsFromToolbar(string $scope, string $sharedPhonePolicy = 'skip', ?array $targetIds = null): void
    {
        abort_unless($this->canSendMessagesForOwner(), 403);

        $recipients = app(\App\Services\SmsInvitationRecipientsService::class);
        if (! array_key_exists($scope, $recipients::scopes())) {
            $this->brandedNotification()
                ->title('eLive Card • Invalid SMS recipient selection')
                ->danger()->send();

            return;
        }

        if (! in_array($sharedPhonePolicy, ['skip', 'separate'], true)) {
            $this->brandedNotification()
                ->title('eLive Card • Invalid shared-phone selection')
                ->danger()->send();
            return;
        }

        $event = $this->getOwnerRecord();
        $sharedService = app(\App\Services\SharedInviteePhoneService::class);
        $sharedPhones = array_fill_keys(array_keys($sharedService->groups($event)), true);
        $sender = app(\App\Services\InviteeInvitationService::class);

        if (! $sender->template($event, MessageTemplate::CHANNEL_SMS)) {
            $this->brandedNotification()
                ->title('eLive Card • SMS invitation template unavailable')
                ->body('Create or activate the SMS invitation template before sending.')
                ->danger()->send();

            return;
        }

        $counts = ['queued' => 0, 'skipped' => 0, 'failed' => 0, 'not_eligible' => 0, 'shared_phone_skipped' => 0];

        // Never call the older generic SMS sender. It uses general message status
        // and can select the wrong recipients after a WhatsApp interaction.
        $recipients->candidateQuery($event)->when($targetIds !== null, fn (Builder $query) => $query->whereKey($targetIds))->chunkById(200, function ($invitees) use ($event, $sender, $recipients, $scope, $sharedPhonePolicy, $sharedPhones, $sharedService, &$counts): void {
            foreach ($invitees as $invitee) {
                $normalized = $sharedService->normalize($invitee->phone);
                if ($sharedPhonePolicy === 'skip' && $normalized !== null && isset($sharedPhones[$normalized])) {
                    $counts['shared_phone_skipped']++;
                    continue;
                }

                if (! $recipients->eligible($invitee, $scope)) {
                    $counts['not_eligible']++;
                    continue;
                }

                try {
                    $result = $sender->send($event, $invitee->fresh(), MessageTemplate::CHANNEL_SMS);
                    $status = (string) ($result['status'] ?? 'failed');
                    $counts[array_key_exists($status, $counts) ? $status : 'failed']++;
                } catch (Throwable $exception) {
                    report($exception);
                    $counts['failed']++;
                }
            }
        });

        AuditLogService::system(
            action: 'sms_invitations_bulk_processed',
            description: 'SMS invitation recipients processed with verified channel-specific eligibility.',
            eventId: $event->id,
            metadata: ['channel' => 'sms', 'recipient_scope' => $scope, 'shared_phone_policy' => $sharedPhonePolicy] + $counts,
        );

        $this->brandedNotification()
            ->title('eLive Card • Bulk SMS: '.array_sum($counts).' invitees processed')
            ->body("Queued: {$counts['queued']}. Shared-phone review: {$counts['shared_phone_skipped']}. Skipped: {$counts['skipped']}. Excluded: {$counts['not_eligible']}. Failed: {$counts['failed']}. Queued messages are not delivery confirmations.")
            ->color($counts['failed'] > 0 ? 'warning' : 'success')
            ->persistent()->send();
    }

    /**
     * Decide whether the current phone already has a provider-submitted invitation.
     * A changed number is a fresh invitation; old sends must not force Resend.
     */
    protected function displayHasInvitationSubmission(Invitee $record, string $channel): bool
    {
        return $channel === 'sms'
            ? in_array($this->displaySmsStatus($record)['label'], ['Submitted', 'Delivered'], true)
            : in_array($this->displayWhatsAppStatus($record), ['submitted', 'sent', 'delivered', 'read'], true);
    }

    protected function hasCurrentInvitationSubmission(Invitee $record, string $channel): bool
    {
        if ($channel === 'sms') {
            $state = app(\App\Services\InvitationSmsDeliveryStatusService::class)->forInvitee($record);

            return in_array($state['label'], ['Submitted', 'Delivered'], true);
        }

        return in_array($this->whatsappActionStatus($record), ['submitted', 'sent', 'delivered', 'read'], true);
    }

    protected function resendInvitationAction(string $channel): Tables\Actions\Action
    {
        $label = $channel === 'whatsapp' ? 'WhatsApp' : 'SMS';

        if ($channel === 'whatsapp') {
            return Tables\Actions\Action::make('force_resend_whatsapp_invitation')
                ->label('Resend WhatsApp Invitation')
                ->icon('heroicon-o-arrow-path')
                ->color('primary')
                ->visible(fn (Invitee $record): bool => $this->canSendMessagesForOwner()
                    && $record->card_status === Invitee::CARD_STATUS_ACTIVE
                    && filled($record->phone) && filled($record->short_code)
                    && ! (bool) $record->whatsapp_in_flight
                    && $this->displayHasInvitationSubmission($record, 'whatsapp'))
                ->requiresConfirmation()
                ->modalIcon('heroicon-o-paper-airplane')
                ->modalIconColor('primary')
                ->modalHeading('Resend WhatsApp Invitation?')
                ->modalWidth('md')
                
                ->modalSubmitActionLabel('Resend WhatsApp')
                ->modalCancelActionLabel('Cancel')
                ->form([
                    Forms\Components\Placeholder::make('resend_summary')
                        ->hiddenLabel()
                        ->content(function (Invitee $record) {
                            $record->loadMissing('cardType');
                            $status = $record->report_whatsapp_status ?? $this->displayWhatsAppStatus($record) ?? 'unknown';
                            $lastSent = $record->whatsapp_sent_at;

                            return view('filament.components.whatsapp-resend-summary', [
                                'recipient' => $record->name,
                                'cardType' => $record->cardType?->name ?? '—',
                                'status' => $status,
                                'lastSent' => $lastSent
                                    ? \Illuminate\Support\Carbon::parse($lastSent)->timezone('Africa/Dar_es_Salaam')->format('d M Y, H:i').' EAT'
                                    : '—',
                            ]);
                        }),
                    Forms\Components\Select::make('resend_reason')
                        ->label('Reason (optional)')
                        ->options([
                            'Recipient requested another copy' => 'Recipient requested another copy',
                            'Invitation details updated' => 'Invitation details updated',
                            'Recipient lost the invitation' => 'Recipient lost the invitation',
                            'Previous delivery failed' => 'Previous delivery failed',
                            'other' => 'Other',
                        ])
                        ->placeholder('Select a reason (optional)')
                        ->native(false)
                        ->live(),
                    Forms\Components\Textarea::make('resend_other_reason')
                        ->label('Reason for resending')
                        ->visible(fn (Forms\Get $get): bool => $get('resend_reason') === 'other')
                        ->required(fn (Forms\Get $get): bool => $get('resend_reason') === 'other')
                        ->minLength(10)
                        ->maxLength(500)
                        ->rows(2),
                ])
                ->action(function (Invitee $record, array $data): void {
                    abort_unless($this->canSendMessagesForOwner()
                        && (int) $record->event_id === (int) $this->getOwnerRecord()->id, 403);

                    $status = $this->whatsappActionStatus($record);
                    if (! in_array($status, ['submitted', 'delivered', 'read', 'sent'], true)) {
                        $this->brandedNotification()
                            ->title('WhatsApp resend blocked')
                            ->body('The previous invitation is queued or its outcome is unknown. Review provider evidence before resending.')
                            ->warning()->send();
                        return;
                    }

                    $this->processInviteeInvitation(
                        $record,
                        'whatsapp',
                        ($data['resend_reason'] ?? null) === 'other'
                            ? trim((string) ($data['resend_other_reason'] ?? ''))
                            : (filled($data['resend_reason'] ?? null)
                                ? (string) $data['resend_reason']
                                : 'Manual WhatsApp resend confirmed by administrator.'),
                    );
                });
        }

        return Tables\Actions\Action::make('force_resend_'.$channel.'_invitation')
            ->label('Resend '.$label.' Invitation')
            ->icon('heroicon-o-arrow-path')
            ->color('warning')
            ->visible(fn (Invitee $record): bool => $this->canSendMessagesForOwner()
                && $record->card_status === Invitee::CARD_STATUS_ACTIVE
                && filled($record->phone) && filled($record->short_code)
                && $this->displayHasInvitationSubmission($record, $channel))
            ->requiresConfirmation()
            ->modalIcon('heroicon-o-paper-airplane')
            ->modalIconColor('warning')
            ->modalHeading('Resend SMS Invitation')
            ->modalDescription(fn (Invitee $record): string => 'Resend SMS to '.$record->name.'? Another SMS charge may apply.')
            ->modalSubmitActionLabel('Resend SMS')
            ->modalCancelActionLabel('Cancel')
            ->action(function (Invitee $record) use ($channel): void {
                abort_unless($this->canSendMessagesForOwner()
                    && (int) $record->event_id === (int) $this->getOwnerRecord()->id, 403);

                // The explicit modal confirmation is the authorization.
                // Keep a meaningful audit reason without extra form fields.
                $this->processInviteeInvitation(
                    $record,
                    $channel,
                    'Manual SMS resend confirmed by administrator.',
                );
            });
    }

    protected function processInviteeInvitation(Invitee $record, string $channel, ?string $resendReason = null): void
    {
        abort_unless($this->canSendMessagesForOwner(), 403);

        $result = app(\App\Services\InviteeInvitationService::class)
            ->sendImmediately($this->getOwnerRecord(), $record, $channel, $resendReason);

        AuditLogService::record(
            action: 'invitee.invitation_'.$result['status'],
            subject: $record,
            eventId: $record->event_id,
            description: ucfirst($channel).' invitation action processed.',
            metadata: ['channel' => $channel, 'status' => $result['status']],
        );

        $isResend = $resendReason !== null;
        $status = (string) ($result['status'] ?? 'failed');
        $label = strtoupper($channel);
        $statusLabel = match ($status) {
            'submitted' => 'Submitted — delivery pending',
            'logged' => 'Logged only — not sent',
            'queued' => 'Queued — delivery pending',
            'skipped' => 'Not resent',
            default => 'Failed',
        };

        $notification = $this->brandedNotification()
            ->title('eLive Card • '.$label.' '.($isResend ? 'resend' : 'invitation').': '.$statusLabel)
            ->body($record->name.' — '.$result['message']);

        match ($status) {
            'submitted' => $notification->success(),
            'logged', 'queued', 'skipped' => $notification->warning(),
            default => $notification->danger(),
        };

        $notification->send();

        // Re-render the invitee row after a direct send/resend so the delivery
        // column reflects its latest persisted state, not a stale table value.
        $this->dispatch('$refresh');
    }

    protected function processSelectedInvitations(Collection $records, string $channel): void
    {
        abort_unless($this->canSendMessagesForOwner(), 403);

        $counts = ['queued' => 0, 'skipped' => 0, 'failed' => 0];

        foreach ($records as $record) {
            if (! $record instanceof Invitee) {
                $counts['skipped']++;
                continue;
            }

            if ($channel === 'whatsapp' && ($this->whatsappActionStatus($record) !== 'not_sent'
                || ! $this->generatedCardFileExists($record))) {
                $counts['skipped']++;
                continue;
            }

            $result = app(\App\Services\InviteeInvitationService::class)
                ->send($this->getOwnerRecord(), $record, $channel);
            $counts[$result['status']]++;
        }

        AuditLogService::system(
            action: 'selected_invitations_processed',
            description: 'Selected '.strtoupper($channel).' invitations processed.',
            eventId: $this->getOwnerRecord()->id,
            metadata: ['channel' => $channel] + $counts,
        );

        $this->brandedNotification()
            ->title('eLive Card • '.strtoupper($channel).' bulk invitations: '.$records->count().' selected')
            ->body("Queued: {$counts['queued']}. Skipped: {$counts['skipped']}. Failed: {$counts['failed']}.")
            ->color($counts['failed'] > 0 ? 'warning' : 'success')
            ->persistent()
            ->send();
    }

    protected function activeMessageTemplate(string $channel, string $type): ?MessageTemplate
    {
        $eventId = (int) $this->getOwnerRecord()->id;

        if ($channel === 'sms' && array_key_exists($type, \App\Support\DefaultSmsTemplates::ORIGINALS)) {
            return new MessageTemplate([
                'event_id' => $eventId,
                'channel' => 'sms',
                'type' => $type,
                'status' => 'active',
                'name' => $type,
                'content' => \App\Support\DefaultSmsTemplates::resolve($type, $eventId),
            ]);
        }

        return MessageTemplate::query()
            ->where('channel', $channel)
            ->where('type', $type)
            ->where('status', 'active')
            ->where(function (Builder $query) use ($eventId): void {
                $query
                    ->where('event_id', $eventId)
                    ->orWhereNull('event_id');
            })
            ->orderByRaw('CASE WHEN event_id = ? THEN 0 ELSE 1 END', [$eventId])
            ->latest('id')
            ->first();
    }

    protected function defaultSocialInvitationTemplate(): ?MessageTemplate
    {
        return MessageTemplate::query()
            ->whereNull('event_id')
            ->where('channel', 'whatsapp')
            ->where('type', 'invitation')
            ->where('status', 'active')
            ->where('whatsapp_template_name', 'elive_social_invitation_sw')
            ->first();
    }

    protected function messageTemplateById(int $messageTemplateId, ?string $channel = null): ?MessageTemplate
    {
        $eventId = (int) $this->getOwnerRecord()->id;

        return MessageTemplate::query()
            ->where(function (Builder $query) use ($eventId): void {
                $query
                    ->where('event_id', $eventId)
                    ->orWhereNull('event_id');
            })
            ->when($channel, fn (Builder $query): Builder => $query->where('channel', $channel))
            ->where('status', 'active')
            ->where('id', $messageTemplateId)
            ->first();
    }

    protected function resolveMessageTemplate(string $channel, string $type, ?int $messageTemplateId = null): ?MessageTemplate
    {
        if ($channel === 'sms' && array_key_exists($type, \App\Support\DefaultSmsTemplates::ORIGINALS)) {
            return $this->activeMessageTemplate($channel, $type);
        }

        if ($channel === 'whatsapp' && \App\Services\WhatsAppPurposeRouter::enabled() && in_array($type, ['invitation', 'contribution'], true)) {
            $configured = \App\Services\WhatsAppPurposeRouter::template($type);
            return $configured && (! $messageTemplateId || (int) $configured->id === $messageTemplateId) ? $configured : null;
        }

        if ($messageTemplateId) {
            return $this->messageTemplateById($messageTemplateId, $channel);
        }

        return $this->activeMessageTemplate($channel, $type);
    }

    protected function whatsappMessageTemplateOptions(): array
    {
        $eventId = (int) $this->getOwnerRecord()->id;

        $templates = MessageTemplate::query()
            ->where('channel', 'whatsapp')
            ->where('status', 'active')
            ->whereNotNull('whatsapp_template_name')
            ->where('whatsapp_template_name', '!=', '')
            ->where(function (Builder $query) use ($eventId): void {
                $query
                    ->where('event_id', $eventId)
                    ->orWhereNull('event_id');
            })
            ->orderByRaw('CASE WHEN event_id = ? THEN 0 ELSE 1 END', [$eventId])
            ->orderBy('type')
            ->orderBy('name')
            ->orderByDesc('id')
            ->get();

        /*
         * If an event-specific template and a global template point to the same
         * approved Meta template/language/type, keep the event-specific record.
         * Global templates remain available as fallbacks for templates that the
         * event has not overridden.
         */
        return $templates
            ->unique(function (MessageTemplate $template): string {
                return implode('|', [
                    strtolower((string) $template->type),
                    strtolower((string) $template->whatsapp_template_name),
                    strtolower((string) ($template->whatsapp_language_code ?? '')),
                ]);
            })
            ->mapWithKeys(function (MessageTemplate $template) use ($eventId): array {
                $providerName = (string) $template->whatsapp_template_name;
                $language = strtoupper((string) ($template->whatsapp_language_code ?? ''));
                $scope = (int) ($template->event_id ?? 0) === $eventId
                    ? 'Event'
                    : 'Global';

                $label = "{$template->name} — {$providerName}";

                if ($language !== '') {
                    $label .= " ({$language})";
                }

                $label .= " [{$scope}]";

                return [
                    $template->id => $label,
                ];
            })
            ->toArray();
    }

    protected function renderMessageTemplate(MessageTemplate $template, Invitee $invitee): string
    {
        if ($template->channel === 'sms' && array_key_exists($template->type, \App\Support\DefaultSmsTemplates::ORIGINALS)) {
            return \App\Support\EliveMessagePlaceholders::render(
                \App\Support\DefaultSmsTemplates::resolve($template->type, (int) $invitee->event_id), $invitee
            );
        }

        $message = app(MessageTemplateRenderer::class)
            ->render($template->content, $invitee);

        return $this->replaceMessagePlaceholders($message, $invitee);
    }

    protected function sendInviteeMessageUsingTemplate(
        Invitee $invitee,
        string $channel,
        string $templateType,
        bool $notifySkipped = true,
        ?int $messageTemplateId = null,
        bool $claimAlreadyAcquired = false,
    ): array {
        $invitee->loadMissing(['event', 'cardType', 'latestGeneratedCard']);

        if (! in_array($channel, ['sms', 'whatsapp'], true)) {
            return [
                'status' => 'failed',
                'type' => 'danger',
                'title' => 'Invalid channel',
                'body' => 'Please choose SMS or WhatsApp.',
            ];
        }

        $template = $this->resolveMessageTemplate($channel, $templateType, $messageTemplateId);

        if (! $template) {
            return [
                'status' => 'failed',
                'type' => 'danger',
                'title' => 'Template not found',
                'body' => "No active {$channel} {$templateType} template found for this event. Create it from the Message Templates tab.",
            ];
        }

        $effectiveTemplateType = $template->type ?: $templateType;
        if ($channel === 'sms' && ! $invitee->event?->allowsSms($effectiveTemplateType)) {
            return ['status' => 'skipped', 'type' => 'warning', 'title' => 'SMS disabled', 'body' => 'This SMS type is disabled for the event.'];
        }

        $message = $this->renderMessageTemplate($template, $invitee);

        if ($effectiveTemplateType === MessageTemplate::TYPE_INVITATION) {
            if ($channel === MessageTemplate::CHANNEL_SMS) {
                SendInvitationSmsJob::dispatch(
                    eventId: $invitee->event_id,
                    inviteeId: $invitee->id,
                    customMessage: $message,
                );

                $this->safeUpdateInvitee($invitee, [
                    'last_message_channel' => 'sms',
                    'last_message_status' => 'queued',
                    'message_status' => 'queued',
                    'sms_status' => Invitee::SMS_STATUS_PENDING,
                ]);

                return [
                    'status' => 'queued',
                    'type' => 'success',
                    'title' => 'Invitation SMS queued',
                    'body' => 'The invitation SMS was queued for background delivery.',
                ];
            }

            if (! Schema::hasTable('whatsapp_template_sends')) {
                return [
                    'status' => 'failed',
                    'type' => 'danger',
                    'title' => 'WhatsApp tracking unavailable',
                    'body' => 'Run the WhatsApp tracking migrations first.',
                ];
            }

            $queueResult = app(\App\Services\WhatsAppInvitationQueueService::class)
                ->queue($invitee, $template, $claimAlreadyAcquired);

            if ($queueResult['status'] !== 'queued') {
                return $queueResult;
            }

            $this->safeUpdateInvitee($invitee, [
                'last_message_channel' => 'whatsapp',
                'last_message_status' => 'queued',
                'message_status' => 'queued',
                'whatsapp_status' => 'queued',
            ]);

            return [
                'status' => 'queued',
                'type' => 'success',
                'title' => 'WhatsApp invitation queued',
                'body' => 'The WhatsApp invitation was queued for background delivery.',
            ];
        }

        if ($channel === 'sms') {
            return $this->sendSmsUsingTemplate($invitee, $effectiveTemplateType, $message);
        }

        return $this->recordWhatsappUsingTemplate(
            invitee: $invitee,
            template: $template,
            message: $message,
            templateType: $effectiveTemplateType,
        );
    }

    protected function sendSmsUsingTemplate(Invitee $invitee, string $templateType, string $message): array
    {
        try {
            if (config('scheduled_sms.enabled', false)
                && in_array($templateType, ['rsvp_pending_reminder', 'attending_reminder', 'event_day_reminder', 'thank_you'], true)) {
                $result = app(SmsService::class)->sendCustomMessage($invitee, $message, $templateType);
                $status = $result['status'] ?? 'failed';

                return [
                    'status' => $status === 'logged' ? 'logged' : ($status === 'skipped' ? 'skipped' : (($result['success'] ?? false) ? 'sent' : 'failed')),
                    'type' => ($result['success'] ?? false) ? 'success' : ($status === 'skipped' ? 'warning' : 'danger'),
                    'title' => $result['notification_title'] ?? ($status === 'skipped' ? 'SMS skipped' : 'SMS failed'),
                    'body' => ($result['success'] ?? false)
                        ? ($result['notification_body'] ?? 'SMS request processed.')
                        : ($status === 'skipped' ? 'A prior message attempt already exists.' : 'SMS submission could not be confirmed. Review the message history.'),
                ];
            }

            $response = $this->sendCardLinkBySms($invitee, $message);

            if (($response['status'] ?? null) !== 'failed') {
                $response['title'] = match ($templateType) {
                    'invitation' => $response['title'] ?? 'SMS invitation sent',
                    'thank_you' => 'SMS thank you message sent',
                    'welcome_checkin' => 'Welcome SMS sent',
                    default => 'SMS message sent',
                };
            }

            return $response;
        } catch (Throwable $e) {
            return [
                'status' => 'failed',
                'type' => 'danger',
                'title' => 'SMS failed',
                'body' => $e->getMessage(),
            ];
        }
    }

    protected function recordWhatsappUsingTemplate(
        Invitee $invitee,
        MessageTemplate $template,
        string $message,
        string $templateType = 'invitation',
    ): array {
        $invitee->loadMissing(['latestGeneratedCard', 'cardType', 'event']);

        if ($invitee->card_status !== Invitee::CARD_STATUS_ACTIVE) {
            return [
                'status' => 'skipped',
                'type' => 'warning',
                'title' => 'Invitee not active',
                'body' => 'This invitee card is not active, so the WhatsApp message was not sent.',
            ];
        }

        $requiresShortCode = in_array($templateType, [
            'invitation',
            'rsvp_pending_reminder',
        ], true);

        if ($requiresShortCode && blank($invitee->short_code)) {
            return [
                'status' => 'failed',
                'type' => 'danger',
                'title' => 'Missing private link',
                'body' => 'This WhatsApp template requires the invitee short code/private invitation link.',
            ];
        }

        if (blank(WhatsAppPhone::normalize($invitee->phone))) {
            return [
                'status' => 'failed',
                'type' => 'danger',
                'title' => 'Invalid phone number',
                'body' => 'Enter a Tanzanian mobile number or a WhatsApp number with its country code.',
            ];
        }

        return $this->sendWhatsappCloudMessage(
            invitee: $invitee,
            message: $message,
            template: $template,
            templateType: $templateType,
        );
    }


    /**
     * Queue automatic card generation for a single invitee.
     *
     * This is used after manual add, Excel import, and card-sensitive edits.
     * It keeps the UI actions safe by avoiding duplicate generation jobs where possible.
     */
    protected function queueAutomaticCardGeneration(Invitee $invitee, bool $forceRegenerate = false): void
    {
        try {
            $invitee->refresh();

            if (! $forceRegenerate && $this->inviteeHasUsableGeneratedCard($invitee)) {
                return;
            }

            if ($this->isInviteeCardGenerating($invitee)) {
                return;
            }

            $this->ensureInviteeQrCode($invitee);

            $invitee->refresh();

            $this->prepareGeneratedCardForQueue($invitee);

            GenerateInviteeCardJob::dispatch($invitee->id);
        } catch (Throwable $e) {
            report($e);

            $this->brandedNotification()
                ->title('eLive Card • Invitee saved, but card generation was not started')
                ->body($e->getMessage())
                ->warning()
                ->persistent()
                ->send();
        }
    }


    protected function inviteeQrExists(Invitee $invitee): bool
    {
        $qrPath = $this->normalizePublicStoragePath($invitee->qr_code_path ?: $invitee->qr_code);

        return filled($qrPath) && Storage::disk('public')->exists($qrPath);
    }

    protected function generatedCardFileExists(Invitee $invitee): bool
    {
        $invitee->loadMissing('latestGeneratedCard');

        $path = $this->generatedCardStoragePath($invitee);

        return filled($path) && Storage::disk('public')->exists($path);
    }

    protected function generatedCardStoragePath(Invitee $invitee): ?string
    {
        $invitee->loadMissing('latestGeneratedCard');

        $card = $invitee->latestGeneratedCard;

        if (! $card) {
            return null;
        }

        $possiblePaths = [
            $card->file_path ?? null,
            $card->card_path ?? null,
            $card->path ?? null,
            $card->generated_card_path ?? null,
        ];

        foreach ($possiblePaths as $path) {
            $normalizedPath = $this->normalizePublicStoragePath($path);

            if (filled($normalizedPath)) {
                return $normalizedPath;
            }
        }

        return null;
    }

    protected function normalizePublicStoragePath(?string $path): ?string
    {
        if (blank($path)) {
            return null;
        }

        $path = trim($path);

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            $urlPath = parse_url($path, PHP_URL_PATH);
            $path = is_string($urlPath) ? $urlPath : $path;
        }

        $path = ltrim($path, '/');

        foreach (['storage/', 'public/'] as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $path = substr($path, strlen($prefix));
            }
        }

        return filled($path) ? $path : null;
    }

    protected function buildInvitationMessage(Invitee $invitee): string
    {
        return \App\Support\EliveMessagePlaceholders::render(
            \App\Support\DefaultSmsTemplates::resolve('invitation', (int) $invitee->event_id),
            $invitee
        );
    }

    protected function replaceMessagePlaceholders(string $message, Invitee $invitee): string
    {
        $invitee->loadMissing(['cardType', 'event']);

        $event = $invitee->event ?? $this->getOwnerRecord();

        return str_replace(
            [
                '#NAME#',
                '#EVENT_NAME#',
                '#EVENT_DATE#',
                '#EVENT_TIME#',
                '#EVENT_VENUE#',
                '#VENUE#',
                '#INVITATION_LINK#',
                '#PRIVATE_INVITATION_URL#',
                '#RSVP_LINK#',
                '#SERIAL_NUMBER#',
                '#CARD_TYPE#',
                '#GUEST_COUNT#',
                '#ALLOWED_GUESTS#',
                '#TABLE_NUMBER#',
            ],
            [
                (string) ($invitee->name ?? 'Mgeni'),
                (string) ($event?->name ?? $event?->title ?? 'our event'),
                $this->formatWhatsappEventDate($event),
                $this->formatWhatsappEventTime($event),
                (string) ($event?->venue_name ?? $event?->venue ?? '-'),
                (string) ($event?->venue_name ?? $event?->venue ?? '-'),
                $this->privateInvitationUrl($invitee),
                $this->privateInvitationUrl($invitee),
                filled($invitee->rsvp_token) ? route('invitee.rsvp', $invitee->rsvp_token) : '-',
                (string) ($invitee->serial_number ?? '-'),
                (string) ($invitee->cardType?->name ?? '-'),
                (string) ($invitee->allowed_guests ?? 1),
                (string) ($invitee->allowed_guests ?? 1),
                (string) ($invitee->table_number ?? '-'),
            ],
            $message
        );
    }

    protected function recordCardMessageAsSent(
        Invitee $invitee,
        string $channel,
        string $message,
        bool $notifySkipped = true,
    ): array {
        $invitee->loadMissing(['latestGeneratedCard', 'cardType', 'event']);

        if ($invitee->card_status !== Invitee::CARD_STATUS_ACTIVE) {
            return [
                'status' => 'skipped',
                'type' => 'warning',
                'title' => 'Invitee not active',
                'body' => 'This invitee card is not active, so the invitation was not sent.',
            ];
        }

        if (blank($invitee->short_code)) {
            return [
                'status' => 'failed',
                'type' => 'danger',
                'title' => 'Missing private link',
                'body' => 'This invitee has no short code/private invitation link.',
            ];
        }

        if (! in_array($channel, ['sms', 'whatsapp'], true)) {
            return [
                'status' => 'failed',
                'type' => 'danger',
                'title' => 'Invalid channel',
                'body' => 'Please choose SMS or WhatsApp.',
            ];
        }

        if ($channel === 'sms') {
            return $this->sendCardLinkBySms($invitee, $message);
        }

        return $this->sendWhatsappCloudMessage(
            invitee: $invitee,
            message: $message,
            template: null,
            templateType: 'invitation',
        );
    }

    protected function sendWhatsappCloudMessage(
        Invitee $invitee,
        string $message,
        ?MessageTemplate $template = null,
        string $templateType = 'invitation',
    ): array {
        $accessToken = config('services.whatsapp.access_token') ?: env('WHATSAPP_ACCESS_TOKEN');
        $phoneNumberId = config('services.whatsapp.phone_number_id') ?: env('WHATSAPP_PHONE_NUMBER_ID');

        if (blank($accessToken) || blank($phoneNumberId)) {
            return [
                'status' => 'failed',
                'type' => 'danger',
                'title' => 'WhatsApp not configured',
                'body' => 'Set WHATSAPP_ACCESS_TOKEN and WHATSAPP_PHONE_NUMBER_ID in your production environment.',
            ];
        }

        $phone = WhatsAppPhone::normalize($invitee->phone);

        if (blank($phone)) {
            return [
                'status' => 'failed',
                'type' => 'danger',
                'title' => 'Invalid phone number',
                'body' => 'This invitee phone number is invalid.',
            ];
        }

        $providerTemplateName = trim((string) ($template?->whatsapp_template_name ?? ''));

        /*
         * For real WhatsApp invitations, approved Meta templates are recommended.
         * If this message came from a saved WhatsApp template and no provider
         * template name is configured, stop instead of silently sending text.
         */
        if (blank($providerTemplateName) && $template instanceof MessageTemplate) {
            return [
                'status' => 'failed',
                'type' => 'danger',
                'title' => 'WhatsApp template missing',
                'body' => 'This WhatsApp message template has no approved provider template name. Add the exact Meta template name in the Message Templates tab.',
            ];
        }

        $messageType = $this->messageLogTypeFromTemplateType($templateType);

        $logId = $this->createMessageLog(
            invitee: $invitee,
            channel: 'whatsapp',
            message: $message,
            status: 'sending',
            errorMessage: null,
            messageType: $messageType,
        );

        $this->safeUpdateInvitee($invitee, [
            'message_status' => 'sending',
            'whatsapp_status' => 'sending',
            'last_message_channel' => 'whatsapp',
            'last_message_body' => $message,
        ]);

        try {
            \App\Support\WhatsAppStagingRecipient::ensureAllowed($phone);

            $payload = $this->buildWhatsappCloudPayload(
                invitee: $invitee,
                phone: ltrim($phone, '+'),
                message: $message,
                template: $template,
                templateType: $templateType,
            );

            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->asJson()
                ->timeout(30)
                ->post(
                    rtrim((string) config('services.whatsapp.base_url', 'https://graph.facebook.com'), '/')
                    .'/'
                    .trim((string) config('services.whatsapp.api_version', 'v25.0'), '/')
                    ."/{$phoneNumberId}/messages",
                    $payload
                );

            $responseData = $response->json();

            if (! is_array($responseData)) {
                $responseData = [
                    'body' => $response->body(),
                ];
            }

            $providerMessageId = data_get($responseData, 'messages.0.id');

            if (! $response->successful() || blank($providerMessageId)) {
                $errorMessage = data_get($responseData, 'error.message')
                    ?: $response->body()
                    ?: 'WhatsApp API request failed.';

                $this->updateMessageLogAfterWhatsappSend(
                    logId: $logId,
                    status: 'failed',
                    providerMessageId: null,
                    responseData: [
                        'request_payload' => $payload,
                        'response' => $responseData,
                        'http_status' => $response->status(),
                    ],
                    errorMessage: $errorMessage,
                );

                $this->safeUpdateInvitee($invitee, [
                    'message_status' => 'failed',
                    'whatsapp_status' => 'failed',
                    'whatsapp_failed_at' => now(),
                    'last_message_channel' => 'whatsapp',
                    'last_message_body' => $message,
                ]);

                return [
                    'status' => 'failed',
                    'type' => 'danger',
                    'title' => 'WhatsApp failed',
                    'body' => $errorMessage,
                ];
            }

            $now = now();

            DB::transaction(function () use ($invitee, $message, $now, $logId, $providerMessageId, $responseData, $payload, $response): void {
                $this->safeUpdateInvitee($invitee, [
                    'message_status' => 'sent',
                    'sent_at' => $now,

                    'whatsapp_status' => 'sent',
                    'whatsapp_message_id' => $providerMessageId,
                    'whatsapp_sent_at' => $now,
                    'whatsapp_failed_at' => null,

                    'last_message_channel' => 'whatsapp',
                    'last_message_body' => $message,
                ]);

                $this->markLatestGeneratedCardAsSent($invitee, $now);

                $this->updateMessageLogAfterWhatsappSend(
                    logId: $logId,
                    status: 'sent',
                    providerMessageId: $providerMessageId,
                    responseData: [
                        'request_payload' => $payload,
                        'response' => $responseData,
                        'http_status' => $response->status(),
                    ],
                    errorMessage: null,
                );
            });

            return [
                'status' => 'sent',
                'type' => 'success',
                'title' => 'WhatsApp sent successfully',
                'body' => 'WhatsApp message sent to ' . $phone . '. Message ID: ' . $providerMessageId,
            ];
        } catch (Throwable $e) {
            $this->updateMessageLogAfterWhatsappSend(
                logId: $logId,
                status: 'failed',
                providerMessageId: null,
                responseData: [
                    'exception' => $e->getMessage(),
                ],
                errorMessage: $e->getMessage(),
            );

            $this->safeUpdateInvitee($invitee, [
                'message_status' => 'failed',
                'whatsapp_status' => 'failed',
                'whatsapp_failed_at' => now(),
                'last_message_channel' => 'whatsapp',
                'last_message_body' => $message,
            ]);

            return [
                'status' => 'failed',
                'type' => 'danger',
                'title' => 'WhatsApp failed',
                'body' => $e->getMessage(),
            ];
        }
    }

    protected function buildWhatsappCloudPayload(
        Invitee $invitee,
        string $phone,
        string $message,
        ?MessageTemplate $template = null,
        string $templateType = 'invitation',
    ): array {
        $providerTemplateName = trim((string) ($template?->whatsapp_template_name ?? ''));

        if ($providerTemplateName !== '') {
            $components = [];

            /*
             * Approved Meta templates currently used by eLive Card:
             *
             * event_invitation_en / event_invitation_sw
             * - image header
             * - 5 body parameters
             * - invitation buttons as approved in Meta
             *
             * contribution_card_sw
             * - image header
             * - 1 body parameter: invitee name
             * - no buttons
             */
            if (in_array($providerTemplateName, [
                'event_invitation_en',
                'event_invitation_sw',
                'contribution_card_sw',
                config('whatsapp_templates.invitation.name'),
                config('whatsapp_templates.contribution.name'),
            ], true)) {
                $headerImageUrl = $this->whatsappHeaderImageUrl($invitee);

                if (blank($headerImageUrl)) {
                    throw ValidationException::withMessages([
                        'whatsapp_header' => 'The selected WhatsApp template requires an image header, but no public card image was found.',
                    ]);
                }

                $components[] = [
                    'type' => 'header',
                    'parameters' => [
                        [
                            'type' => 'image',
                            'image' => [
                                'link' => $headerImageUrl,
                            ],
                        ],
                    ],
                ];
            }

            if (in_array($providerTemplateName, ['contribution_card_sw', config('whatsapp_templates.contribution.name')], true) || $templateType === 'contribution') {
                $components[] = [
                    'type' => 'body',
                    'parameters' => [
                        [
                            'type' => 'text',
                            'text' => (string) ($invitee->name ?? 'Mgeni'),
                        ],
                    ],
                ];
            } else {
                $components[] = [
                    'type' => 'body',
                    'parameters' => $this->buildWhatsappTemplateBodyParameters($invitee),
                ];

                foreach ($this->buildWhatsappTemplateButtonComponents($invitee, $templateType) as $buttonComponent) {
                    $components[] = $buttonComponent;
                }
            }

            return [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $phone,
                'type' => 'template',
                'template' => [
                    'name' => $providerTemplateName,
                    'language' => [
                        'code' => $this->whatsappTemplateLanguageCode($template),
                    ],
                    'components' => $components,
                ],
            ];
        }

        /*
         * Fallback for manual WhatsApp text messages only.
         * Invitation/reminder templates should normally have whatsapp_template_name.
         */
        return [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone,
            'type' => 'text',
            'text' => [
                'preview_url' => true,
                'body' => $message,
            ],
        ];
    }

    protected function buildWhatsappTemplateButtonComponents(Invitee $invitee, string $templateType): array
    {
        /*
         * These components must match the approved Meta template exactly.
         *
         * event_invitation_en button order:
         * 1. Quick Reply: Attending
         * 2. Quick Reply: Not Attending
         * 3. Dynamic URL: LOCATION
         *
         * Meta combines the configured URL prefix with the short-code suffix.
         */
        if (! in_array($templateType, [
            'invitation',
            'rsvp_pending_reminder',
        ], true)) {
            return [];
        }

        if (blank($invitee->short_code)) {
            throw ValidationException::withMessages([
                'short_code' => 'The invitee requires a short code before the WhatsApp LOCATION button can be generated.',
            ]);
        }

        return [
            [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => '0',
                'parameters' => [
                    [
                        'type' => 'payload',
                        'payload' => 'rsvp_attending',
                    ],
                ],
            ],
            [
                'type' => 'button',
                'sub_type' => 'quick_reply',
                'index' => '1',
                'parameters' => [
                    [
                        'type' => 'payload',
                        'payload' => 'rsvp_not_attending',
                    ],
                ],
            ],
            [
                'type' => 'button',
                'sub_type' => 'url',
                'index' => '2',
                'parameters' => [
                    [
                        'type' => 'text',
                        'text' => (string) $invitee->short_code,
                    ],
                ],
            ],
        ];
    }

    protected function whatsappTemplateLanguageCode(?MessageTemplate $template): string
    {
        if (
            $template instanceof MessageTemplate
            && Schema::hasColumn($template->getTable(), 'whatsapp_language_code')
            && filled($template->whatsapp_language_code ?? null)
        ) {
            return (string) $template->whatsapp_language_code;
        }

        return (string) config('services.whatsapp.template_language', 'en');
    }

    protected function whatsappHeaderImageUrl(Invitee $invitee): ?string
    {
        $invitee->loadMissing(['latestGeneratedCard', 'event']);

        $cardUrl = $invitee->generated_card_url ?? null;

        if (filled($cardUrl)) {
            return $cardUrl;
        }

        $cardPath = $this->generatedCardStoragePath($invitee);

        if (filled($cardPath) && Storage::disk('public')->exists($cardPath)) {
            return Storage::disk('public')->url($cardPath);
        }

        $qrPath = $this->normalizePublicStoragePath($invitee->qr_code_path ?: $invitee->qr_code);

        if (filled($qrPath) && Storage::disk('public')->exists($qrPath)) {
            return Storage::disk('public')->url($qrPath);
        }

        /*
         * Fallback image for the Meta template header.
         * Put a public image here so Meta can fetch it:
         * public/images/whatsapp-template-header.jpg
         */
        return asset('images/whatsapp-template-header.jpg');
    }

    protected function buildWhatsappTemplateBodyParameters(Invitee $invitee): array
    {
        $invitee->loadMissing(['event', 'cardType']);

        $event = $invitee->event ?? $this->getOwnerRecord();

        /*
         * Meta template: event_invitation_en • English
         * Body variable order:
         * {{1}} Invitee name
         * {{2}} Event name
         * {{3}} Card type
         * {{4}} Venue
         * {{5}} Time
         *
         * Keep this list at exactly 5 parameters unless the Meta template is changed.
         */
        return [
            [
                'type' => 'text',
                'text' => (string) ($invitee->name ?? 'Mgeni'),
            ],
            [
                'type' => 'text',
                'text' => (string) ($event?->name ?? $event?->title ?? 'Tukio'),
            ],
            [
                'type' => 'text',
                'text' => (string) ($invitee->cardType?->name ?? '-'),
            ],
            [
                'type' => 'text',
                'text' => (string) ($event?->venue_name ?? $event?->venue ?? '-'),
            ],
            [
                'type' => 'text',
                'text' => $this->formatWhatsappEventTime($event),
            ],
        ];
    }

    protected function formatWhatsappEventDate($event): string
    {
        $date = $event?->event_date
            ?? $event?->date
            ?? $event?->starts_at
            ?? null;

        if (blank($date)) {
            return '-';
        }

        try {
            return \Carbon\Carbon::parse($date)->format('d M Y');
        } catch (Throwable) {
            return (string) $date;
        }
    }

    protected function formatWhatsappEventTime($event): string
    {
        $time = $event?->start_time
            ?? $event?->time
            ?? $event?->starts_at
            ?? null;

        if (blank($time)) {
            return '-';
        }

        try {
            return \Carbon\Carbon::parse($time)->format('h:i A');
        } catch (Throwable) {
            return (string) $time;
        }
    }

    protected function messageLogTypeFromTemplateType(string $templateType): string
    {
        return match ($templateType) {
            'contribution' => 'contribution_card',
            'rsvp_pending_reminder' => 'rsvp_pending_reminder',
            'attending_reminder' => 'attending_reminder',
            'event_day_reminder' => 'event_day_reminder',
            'welcome_checkin' => 'welcome_checkin',
            'thank_you' => 'thank_you',
            'custom' => 'custom',
            default => 'invitation_card',
        };
    }


    protected function updateMessageLogAfterWhatsappSend(
        ?int $logId,
        string $status,
        ?string $providerMessageId,
        array|string|null $responseData,
        ?string $errorMessage = null,
    ): void {
        if (! $logId || ! Schema::hasTable('message_logs')) {
            return;
        }

        $now = now();

        $data = [
            'status' => $status,
            'provider_message_id' => $providerMessageId,
            'provider_response' => is_array($responseData) ? json_encode($responseData) : $responseData,
            'response' => is_array($responseData) ? json_encode($responseData) : $responseData,
            'error_message' => $errorMessage,
            'error' => $errorMessage,
            'sent_at' => $status === 'sent' ? $now : null,
            'updated_at' => $now,
        ];

        $updateable = collect($data)
            ->filter(fn ($value, $key) => Schema::hasColumn('message_logs', $key))
            ->toArray();

        if (! empty($updateable)) {
            DB::table('message_logs')
                ->where('id', $logId)
                ->update($updateable);
        }
    }

    protected function sendCardLinkBySms(Invitee $invitee, string $message): array
    {
        try {
            $response = app(SmsService::class)->sendCardLink($invitee, $message);

            $now = now();

            $this->safeUpdateInvitee($invitee->fresh() ?? $invitee, [
                'message_status' => 'sent',
                'sms_status' => Invitee::SMS_STATUS_SENT,
                'invitation_sms_status' => 'sent',
                'sent_at' => $now,
                'sms_sent_at' => $now,
                'last_message_channel' => 'sms',
                'last_message_body' => $message,
            ]);

            $this->markLatestGeneratedCardAsSent($invitee->fresh(['latestGeneratedCard']) ?? $invitee, $now);

            $driver = $response['driver'] ?? config('services.sms.driver', env('SMS_DRIVER', 'log'));
            $messageId = $response['message_id'] ?? $response['id'] ?? null;

            return [
                'status' => 'sent',
                'type' => 'success',
                'title' => $driver === 'log' ? 'SMS invitation logged' : 'SMS invitation sent',
                'body' => ($driver === 'log'
                    ? 'SMS logged only because SMS_DRIVER=log. '
                    : 'SMS sent successfully. ')
                    . ($messageId ? "Message ID: {$messageId}. " : '')
                    . "Link: {$this->privateInvitationUrl($invitee)}",
            ];
        } catch (Throwable $e) {
            $now = now();

            $this->safeUpdateInvitee($invitee, [
                'message_status' => 'failed',
                'sms_status' => Invitee::SMS_STATUS_FAILED,
                'invitation_sms_status' => 'failed',
                'sms_error' => $e->getMessage(),
                'last_message_channel' => 'sms',
                'last_message_body' => $message,
            ]);

            // SmsService already records a failed message log. This fallback is only for safety.
            if (! Schema::hasTable('message_logs')) {
                return [
                    'status' => 'failed',
                    'type' => 'danger',
                    'title' => 'SMS failed',
                    'body' => $e->getMessage(),
                ];
            }

            return [
                'status' => 'failed',
                'type' => 'danger',
                'title' => 'SMS failed',
                'body' => $e->getMessage(),
            ];
        }
    }

    protected function markLatestGeneratedCardAsSent(Invitee $invitee, $sentAt = null): void
    {
        $sentAt ??= now();
        $invitee->loadMissing('latestGeneratedCard');

        if ($invitee->latestGeneratedCard && method_exists($invitee->latestGeneratedCard, 'markAsSent')) {
            $invitee->latestGeneratedCard->markAsSent();
            return;
        }

        if ($invitee->latestGeneratedCard) {
            $invitee->latestGeneratedCard->forceFill([
                'status' => GeneratedCard::STATUS_SENT,
                'sent_at' => $sentAt,
            ])->saveQuietly();
        }
    }

    protected function createMessageLog(
        Invitee $invitee,
        string $channel,
        string $message,
        string $status,
        ?string $errorMessage = null,
        string $messageType = 'invitation_card',
    ): ?int {
        if (! Schema::hasTable('message_logs')) {
            return null;
        }

        $now = now();

        /*
         * Your existing message_logs table has some required columns such as `type`.
         * Keep this insert defensive so it works with older/newer table structures.
         */
        $data = [
            'event_id' => $invitee->event_id,
            'invitee_id' => $invitee->id,
            'channel' => $channel,
            'type' => $messageType,
            'recipient' => WhatsAppPhone::normalize($invitee->phone) ?: $invitee->phone,
            'phone' => WhatsAppPhone::normalize($invitee->phone) ?: $invitee->phone,
            'message' => $message,
            'body' => $message,
            'status' => $status,
            'provider_message_id' => null,
            'provider' => $channel === 'whatsapp' ? 'WhatsApp Cloud API' : null,
            'error_message' => $errorMessage,
            'error' => $errorMessage,
            'sent_by' => Auth::id(),
            'user_id' => Auth::id(),
            'sent_at' => $status === 'sent' ? $now : null,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        $insertable = collect($data)
            ->filter(fn ($value, $key) => Schema::hasColumn('message_logs', $key))
            ->toArray();

        if (Schema::hasColumn('message_logs', 'type') && blank($insertable['type'] ?? null)) {
            $insertable['type'] = $messageType;
        }

        if (Schema::hasColumn('message_logs', 'channel') && blank($insertable['channel'] ?? null)) {
            $insertable['channel'] = $channel;
        }

        if (Schema::hasColumn('message_logs', 'status') && blank($insertable['status'] ?? null)) {
            $insertable['status'] = $status;
        }

        return DB::table('message_logs')->insertGetId($insertable);
    }

    protected function safeUpdateInvitee(Invitee $invitee, array $data): void
    {
        $filtered = collect($data)
            ->filter(fn ($value, $key) => Schema::hasColumn($invitee->getTable(), $key))
            ->toArray();

        if (! empty($filtered)) {
            $invitee->forceFill($filtered)->saveQuietly();
            $invitee->refresh();
        }
    }

    protected function privateInvitationUrl(Invitee $invitee): string
    {
        if (filled($invitee->short_code)) {
            return route('invitee.page', $invitee->short_code);
        }

        return '-';
    }

    protected function importInviteesFromExcel(mixed $file): void
    {
        if (! $file instanceof TemporaryUploadedFile) {
            $this->brandedNotification()
                ->title('eLive Card • Invalid Excel upload')
                ->body('Please upload the Excel file again.')
                ->danger()
                ->send();

            return;
        }

        $fullPath = $file->getRealPath();

        if (! $fullPath || ! file_exists($fullPath)) {
            $this->brandedNotification()
                ->title('eLive Card • Excel file not found')
                ->body('The temporary uploaded file could not be found. Please upload again.')
                ->danger()
                ->send();

            return;
        }

        $spreadsheet = IOFactory::load($fullPath);
        $rows = collect($spreadsheet->getActiveSheet()->toArray(null, true, true, true));

        if ($rows->count() < 2) {
            $this->brandedNotification()
                ->title('eLive Card • Empty Excel file')
                ->body('The Excel file must contain headings and at least one invitee row.')
                ->danger()
                ->send();

            return;
        }

        $headingRow = collect($rows->first());

        $headings = $headingRow
            ->mapWithKeys(function ($heading, $columnLetter) {
                $cleanHeading = Str::of((string) $heading)
                    ->trim()
                    ->lower()
                    ->replace(' ', '_')
                    ->replace('-', '_')
                    ->toString();

                return [$columnLetter => $cleanHeading];
            })
            ->filter()
            ->toArray();

        $requiredColumns = ['name', 'phone', 'card_type'];

        foreach ($requiredColumns as $column) {
            if (! in_array($column, $headings, true)) {
                $this->brandedNotification()
                    ->title('eLive Card • Missing required column')
                    ->body("Your Excel file is missing the required column: {$column}")
                    ->danger()
                    ->send();

                return;
            }
        }

        $eventId = $this->getOwnerRecord()->id;

        $created = 0;
        $skipped = 0;
        $errors = [];
        $namesInFile = [];

        foreach ($rows->skip(1) as $rowIndex => $row) {
            $rowNumber = $rowIndex + 1;

            $data = [];

            foreach ($headings as $columnLetter => $heading) {
                $data[$heading] = isset($row[$columnLetter])
                    ? trim((string) $row[$columnLetter])
                    : null;
            }

            $name = trim((string) ($data['name'] ?? ''));
            $rawPhone = trim((string) ($data['phone'] ?? ''));
            $phone = WhatsAppPhone::normalize($rawPhone);
            $cardTypeName = trim((string) ($data['card_type'] ?? ''));
            $allowedGuestsValue = trim((string) ($data['allowed_guests'] ?? ''));

            if (blank($name) && blank($rawPhone) && blank($cardTypeName)) {
                continue;
            }

            if (blank($name)) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: name is required.";
                continue;
            }

            if (blank($rawPhone)) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: phone is required.";
                continue;
            }

            if (blank($phone)) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: phone '{$rawPhone}' is invalid. Include the country code for international WhatsApp numbers.";
                continue;
            }

            if (blank($cardTypeName)) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: card_type is required.";
                continue;
            }

            $normalizedName = $this->normalizeName($name);

            if (in_array($normalizedName, $namesInFile, true)) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: invitee name '{$name}' is duplicated in this Excel file.";
                continue;
            }

            $namesInFile[] = $normalizedName;

            $existingInvitee = Invitee::query()
                ->where('event_id', $eventId)
                ->whereRaw('LOWER(TRIM(name)) = ?', [$normalizedName])
                ->first();

            if ($existingInvitee) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: invitee name '{$name}' already exists for this event.";
                continue;
            }

            $cardType = CardType::where('event_id', $eventId)
                ->where('is_active', true)
                ->whereRaw('LOWER(TRIM(name)) = ?', [$this->normalizeName($cardTypeName)])
                ->first();

            if (! $cardType) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: card type '{$cardTypeName}' was not found or is inactive for this event.";
                continue;
            }

            if (
                $allowedGuestsValue !== ''
                && (! ctype_digit($allowedGuestsValue) || (int) $allowedGuestsValue < 1)
            ) {
                $skipped++;
                $errors[] = "Row {$rowNumber}: allowed_guests must be a whole number greater than zero.";
                continue;
            }

            $allowedGuests = $allowedGuestsValue !== ''
                ? (int) $allowedGuestsValue
                : max(1, (int) ($cardType->allowed_people ?? 1));

            $invitee = Invitee::create($this->prepareInviteeData([
                'name' => $name,
                'phone' => $phone,
                'email' => $data['email'] ?? null,
                'card_type_id' => $cardType->id,
                'allowed_guests' => $allowedGuests,
                'category' => $data['category'] ?? null,
                'table_number' => $data['table_number'] ?? null,
            ]));

            AuditLogService::created(
                subject: $invitee,
                eventId: $invitee->event_id,
                description: 'Invitee was imported from Excel.',
                metadata: [
                    'source' => 'excel',
                    'row_number' => $rowNumber,
                    'card_type_id' => $invitee->card_type_id,
                ],
            );

            $this->queueAutomaticCardGeneration($invitee);

            $created++;
        }

        $message = "Imported: {$created}. Skipped: {$skipped}.";

        if (! empty($errors)) {
            $message .= "\n\n" . collect($errors)->take(5)->implode("\n");

            if (count($errors) > 5) {
                $message .= "\n...and more.";
            }
        }

        AuditLogService::system(
            action: 'invitees_excel_imported',
            description: 'Invitee Excel import was completed.',
            eventId: $eventId,
            metadata: [
                'created' => $created,
                'skipped' => $skipped,
                'error_count' => count($errors),
            ],
        );

        $this->brandedNotification()
            ->title('eLive Card • Excel import: '.($created + $skipped).' rows processed')
            ->body($message)
            ->color($skipped > 0 ? 'warning' : 'success')
            ->persistent()
            ->send();
    }

    protected function ensureInviteeQrCode(Invitee $invitee): void
    {
        if (method_exists($invitee, 'generateQrCode')) {
            $invitee->generateQrCode();
            $invitee->refresh();

            return;
        }

        if (blank($invitee->short_code)) {
            $invitee->forceFill([
                'short_code' => $this->generateUniqueShortCode(),
            ])->saveQuietly();

            $invitee->refresh();
        }

        if (blank($invitee->serial_number)) {
            $invitee->forceFill([
                'serial_number' => $this->generateUniqueSerialNumber(),
            ])->saveQuietly();

            $invitee->refresh();
        }

        $qrPath = 'events/' . $invitee->event_id . '/qr-codes/' . $invitee->serial_number . '.png';

        if (Storage::disk('public')->exists($qrPath)) {
            $invitee->forceFill([
                'qr_code_path' => $qrPath,
                'qr_code' => $qrPath,
            ])->saveQuietly();

            return;
        }

        Storage::disk('public')->makeDirectory('events/' . $invitee->event_id . '/qr-codes');

        $qrContent = route('invitee.page', $invitee->short_code);

        $qrImage = QrCode::format('png')
            ->size(500)
            ->margin(2)
            ->generate($qrContent);

        Storage::disk('public')->put($qrPath, $qrImage);

        $invitee->forceFill([
            'qr_code_path' => $qrPath,
            'qr_code' => $qrPath,
        ])->saveQuietly();
    }

    protected function isInviteeCardGenerating(Invitee $invitee): bool
    {
        $invitee->loadMissing('latestGeneratedCard');

        return in_array($invitee->latestGeneratedCard?->status, [
            GeneratedCard::STATUS_PENDING,
            GeneratedCard::STATUS_GENERATING,
        ], true);
    }

    protected function inviteeHasUsableGeneratedCard(Invitee $invitee): bool
    {
        $cards = GeneratedCard::query()
            ->where('event_id', $invitee->event_id)
            ->where('invitee_id', $invitee->id)
            ->whereIn('status', [GeneratedCard::STATUS_GENERATED, GeneratedCard::STATUS_SENT])
            ->latest('updated_at')
            ->get();

        foreach ($cards as $card) {
            $possiblePaths = [
                $card->file_path ?? null,
                $card->card_path ?? null,
                $card->path ?? null,
                $card->generated_card_path ?? null,
            ];

            foreach ($possiblePaths as $path) {
                $normalizedPath = $this->normalizePublicStoragePath($path);

                if (filled($normalizedPath) && Storage::disk('public')->exists($normalizedPath)) {
                    return true;
                }
            }
        }

        return false;
    }

    protected function prepareGeneratedCardForQueue(Invitee $invitee): GeneratedCard
    {
        $templateId = app(\App\Services\CardGenerationService::class)
            ->resolveTemplateForEvent($this->getOwnerRecord())->id;

        /*
        |--------------------------------------------------------------------------
        | Important
        |--------------------------------------------------------------------------
        | Do not use GeneratedCard::create() here.
        |
        | The generated_cards table has a unique rule for:
        | invitee_id + card_template_id
        |
        | If a generated card already exists, create() causes a duplicate key error.
        | updateOrCreate() safely reuses the existing record and marks it as generating.
        */
        return GeneratedCard::updateOrCreate(
            [
                'invitee_id' => $invitee->id,
                'card_template_id' => $templateId,
            ],
            [
                'event_id' => $this->getOwnerRecord()->id,
                'status' => GeneratedCard::STATUS_PENDING,
                'generated_at' => null,
                'sent_at' => null,
            ]
        );
    }

    protected function prepareInviteeData(array $data): array
    {
        $data['event_id'] = $this->getOwnerRecord()->id;

        $data['name'] = trim(
            preg_replace('/\s+/', ' ', (string) ($data['name'] ?? '')) ?? ''
        );

        if ($data['name'] === '') {
            throw ValidationException::withMessages([
                'name' => 'Invitee name is required.',
            ]);
        }

        $data['phone'] = WhatsAppPhone::normalize($data['phone'] ?? null);

        if (! $data['phone']) {
            throw ValidationException::withMessages([
                'phone' => 'Enter a Tanzanian mobile number or a WhatsApp number with its country code.',
            ]);
        }

        if (! empty($data['card_type_id'])) {
            $cardType = CardType::query()
                ->whereKey($data['card_type_id'])
                ->where('event_id', $this->getOwnerRecord()->id)
                ->where('is_active', true)
                ->first();

            if (! $cardType) {
                throw ValidationException::withMessages([
                    'card_type_id' => 'Please select a valid active card type for this event.',
                ]);
            }

            $data['allowed_guests'] = filled($data['allowed_guests'] ?? null)
                ? $data['allowed_guests']
                : ($cardType->allowed_people ?? 1);
        }

        $data['serial_number'] = filled($data['serial_number'] ?? null)
            ? $this->normalizeSerialNumber($data['serial_number'])
            : $this->generateUniqueSerialNumber();
        $data['short_code'] = $data['short_code'] ?? $this->generateUniqueShortCode();

        if (empty($data['qr_token'])) {
            $data['qr_token'] = Str::random(64);
        }

        if (empty($data['qr_token_hash'])) {
            $data['qr_token_hash'] = hash('sha256', $data['qr_token']);
        }

        $data['rsvp_status'] = $data['rsvp_status'] ?? Invitee::RSVP_PENDING;
        $data['card_status'] = $data['card_status'] ?? Invitee::CARD_STATUS_ACTIVE;
        $data['message_status'] = $data['message_status'] ?? 'not_sent';
        $data['sms_status'] = $data['sms_status'] ?? Invitee::SMS_STATUS_NOT_SENT;
        $data['invitation_sms_status'] = $data['invitation_sms_status'] ?? 'pending';
        $data['reminder_sms_status'] = $data['reminder_sms_status'] ?? 'pending';
        $data['final_sms_status'] = $data['final_sms_status'] ?? 'pending';
        $data['rsvp_token'] = $data['rsvp_token'] ?? Str::random(48);
        $data['confirmed_guests'] = max(0, (int) ($data['confirmed_guests'] ?? 0));
        $data['checked_in_count'] = max(0, (int) ($data['checked_in_count'] ?? 0));
        $data['allowed_guests'] = max(1, (int) ($data['allowed_guests'] ?? 1));

        if ($data['confirmed_guests'] > $data['allowed_guests']) {
            $data['confirmed_guests'] = $data['allowed_guests'];
        }

        return $data;
    }

    protected function validateNoDuplicateInviteeName(?string $name, ?int $ignoreInviteeId = null): void
    {
        if (blank($name)) {
            return;
        }

        $normalizedName = $this->normalizeName($name);

        $exists = Invitee::where('event_id', $this->getOwnerRecord()->id)
            ->when($ignoreInviteeId, fn ($query) => $query->where('id', '!=', $ignoreInviteeId))
            ->whereRaw('LOWER(TRIM(name)) = ?', [$normalizedName])
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages([
                'name' => "Invitee name '{$name}' already exists for this event.",
            ]);
        }
    }

    protected function normalizeName(string $name): string
    {
        $name = trim($name);
        $name = preg_replace('/\s+/', ' ', $name) ?? '';

        return mb_strtolower($name);
    }

    protected function generateUniqueSerialNumber(): string
    {
        /*
         * Simple random serial number for manual gate check-in.
         *
         * Format:
         * ELV-483927
         *
         * The number is unique within the current event, so the same number can
         * still be used in another event without affecting this event's gate search.
         */
        do {
            $serialNumber = 'ELV-' . random_int(100000, 999999);
        } while (
            Invitee::where('event_id', $this->getOwnerRecord()->id)
                ->where('serial_number', $serialNumber)
                ->exists()
        );

        return $serialNumber;
    }

    protected function normalizeSerialNumber(?string $serialNumber): ?string
    {
        if (blank($serialNumber)) {
            return null;
        }

        $serialNumber = strtoupper(trim($serialNumber));
        $serialNumber = preg_replace('/\s+/', '', $serialNumber);

        if (preg_match('/^\d{6}$/', $serialNumber)) {
            return 'ELV-' . $serialNumber;
        }

        if (preg_match('/^ELV-\d{6}$/', $serialNumber)) {
            return $serialNumber;
        }

        return $serialNumber;
    }

    protected function generateUniqueShortCode(): string
    {
        do {
            $shortCode = strtoupper(Str::random(6));
        } while (Invitee::where('short_code', $shortCode)->exists());

        return $shortCode;
    }
}
