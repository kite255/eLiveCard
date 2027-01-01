<?php

namespace App\Filament\Resources;

use App\Filament\Resources\EventResource\Pages;
use App\Filament\Resources\EventResource\RelationManagers;
use App\Models\Event;
use App\Models\User;
use App\Support\EliveMessagePlaceholders;
use App\Support\InvitationCoverPreview;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Infolists;
use Filament\Infolists\Infolist;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class EventResource extends Resource
{
    protected static ?string $model = Event::class;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';

    protected static ?string $navigationGroup = 'Event Management';

    protected static ?string $navigationLabel = 'Events';

    protected static ?string $modelLabel = 'Event';

    protected static ?string $pluralModelLabel = 'Events';

    protected static ?int $navigationSort = 1;

    public const RELATION_ASSIGNED_USERS = 'assigned-users';
    public const RELATION_CARD_TYPES = 'card-types';
    public const RELATION_INVITEES = 'invitees';
    public const RELATION_INVITEE_UPLOADS = 'invitee-uploads';
    public const RELATION_CARD_TEMPLATES = 'card-templates';
    public const RELATION_GENERATED_CARDS = 'generated-cards';
    public const RELATION_MESSAGE_TEMPLATES = 'message-templates';
    public const RELATION_MESSAGE_LOGS = 'message-logs';
    public const RELATION_SMS_LOGS = 'sms-logs';
    public const RELATION_CHECK_INS = 'check-ins';
    public const RELATION_AUDIT_LOGS = 'activity-log';

    public static function shouldRegisterNavigation(): bool
    {
        return auth()->user()?->hasAnyRole([
            User::ROLE_SUPER_ADMIN,
            User::ROLE_EVENT_ADMIN,
            User::ROLE_CHECK_IN_OFFICER,
        ]) ?? false;
    }

    public static function canViewAny(): bool
    {
        return static::shouldRegisterNavigation();
    }

    public static function canCreate(): bool
    {
        return \App\Services\EventCardBilling::canManage(auth()->user());
    }

    public static function canEdit(Model $record): bool
    {
        return $record instanceof Event
            && (auth()->user()?->canManageEvent($record) ?? false);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof Event
            && (auth()->user()?->isSuperAdmin() ?? false);
    }

    public static function canView(Model $record): bool
    {
        if (! $record instanceof Event) {
            return false;
        }

        $user = auth()->user();

        if (! $user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        if ($user->isEventAdmin()) {
            return $user->canManageEvent($record);
        }

        if ($user->isCheckInOfficer()) {
            return $user->canCheckInForEvent($record);
        }

        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();
        $user = auth()->user();

        if (! $user) {
            return $query->whereRaw('1 = 0');
        }

        if ($user->isSuperAdmin()) {
            return $query;
        }

        if ($user->isEventAdmin()) {
            return $query->where(function (Builder $query) use ($user): void {
                $query
                    ->where('events.user_id', $user->getKey())
                    ->orWhereHas(
                        'assignedUsers',
                        function (Builder $assignment) use ($user): void {
                            $assignment
                                ->where('users.id', $user->getKey())
                                ->where('event_user.is_active', true);
                        }
                    );
            });
        }

        if ($user->isCheckInOfficer()) {
            return $query->whereHas(
                'assignedUsers',
                function (Builder $assignment) use ($user): void {
                    $assignment
                        ->where('users.id', $user->getKey())
                        ->where(
                            'event_user.role',
                            User::ROLE_CHECK_IN_OFFICER
                        )
                        ->where('event_user.is_active', true);
                }
            );
        }

        return $query->whereRaw('1 = 0');
    }

    private static function billingOrderForEvent(?Event $record): ?\App\Models\EventCardOrder
    {
        if (! $record?->exists || ! \App\Services\EventCardBilling::canManage(auth()->user()?->fresh())) {
            return null;
        }

        return \App\Models\EventCardOrder::query()->where('event_id', $record->id)->withSum('payments', 'amount')->first();
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\Section::make('Event Details')
                    ->description('Create and manage the main social event information.')
                    ->schema([
                        Forms\Components\Select::make('user_id')
                            ->label('Event Owner')
                            ->options(fn (): array => User::query()
                                ->where('is_active', true)
                                ->whereIn('role', [
                                    User::ROLE_SUPER_ADMIN,
                                    User::ROLE_EVENT_ADMIN,
                                ])
                                ->orderBy('name')
                                ->pluck('name', 'id')
                                ->toArray())
                            ->searchable()
                            ->preload()
                            ->default(fn (): ?int => auth()->id())
                            ->disabled(fn (): bool => ! (auth()->user()?->isSuperAdmin() ?? false))
                            ->dehydrated()
                            ->required()
                            ->helperText('Super Admin can assign the event owner. The designated Event Manager can manage the event after creation.'),

                        Forms\Components\TextInput::make('title')
                            ->label('Event Name')
                            ->required()
                            ->maxLength(255)
                            ->placeholder('Example: Nancy SendOff')
                            ->live(onBlur: true),

                        Forms\Components\Select::make('event_type')
                            ->label('Event Type')
                            ->options(Event::eventTypes())
                            ->required()
                            ->searchable()
                            ->preload(),

                        Forms\Components\DatePicker::make('event_date')
                            ->label('Event Date')
                            ->required()
                            ->native(false)
                            ->live(),

                        Forms\Components\TimePicker::make('start_time')
                            ->label('Start Time')
                            ->required()
                            ->seconds(false)
                            ->live(),

                        Forms\Components\TimePicker::make('end_time')
                            ->label('End Time')
                            ->seconds(false)
                            ->live()
                            ->helperText(function (Forms\Get $get): string {
                                if (blank($get('end_time')) || blank($get('event_date'))) {
                                    return 'Optional. Leave blank if the end time is not known. An earlier end time means the following day.';
                                }

                                try {
                                    $date = Carbon::parse($get('event_date'))->startOfDay();
                                    $end = Carbon::parse($get('end_time'));
                                    $start = filled($get('start_time')) ? Carbon::parse($get('start_time')) : null;

                                    if ($start && $end->format('H:i:s') <= $start->format('H:i:s')) {
                                        $date->addDay();
                                        return 'Ends the next day: '.$date->format('M j, Y').' at '.$end->format('g:i A').'.';
                                    }

                                    return 'Ends on '.$date->format('M j, Y').' at '.$end->format('g:i A').'.';
                                } catch (\Throwable) {
                                    return 'End times earlier than or equal to the start time are treated as the following day.';
                                }
                            }),

                        Forms\Components\Select::make('status')
                            ->label('Status')
                            ->options(Event::statuses())
                            ->default(Event::STATUS_DRAFT)
                            ->live()
                            ->required(),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Card Order & Billing')
                    ->description(fn (string $operation): string => $operation === 'create'
                        ? 'Required for every new event. Enter the agreed order details; use a zero price for a complimentary order. Initial payment is optional.'
                        : 'Update this event’s card order here. Enter order details for older events without billing. Previously recorded payments are preserved.')
                    ->visible(fn (string $operation): bool => in_array($operation, ['create', 'edit'], true) && \App\Services\EventCardBilling::canManage(auth()->user()))
                    ->schema([
                        ...\App\Support\CardOrderFields::schema('billing_'),
                        Forms\Components\Placeholder::make('billing_payment_summary')->label('Saved payment summary')
                            ->visible(fn (string $operation): bool => $operation === 'edit' && \App\Services\EventCardBilling::canManage(auth()->user()))
                            ->content(function (?Event $record): string {
                                $order = static::billingOrderForEvent($record);
                                if (! $order) {
                                    return 'No card order recorded yet.';
                                }

                                return 'Order amount: TZS '.number_format($order->agreed_amount)
                                    .' | Received: TZS '.number_format($order->received())
                                    .' | Outstanding balance: TZS '.number_format($order->balance())
                                    .' | '.$order->paymentStatus();
                            })->columnSpanFull(),
                        Forms\Components\Actions::make([
                            Forms\Components\Actions\Action::make('recordEventPayment')->label('Record payment')->icon('heroicon-o-banknotes')
                                ->visible(fn (?Event $record): bool => static::billingOrderForEvent($record) !== null)
                                ->form([
                                    Forms\Components\TextInput::make('amount')->label('Amount (TZS)')->integer()->required()->minValue(1)->maxValue(1000000000000),
                                    Forms\Components\Select::make('method')->options(['cash' => 'Cash', 'mobile_money' => 'Mobile money', 'bank' => 'Bank transfer', 'other' => 'Other'])->required(),
                                    Forms\Components\DatePicker::make('payment_date')->default(today())->maxDate(today())->required(),
                                    Forms\Components\TextInput::make('reference')->label('Payment reference')->maxLength(150),
                                    Forms\Components\Hidden::make('request_key')->default(fn (): string => (string) \Illuminate\Support\Str::uuid())->required(),
                                ])->action(function (?Event $record, array $data): void {
                                    $order = static::billingOrderForEvent($record);
                                    abort_unless($order, 403);
                                    app(\App\Services\EventCardBilling::class)->recordPayment(auth()->user(), $order, $data);
                                    \Filament\Notifications\Notification::make()->success()->title('Payment recorded')->send();
                                }),
                            Forms\Components\Actions\Action::make('eventPaymentHistory')->label('Payment history')->icon('heroicon-o-clock')
                                ->visible(fn (?Event $record): bool => static::billingOrderForEvent($record) !== null)
                                ->modalHeading('Client payment history')
                                ->modalContent(function (?Event $record) {
                                    $order = static::billingOrderForEvent($record);
                                    abort_unless($order, 403);

                                    return view('filament.billing.payment-history', ['payments' => $order->payments()->latest('payment_date')->latest('id')->limit(100)->get()]);
                                })->modalSubmitAction(false),
                        ])->visible(fn (string $operation): bool => $operation === 'edit' && \App\Services\EventCardBilling::canManage(auth()->user()))->columnSpanFull(),
                        Forms\Components\TextInput::make('billing_initial_amount')->label('Initial client payment (optional)')
                            ->prefix('TZS')->integer()->minValue(0)->maxValue(1000000000000)
                            ->visible(fn (string $operation): bool => $operation === 'create')->live(onBlur: true),
                        Forms\Components\Select::make('billing_initial_method')->label('Payment method')
                            ->options(['cash' => 'Cash', 'mobile_money' => 'Mobile money', 'bank' => 'Bank transfer', 'other' => 'Other'])
                            ->visible(fn (Forms\Get $get, string $operation): bool => $operation === 'create' && (int) $get('billing_initial_amount') > 0)
                            ->required(fn (Forms\Get $get, string $operation): bool => $operation === 'create' && (int) $get('billing_initial_amount') > 0),
                        Forms\Components\DatePicker::make('billing_initial_date')->label('Payment date')->default(today())->maxDate(today())
                            ->visible(fn (Forms\Get $get, string $operation): bool => $operation === 'create' && (int) $get('billing_initial_amount') > 0)
                            ->required(fn (Forms\Get $get, string $operation): bool => $operation === 'create' && (int) $get('billing_initial_amount') > 0),
                        Forms\Components\TextInput::make('billing_initial_reference')->label('Payment reference')->maxLength(150)
                            ->visible(fn (Forms\Get $get, string $operation): bool => $operation === 'create' && (int) $get('billing_initial_amount') > 0),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Public Event Visibility')
                    ->description('Control whether this event is listed on the public Events page.')
                    ->icon('heroicon-o-globe-alt')
                    ->schema([
                        Forms\Components\Toggle::make('is_public')
                            ->label('Show on Public Events Page')
                            ->helperText(function (Forms\Get $get): string {
                                if ($get('status') === Event::STATUS_DRAFT) {
                                    return 'Draft events cannot be published. Change the status before enabling public visibility.';
                                }

                                if ($get('status') === Event::STATUS_CANCELLED) {
                                    return 'Cancelled events cannot be published.';
                                }

                                return 'Enable this only when the event may be visible to everyone.';
                            })
                            ->default(false)
                            ->inline(false)
                            ->live()
                            ->disabled(fn (Forms\Get $get): bool => in_array(
                                $get('status'),
                                [
                                    Event::STATUS_DRAFT,
                                    Event::STATUS_CANCELLED,
                                ],
                                true
                            ))
                            ->dehydrated()
                            ->afterStateHydrated(function (Forms\Components\Toggle $component, $state, Forms\Get $get): void {
                                if (in_array(
                                    $get('status'),
                                    [
                                        Event::STATUS_DRAFT,
                                        Event::STATUS_CANCELLED,
                                    ],
                                    true
                                )) {
                                    $component->state(false);
                                }
                            })
                            ->columnSpanFull(),
                        Forms\Components\Toggle::make('public_show_contact')
                            ->label('Publish organizer contact')
                            ->default(false)
                            ->dehydrateStateUsing(fn ($state): bool => (bool) $state)
                            ->helperText('Applies to the public event page only.')
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('is_public')),
                        Forms\Components\Toggle::make('public_show_program')
                            ->label('Publish event program')
                            ->default(false)
                            ->dehydrateStateUsing(fn ($state): bool => (bool) $state)
                            ->helperText('Applies to the public event page only.')
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('is_public')),
                        Forms\Components\Toggle::make('public_show_welcome')
                            ->label('Publish welcome message')
                            ->default(false)
                            ->dehydrateStateUsing(fn ($state): bool => (bool) $state)
                            ->helperText('Applies to the public event page only.')
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('is_public')),
                    ])
                    ->columns(1)
                    ->collapsible(),

                Forms\Components\Section::make('Venue and Contact Details')
                    ->description('Venue, map, dress code, program, and organizer contacts.')
                    ->schema([
                        Forms\Components\TextInput::make('venue_name')
                            ->label('Venue Name')
                            ->maxLength(255)
                            ->placeholder('Example: Victoria Place')
                            ->live(onBlur: true),

                        Forms\Components\TextInput::make('dress_code')
                            ->live(onBlur: true)
                            ->label('Dress Code')
                            ->maxLength(255)
                            ->placeholder('Example: Maroon'),

                        Forms\Components\Textarea::make('venue_address')
                            ->live(onBlur: true)
                            ->label('Venue Address')
                            ->rows(3)
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('google_maps_link')
                            ->live(onBlur: true)
                            ->label('Google Maps Link')
                            ->url()
                            ->maxLength(2048)
                            ->columnSpanFull()
                            ->placeholder('https://maps.app.goo.gl/...')
                            ->helperText('Paste the Google Maps location link for the event venue.'),

                        Forms\Components\Textarea::make('program')
                            ->live(onBlur: true)
                            ->label('Program')
                            ->rows(4)
                            ->columnSpanFull(),

                        Forms\Components\TextInput::make('contact_person_name')
                            ->label('Contact Person Name')
                            ->maxLength(255),

                        Forms\Components\TextInput::make('contact_person_phone')
                            ->live(onBlur: true)
                            ->label('Contact Person Phone')
                            ->tel()
                            ->maxLength(255),
                    ])
                    ->columns(2),

                Forms\Components\Section::make('Invitee Digital Page')
                    ->description('Customize the public private invitee page opened from SMS or WhatsApp.')
                    ->icon('heroicon-o-device-phone-mobile')
                    ->schema([
                        Forms\Components\FileUpload::make('cover_image')
                            ->label('Cover / Wedding Photo')
                            ->image()
                            ->disk('public')
                            ->directory('events/cover-images')
                            ->visibility('public')
                            ->imageEditor()
                            ->maxSize(4096)
                            ->live()
                            ->columnSpanFull()
                            ->helperText('Use a wedding, engagement, send-off, graduation, birthday, or event cover photo.'),

                        Forms\Components\Textarea::make('welcome_message')
                            ->live(onBlur: true)
                            ->label('Welcome Message')
                            ->rows(3)
                            ->maxLength(1000)
                            ->columnSpanFull()
                            ->placeholder('With joy in our hearts, we warmly invite you to celebrate with us.'),

                        Forms\Components\Toggle::make('show_love_story')
                            ->label('Show Love Story')
                            ->helperText('Optional. Enable this only when you want the Love Story section to appear on the invitee page.')
                            ->default(false)
                            ->inline(false)
                            ->live()
                            ->columnSpanFull(),

                        Forms\Components\Select::make('love_story_language')
                            ->label('Default Love Story Language')
                            ->options(Event::loveStoryLanguages())
                            ->default(Event::LANGUAGE_ENGLISH)
                            ->required(fn (Forms\Get $get): bool => (bool) $get('show_love_story'))
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('show_love_story'))
                            ->live()
                            ->helperText('Invitees can still switch between English and Kiswahili on their invitation page.'),

                        Forms\Components\Textarea::make('love_story_en')
                            ->live(onBlur: true)
                            ->label('Love Story - English')
                            ->rows(6)
                            ->maxLength(5000)
                            ->columnSpanFull()
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('show_love_story'))
                            ->required(fn (Forms\Get $get): bool =>
                                (bool) $get('show_love_story')
                                && $get('love_story_language') === Event::LANGUAGE_ENGLISH
                            )
                            ->placeholder('Write the love story or event story in English.'),

                        Forms\Components\Textarea::make('love_story_sw')
                            ->live(onBlur: true)
                            ->label('Love Story - Kiswahili')
                            ->rows(6)
                            ->maxLength(5000)
                            ->columnSpanFull()
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('show_love_story'))
                            ->required(fn (Forms\Get $get): bool =>
                                (bool) $get('show_love_story')
                                && $get('love_story_language') === Event::LANGUAGE_SWAHILI
                            )
                            ->placeholder('Andika simulizi ya mapenzi au simulizi ya tukio kwa Kiswahili.'),

                        Forms\Components\TextInput::make('organizer_phone')
                            ->live(onBlur: true)
                            ->label('Organizer Phone')
                            ->tel()
                            ->maxLength(30)
                            ->placeholder('255745939140')
                            ->helperText('Used for Call Organizer and WhatsApp Organizer buttons on the invitee page.'),

                        Forms\Components\Toggle::make('show_cover_image')
                            ->label('Show Cover Photo')
                            ->default(true)
                            ->inline(false)
                            ->live(),

                        Forms\Components\TextInput::make('invitation_title_en')
                            ->label('Invitation title (English)')
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->helperText('Optional. Leave blank to use the event name.'),

                        Forms\Components\TextInput::make('invitation_title_sw')
                            ->label('Invitation title (Kiswahili)')
                            ->maxLength(255)
                            ->live(onBlur: true)
                            ->helperText('Optional. Leave blank to use the event name. Names are never translated automatically.'),

                        Forms\Components\Select::make('hero_layout')
                            ->label('Hero layout')
                            ->options(Event::heroLayouts())
                            ->default('modern')
                            ->required()
                            ->live()
                            ->helperText('Classic overlays text on the cover; Modern separates photo and text; Minimal uses a white information panel.'),

                        Forms\Components\Select::make('hero_text_alignment')
                            ->label('Text alignment')
                            ->options(Event::heroTextAlignments())
                            ->default('auto')
                            ->required()
                            ->live()
                            ->helperText('Layout default: Classic left, Modern and Minimal centered.'),

                        Forms\Components\Select::make('cover_image_fit')
                            ->label('Image fit')
                            ->options(Event::coverImageFits())
                            ->default('cover')
                            ->required()
                            ->live()
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('show_cover_image'))
                            ->helperText('Fill may crop; Fit keeps the whole photo within a fixed frame; Original adapts the height to the photo. Without a gradient, Fill and Fit retain the existing contained display.')
                            ->hintAction(
                                Forms\Components\Actions\Action::make('resetCoverFraming')
                                    ->label('Reset position')
                                    ->action(function (Forms\Set $set): void {
                                        $set('cover_image_fit', 'cover');
                                        $set('cover_image_position', 'center');
                                        $set('cover_image_horizontal_position', 'center');
                                    })
                            ),

                        Forms\Components\Select::make('cover_image_horizontal_position')
                            ->label('Horizontal position')
                            ->options(Event::coverImageHorizontalPositions())
                            ->default('center')
                            ->required()
                            ->live()
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('show_cover_image') && ((bool) $get('show_cover_gradient') || $get('hero_layout') === 'classic') && $get('cover_image_fit') !== 'original')
                            ->dehydratedWhenHidden()
                            ->helperText('Align the photo to the left, centre or right.'),

                        Forms\Components\Select::make('cover_image_position')
                            ->label('Vertical position')
                            ->options(Event::coverImagePositions())
                            ->default('center')
                            ->required()
                            ->live()
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('show_cover_image') && ((bool) $get('show_cover_gradient') || $get('hero_layout') === 'classic') && $get('cover_image_fit') !== 'original')
                            ->dehydratedWhenHidden()
                            ->helperText('Choose which vertical part of the cropped cover photo stays in view.'),

                        Forms\Components\Toggle::make('show_hero_message')
                            ->label('Show banner message')
                            ->default(true)
                            ->dehydrateStateUsing(fn ($state): bool => (bool) $state)
                            ->inline(false)
                            ->live()
                            ->helperText('Show the automatic welcome or appreciation sentence. Your detailed Welcome Message remains separate.'),

                        Forms\Components\Toggle::make('show_cover_gradient')
                            ->label('Enable gradient overlay')
                            ->default(true)
                            ->dehydrateStateUsing(fn ($state): bool => (bool) $state)
                            ->inline(false)
                            ->live()
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('show_cover_image'))
                            ->helperText('Apply a gradient to the lower part of the cover photo. Event details remain below the photo.'),

                        Forms\Components\ColorPicker::make('cover_gradient_color')
                            ->label('Gradient colour')
                            ->hex()
                            ->rules(['nullable', 'regex:/^#[0-9a-fA-F]{6}$/D'])
                            ->default(Event::DEFAULT_COVER_GRADIENT_COLOR)
                            ->nullable()
                            ->live(debounce: 350)
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('show_cover_image') && (bool) $get('show_cover_gradient'))
                            ->hintAction(
                                Forms\Components\Actions\Action::make('resetGradientColour')
                                    ->label('Reset')
                                    ->action(function (Forms\Set $set): void {
                                        $set('cover_gradient_color', Event::DEFAULT_COVER_GRADIENT_COLOR);
                                        $set('cover_gradient_opacity', Event::DEFAULT_COVER_GRADIENT_OPACITY);
                                    })
                            )
                            ->helperText('Light colours are darkened automatically for readable white text. Clear or reset to restore the original gradient.'),

                        Forms\Components\TextInput::make('cover_gradient_opacity')
                            ->label('Overlay opacity')
                            ->type('range')
                            ->default(Event::DEFAULT_COVER_GRADIENT_OPACITY)
                            ->required()
                            ->rules(['integer', 'between:40,100'])
                            ->extraInputAttributes(['min' => 40, 'max' => 100, 'step' => 1])
                            ->live()
                            ->helperText(fn (Forms\Get $get): string => ($get('cover_gradient_opacity') ?? 94).'% — Lower values reveal more of the photo. White text may need a darker overlay on bright photos.')
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('show_cover_image') && (bool) $get('show_cover_gradient')),

                        Forms\Components\Placeholder::make('invitation_cover_preview')
                            ->label('Invitation preview')
                            ->columnSpanFull()
                            ->content(function (Forms\Get $get, ?Event $record) {
                                $appearance = InvitationCoverPreview::appearance([
                                    'show_hero_message' => $get('show_hero_message'),
                                    'cover_image_position' => $get('cover_image_position'),
                                    'cover_image_horizontal_position' => $get('cover_image_horizontal_position'),
                                    'cover_image_fit' => $get('cover_image_fit'),
                                    'hero_layout' => $get('hero_layout'),
                                    'hero_text_alignment' => $get('hero_text_alignment'),
                                    'show_cover_image' => $get('show_cover_image'),
                                    'show_cover_gradient' => $get('show_cover_gradient'),
                                    'cover_gradient_color' => $get('cover_gradient_color'),
                                    'cover_gradient_opacity' => $get('cover_gradient_opacity'),
                                ]);
                                $completed = $get('status') === Event::STATUS_COMPLETED;
                                $inProgress = false;
                                if ($get('status') === Event::STATUS_ACTIVE && filled($get('event_date')) && filled($get('start_time'))) {
                                    try {
                                        $inProgress = Carbon::parse(Carbon::parse($get('event_date'))->toDateString().' '.Carbon::parse($get('start_time'))->format('H:i:s'))->lte(now());
                                    } catch (\Throwable) {
                                        // The preview must remain usable while date inputs are incomplete.
                                    }
                                }

                                $page = InvitationCoverPreview::pageSections([
                                    'status' => $get('status'),
                                    'event_date' => $get('event_date'),
                                    'start_time' => $get('start_time'),
                                    'end_time' => $get('end_time'),
                                    'show_countdown' => $get('show_countdown'),
                                    'show_love_story' => $get('show_love_story'),
                                    'love_story_en' => $get('love_story_en'),
                                    'love_story_sw' => $get('love_story_sw'),
                                    'show_program' => $get('show_program'),
                                    'program' => $get('program'),
                                    'show_wishes' => $get('show_wishes'),
                                    'show_photo_upload' => $get('show_photo_upload'),
                                    'show_organizer_contact' => $get('show_organizer_contact'),
                                    'organizer_phone' => $get('organizer_phone') ?: $get('contact_person_phone'),
                                ]);

                                return view('filament.events.invitation-cover-preview', [
                                    ...$page,
                                    'welcomeMessage' => $get('welcome_message'),
                                    'dressCode' => $get('dress_code'),
                                    'venueAddress' => $get('venue_address'),
                                    'directionsAvailable' => ! $completed && is_string($get('google_maps_link'))
                                        && filter_var($get('google_maps_link'), FILTER_VALIDATE_URL)
                                        && in_array(parse_url($get('google_maps_link'), PHP_URL_SCHEME), ['http', 'https'], true),
                                    ...$appearance,
                                    'imageUrl' => $appearance['showCover'] ? InvitationCoverPreview::imageUrl($get('cover_image'), $record) : null,
                                    'eventTitle' => filled($get('invitation_title_en')) ? trim($get('invitation_title_en')) : ($get('title') ?: 'Event name'),
                                     'swahiliEventTitle' => filled($get('invitation_title_sw')) ? trim($get('invitation_title_sw')) : ($get('title') ?: 'Event name'),
                                    'dateLabel' => InvitationCoverPreview::dateLabel($get('event_date'), null, $completed),
                                    'timeLabel' => InvitationCoverPreview::dateLabel(null, $get('start_time'), $completed),
                                    'venue' => $get('venue_name'),
                                    'message' => $completed ? 'Thank you for being part of our celebration.' : ($inProgress ? 'Welcome to our celebration.' : 'We look forward to celebrating with you.'),
                                ]);
                            }),

                        Forms\Components\Toggle::make('show_program')
                            ->label('Show Program')
                            ->default(true)
                            ->inline(false)
                            ->live(),

                        Forms\Components\Toggle::make('show_countdown')
                            ->label('Show Countdown')
                            ->default(true)
                            ->inline(false)
                            ->live(),

                        Forms\Components\Toggle::make('show_wishes')
                            ->label('Show Wishes Form')
                            ->default(true)
                            ->inline(false)
                            ->live(),

                        Forms\Components\Toggle::make('show_photo_upload')
                            ->label('Show Photo Upload Form')
                            ->helperText('Allows invitees to upload event photos for admin approval before public display.')
                            ->default(true)
                            ->inline(false)
                            ->live(),

                        Forms\Components\Toggle::make('show_organizer_contact')
                            ->label('Show Organizer Contact')
                            ->default(true)
                            ->inline(false)
                            ->live(),
                    ])
                    ->columns(2)
                    ->collapsible(),

                Forms\Components\Section::make('SMS Settings')
                    ->description('Configure event SMS. Changes apply to new sending attempts; submitted messages cannot be recalled.')
                    ->icon('heroicon-o-chat-bubble-left-ellipsis')
                    ->schema([
                        Forms\Components\Toggle::make('sms_enabled')
                            ->label('Enable SMS')->default(true)->live(),
                        Forms\Components\Toggle::make('invitation_sms_enabled')
                            ->label('Invitation SMS')->default(true)
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('sms_enabled')),
                        Forms\Components\Toggle::make('welcome_sms_enabled')
                            ->label('Welcome SMS')->default(true)->live()
                            ->helperText('Automatically after successful check-in.')
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('sms_enabled')),
                        Forms\Components\Section::make('Message templates')
                            ->description('Use the system default or edit a message. Existing templates remain unchanged until explicitly replaced.')
                            ->schema(collect(\App\Support\DefaultSmsTemplates::ORIGINALS)->map(function ($original, $type) {
                                $field = 'sms_template_overrides.'.$type;
                                return Forms\Components\Section::make(\App\Models\MessageTemplate::types()[$type] ?? str($type)->headline()->toString())
                                    ->schema([
                                        Forms\Components\Textarea::make($field)
                                            ->label('Event override (use the reset button to inherit)')
                                            ->placeholder(fn (): string => \App\Support\DefaultSmsTemplates::global($type))
                                            ->rows(5)->maxLength(2000)->live(onBlur: true)
                                            ->formatStateUsing(fn ($state) => $state === \App\Support\DefaultSmsTemplates::INHERIT ? '' : $state)
                                            ->afterStateUpdated(fn (Forms\Set $set) => $set('sms_reset_flags.'.$type, false))
                                            ->helperText(\App\Support\EliveMessagePlaceholders::shortHelperText())
                                            ->rules([function () {
                                                return function ($attribute, $value, $fail) {
                                                    if (blank($value)) {
                                                        return;
                                                    }
                                                    preg_match_all('/#[A-Za-z0-9_]+#/', $value, $matches);
                                                    if (array_diff($matches[0], \App\Support\EliveMessagePlaceholders::keys())) {
                                                        $fail('Unknown message placeholder.');
                                                    }
                                                };
                                            }]),
                                        Forms\Components\Hidden::make('sms_reset_flags.'.$type)->default(false),
                                        Forms\Components\Actions::make([
                                            Forms\Components\Actions\Action::make('reset_sms_'.$type)
                                                ->label('Use system default')->requiresConfirmation()
                                                ->action(function (Forms\Set $set) use ($field, $type): void {
                                                    $set($field, null);
                                                    $set('sms_reset_flags.'.$type, true);
                                                }),
                                        ]),
                                        Forms\Components\Placeholder::make('sms_preview_'.$type)
                                            ->label('Sample preview')
                                            ->content(function (Forms\Get $get, ?\App\Models\Event $record) use ($field, $type) {
                                                $value = $get($field);
                                                $body = $value === null && $record && ! $get('sms_reset_flags.'.$type)
                                                    ? \App\Support\DefaultSmsTemplates::resolve($type, $record->id)
                                                    : (filled($value) ? $value : \App\Support\DefaultSmsTemplates::global($type));
                                                return new \Illuminate\Support\HtmlString(nl2br(e(\App\Support\SmsPreview::render($body))));
                                            }),
                                        Forms\Components\Placeholder::make('sms_usage_'.$type)
                                            ->label('Estimated SMS usage')
                                            ->content(function (Forms\Get $get, ?\App\Models\Event $record) use ($field, $type) {
                                                $value = $get($field);
                                                $body = $value === null && $record && ! $get('sms_reset_flags.'.$type)
                                                    ? \App\Support\DefaultSmsTemplates::resolve($type, $record->id)
                                                    : (filled($value) ? $value : \App\Support\DefaultSmsTemplates::global($type));
                                                return \App\Support\SmsPreview::summary($body);
                                            }),
                                    ])->collapsible()->collapsed();
                            })->values()->all())->collapsible()->collapsed(),
                Forms\Components\Section::make('Thank You Message Settings')
                    ->description('Configure post-event thank-you SMS here. Manual sending remains available in Invitees.')
                    ->icon('heroicon-o-heart')
                    ->schema([
                        Forms\Components\Toggle::make('thank_you_sms_enabled')
                            ->label('Enable Thank-you SMS')->default(true)->live(),
                        Forms\Components\Select::make('thank_you_mode')
                            ->label('Thank You Delivery Mode')
                            ->options([
                                'manual' => 'Manual — send from Invitees when ready',
                                'automatic' => 'Automatic — SMS on the day after the event',
                            ])
                            ->default('automatic')
                            ->live()
                            ->required()
                            ->columnSpanFull(),

                        Forms\Components\Select::make('manual_thank_you_scope')
                            ->label('Default Manual Recipients')
                            ->options([
                                'all_active' => 'All Invitees (active cards) — default',
                                'attending' => 'Confirmed Attending',
                                'checked_in' => 'Checked-in Guests',
                            ])
                            ->default('all_active')
                            ->helperText('This preselects recipients when you click Thank You in Invitees. Manual messages are never sent automatically.')
                            ->visible(fn (Forms\Get $get): bool => $get('thank_you_mode') !== 'automatic')
                            ->required(fn (Forms\Get $get): bool => $get('thank_you_mode') !== 'automatic')
                            ->columnSpanFull(),

                        Forms\Components\Select::make('auto_thank_you_scope')
                            ->label('Automatic Recipients')
                            ->options([
                                'all_active' => 'All Invitees (active or used cards)',
                                'attending' => 'Confirmed Attending',
                                'checked_in' => 'Checked-in Guests',
                            ])
                            ->default('all_active')
                            ->helperText('Send to invited cardholders regardless of RSVP or check-in. Used cards count as valid attendees; cancelled cards are excluded.')
                            ->required(fn (Forms\Get $get): bool => $get('thank_you_mode') === 'automatic')
                            ->visible(fn (Forms\Get $get): bool => $get('thank_you_mode') === 'automatic'),

                        Forms\Components\TimePicker::make('auto_thank_you_time')
                            ->label('Automatic Send Time')
                            ->default('09:00')
                            ->seconds(false)
                            ->native(false)
                            ->helperText('Default: 9:00 AM Tanzania time, the day after the event.')
                            ->required(fn (Forms\Get $get): bool => $get('thank_you_mode') === 'automatic')
                            ->visible(fn (Forms\Get $get): bool => $get('thank_you_mode') === 'automatic'),

                        Forms\Components\Placeholder::make('thank_you_notice')
                            ->label('Sending rules')
                            ->content('Automatic mode uses the configured template and requires a running Laravel scheduler. Each eligible invitee gets at most one automatic attempt. Only active or used cards with a phone number qualify. Review the thank-you message so it does not imply every recipient attended.')
                            ->visible(fn (Forms\Get $get): bool => $get('thank_you_mode') === 'automatic')
                            ->columnSpanFull(),
                    ])
                    ->columns(2)
                    ->collapsible(),

                Forms\Components\Section::make('Reminder SMS Settings')
                    ->description('Enable reminders and choose the sending time for this event.')
                    ->icon('heroicon-o-clock')
                    ->schema([
                        Forms\Components\Toggle::make('auto_sms_reminders_enabled')
                            ->label('Enable Automatic Reminder SMS')
                            ->helperText('Laravel checks every minute and sends reminders when the selected event time is reached.')
                            ->default(false)
                            ->live()
                            ->columnSpanFull(),

                        Forms\Components\Toggle::make('auto_rsvp_pending_reminder_enabled')
                            ->label('Auto-send RSVP Pending Reminder')
                            ->default(false)
                            ->live()
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('auto_sms_reminders_enabled')),

                        Forms\Components\TimePicker::make('rsvp_pending_reminder_time')
                            ->label('RSVP Pending Reminder Time')
                            ->default('09:00')
                            ->seconds(false)
                            ->native(false)
                            ->required(fn (Forms\Get $get): bool =>
                                (bool) $get('auto_sms_reminders_enabled')
                                && (bool) $get('auto_rsvp_pending_reminder_enabled')
                            )
                            ->visible(fn (Forms\Get $get): bool =>
                                (bool) $get('auto_sms_reminders_enabled')
                                && (bool) $get('auto_rsvp_pending_reminder_enabled')
                            ),

                        Forms\Components\Toggle::make('auto_one_day_reminder_enabled')
                            ->label('Auto-send One Day Before Reminder')
                            ->default(false)
                            ->live()
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('auto_sms_reminders_enabled')),

                        Forms\Components\TimePicker::make('one_day_reminder_time')
                            ->label('One Day Before Reminder Time')
                            ->default('10:00')
                            ->seconds(false)
                            ->native(false)
                            ->required(fn (Forms\Get $get): bool =>
                                (bool) $get('auto_sms_reminders_enabled')
                                && (bool) $get('auto_one_day_reminder_enabled')
                            )
                            ->visible(fn (Forms\Get $get): bool =>
                                (bool) $get('auto_sms_reminders_enabled')
                                && (bool) $get('auto_one_day_reminder_enabled')
                            ),

                        Forms\Components\Toggle::make('auto_event_day_reminder_enabled')
                            ->label('Auto-send Event Day Reminder')
                            ->default(false)
                            ->live()
                            ->visible(fn (Forms\Get $get): bool => (bool) $get('auto_sms_reminders_enabled')),

                        Forms\Components\TimePicker::make('event_day_reminder_time')
                            ->label('Event Day Reminder Time')
                            ->default('06:00')
                            ->seconds(false)
                            ->native(false)
                            ->required(fn (Forms\Get $get): bool =>
                                (bool) $get('auto_sms_reminders_enabled')
                                && (bool) $get('auto_event_day_reminder_enabled')
                            )
                            ->visible(fn (Forms\Get $get): bool =>
                                (bool) $get('auto_sms_reminders_enabled')
                                && (bool) $get('auto_event_day_reminder_enabled')
                            ),
                    ])
                    ->columns(2)
                    ->collapsible(),
                    ])->collapsible(),

                Forms\Components\Section::make('WhatsApp Settings')
                    ->description('Choose the single WhatsApp template used by Send WhatsApp in Invitees.')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->schema([
                        Forms\Components\Placeholder::make('automatic_whatsapp_template')
                            ->label('Automatic WhatsApp Template')
                            ->content(fn () => config('whatsapp_templates.invitation.name').' ('.config('whatsapp_templates.invitation.language').')')
                            ->visible(fn () => \App\Services\WhatsAppPurposeRouter::enabled()),
                        Forms\Components\Select::make('default_whatsapp_template_id')
                            ->visible(fn () => ! \App\Services\WhatsAppPurposeRouter::enabled())
                            ->dehydrated(fn () => ! \App\Services\WhatsAppPurposeRouter::enabled())
                            ->label('Default WhatsApp Template')
                            ->default(fn (): ?int => \App\Models\MessageTemplate::query()
                                ->whereNull('event_id')
                                ->where('channel', 'whatsapp')
                                ->where('type', 'invitation')
                                ->where('status', 'active')
                                ->where('whatsapp_template_name', 'elive_social_invitation_sw')
                                ->value('id'))
                            ->options(function (?\App\Models\Event $record): array {
                                return \App\Models\MessageTemplate::query()
                                    ->where('channel', 'whatsapp')
                                    ->where('status', 'active')
                                    ->whereNotNull('whatsapp_template_name')
                                    ->where('whatsapp_template_name', '!=', '')
                                    ->where(function (\Illuminate\Database\Eloquent\Builder $query) use ($record): void {
                                        $query->whereNull('event_id');

                                        if ($record?->exists) {
                                            $query->orWhere('event_id', $record->id);
                                        }
                                    })
                                    ->orderBy('name')
                                    ->get()
                                    ->mapWithKeys(fn (\App\Models\MessageTemplate $template): array => [
                                        $template->id => $template->name.' — '.$template->whatsapp_template_name
                                            .' ('.strtoupper((string) ($template->whatsapp_language_code ?: 'en')).')',
                                    ])
                                    ->toArray();
                            })
                            ->searchable()
                            ->preload()
                            ->helperText('Defaults to eLive Social Invitation Swahili for new events. Existing events without a selection use this approved invitation template automatically. You can select another approved template.')
                            ->columnSpanFull(),
                    ])
                    ->collapsible(),

            ]);
    }

    public static function infolist(Infolist $infolist): Infolist
    {
        return $infolist
            ->schema([
                Infolists\Components\Section::make('Event Profile')
                    ->description('Main event identity and schedule.')
                    ->icon('heroicon-o-calendar-days')
                    ->schema([
                        Infolists\Components\Grid::make([
                            'default' => 1,
                            'md' => 3,
                        ])
                            ->schema([
                                Infolists\Components\TextEntry::make('title')
                                    ->label('Event Name')
                                    ->weight('bold')
                                    ->size('lg')
                                    ->icon('heroicon-o-sparkles'),

                                Infolists\Components\TextEntry::make('user.name')
                                    ->label('Event Owner')
                                    ->badge()
                                    ->color('primary')
                                    ->icon('heroicon-o-user')
                                    ->placeholder('Not assigned'),

                                Infolists\Components\TextEntry::make('event_type_display')
                                    ->label('Event Type')
                                    ->badge()
                                    ->color('primary')
                                    ->icon('heroicon-o-tag')
                                    ->placeholder('Not set'),

                                Infolists\Components\TextEntry::make('display_status')
                                    ->label('Status')
                                    ->state(fn (Event $record): string => $record->display_status)
                                    ->badge()
                                    ->formatStateUsing(fn (?string $state): string =>
                                        str($state ?: Event::STATUS_DRAFT)->headline()->toString()
                                    )
                                    ->color(fn (?string $state): string => match ($state) {
                                        'active' => 'success',
                                        'upcoming' => 'warning',
                                        'completed' => 'info',
                                        'cancelled' => 'danger',
                                        'draft' => 'gray',
                                        default => 'gray',
                                    })
                                    ->icon(fn (?string $state): string => match ($state) {
                                        'active' => 'heroicon-o-bolt',
                                        'upcoming' => 'heroicon-o-clock',
                                        'completed' => 'heroicon-o-check-circle',
                                        'cancelled' => 'heroicon-o-x-circle',
                                        'draft' => 'heroicon-o-pencil-square',
                                        default => 'heroicon-o-signal',
                                    }),

                                Infolists\Components\TextEntry::make('is_public')
                                    ->label('Public Visibility')
                                    ->formatStateUsing(fn ($state): string => $state ? 'Public' : 'Private')
                                    ->badge()
                                    ->color(fn ($state): string => $state ? 'success' : 'gray')
                                    ->icon(fn ($state): string => $state
                                        ? 'heroicon-o-eye'
                                        : 'heroicon-o-eye-slash'
                                    ),

                                Infolists\Components\TextEntry::make('event_date_display')
                                    ->label('Event Date')
                                    ->icon('heroicon-o-calendar'),

                                Infolists\Components\TextEntry::make('time_display')
                                    ->label('Event Time')
                                    ->icon('heroicon-o-clock'),

                                Infolists\Components\TextEntry::make('dress_code')
                                    ->label('Dress Code')
                                    ->placeholder('Not set')
                                    ->icon('heroicon-o-swatch'),
                            ]),
                    ])
                    ->collapsible(),

                Infolists\Components\Section::make('Venue & Organizer')
                    ->description('Location, map, and contact details.')
                    ->icon('heroicon-o-map-pin')
                    ->schema([
                        Infolists\Components\Grid::make([
                            'default' => 1,
                            'md' => 2,
                        ])
                            ->schema([
                                Infolists\Components\TextEntry::make('full_venue_display')
                                    ->label('Venue')
                                    ->icon('heroicon-o-building-office-2')
                                    ->columnSpanFull(),

                                Infolists\Components\TextEntry::make('contact_display')
                                    ->label('Organizer Contact')
                                    ->icon('heroicon-o-phone'),

                                Infolists\Components\TextEntry::make('google_maps_link')
                                    ->label('Google Maps')
                                    ->url(fn ($record) => $record->google_maps_link)
                                    ->openUrlInNewTab()
                                    ->placeholder('Not set')
                                    ->icon('heroicon-o-map'),
                            ]),
                    ])
                    ->collapsible(),

                Infolists\Components\Section::make('Invitee Digital Page')
                    ->description('Public page content shown to invitees through /i/{short_code}.')
                    ->icon('heroicon-o-device-phone-mobile')
                    ->schema([
                        Infolists\Components\Grid::make([
                            'default' => 1,
                            'md' => 3,
                        ])
                            ->schema([
                                Infolists\Components\ImageEntry::make('cover_image')
                                    ->label('Cover Photo')
                                    ->disk('public')
                                    ->height(140)
                                    ->visible(fn ($record): bool => filled($record->cover_image)),

                                Infolists\Components\TextEntry::make('welcome_message')
                                    ->label('Welcome Message')
                                    ->placeholder('Not set')
                                    ->columnSpan([
                                        'default' => 1,
                                        'md' => 2,
                                    ]),

                                Infolists\Components\TextEntry::make('love_story_language')
                                    ->label('Default Love Story Language')
                                    ->formatStateUsing(fn (?string $state): string =>
                                        Event::loveStoryLanguages()[$state]
                                            ?? 'English'
                                    )
                                    ->badge()
                                    ->color('primary')
                                    ->visible(fn (Event $record): bool => $record->shouldShowLoveStory()),

                                Infolists\Components\TextEntry::make('love_story_en')
                                    ->label('Love Story - English')
                                    ->placeholder('Not set')
                                    ->limit(220)
                                    ->columnSpanFull()
                                    ->visible(fn (Event $record): bool =>
                                        $record->shouldShowLoveStory()
                                        && filled($record->love_story_en)
                                    ),

                                Infolists\Components\TextEntry::make('love_story_sw')
                                    ->label('Love Story - Kiswahili')
                                    ->placeholder('Not set')
                                    ->limit(220)
                                    ->columnSpanFull()
                                    ->visible(fn (Event $record): bool =>
                                        $record->shouldShowLoveStory()
                                        && filled($record->love_story_sw)
                                    ),

                                Infolists\Components\TextEntry::make('program')
                                    ->label('Program')
                                    ->placeholder('Not set')
                                    ->limit(180)
                                    ->columnSpanFull(),

                                Infolists\Components\TextEntry::make('organizer_phone')
                                    ->label('Organizer Phone')
                                    ->placeholder('Not set')
                                    ->icon('heroicon-o-phone'),

                                Infolists\Components\TextEntry::make('show_cover_image')
                                    ->label('Cover Photo')
                                    ->formatStateUsing(fn ($state): string => $state ? 'Visible' : 'Hidden')
                                    ->badge()
                                    ->color(fn ($state): string => $state ? 'success' : 'gray'),

                                Infolists\Components\TextEntry::make('show_love_story')
                                    ->label('Love Story')
                                    ->formatStateUsing(fn ($state): string => $state ? 'Visible' : 'Hidden')
                                    ->badge()
                                    ->color(fn ($state): string => $state ? 'success' : 'gray'),

                                Infolists\Components\TextEntry::make('show_program')
                                    ->label('Program')
                                    ->formatStateUsing(fn ($state): string => $state ? 'Visible' : 'Hidden')
                                    ->badge()
                                    ->color(fn ($state): string => $state ? 'success' : 'gray'),

                                Infolists\Components\TextEntry::make('show_countdown')
                                    ->label('Countdown')
                                    ->formatStateUsing(fn ($state): string => $state ? 'Visible' : 'Hidden')
                                    ->badge()
                                    ->color(fn ($state): string => $state ? 'success' : 'gray'),

                                Infolists\Components\TextEntry::make('show_wishes')
                                    ->label('Wishes')
                                    ->formatStateUsing(fn ($state): string => $state ? 'Visible' : 'Hidden')
                                    ->badge()
                                    ->color(fn ($state): string => $state ? 'success' : 'gray'),

                                Infolists\Components\TextEntry::make('show_photo_upload')
                                    ->label('Photo Upload')
                                    ->formatStateUsing(fn ($state): string => $state ? 'Visible' : 'Hidden')
                                    ->badge()
                                    ->color(fn ($state): string => $state ? 'success' : 'gray'),

                                Infolists\Components\TextEntry::make('show_organizer_contact')
                                    ->label('Organizer Contact')
                                    ->formatStateUsing(fn ($state): string => $state ? 'Visible' : 'Hidden')
                                    ->badge()
                                    ->color(fn ($state): string => $state ? 'success' : 'gray'),
                            ]),
                    ])
                    ->collapsed(),

                Infolists\Components\Section::make('Message Center')
                    ->description('SMS, WhatsApp, templates, reminders, and delivery status for this event.')
                    ->icon('heroicon-o-envelope')
                    ->schema([
                        Infolists\Components\Grid::make([
                            'default' => 1,
                            'md' => 4,
                        ])
                            ->schema([
                                Infolists\Components\TextEntry::make('sms_sent_count')
                                    ->label('SMS Sent')
                                    ->badge()
                                    ->color('success')
                                    ->icon('heroicon-o-envelope'),

                                Infolists\Components\TextEntry::make('sms_failed_count')
                                    ->label('SMS Failed')
                                    ->badge()
                                    ->color(fn ($state): string => (int) $state > 0 ? 'danger' : 'gray')
                                    ->icon('heroicon-o-exclamation-triangle'),

                                Infolists\Components\TextEntry::make('whatsapp_sent_count')
                                    ->label('WhatsApp Sent')
                                    ->badge()
                                    ->color('success')
                                    ->icon('heroicon-o-paper-airplane'),

                                Infolists\Components\TextEntry::make('whatsapp_failed_count')
                                    ->label('WhatsApp Failed')
                                    ->badge()
                                    ->color(fn ($state): string => (int) $state > 0 ? 'danger' : 'gray')
                                    ->icon('heroicon-o-exclamation-triangle'),

                                Infolists\Components\TextEntry::make('welcome_sms_enabled')
                                    ->label('Welcome SMS')
                                    ->formatStateUsing(fn ($state): string => $state ? 'Enabled' : 'Disabled')
                                    ->badge()
                                    ->color(fn ($state): string => $state ? 'success' : 'gray')
                                    ->icon('heroicon-o-chat-bubble-left-ellipsis'),

                                Infolists\Components\TextEntry::make('welcome_sms_sent_count')
                                    ->label('Welcome SMS Sent')
                                    ->badge()
                                    ->color('success')
                                    ->icon('heroicon-o-check-circle'),

                                Infolists\Components\TextEntry::make('welcome_sms_failed_count')
                                    ->label('Welcome SMS Failed')
                                    ->badge()
                                    ->color(fn ($state): string => (int) $state > 0 ? 'danger' : 'gray')
                                    ->icon('heroicon-o-x-circle'),

                                Infolists\Components\TextEntry::make('auto_sms_reminders_enabled')
                                    ->label('Automatic SMS Reminders')
                                    ->formatStateUsing(fn ($state): string => $state ? 'Enabled' : 'Disabled')
                                    ->badge()
                                    ->color(fn ($state): string => $state ? 'success' : 'gray')
                                    ->icon('heroicon-o-bell'),

                                Infolists\Components\TextEntry::make('rsvp_pending_reminder_time_display')
                                    ->label('RSVP Reminder Time')
                                    ->icon('heroicon-o-clock')
                                    ->visible(fn ($record): bool =>
                                        (bool) $record->auto_sms_reminders_enabled
                                        && (bool) $record->auto_rsvp_pending_reminder_enabled
                                    ),

                                Infolists\Components\TextEntry::make('one_day_reminder_time_display')
                                    ->label('One Day Reminder Time')
                                    ->icon('heroicon-o-clock')
                                    ->visible(fn ($record): bool =>
                                        (bool) $record->auto_sms_reminders_enabled
                                        && (bool) $record->auto_one_day_reminder_enabled
                                    ),

                                Infolists\Components\TextEntry::make('event_day_reminder_time_display')
                                    ->label('Event Day Reminder Time')
                                    ->icon('heroicon-o-clock')
                                    ->visible(fn ($record): bool =>
                                        (bool) $record->auto_sms_reminders_enabled
                                        && (bool) $record->auto_event_day_reminder_enabled
                                    ),

                                Infolists\Components\TextEntry::make('whatsapp_status')
                                    ->label('WhatsApp Mode')
                                    ->state(fn (): string =>
                                        config('services.whatsapp.token') || config('services.whatsapp.access_token')
                                            ? 'Cloud API'
                                            : 'Log Mode'
                                    )
                                    ->badge()
                                    ->color(fn (): string =>
                                        config('services.whatsapp.token') || config('services.whatsapp.access_token')
                                            ? 'success'
                                            : 'gray'
                                    )
                                    ->icon('heroicon-o-device-phone-mobile'),

                                Infolists\Components\TextEntry::make('whatsapp_provider')
                                    ->label('Provider')
                                    ->state(fn (): string => config('services.whatsapp.provider') ?: 'Meta WhatsApp Cloud API')
                                    ->badge()
                                    ->color('primary')
                                    ->icon('heroicon-o-cloud'),

                                Infolists\Components\TextEntry::make('whatsapp_template_status')
                                    ->label('Templates')
                                    ->state('Invitation + RSVP')
                                    ->badge()
                                    ->color('success')
                                    ->icon('heroicon-o-rectangle-stack'),
                            ]),
                    ])
                    ->collapsed(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(
                fn (Builder $query): Builder => $query
                    ->with('user')
                    ->withCount([
                        'invitees',
                        'generatedCards',
                        'checkIns',
                        'invitees as rsvp_attending_count' => fn (Builder $query): Builder =>
                            $query->where('rsvp_status', 'attending'),
                        'invitees as rsvp_pending_count' => fn (Builder $query): Builder =>
                            $query->where(function (Builder $query): void {
                                $query
                                    ->whereNull('rsvp_status')
                                    ->orWhere('rsvp_status', 'pending');
                            }),
                        'generatedCards as generated_cards_ready_count' => fn (Builder $query): Builder =>
                            $query->whereIn('status', ['generated', 'sent']),
                        'inviteeUploads as pending_invitee_uploads_count' => fn (Builder $query): Builder =>
                            $query->where('status', 'pending'),
                        'auditLogs',
                        'messageLogs as sms_sent_count' => fn (Builder $query): Builder =>
                            $query
                                ->where('channel', 'sms')
                                ->whereIn('status', ['sent', 'delivered']),
                        'messageLogs as whatsapp_sent_count' => fn (Builder $query): Builder =>
                            $query
                                ->where('channel', 'whatsapp')
                                ->whereIn('status', ['sent', 'delivered', 'read']),
                    ])
                    ->withSum('invitees as total_allowed_guests', 'allowed_guests')
                    ->withSum('invitees as total_checked_in_guests', 'checked_in_count')
            )
            ->defaultSort('event_date', 'desc')
            ->striped()
            ->paginated([10, 25, 50])
            ->defaultPaginationPageOption(10)
            ->emptyStateHeading(fn (): string =>
                auth()->user()?->isCheckInOfficer()
                    ? 'No assigned events'
                    : 'No events created yet'
            )
            ->emptyStateDescription(fn (): string =>
                auth()->user()?->isCheckInOfficer()
                    ? 'You have not been assigned to an active event for gate check-in. Contact the Event Manager.'
                    : 'Create your first social event and begin managing invitees, cards, RSVP, messaging, and check-in.'
            )
            ->emptyStateIcon('heroicon-o-calendar-days')
            ->columns([
                Tables\Columns\TextColumn::make('title')
                    ->label('Event')
                    ->description(fn (Event $record): string =>
                        collect([
                            $record->venue_name,
                            $record->start_time
                                ? Carbon::parse($record->start_time)->format('h:i A')
                                : null,
                        ])->filter()->implode(' • ')
                    )
                    ->icon('heroicon-o-calendar-days')
                    ->weight('bold')
                    ->searchable()
                    ->sortable()
                    ->wrap(),

                Tables\Columns\TextColumn::make('user.name')
                    ->label('Owner')
                    ->icon('heroicon-o-user-circle')
                    ->searchable()
                    ->sortable()
                    ->toggleable()
                    ->visible(fn (): bool => auth()->user()?->isSuperAdmin() ?? false),

                Tables\Columns\TextColumn::make('event_type')
                    ->label('Type')
                    ->formatStateUsing(
                        fn (?string $state): string =>
                            Event::eventTypes()[$state] ?? str($state ?? 'Not set')->headline()->toString()
                    )
                    ->badge()
                    ->color('gray')
                    ->icon('heroicon-o-tag')
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('event_date')
                    ->label('Date')
                    ->date('d M Y')
                    ->description(fn (Event $record): ?string =>
                        $record->event_date
                            ? Carbon::parse($record->event_date)->diffForHumans()
                            : null
                    )
                    ->icon('heroicon-o-calendar')
                    ->sortable(),

                Tables\Columns\TextColumn::make('invitees_count')
                    ->label('Invitees')
                    ->numeric()
                    ->alignCenter()
                    ->icon('heroicon-o-users')
                    ->sortable(),

                Tables\Columns\TextColumn::make('rsvp_progress')
                    ->label('RSVP')
                    ->state(function (Event $record): string {
                        $total = max((int) $record->invitees_count, 0);
                        $attending = max((int) $record->rsvp_attending_count, 0);

                        if ($total === 0) {
                            return '0 / 0';
                        }

                        $percentage = (int) round(($attending / $total) * 100);

                        return "{$attending} / {$total} ({$percentage}%)";
                    })
                    ->description(fn (Event $record): string =>
                        ((int) $record->rsvp_pending_count) . ' pending'
                    )
                    ->badge()
                    ->color(function (Event $record): string {
                        $total = (int) $record->invitees_count;
                        $attending = (int) $record->rsvp_attending_count;

                        if ($total === 0) {
                            return 'gray';
                        }

                        $percentage = ($attending / $total) * 100;

                        return match (true) {
                            $percentage >= 75 => 'success',
                            $percentage >= 40 => 'warning',
                            default => 'gray',
                        };
                    })
                    ->icon('heroicon-o-hand-thumb-up')
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('card_progress')
                    ->label('Cards')
                    ->state(function (Event $record): string {
                        $total = max((int) $record->invitees_count, 0);
                        $generated = max((int) $record->generated_cards_ready_count, 0);

                        if ($total === 0) {
                            return '0 / 0';
                        }

                        $percentage = (int) round(($generated / $total) * 100);

                        return "{$generated} / {$total} ({$percentage}%)";
                    })
                    ->badge()
                    ->color(function (Event $record): string {
                        $total = (int) $record->invitees_count;
                        $generated = (int) $record->generated_cards_ready_count;

                        if ($total === 0) {
                            return 'gray';
                        }

                        $percentage = ($generated / $total) * 100;

                        return match (true) {
                            $percentage >= 100 => 'success',
                            $percentage >= 50 => 'warning',
                            default => 'gray',
                        };
                    })
                    ->icon('heroicon-o-identification')
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('check_in_progress')
                    ->label('Check-in')
                    ->state(function (Event $record): string {
                        $expected = max((int) ($record->total_allowed_guests ?? 0), 0);
                        $admitted = max((int) ($record->total_checked_in_guests ?? 0), 0);

                        if ($expected === 0) {
                            return '0 / 0';
                        }

                        $percentage = min(
                            100,
                            (int) round(($admitted / $expected) * 100)
                        );

                        return "{$admitted} / {$expected} ({$percentage}%)";
                    })
                    ->description(fn (Event $record): string =>
                        number_format((int) $record->check_ins_count).' transactions'
                    )
                    ->badge()
                    ->color(function (Event $record): string {
                        $expected = max((int) ($record->total_allowed_guests ?? 0), 0);
                        $admitted = max((int) ($record->total_checked_in_guests ?? 0), 0);

                        if ($expected === 0 || $admitted === 0) {
                            return 'gray';
                        }

                        return $admitted >= $expected ? 'success' : 'warning';
                    })
                    ->icon('heroicon-o-qr-code')
                    ->alignCenter(),

                Tables\Columns\TextColumn::make('message_summary')
                    ->label('Messages')
                    ->state(fn (Event $record): string =>
                        ((int) $record->sms_sent_count) . ' SMS • ' .
                        ((int) $record->whatsapp_sent_count) . ' WhatsApp'
                    )
                    ->icon('heroicon-o-paper-airplane')
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\IconColumn::make('auto_sms_reminders_enabled')
                    ->label('Reminders')
                    ->boolean()
                    ->trueIcon('heroicon-o-bell-alert')
                    ->falseIcon('heroicon-o-bell-slash')
                    ->trueColor('success')
                    ->falseColor('gray')
                    ->alignCenter()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\TextColumn::make('pending_invitee_uploads_count')
                    ->label('Pending Reviews')
                    ->numeric()
                    ->badge()
                    ->color(fn ($state): string => (int) $state > 0 ? 'warning' : 'gray')
                    ->icon('heroicon-o-photo')
                    ->alignCenter()
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('audit_logs_count')
                    ->label('Activity')
                    ->numeric()
                    ->badge()
                    ->color(fn ($state): string => (int) $state > 0 ? 'info' : 'gray')
                    ->icon('heroicon-o-shield-check')
                    ->alignCenter()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                Tables\Columns\IconColumn::make('is_public')
                    ->label('Public')
                    ->boolean()
                    ->trueIcon('heroicon-o-eye')
                    ->falseIcon('heroicon-o-eye-slash')
                    ->trueColor('success')
                    ->falseColor('gray')
                    ->alignCenter()
                    ->sortable()
                    ->toggleable(),

                Tables\Columns\TextColumn::make('display_status')
                    ->label('Status')
                    ->state(fn (Event $record): string => $record->display_status)
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string =>
                        str($state ?: Event::STATUS_DRAFT)->headline()->toString()
                    )
                    ->color(fn (?string $state): string => self::statusColor($state))
                    ->icon(fn (?string $state): string => self::statusIcon($state)),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('status')
                    ->label('Event Status')
                    ->options(Event::statuses())
                    ->multiple()
                    ->preload(),

                Tables\Filters\SelectFilter::make('event_type')
                    ->label('Event Type')
                    ->options(Event::eventTypes())
                    ->multiple()
                    ->searchable()
                    ->preload(),

                Tables\Filters\Filter::make('upcoming')
                    ->label('Upcoming Events')
                    ->query(
                        fn (Builder $query): Builder =>
                            $query->whereDate('event_date', '>=', now()->toDateString())
                    )
                    ->toggle(),

                Tables\Filters\Filter::make('past')
                    ->label('Past Events')
                    ->query(
                        fn (Builder $query): Builder =>
                            $query->whereDate('event_date', '<', now()->toDateString())
                    )
                    ->toggle(),

                Tables\Filters\Filter::make('event_date')
                    ->form([
                        Forms\Components\DatePicker::make('from')
                            ->label('From Date')
                            ->native(false),

                        Forms\Components\DatePicker::make('until')
                            ->label('To Date')
                            ->native(false),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['from'] ?? null,
                                fn (Builder $query, $date): Builder =>
                                    $query->whereDate('event_date', '>=', $date)
                            )
                            ->when(
                                $data['until'] ?? null,
                                fn (Builder $query, $date): Builder =>
                                    $query->whereDate('event_date', '<=', $date)
                            );
                    }),

                Tables\Filters\TernaryFilter::make('is_public')
                    ->label('Public Visibility')
                    ->trueLabel('Public Events')
                    ->falseLabel('Private Events')
                    ->placeholder('All Events'),

                Tables\Filters\TernaryFilter::make('auto_sms_reminders_enabled')
                    ->label('Automatic SMS Reminders'),

                Tables\Filters\TernaryFilter::make('welcome_sms_enabled')
                    ->label('Welcome SMS'),
            ])
            ->filtersFormColumns(2)
            ->actions([
                Tables\Actions\ViewAction::make()
                    ->label('Open Workspace')
                    ->icon('heroicon-o-folder-open')
                    ->color('primary')
                    ->visible(fn (Event $record): bool =>
                        auth()->user()?->canManageEvent($record) ?? false
                    ),

                Tables\Actions\Action::make('manage_invitees')
                    ->label('Manage Invitees')
                    ->icon('heroicon-o-users')
                    ->color('gray')
                    ->visible(fn (Event $record): bool =>
                        auth()->user()?->canManageEvent($record) ?? false
                    )
                    ->url(fn (Event $record): string => static::relationManagerUrl(
                        $record,
                        self::RELATION_INVITEES
                    )),

                Tables\Actions\Action::make('wishes_photos')
                    ->label('Wishes & Photos')
                    ->icon('heroicon-o-photo')
                    ->color('info')
                    ->visible(fn (Event $record): bool =>
                        auth()->user()?->canManageEvent($record) ?? false
                    )
                    ->badge(fn (Event $record): ?string =>
                        (int) $record->pending_invitee_uploads_count > 0
                            ? (string) $record->pending_invitee_uploads_count
                            : null
                    )
                    ->url(fn (Event $record): string => static::relationManagerUrl(
                        $record,
                        self::RELATION_INVITEE_UPLOADS
                    )),

                Tables\Actions\Action::make('activity_log')
                    ->label('Activity Log')
                    ->icon('heroicon-o-shield-check')
                    ->color('gray')
                    ->badge(fn (Event $record): ?string =>
                        (int) $record->audit_logs_count > 0
                            ? (string) $record->audit_logs_count
                            : null
                    )
                    ->visible(fn (Event $record): bool =>
                        auth()->user()?->isSuperAdmin() ?? false
                    )
                    ->url(fn (Event $record): string => static::relationManagerUrl(
                        $record,
                        self::RELATION_AUDIT_LOGS
                    )),

                Tables\Actions\Action::make('message_center')
                    ->label('Message Center')
                    ->icon('heroicon-o-envelope')
                    ->color('warning')
                    ->visible(fn (Event $record): bool =>
                        (auth()->user()?->canSendMessages() ?? false)
                        && (auth()->user()?->canManageEvent($record) ?? false)
                    )
                    ->url(fn (Event $record): string => static::getUrl('send-message', [
                        'record' => $record,
                    ])),

                Tables\Actions\Action::make('invitee_responses')
                    ->label('RSVP Responses')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('success')
                    ->visible(fn (Event $record): bool =>
                        auth()->user()?->canManageEvent($record) ?? false
                    )
                    ->url(fn (Event $record): string => static::getUrl('invitee-responses', [
                        'record' => $record,
                    ])),

                Tables\Actions\Action::make('check_in_dashboard')
                    ->label('Check-in Dashboard')
                    ->icon('heroicon-o-chart-bar-square')
                    ->color('success')
                    ->visible(fn (Event $record): bool =>
                        auth()->user()?->canCheckInForEvent($record) ?? false
                    )
                    ->url(fn (Event $record): string => static::getUrl(
                        'check-in-dashboard',
                        ['record' => $record]
                    )),

                Tables\Actions\Action::make('gate_check_in')
                    ->label('Gate Check-in')
                    ->icon('heroicon-o-qr-code')
                    ->color('warning')
                    ->visible(fn (Event $record): bool =>
                        auth()->user()?->canCheckInForEvent($record) ?? false
                    )
                    ->url(fn (Event $record): string => route('gate.check-in.entry', [
                        'event' => $record->getKey(),
                    ]))
                    ->openUrlInNewTab(),

                Tables\Actions\Action::make('reports')
                    ->label('Reports')
                    ->icon('heroicon-o-chart-bar-square')
                    ->color('gray')
                    ->visible(fn (Event $record): bool =>
                        auth()->user()?->canViewEventReports($record) ?? false
                    )
                    ->url(fn (Event $record): string => url(
                        '/admin/reports?event_id='.$record->getKey()
                    ))
                    ->openUrlInNewTab(),

                Tables\Actions\EditAction::make()
                    ->label('Edit Event')
                    ->icon('heroicon-o-pencil-square')
                    ->visible(fn (Event $record): bool =>
                        auth()->user()?->canManageEvent($record) ?? false
                    ),

                Tables\Actions\DeleteAction::make()
                    ->before(function (Event $record, Tables\Actions\DeleteAction $action): void {
                        if ($reason = $record->scheduledSmsDeletionBlockReason()) {
                            \Filament\Notifications\Notification::make()->warning()->title('Event cannot be deleted')
                                ->body($reason)->persistent()->send();
                            $action->halt();
                        }
                    })
                    ->label('Delete Event')
                    ->icon('heroicon-o-trash')
                    ->visible(fn (): bool =>
                        auth()->user()?->isSuperAdmin() ?? false
                    ),
            ])
            ->actionsPosition(Tables\Enums\ActionsPosition::BeforeColumns)
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->before(function (\Illuminate\Database\Eloquent\Collection $records, Tables\Actions\DeleteBulkAction $action): void {
                            foreach ($records as $record) {
                                if ($record->scheduledSmsDeletionBlockReason()) {
                                    \Filament\Notifications\Notification::make()->warning()->title('Selected events cannot be deleted')
                                        ->body('At least one selected event has protected scheduled SMS history. No selected events were deleted. Review Message Center and adjust your selection.')
                                        ->persistent()->send();
                                    $action->halt();
                                }
                            }
                        })
                        ->visible(fn (): bool =>
                            auth()->user()?->isSuperAdmin() ?? false
                        ),
                ]),
            ]);
    }

    private static function statusLabel(?string $state): string
    {
        return Event::statuses()[$state]
            ?? str($state ?? Event::STATUS_DRAFT)->headline()->toString();
    }

    private static function statusColor(?string $state): string
    {
        return match ($state) {
            'active' => 'success',
            'upcoming' => 'warning',
            'completed' => 'info',
            'cancelled' => 'danger',
            'draft' => 'gray',
            default => 'gray',
        };
    }

    private static function statusIcon(?string $state): string
    {
        return match ($state) {
            'active' => 'heroicon-o-bolt',
            'upcoming' => 'heroicon-o-clock',
            'completed' => 'heroicon-o-check-circle',
            'cancelled' => 'heroicon-o-x-circle',
            'draft' => 'heroicon-o-pencil-square',
            default => 'heroicon-o-signal',
        };
    }

    /**
     * Return no relation managers on the normal Event Workspace page.
     *
     * A relation manager is loaded only when a Quick Action supplies the
     * `relation` query parameter. This removes the long Filament tab bar from
     * the main workspace while keeping every module accessible.
     */
    public static function getRelations(): array
    {
        $relation = request()->query('relation');

        if (! is_string($relation) || $relation === '') {
            return [];
        }

        $relationManager = static::relationManagerMap()[$relation] ?? null;

        return $relationManager ? [$relationManager] : [];
    }

    /**
     * Stable relation-manager map used by the Event Workspace Quick Actions.
     */
    public static function relationManagerMap(): array
    {
        return [
            self::RELATION_ASSIGNED_USERS => RelationManagers\AssignedUsersRelationManager::class,
            self::RELATION_CARD_TYPES => RelationManagers\CardTypesRelationManager::class,
            self::RELATION_INVITEES => RelationManagers\InviteesRelationManager::class,
            self::RELATION_INVITEE_UPLOADS => RelationManagers\InviteeUploadsRelationManager::class,
            self::RELATION_CARD_TEMPLATES => RelationManagers\CardTemplatesRelationManager::class,
            self::RELATION_GENERATED_CARDS => RelationManagers\GeneratedCardsRelationManager::class,
            self::RELATION_MESSAGE_TEMPLATES => RelationManagers\MessageTemplatesRelationManager::class,
            self::RELATION_MESSAGE_LOGS => RelationManagers\MessageLogsRelationManager::class,
            self::RELATION_SMS_LOGS => RelationManagers\SmsLogsRelationManager::class,
            self::RELATION_CHECK_INS => RelationManagers\CheckInsRelationManager::class,
            self::RELATION_AUDIT_LOGS => RelationManagers\AuditLogsRelationManager::class,
        ];
    }

    /**
     * Build a URL that opens one relation manager without restoring all tabs.
     */
    public static function relationManagerUrl(
        Event|int|string $record,
        string $relation
    ): string {
        abort_unless(
            array_key_exists($relation, static::relationManagerMap()),
            404,
            'Unknown event workspace section.'
        );

        return static::getUrl('section', [
            'record' => $record instanceof Event ? $record->getRouteKey() : $record,
            'section' => $relation,
            'relation' => $relation,
            'activeRelationManager' => 0,
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListEvents::route('/'),
            'create' => Pages\CreateEvent::route('/create'),
            'view' => Pages\ViewEvent::route('/{record}'),
            'checklist' => Pages\EventChecklist::route('/{record}/checklist'),
            'section' => Pages\ManageEventSection::route('/{record}/section/{section}'),
            'edit' => Pages\EditEvent::route('/{record}/edit'),
            'send-message' => Pages\SendEventMessage::route('/{record}/send-message'),
            'invitee-responses' => Pages\InviteeResponseTracker::route('/{record}/invitee-responses'),
            'check-in-dashboard' => Pages\CheckInDashboard::route('/{record}/check-in-dashboard'),
        ];
    }
}
