<?php

namespace App\Filament\Resources\ContributionCampaignResource\RelationManagers;

use App\Models\ContributionCampaign;
use App\Models\ContributionPublicPaymentClaim;
use App\Services\ContributionPublicRegistrationService;
use App\Support\ContributionAccess;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class PublicPaymentClaimsRelationManager extends RelationManager
{
    protected static string $relationship = 'publicPaymentClaims';
    protected static ?string $title = 'Reported Payments';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof ContributionCampaign && $ownerRecord->supportsPledges()
            && ContributionAccess::allows($ownerRecord, auth()->user(), ContributionAccess::FINANCE_VIEW);
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['recipient', 'payment']))
            ->defaultSort('created_at', 'desc')
            ->emptyStateHeading('No publicly reported payments')
            ->columns([
                Tables\Columns\TextColumn::make('recipient.name')->label('Contributor')->searchable(),
                Tables\Columns\TextColumn::make('amount')->label('Reported (TZS)')->numeric(decimalPlaces: 0),
                Tables\Columns\TextColumn::make('method')->formatStateUsing(fn (string $state): string => \App\Models\ContributionPayment::methods()[$state] ?? $state),
                Tables\Columns\TextColumn::make('payment_date')->date('d M Y'),
                Tables\Columns\TextColumn::make('reference')->placeholder('—')->copyable(),
                Tables\Columns\TextColumn::make('status')->badge()->color(fn (string $state): string => match ($state) {
                    'accepted' => 'success', 'rejected' => 'danger', default => 'warning',
                }),
                Tables\Columns\TextColumn::make('payment.status')->label('Ledger status')->placeholder('Not recorded')->badge(),
                Tables\Columns\TextColumn::make('review_reason')->placeholder('—')->toggleable(isToggledHiddenByDefault: true),
            ])->filters([
                Tables\Filters\SelectFilter::make('status')->options(['pending' => 'Pending review', 'accepted' => 'Accepted', 'rejected' => 'Rejected']),
            ])->actions([
                Tables\Actions\Action::make('accept')->label('Record Payment')->color('success')->requiresConfirmation()
                    ->modalDescription('Confirm the funds were actually received. The payment will follow this campaign’s normal verification policy.')
                    ->visible(fn (ContributionPublicPaymentClaim $record): bool => $record->status === 'pending'
                        && $this->getOwnerRecord()->acceptsPayments()
                        && ContributionAccess::allows($this->getOwnerRecord(), auth()->user(), ContributionAccess::PAYMENTS))
                    ->action(function (ContributionPublicPaymentClaim $record): void {
                        app(ContributionPublicRegistrationService::class)->review($record, auth()->user(), true);
                        Notification::make()->title('Payment claim recorded')->success()->send();
                    }),
                Tables\Actions\Action::make('reject')->label('Reject')->color('danger')
                    ->form([Forms\Components\Textarea::make('reason')->required()->maxLength(500)])
                    ->visible(fn (ContributionPublicPaymentClaim $record): bool => $record->status === 'pending'
                        && ContributionAccess::allows($this->getOwnerRecord(), auth()->user(), ContributionAccess::PAYMENTS))
                    ->action(function (ContributionPublicPaymentClaim $record, array $data): void {
                        app(ContributionPublicRegistrationService::class)->review($record, auth()->user(), false, $data['reason']);
                        Notification::make()->title('Payment claim rejected')->success()->send();
                    }),
            ]);
    }
}
