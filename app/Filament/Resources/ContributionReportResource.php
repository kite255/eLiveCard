<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContributionReportResource\Pages;
use App\Models\ContributionCampaign;
use App\Services\ContributionReportService;
use App\Support\ContributionAccess;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContributionReportResource extends Resource
{
    protected static ?string $model = ContributionCampaign::class;
    protected static ?string $slug = 'contribution-reports';
    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';
    protected static ?string $navigationGroup = 'Contribution Management';
    protected static ?string $navigationLabel = 'Dashboard & Reports';
    protected static ?string $pluralModelLabel = 'Contribution Reports';
    protected static ?int $navigationSort = 4;

    public static function canViewAny(): bool
    {
        return ContributionAccess::canCreate(auth()->user())
            || app(ContributionReportService::class)->campaigns(auth()->user())->exists();
    }

    public static function canCreate(): bool { return false; }
    public static function canEdit($record): bool { return false; }
    public static function canDelete($record): bool { return false; }

    public static function canView($record): bool
    {
        return $record instanceof ContributionCampaign && $record->supportsPledges()
            && ContributionAccess::allows($record, auth()->user(), ContributionAccess::FINANCE_VIEW);
    }

    public static function getEloquentQuery(): Builder
    {
        return app(ContributionReportService::class)->campaignReports(auth()->user());
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('contribution_campaigns.created_at', 'desc')
            ->emptyStateHeading('No contribution campaigns available')
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Campaign')->searchable()->weight('bold'),
                Tables\Columns\TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state): string => ContributionCampaign::statuses()[$state] ?? $state)
                    ->color(fn (string $state): string => match ($state) {
                        ContributionCampaign::STATUS_ACTIVE => 'success',
                        ContributionCampaign::STATUS_PAUSED => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('deadline')->date('d M Y')->placeholder('No deadline')->toggleable(),
                Tables\Columns\TextColumn::make('report_contributors')->label('Contributors')->numeric(decimalPlaces: 0)->sortable(),
                Tables\Columns\TextColumn::make('report_pledged')->label('Pledged (TZS)')->numeric(decimalPlaces: 0)->sortable(),
                Tables\Columns\TextColumn::make('report_paid')->label('Collected (TZS)')->numeric(decimalPlaces: 0)->sortable()
                    ->color('success'),
                Tables\Columns\TextColumn::make('report_outstanding')->label('Outstanding (TZS)')->numeric(decimalPlaces: 0)->sortable(),
                Tables\Columns\TextColumn::make('report_pending')->label('Pending (TZS)')->numeric(decimalPlaces: 0)->sortable(),
                Tables\Columns\TextColumn::make('report_pledges')->label('Pledges')->numeric(decimalPlaces: 0)->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('report_outstanding_count')->label('Outstanding contributors')->numeric(decimalPlaces: 0)->sortable()->toggleable(isToggledHiddenByDefault: true),
                Tables\Columns\TextColumn::make('report_settled')->label('Settled pledges')->numeric(decimalPlaces: 0)->sortable(),
                Tables\Columns\TextColumn::make('target_amount')->label('Target (TZS)')->numeric(decimalPlaces: 0)->placeholder('No target'),
                Tables\Columns\TextColumn::make('target_progress')->label('Target progress')
                    ->getStateUsing(fn (ContributionCampaign $record): string => $record->target_amount > 0
                        ? number_format(100 * (float) $record->report_paid / $record->target_amount, 1).'%' : '—'),
            ])->filters([
                Tables\Filters\SelectFilter::make('status')->options(ContributionCampaign::statuses()),
                Tables\Filters\SelectFilter::make('campaign_type')->options(ContributionCampaign::types()),
                Tables\Filters\TernaryFilter::make('standalone')->label('Campaign scope')->placeholder('All campaigns')
                    ->trueLabel('Standalone')->falseLabel('Event-linked')->queries(
                        true: fn (Builder $q) => $q->whereNull('contribution_campaigns.event_id'),
                        false: fn (Builder $q) => $q->whereNotNull('contribution_campaigns.event_id'),
                        blank: fn (Builder $q) => $q,
                    ),
            ])->actions([
                Tables\Actions\Action::make('contributors')->label('Contributors')->icon('heroicon-o-users')
                    ->visible(fn (ContributionCampaign $record): bool => static::canView($record))
                    ->url(fn (ContributionCampaign $record): string => ContributionContributorReportResource::getUrl('index', [
                        'campaign' => $record->id,
                    ])),
                Tables\Actions\Action::make('payments')->label('Payments')->icon('heroicon-o-banknotes')
                    ->visible(fn (ContributionCampaign $record): bool => static::canView($record))
                    ->url(fn (ContributionCampaign $record): string => ContributionPaymentResource::getUrl('index', [
                        'campaign' => $record->id,
                    ])),
                Tables\Actions\Action::make('campaign_backup')->label('Download Campaign Backup')->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (ContributionCampaign $record): bool => \App\Services\ContributionCampaignBackupService::canExport($record, auth()->user()))
                    ->url(fn (ContributionCampaign $record): string => route('contribution.reports.backup', ['campaign' => $record->id])),
                Tables\Actions\Action::make('excel')->label('Export Excel')->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (ContributionCampaign $record): bool => static::canView($record))
                    ->url(fn (ContributionCampaign $record): string => route('contribution.reports.xlsx', ['campaign' => $record->id])),
                Tables\Actions\Action::make('csv')->label('Export CSV')->icon('heroicon-o-arrow-down-tray')
                    ->visible(fn (ContributionCampaign $record): bool => static::canView($record))
                    ->url(fn (ContributionCampaign $record): string => route('contribution.reports.csv', ['campaign' => $record->id])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListContributionReports::route('/')];
    }
}
