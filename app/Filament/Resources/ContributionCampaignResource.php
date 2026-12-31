<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContributionCampaignResource\Pages;
use App\Filament\Resources\ContributionCampaignResource\RelationManagers\RecipientsRelationManager;
use App\Models\CardTemplatePlaceholder;
use App\Models\ContributionCampaign;
use App\Models\Event;
use App\Rules\AllowedCardTemplateDimensions;
use App\Support\ContributionAccess;
use App\Support\ContributionWhatsAppAssignmentForm as AssignmentForm;
use App\Services\ContributionWhatsAppTemplateRegistry as TemplateRegistry;
use App\Models\ContributionMessageSend;
use Illuminate\Support\HtmlString;
use App\Filament\Resources\ContributionCampaignResource\RelationManagers\CommitteeRelationManager;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

class ContributionCampaignResource extends Resource
{
    protected static ?string $model = ContributionCampaign::class;
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationGroup = 'Contribution Management';
    protected static ?string $navigationLabel = 'Campaigns';
    protected static ?string $modelLabel = 'Contribution Campaign';
    protected static ?string $pluralModelLabel = 'Contribution Campaigns';
    protected static ?int $navigationSort = 5;

    public static function getEloquentQuery(): Builder
    {
        return ContributionAccess::scope(
            parent::getEloquentQuery()->with('event')->withCount('recipients')
                ->withSum(['payments as workspace_verified_collected' => fn (Builder $query) => $query
                    ->where('status', \App\Models\ContributionPayment::STATUS_VERIFIED)
                    ->whereIn('contribution_campaign_id', ContributionAccess::scope(
                        ContributionCampaign::query(), auth()->user(), ContributionAccess::FINANCE_VIEW
                    )->select('contribution_campaigns.id'))], 'amount'),
            auth()->user()
        );
    }

    public static function canViewAny(): bool
    {
        return ContributionAccess::eligible(auth()->user());
    }

    public static function canCreate(): bool
    {
        return ContributionAccess::canCreate(auth()->user());
    }

    public static function canView($record): bool
    {
        return $record instanceof ContributionCampaign && ContributionAccess::allows($record, auth()->user(), ContributionAccess::VIEW);
    }

    public static function canEdit($record): bool
    {
        return $record instanceof ContributionCampaign && ContributionAccess::allows($record, auth()->user(), ContributionAccess::SETTINGS);
    }

    public static function canDelete($record): bool
    {
        return $record instanceof ContributionCampaign && ContributionAccess::allows($record, auth()->user(), ContributionAccess::DELETE)
            && ! $record->pledges()->exists() && ! $record->payments()->exists() && ! $record->publicPaymentClaims()->exists();
    }

    private static function eventOptions(): array
    {
        $user = auth()->user();
        if (! $user?->canManageEvents()) {
            return [];
        }

        return Event::query()
            ->when(! $user?->isSuperAdmin(), function (Builder $query) use ($user): void {
                $query->where(function (Builder $events) use ($user): void {
                    $events->where('user_id', $user?->id)
                        ->orWhereHas('assignedUsers', function (Builder $assigned) use ($user): void {
                            $assigned->where('users.id', $user?->id)
                                ->where('event_user.role', 'event_admin')
                                ->where('event_user.is_active', true);
                        });
                });
            })
            ->orderBy('title')
            ->pluck('title', 'id')
            ->toArray();
    }

    public static function form(Form $form): Form
    {
        [$details, $pledges, $payments, $cards, $image, $templates, $fallback, $activation] = static::campaignSections();

        return $form->schema([
            Forms\Components\Tabs::make('Campaign settings')->tabs([
                Forms\Components\Tabs\Tab::make('General')->schema([$details, $activation]),
                Forms\Components\Tabs\Tab::make('Pledges & payments')->schema([$pledges, $payments]),
                Forms\Components\Tabs\Tab::make('Cards & messages')->schema([$cards, $image, $templates, $fallback]),
            ])->columnSpanFull(),
        ]);
    }

    public static function campaignSections(): array
    {
        return [
            Forms\Components\Section::make('Campaign Information')
                ->description('Basic details about your contribution campaign.')
                ->schema([
                    Forms\Components\Select::make('mode')
                        ->label('Campaign Mode')->options(ContributionCampaign::modes())
                        ->placeholder('Choose how to manage contributions')->required()->live()
                        ->rule(Rule::in(array_keys(ContributionCampaign::modes()))),
                    Forms\Components\Select::make('campaign_type')
                        ->label('Campaign Type')
                        ->options(ContributionCampaign::types())
                        ->default('wedding')->required()->native(false)
                        ->rule(Rule::in(array_keys(ContributionCampaign::types()))),
                    Forms\Components\Select::make('event_id')
                        ->label('Associated Event (Optional)')
                        ->helperText('Optional. Leave blank for an independent campaign such as a church fundraiser.')
                        ->disabled(fn (?ContributionCampaign $record): bool => ! auth()->user()?->canManageEvents() || ($record && ! ContributionAccess::owner($record, auth()->user())))
                        ->options(fn (): array => static::eventOptions())
                        ->rule(fn () => Rule::in(array_keys(static::eventOptions())))
                        ->searchable()->preload(),
                    Forms\Components\TextInput::make('name')
                        ->label('Campaign Name')
                        ->placeholder('Example: Wedding Committee Contributions')
                        ->required()->maxLength(255),
                    Forms\Components\DatePicker::make('deadline')->label('Contribution Deadline')->native(false)
                        ->helperText('Planning deadline only. Pause or complete the campaign to close new pledges.'),
                    Forms\Components\TextInput::make('target_amount')
                        ->label('Target Amount (Optional)')->prefix('TZS')
                        ->integer()->minValue(1)->maxValue(ContributionCampaign::MAX_PLEDGE_AMOUNT),
                    Forms\Components\Textarea::make('description')->label('Purpose / Description')->rows(2)->maxLength(2000)->columnSpanFull(),
                ])->columns(2),

            Forms\Components\Section::make('Pledge Settings')
                ->visible(fn (Forms\Get $get): bool => $get('mode') !== ContributionCampaign::MODE_CARDS)
                ->description('Optional limits and suggestions for the universal pledge form.')
                ->schema([
                    Forms\Components\Select::make('registration_mode')->label('Contributor registration')
                        ->options(ContributionCampaign::registrationModes())->default(ContributionCampaign::REGISTRATION_PRIVATE)
                        ->required()->live()->native(false)
                        ->helperText('Public and hybrid allow verified self-registration through a shared link. Administrators can still register people manually.'),
                    Forms\Components\Toggle::make('require_public_otp')
                        ->label('Require SMS verification before submission')
                        ->default(false)
                        ->visible(fn (Forms\Get $get): bool => in_array($get('registration_mode'), [ContributionCampaign::REGISTRATION_PUBLIC, ContributionCampaign::REGISTRATION_HYBRID], true))
                        ->helperText('Off: submit immediately without SMS verification. On: require SMS before registration.'),
                    Forms\Components\Toggle::make('show_public_target')
                        ->label('Show contribution target on public page')
                        ->default(false)
                        ->visible(fn (Forms\Get $get): bool => in_array($get('registration_mode'), [ContributionCampaign::REGISTRATION_PUBLIC, ContributionCampaign::REGISTRATION_HYBRID], true))
                        ->helperText('Off by default. Only enables the target amount on the shared registration page; internal reports are unchanged.'),
                    Forms\Components\Toggle::make('minimum_pledge_enabled')
                        ->label('Enable minimum pledge amount')
                        ->default(false)->live(),
                    Forms\Components\TextInput::make('minimum_pledge_amount')
                        ->label('Minimum pledge amount')->prefix('TZS')
                        ->integer()->minValue(1)->maxValue(ContributionCampaign::MAX_PLEDGE_AMOUNT)
                        ->visible(fn (Forms\Get $get): bool => (bool) $get('minimum_pledge_enabled'))
                        ->required(fn (Forms\Get $get): bool => (bool) $get('minimum_pledge_enabled')),
                    Forms\Components\Toggle::make('quick_pledge_amounts_enabled')
                        ->label('Enable quick-selection amounts')
                        ->default(false)->live(),
                    Forms\Components\Repeater::make('quick_pledge_amounts')
                        ->label('Suggested amounts')
                        ->simple(
                            Forms\Components\TextInput::make('amount')->prefix('TZS')
                                ->integer()->minValue(1)->maxValue(ContributionCampaign::MAX_PLEDGE_AMOUNT)->required()
                        )
                        ->defaultItems(0)->minItems(1)->maxItems(6)
                        ->visible(fn (Forms\Get $get): bool => (bool) $get('quick_pledge_amounts_enabled'))
                        ->helperText('Up to six unique amounts. If a minimum is enabled, every suggestion must meet it.')
                        ->columnSpanFull(),
                ])->columns(2)->collapsible(),

            Forms\Components\Section::make('Payment Settings')
                ->visible(fn (Forms\Get $get): bool => $get('mode') !== ContributionCampaign::MODE_CARDS)
                ->schema([
                    Forms\Components\Select::make('payment_verification_mode')
                        ->label('Payment verification')
                        ->options([
                            ContributionCampaign::PAYMENT_DIRECT => 'Direct verification',
                            ContributionCampaign::PAYMENT_APPROVAL => 'Separate approval required',
                        ])
                        ->default(ContributionCampaign::PAYMENT_DIRECT)->required()
                        ->helperText('Payments are recorded manually. Separate approval requires a second authorized user.'),
                ])->collapsible(),

            Forms\Components\Grid::make(2)
                ->visible(fn (Forms\Get $get): bool => $get('mode') !== ContributionCampaign::MODE_PLEDGES)
                ->schema([
                Forms\Components\Section::make('Contribution Card Template')
                    ->description('Upload a design for your contribution cards.')
                    ->schema([
                        Forms\Components\FileUpload::make('template_image')
                            ->label('Card Template')
                            ->image()->disk('public')->visibility('public')
                            ->directory(fn (Forms\Get $get): string => $get('event_id') ? 'events/'.$get('event_id').'/contribution-templates' : 'contribution-campaigns/templates')
                            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])
                            ->rules([new AllowedCardTemplateDimensions()])
                            ->maxSize(5120)->required()
                            ->imagePreviewHeight('250')
                            ->helperText('JPG, PNG or WEBP. Maximum 5 MB.'),
                        Forms\Components\Toggle::make('include_member_name')
                            ->label('Add member name to the card')
                            ->helperText('Turn off to use the original card image.')
                            ->default(true)->live(),
                    ]),

                Forms\Components\Section::make('Member Name Placement')
                    ->visible(fn (Forms\Get $get): bool => (bool) $get('include_member_name'))
                    ->description('Adjust how the member name appears on the card.')
                    ->schema([
                        Forms\Components\TextInput::make('name_x_percent')->label('Left')->numeric()->minValue(0)->maxValue(99)->default(10)->suffix('%')->required(),
                        Forms\Components\TextInput::make('name_y_percent')->label('Top')->numeric()->minValue(0)->maxValue(99)->default(70)->suffix('%')->required(),
                        Forms\Components\TextInput::make('name_width_percent')->label('Text Width')->numeric()->minValue(1)->maxValue(100)->default(80)->suffix('%')->required(),
                        Forms\Components\TextInput::make('name_font_size')->label('Font Size')->numeric()->minValue(8)->maxValue(300)->default(42)->suffix('px')->required(),
                        Forms\Components\ColorPicker::make('name_font_color')->label('Font Color')->default('#111827')->required(),
                        Forms\Components\Select::make('name_font_family')->options(CardTemplatePlaceholder::fontFamilyOptions())->default(CardTemplatePlaceholder::FONT_MONTSERRAT)->required()->native(false),
                        Forms\Components\Select::make('name_font_weight')->options(CardTemplatePlaceholder::fontWeightOptions())->default('bold')->required()->native(false),
                        Forms\Components\Select::make('name_text_align')->options(CardTemplatePlaceholder::textAlignOptions())->default('center')->required()->native(false),
                    ])->columns(2),
            ]),

            Forms\Components\Section::make('Pledge WhatsApp Image')
                ->visible(fn (Forms\Get $get, ?ContributionCampaign $record): bool => $record !== null && $record->exists
                    && $get('mode') !== ContributionCampaign::MODE_CARDS)
                ->schema([
                    Forms\Components\FileUpload::make('pledge_whatsapp_image')
                        ->label('Campaign image (optional)')
                        ->image()->disk('public')->visibility('public')
                        ->directory(fn (?ContributionCampaign $record): string => 'contribution-campaigns/'.$record?->id.'/pledge-whatsapp')
                        ->acceptedFileTypes(['image/jpeg', 'image/png'])->maxSize(5120)
                        ->rules([new AllowedCardTemplateDimensions()])
                        ->helperText('JPG or PNG, maximum 5 MB. Used if there is no personalized generated card. Otherwise the eLive Card logo is used.')
                        ->imagePreviewHeight('180'),
                ])->collapsible(),

            Forms\Components\Section::make('WhatsApp Templates')
                ->schema([
                    Forms\Components\Radio::make('whatsapp_assignment_mode')
                        ->label('Template selection')
                        ->options([
                            AssignmentForm::DEFAULT => 'Use system default templates',
                            AssignmentForm::CUSTOM => 'Customize templates for this campaign',
                        ])
                        ->default(AssignmentForm::DEFAULT)
                        ->afterStateHydrated(fn (Forms\Components\Radio $component, ?ContributionCampaign $record) => $component->state(AssignmentForm::selection($record)))
                        ->required()->live()
                        ->rule(Rule::in([AssignmentForm::DEFAULT, AssignmentForm::CUSTOM]))
                        ->helperText('Saving with system defaults removes campaign-specific assignments.'),
                    Forms\Components\Placeholder::make('whatsapp_default_summary')
                        ->label('Current default templates')
                        ->content(fn (Forms\Get $get): HtmlString => new HtmlString(view('filament.contributions.whatsapp-defaults', [
                            'mode' => $get('mode'),
                        ])->render()))
                        ->visible(fn (Forms\Get $get): bool => $get('whatsapp_assignment_mode') !== AssignmentForm::CUSTOM),
                    static::templateAssignmentSelect('card', 'Contribution card')
                        ->live()
                        ->visible(fn (Forms\Get $get): bool => $get('whatsapp_assignment_mode') === AssignmentForm::CUSTOM
                            && $get('mode') !== ContributionCampaign::MODE_PLEDGES),
                    Forms\Components\Tabs::make('Message language')->tabs([
                        Forms\Components\Tabs\Tab::make('Kiswahili')
                            ->schema(static::messageTemplateFields('sw'))->columns(2),
                        Forms\Components\Tabs\Tab::make('English')
                            ->schema(static::messageTemplateFields('en'))->columns(2),
                    ])->visible(fn (Forms\Get $get): bool => $get('whatsapp_assignment_mode') === AssignmentForm::CUSTOM
                        && $get('mode') !== ContributionCampaign::MODE_CARDS),
                ])->collapsible(),

            Forms\Components\Section::make('Card delivery fallback')
                ->visible(fn (Forms\Get $get): bool => AssignmentForm::showLegacyFallback((string) $get('mode'), $get('whatsapp_assignment_mode'), $get('whatsapp_template_overrides.card')))
                ->description('Used only when no registered contribution card template is assigned.')
                ->schema([
                    Forms\Components\Select::make('whatsapp_template_name')
                        ->visible(fn () => ! \App\Services\WhatsAppPurposeRouter::enabled())
                        ->dehydrated(fn () => ! \App\Services\WhatsAppPurposeRouter::enabled())
                        ->label('WhatsApp Template')
                        ->options(ContributionCampaign::whatsappTemplateOptions())
                        ->default(fn () => \App\Services\WhatsAppPurposeRouter::enabled() ? config('whatsapp_templates.contribution.name') : 'contribution_card_sw')
                        ->searchable()
                        ->preload()
                        ->native(false)
                        ->live()
                        ->required()
                        ->afterStateUpdated(fn (Forms\Set $set, ?string $state) => $set('whatsapp_language_code', ContributionCampaign::whatsappTemplateLanguage($state)))
                        ->helperText('Contribution Card includes a member-name parameter; Contribution Plain uses a static message body.'),
                    Forms\Components\Select::make('whatsapp_language_code')
                        ->visible(fn () => ! \App\Services\WhatsAppPurposeRouter::enabled())
                        ->dehydrated(fn () => ! \App\Services\WhatsAppPurposeRouter::enabled())
                        ->options(fn (Forms\Get $get): array => ContributionCampaign::whatsappTemplateLanguage($get('whatsapp_template_name')) === 'en' ? ['en' => 'English'] : ['sw' => 'Swahili'])
                        ->default(fn () => \App\Services\WhatsAppPurposeRouter::enabled() ? config('whatsapp_templates.contribution.language') : 'sw')->required()->native(false)
                        ->helperText('Must match the approved Meta template language.'),
                ])->columns(2)->collapsible(),
            Forms\Components\Section::make('Campaign status')
                ->schema([
                    Forms\Components\Placeholder::make('campaign_review')->label('Campaign')
                        ->content(fn (Forms\Get $get): string => ($get('name') ?: 'Unnamed campaign').' — '.(ContributionCampaign::modes()[$get('mode')] ?? 'No mode selected')),
                    Forms\Components\Select::make('status')
                        ->options(ContributionCampaign::statuses())
                        ->default(ContributionCampaign::STATUS_DRAFT)
                        ->rule(Rule::in(array_keys(ContributionCampaign::statuses())))
                        ->required()->native(false)
                        ->helperText('Active accepts new pledges. Paused and completed campaigns still allow payment reconciliation.'),
                ]),
        ];
    }

    private static function templateAssignmentSelect(string $slot, string $label): Forms\Components\Select
    {
        return Forms\Components\Select::make('whatsapp_template_overrides.'.$slot)
            ->label($label)->placeholder('Use system default')
            ->options(fn (): array => TemplateRegistry::options($slot))
            ->helperText(fn (): string => 'Default: '.TemplateRegistry::defaultLabel($slot))
            ->searchable()->native(false);
    }

    private static function messageTemplateFields(string $language): array
    {
        return array_map(
            fn (string $kind, string $label): Forms\Components\Select => static::templateAssignmentSelect($kind.'_'.$language, $label),
            array_keys(ContributionMessageSend::kinds()),
            array_values(ContributionMessageSend::kinds()),
        );
    }

    public static function table(Table $table): Table
    {
        return $table
            ->recordUrl(fn (ContributionCampaign $record): string => static::getUrl('view', ['record' => $record]))
            ->defaultSort('created_at', 'desc')
            ->columns([
                Tables\Columns\ImageColumn::make('template_image')->label('Template')->disk('public')->height(48)->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('name')->label('Campaign')->sortable()->weight('bold')->color('primary')->wrap()
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(function (Builder $matching) use ($search): void {
                        $pattern = '%'.mb_strtolower($search).'%';
                        $matching->whereRaw('LOWER(contribution_campaigns.name) LIKE ?', [$pattern])
                            ->orWhereHas('event', fn (Builder $event) => $event->whereRaw('LOWER(title) LIKE ?', [$pattern]));
                    }))
                    ->description(function (ContributionCampaign $record): string {
                        $type = ContributionCampaign::types()[$record->campaign_type] ?? str($record->campaign_type)->headline()->toString();
                        $event = $record->event?->title;
                        return $type.' · '.($event ? (strcasecmp($event, $record->name) === 0 ? 'Event-linked' : $event) : 'Standalone');
                    })
                    ->extraCellAttributes(['style' => 'max-width: 25rem; white-space: normal; overflow-wrap: anywhere;']),
                Tables\Columns\TextColumn::make('campaign_type')
                    ->label('Type')->badge()->toggleable(isToggledHiddenByDefault: true)
                    ->formatStateUsing(fn (string $state): string => ContributionCampaign::types()[$state] ?? str($state)->headline()->toString()),
                Tables\Columns\TextColumn::make('event.title')->label('Associated Event')->placeholder('Standalone')->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('mode')->badge()->formatStateUsing(fn (string $state): string => match ($state) {
                    ContributionCampaign::MODE_FULL => 'Full',
                    ContributionCampaign::MODE_PLEDGES => 'Pledges',
                    ContributionCampaign::MODE_CARDS => 'Cards Only',
                    default => $state,
                })->tooltip(fn (ContributionCampaign $record): string => ContributionCampaign::modes()[$record->mode] ?? $record->mode),
                Tables\Columns\TextColumn::make('recipients_count')->label('People')->numeric(decimalPlaces: 0)->alignCenter()->sortable(),
                Tables\Columns\TextColumn::make('deadline')->date('d M Y')->placeholder('No deadline')->sortable()->toggleable()
                    ->description(fn (ContributionCampaign $record): ?string => $record->deadline
                        ? ($record->deadline->isToday() ? 'Due today' : ($record->deadline->lt(today()) ? 'Deadline passed' : 'Upcoming')) : null)
                    ->color(fn (ContributionCampaign $record): string => $record->deadline
                        ? ($record->deadline->isToday() ? 'warning' : ($record->deadline->lt(today()) ? 'danger' : 'gray')) : 'gray'),
                Tables\Columns\ViewColumn::make('workspace_progress')->label('Collection (TZS)')
                    ->view('filament.contributions.campaign-collection')
                    ->getStateUsing(function (ContributionCampaign $record): ?array {
                        if (! $record->supportsPledges() || ! ContributionAccess::allows($record, auth()->user(), ContributionAccess::FINANCE_VIEW)) {
                            return null;
                        }
                        $paid = (int) $record->workspace_verified_collected;
                        $target = (int) $record->target_amount;
                        return ['paid' => $paid, 'target' => $target, 'percent' => $target > 0 ? 100 * $paid / $target : null];
                    }),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state): string => ContributionCampaign::statuses()[$state] ?? str($state)->headline()->toString())
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success', 'paused' => 'warning', 'completed' => 'info', 'draft' => 'gray', default => 'gray',
                    }),
            ])
            ->filters([
                Tables\Filters\TernaryFilter::make('standalone')
                    ->label('Campaign scope')
                    ->placeholder('All campaigns')
                    ->trueLabel('Standalone only')
                    ->falseLabel('Event-linked only')
                    ->queries(
                        true: fn (Builder $query): Builder => $query->whereNull('event_id'),
                        false: fn (Builder $query): Builder => $query->whereNotNull('event_id'),
                        blank: fn (Builder $query): Builder => $query,
                    ),
                Tables\Filters\SelectFilter::make('campaign_type')
                    ->label('Campaign type')->options(ContributionCampaign::types()),
                Tables\Filters\SelectFilter::make('event_id')
                    ->label('Event')
                    ->options(fn (): array => static::eventOptions())
                    ->searchable()
                    ->preload(),
                Tables\Filters\SelectFilter::make('status')
                    ->options(ContributionCampaign::statuses()),
            ])
            ->actions([
                Tables\Actions\ActionGroup::make([
                Tables\Actions\ViewAction::make()->label('Open Campaign'),
                Tables\Actions\Action::make('financial_report')->label('Report')->icon('heroicon-o-chart-bar')
                    ->visible(fn (ContributionCampaign $record): bool => ContributionReportResource::canView($record))
                    ->url(fn (ContributionCampaign $record): string => ContributionReportResource::getUrl('index', ['campaign' => $record->id])),
                Tables\Actions\Action::make('financial_excel')->label('Export Excel')->icon('heroicon-o-document-arrow-down')
                    ->visible(fn (ContributionCampaign $record): bool => ContributionReportResource::canView($record))
                    ->url(fn (ContributionCampaign $record): string => route('contribution.reports.xlsx', ['campaign' => $record->id])),
                Tables\Actions\Action::make('campaign_backup')->label('Download Campaign Backup')->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (ContributionCampaign $record): bool => \App\Services\ContributionCampaignBackupService::canExport($record, auth()->user()))
                    ->url(fn (ContributionCampaign $record): string => route('contribution.reports.backup', ['campaign' => $record->id])),
                Tables\Actions\EditAction::make()->label('Settings'),
                Tables\Actions\DeleteAction::make(),
                ])->label('Campaign actions'),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()->before(function (\Illuminate\Support\Collection $records, Tables\Actions\DeleteBulkAction $action): void {
                        if ($records->contains(fn (ContributionCampaign $campaign): bool => ! static::canDelete($campaign))) {
                            \Filament\Notifications\Notification::make()->title('Campaigns with financial history cannot be deleted.')->danger()->send();
                            $action->halt();
                        }
                    }),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [RecipientsRelationManager::class, CommitteeRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListContributionCampaigns::route('/'),
            'create' => Pages\CreateContributionCampaign::route('/create'),
            'view' => Pages\ViewContributionCampaign::route('/{record}'),
            'edit' => Pages\EditContributionCampaign::route('/{record}/edit'),
            'designer' => Pages\ContributionCampaignDesigner::route('/{record}/designer'),
        ];
    }
}
