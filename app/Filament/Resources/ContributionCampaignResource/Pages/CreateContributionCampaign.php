<?php

namespace App\Filament\Resources\ContributionCampaignResource\Pages;

use App\Filament\Resources\ContributionCampaignResource;
use Filament\Resources\Pages\CreateRecord;

class CreateContributionCampaign extends CreateRecord
{
    protected static string $resource = ContributionCampaignResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        abort_unless(\App\Support\ContributionAccess::canCreate(auth()->user()), 403);
        $data['created_by'] = auth()->id();
        if (! auth()->user()?->canManageEvents()) {
            unset($data['event_id']);
        }

        return \App\Support\ContributionWhatsAppAssignmentForm::prepare($data);
    }

    protected function getRedirectUrl(): string
    {
        if (! $this->record->supportsCards() || ! $this->record->include_member_name) {
            return ContributionCampaignResource::getUrl('edit', ['record' => $this->record]);
        }

        return ContributionCampaignResource::getUrl('designer', [
            'record' => $this->record,
        ]);
    }
}
