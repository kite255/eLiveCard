<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ContributionPaymentResource\Pages;
use App\Models\ContributionPayment;
use App\Models\ContributionCampaign;
use App\Support\ContributionAccess;
use App\Services\ContributionPaymentService;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContributionPaymentResource extends Resource
{
    protected static ?string $model = ContributionPayment::class;
    protected static ?string $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationGroup = 'Contribution Management';
    protected static ?string $navigationLabel = 'Payments';
    protected static ?string $modelLabel = 'Contribution Payment';
    protected static ?int $navigationSort = 6;

    public static function canViewAny(): bool
    {
        return ContributionAccess::canCreate(auth()->user())
            || ContributionAccess::scope(ContributionCampaign::query(), auth()->user(), ContributionAccess::FINANCE_VIEW)->exists();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function canView($record): bool
    {
        return $record instanceof ContributionPayment && ContributionAccess::allows($record->campaign, auth()->user(), ContributionAccess::FINANCE_VIEW);
    }

    private static function campaignIds(): Builder
    {
        return ContributionAccess::scope(ContributionCampaign::query(), auth()->user(), ContributionAccess::FINANCE_VIEW)->select('contribution_campaigns.id');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['campaign', 'recipient', 'recorder', 'verifier', 'reverser'])
            ->whereIn('contribution_campaign_id', static::campaignIds());
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->columns([
            Tables\Columns\TextColumn::make('recipient.name')->label('Contributor')->searchable(),
            Tables\Columns\TextColumn::make('campaign.name')->label('Campaign')->searchable(),
            Tables\Columns\TextColumn::make('amount')->label('Amount (TZS)')->numeric()->sortable(),
            Tables\Columns\TextColumn::make('method')->formatStateUsing(fn (string $state): string => ContributionPayment::methods()[$state] ?? $state),
            Tables\Columns\TextColumn::make('payment_date')->date('d M Y')->sortable(),
            Tables\Columns\TextColumn::make('reference')->searchable()->placeholder('—'),
            Tables\Columns\TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                ContributionPayment::STATUS_VERIFIED => 'success',
                ContributionPayment::STATUS_REVERSED => 'danger',
                default => 'warning',
            }),
            Tables\Columns\TextColumn::make('recorder.name')->label('Recorded by'),
            Tables\Columns\TextColumn::make('verifier.name')->label('Verified by')->placeholder('—'),
            Tables\Columns\TextColumn::make('verified_at')->dateTime('d M Y H:i')->toggleable(isToggledHiddenByDefault: true),
            Tables\Columns\TextColumn::make('reverser.name')->label('Reversed by')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            Tables\Columns\TextColumn::make('reversed_at')->dateTime('d M Y H:i')->toggleable(isToggledHiddenByDefault: true),
            Tables\Columns\TextColumn::make('reversal_reason')->wrap()->toggleable(isToggledHiddenByDefault: true),
        ])->filters([
            Tables\Filters\SelectFilter::make('contribution_campaign_id')->label('Campaign')
                ->options(fn (): array => ContributionAccess::scope(ContributionCampaign::query(), auth()->user(), ContributionAccess::FINANCE_VIEW)->orderBy('name')->pluck('name', 'id')->all()),
            Tables\Filters\SelectFilter::make('contributor')
                ->relationship('recipient', 'name', fn (Builder $query): Builder => $query->whereIn('contribution_campaign_id', static::campaignIds()))
                ->searchable(),
            Tables\Filters\SelectFilter::make('status')->options([
                ContributionPayment::STATUS_PENDING => 'Pending',
                ContributionPayment::STATUS_VERIFIED => 'Verified',
                ContributionPayment::STATUS_REVERSED => 'Reversed',
            ]),
            Tables\Filters\SelectFilter::make('method')->options(ContributionPayment::methods()),
        ])->actions([
            Tables\Actions\Action::make('receipt')->label('Receipt')->icon('heroicon-o-document-text')
                ->visible(fn (ContributionPayment $record): bool => $record->status === ContributionPayment::STATUS_VERIFIED && static::canView($record))
                ->url(fn (ContributionPayment $record): string => route('contribution.payments.receipt', ['payment' => $record->id]))->openUrlInNewTab(),
            Tables\Actions\Action::make('verify')->label('Verify Payment')->icon('heroicon-o-check-circle')
                ->visible(fn (ContributionPayment $record): bool => $record->status === ContributionPayment::STATUS_PENDING
                    && ContributionPaymentService::canManage($record->campaign, auth()->user())
                    && (! $record->requires_separate_approval || $record->recorded_by !== auth()->id()))
                ->requiresConfirmation()
                ->action(function (ContributionPayment $record): void {
                    app(ContributionPaymentService::class)->verify($record, auth()->user());
                    Notification::make()->title('Payment verified')->success()->send();
                }),
            Tables\Actions\Action::make('reverse')->label('Reverse Payment')->icon('heroicon-o-arrow-uturn-left')->color('danger')
                ->visible(fn (ContributionPayment $record): bool => $record->status !== ContributionPayment::STATUS_REVERSED
                    && ContributionPaymentService::canReverse($record->campaign, auth()->user()))
                ->modalDescription('This only reverses the contribution record. It does not send or refund money.')
                ->form([Forms\Components\Textarea::make('reason')->label('Reason')->required()->maxLength(500)])
                ->action(function (ContributionPayment $record, array $data): void {
                    app(ContributionPaymentService::class)->reverse($record, auth()->user(), $data['reason']);
                    Notification::make()->title('Payment record reversed')->success()->send();
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListContributionPayments::route('/')];
    }
}
