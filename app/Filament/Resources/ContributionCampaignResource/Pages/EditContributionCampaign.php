<?php

namespace App\Filament\Resources\ContributionCampaignResource\Pages;

use App\Filament\Resources\ContributionCampaignResource;
use Filament\Actions;
use App\Support\ContributionAccess;
use Filament\Resources\Pages\EditRecord;

class EditContributionCampaign extends EditRecord
{
    use \App\Filament\Resources\ContributionCampaignResource\Pages\Concerns\HandlesIncompleteUploads;

    protected static string $resource = ContributionCampaignResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        abort_unless(ContributionAccess::allows($this->record, auth()->user(), ContributionAccess::SETTINGS), 403);
        if (! ContributionAccess::owner($this->record, auth()->user()) || ! auth()->user()?->canManageEvents()) {
            unset($data['event_id']);
        }

        return \App\Support\ContributionWhatsAppAssignmentForm::prepare($data, $this->record);
    }

    public function getRelationManagers(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return ContributionCampaignResource::getUrl('view', ['record' => $this->record]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('workspace')->label('Back to Campaign')
                ->url(ContributionCampaignResource::getUrl('view', ['record' => $this->record])),
            Actions\Action::make('designer')
                ->label('Open Designer')
                ->visible(fn (): bool => $this->record->supportsCards())
                ->icon('heroicon-o-cursor-arrow-rays')
                ->color('primary')
                ->url(ContributionCampaignResource::getUrl('designer', [
                    'record' => $this->record,
                ])),
            Actions\DeleteAction::make(),
        ];
    }
}
