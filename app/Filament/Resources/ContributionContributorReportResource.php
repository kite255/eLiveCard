<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContributionContributorReportResource\Pages;
use App\Models\ContributionRecipient;
use App\Services\ContributionReportService;
use App\Support\ContributionAccess;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContributionContributorReportResource extends Resource
{
    protected static ?string $model = ContributionRecipient::class;
    protected static ?string $slug = 'contribution-contributor-reports';
    protected static ?string $pluralModelLabel = 'Contributor Balances';
    protected static ?string $navigationGroup = 'Contribution Management';
    protected static ?string $navigationLabel = 'Contributor Balances';
    protected static ?string $navigationIcon = 'heroicon-o-users';
    protected static ?int $navigationSort = 6;

    public static function canViewAny(): bool { return ContributionReportResource::canViewAny(); }
    public static function canCreate(): bool { return false; }
    public static function canEdit($record): bool { return false; }
    public static function canDelete($record): bool { return false; }

    public static function canView($record): bool
    {
        return $record instanceof ContributionRecipient && $record->campaign?->supportsPledges()
            && ContributionAccess::allows($record->campaign, auth()->user(), ContributionAccess::FINANCE_VIEW);
    }

    public static function getEloquentQuery(): Builder
    {
        return app(ContributionReportService::class)->recipients(auth()->user())->with('campaign');
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('contribution_recipients.name')
            ->emptyStateHeading('No contributor balances available')
            ->emptyStateDescription('Contributor balances appear when an accessible pledge-enabled campaign has contributors.')
            ->columns([
            Tables\Columns\TextColumn::make('name')->label('Contributor')->searchable()->weight('bold'),
            Tables\Columns\TextColumn::make('campaign.name')->label('Campaign')->searchable(),
            Tables\Columns\TextColumn::make('report_pledged')->label('Pledged (TZS)')->numeric(decimalPlaces: 0)->sortable(),
            Tables\Columns\TextColumn::make('report_paid')->label('Collected (TZS)')->numeric(decimalPlaces: 0)->sortable(),
            Tables\Columns\TextColumn::make('report_outstanding')->label('Outstanding (TZS)')->numeric(decimalPlaces: 0)->sortable(),
            Tables\Columns\TextColumn::make('report_pending')->label('Pending (TZS)')->numeric(decimalPlaces: 0)->sortable(),
            Tables\Columns\TextColumn::make('report_status')->label('Status')->badge()
                ->formatStateUsing(fn (string $state): string => ContributionReportService::statuses()[$state] ?? $state)
                ->color(fn (string $state): string => match ($state) {
                    'settled', 'exceeded', 'direct' => 'success', 'partial' => 'warning', 'unpaid' => 'danger', default => 'gray',
                }),
        ])->filters([
            Tables\Filters\SelectFilter::make('contribution_campaign_id')->label('Campaign')
                ->options(fn (): array => app(ContributionReportService::class)->campaigns(auth()->user())->orderBy('name')->pluck('name', 'id')->all()),
            Tables\Filters\SelectFilter::make('balance_status')->label('Balance status')->options(ContributionReportService::statuses())
                ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                    ? app(ContributionReportService::class)->filterStatus($query, $data['value']) : $query),
        ])->actions([
            Tables\Actions\Action::make('payments')->label('Payment History')->icon('heroicon-o-banknotes')
                ->visible(fn (ContributionRecipient $record): bool => static::canView($record))
                ->url(fn (ContributionRecipient $record): string => ContributionPaymentResource::getUrl('index', [
                    'tableFilters' => ['contributor' => ['value' => $record->id]],
                ])),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListContributionContributorReports::route('/')];
    }
}
