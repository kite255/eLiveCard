<?php

namespace App\Filament\Resources\ContributionCampaignResource\RelationManagers;

use App\Models\ContributionCampaign;
use App\Models\ContributionCampaignMember;
use App\Services\ContributionCommitteeService;
use App\Support\ContributionAccess;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class CommitteeRelationManager extends RelationManager
{
    protected static string $relationship = 'committee';
    protected static ?string $title = 'Committee Access';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof ContributionCampaign
            && ContributionAccess::allows($ownerRecord, auth()->user(), ContributionAccess::COMMITTEE);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            Tables\Columns\TextColumn::make('user.name')->label('User')->searchable(),
            Tables\Columns\TextColumn::make('user.email')->label('Email'),
            Tables\Columns\TextColumn::make('role')->badge()->formatStateUsing(fn (string $state): string => ContributionAccess::roles()[$state] ?? $state),
            Tables\Columns\IconColumn::make('is_active')->boolean()->label('Active'),
        ])->headerActions([
            Tables\Actions\Action::make('assign')->label('Assign Committee Access')
                ->visible(fn (): bool => ContributionAccess::allows($this->getOwnerRecord(), auth()->user(), ContributionAccess::COMMITTEE))
                ->form([
                    Forms\Components\TextInput::make('email')->email()->required()->label('Existing account email'),
                    Forms\Components\Select::make('role')->options(ContributionAccess::roles())->required(),
                ])
                ->action(function (array $data): void {
                    app(ContributionCommitteeService::class)->assign($this->getOwnerRecord(), auth()->user(), $data);
                    Notification::make()->title('Committee access saved')->success()->send();
                }),
        ])->actions([
            Tables\Actions\Action::make('revoke')->label('Revoke Access')->color('danger')
                ->visible(fn (ContributionCampaignMember $record): bool => $record->is_active && ContributionAccess::allows($this->getOwnerRecord(), auth()->user(), ContributionAccess::COMMITTEE))
                ->requiresConfirmation()
                ->action(function (ContributionCampaignMember $record): void {
                    app(ContributionCommitteeService::class)->revoke($this->getOwnerRecord(), $record, auth()->user());
                    Notification::make()->title('Committee access revoked')->success()->send();
                }),
        ]);
    }
}
