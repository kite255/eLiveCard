<?php

namespace App\Filament\Resources\ContributionCampaignResource\Pages;

use App\Filament\Resources\ContributionCampaignResource;
use Filament\Resources\Pages\CreateRecord;

class CreateContributionCampaign extends CreateRecord
{
    use \App\Filament\Resources\ContributionCampaignResource\Pages\Concerns\HandlesIncompleteUploads;

    use \Filament\Resources\Pages\CreateRecord\Concerns\HasWizard;

    protected static string $resource = ContributionCampaignResource::class;

    protected function getSteps(): array
    {
        [$details, $pledges, $payments, $cards, $image, $templates, $fallback, $activation] = ContributionCampaignResource::campaignSections();

        return [
            \Filament\Forms\Components\Wizard\Step::make('Campaign details')->schema([$details]),
            \Filament\Forms\Components\Wizard\Step::make('Contribution settings')->schema([$pledges, $payments]),
            \Filament\Forms\Components\Wizard\Step::make('Cards and communication')->schema([$cards, $image, $templates, $fallback]),
            \Filament\Forms\Components\Wizard\Step::make('Review and activate')->schema([$activation]),
        ];
    }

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
        return ContributionCampaignResource::getUrl('view', ['record' => $this->record]);
    }
}
