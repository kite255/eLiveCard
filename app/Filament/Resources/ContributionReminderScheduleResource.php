<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContributionReminderScheduleResource\Pages;
use App\Models\ContributionCampaign;
use App\Models\ContributionReminderSchedule;
use App\Services\ContributionReminderScheduleService;
use App\Support\ContributionAccess;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContributionReminderScheduleResource extends Resource
{
    protected static ?string $model = ContributionReminderSchedule::class;
    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $navigationGroup = 'Contribution Management';
    protected static ?string $navigationLabel = 'Scheduled Reminders';
    protected static ?int $navigationSort = 8;

    private static function campaigns(): Builder
    {
        return ContributionAccess::scope(ContributionCampaign::query(), auth()->user(), ContributionAccess::COMMUNICATION);
    }

    public static function canViewAny(): bool
    {
        return ContributionAccess::canCreate(auth()->user()) || static::campaigns()->exists();
    }
    public static function canCreate(): bool { return false; }
    public static function canEdit($record): bool { return false; }
    public static function canDelete($record): bool { return false; }

    public static function canView($record): bool
    {
        return $record instanceof ContributionReminderSchedule
            && ContributionAccess::allows($record->campaign, auth()->user(), ContributionAccess::COMMUNICATION);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['campaign', 'creator'])
            ->withCount(['messages as delivered_count' => fn (Builder $q) => $q->where('status', 'delivered'),
                'messages as skipped_after_queue_count' => fn (Builder $q) => $q->where('status', 'skipped'),
                'messages as review_count' => fn (Builder $q) => $q->whereIn('status', ['failed', 'review_required'])])
            ->whereIn('contribution_campaign_id', static::campaigns()->select('contribution_campaigns.id'));
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('scheduled_at', 'desc')->columns([
            Tables\Columns\TextColumn::make('campaign.name')->label('Campaign')->searchable(),
            Tables\Columns\TextColumn::make('scheduled_at')->label('Scheduled time')->dateTime('d M Y H:i')->sortable(),
            Tables\Columns\TextColumn::make('status')->badge()->formatStateUsing(fn (string $state): string => match ($state) {
                'dispatched' => 'Dispatch complete', default => ucfirst($state),
            })->color(fn (string $state): string => match ($state) {
                'dispatched' => 'info', 'blocked', 'expired' => 'danger', 'cancelled' => 'gray', default => 'warning',
            }),
            Tables\Columns\TextColumn::make('language')->formatStateUsing(fn (string $state): string => $state === 'sw' ? 'Kiswahili' : 'English'),
            Tables\Columns\TextColumn::make('queued_count')->label('Queued')->numeric(),
            Tables\Columns\TextColumn::make('skipped_count')->label('Ineligible')->numeric(),
            Tables\Columns\TextColumn::make('skipped_after_queue_count')->label('Skipped after queue')->numeric(),
            Tables\Columns\TextColumn::make('delivered_count')->label('Delivered')->numeric(),
            Tables\Columns\TextColumn::make('review_count')->label('Failed / review')->numeric(),
            Tables\Columns\TextColumn::make('creator.name')->label('Scheduled by'),
            Tables\Columns\TextColumn::make('reason')->wrap()->placeholder('—'),
        ])->headerActions([
            Tables\Actions\Action::make('schedule_reminder')
                ->label('Schedule SMS Reminder')->icon('heroicon-o-plus')
                ->visible(fn (): bool => static::canViewAny())
                ->form([
                    Forms\Components\Select::make('campaign_id')->label('Campaign')->required()->searchable()
                        ->default(fn ($livewire): ?int => $livewire->campaignId ?? null)
                        ->options(fn ($livewire): array => static::campaigns()->when($livewire->campaignId ?? null, fn (Builder $q, int $id) => $q->whereKey($id))->where('status', ContributionCampaign::STATUS_ACTIVE)
                            ->whereIn('mode', [ContributionCampaign::MODE_PLEDGES, ContributionCampaign::MODE_FULL])
                            ->orderBy('name')->pluck('name', 'id')->all()),
                    Forms\Components\DateTimePicker::make('scheduled_at')->label('Send date and time ('.config('app.timezone').')')
                        ->seconds(false)->minDate(now()->addMinute())->required(),
                    Forms\Components\Select::make('language')->options(['sw' => 'Kiswahili', 'en' => 'English'])->default('sw')->required(),
                ])
                ->modalDescription('Only contributors with an outstanding recorded pledge are eligible. Verified payments are checked again before SMS submission. One date per reminder; no recurring messages by default.')
                ->modalSubmitActionLabel('Schedule Reminder')
                ->action(function (array $data, $livewire): void {
                    abort_if(($livewire->campaignId ?? null) !== null && (int) $data['campaign_id'] !== $livewire->campaignId, 403);
                    $campaign = static::campaigns()->findOrFail($data['campaign_id']);
                    app(ContributionReminderScheduleService::class)->create($campaign, auth()->user(), $data);
                    Notification::make()->title('Reminder scheduled')->success()->send();
                }),
        ])->filters([
            Tables\Filters\SelectFilter::make('status')->options([
                'scheduled' => 'Scheduled', 'dispatching' => 'Dispatching', 'dispatched' => 'Dispatch complete',
                'cancelled' => 'Cancelled', 'expired' => 'Expired', 'blocked' => 'Blocked',
            ]),
        ])->actions([
            Tables\Actions\Action::make('cancel')->color('danger')->icon('heroicon-o-x-mark')->requiresConfirmation()
                ->modalDescription('Cancel future SMS submission for this schedule. Messages already submitted to the gateway cannot be recalled.')
                ->visible(fn (ContributionReminderSchedule $record): bool => static::canView($record)
                    && in_array($record->status, ['scheduled', 'dispatching', 'dispatched'], true) && $record->expires_at->gt(now()))
                ->action(function (ContributionReminderSchedule $record): void {
                    app(ContributionReminderScheduleService::class)->cancel($record, auth()->user());
                    Notification::make()->title('Reminder cancelled')->success()->send();
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListContributionReminderSchedules::route('/')];
    }
}
