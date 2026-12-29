<?php

namespace App\Filament\Resources\ContributionCampaignResource\Pages;

use App\Filament\Resources\ContributionCampaignResource;
use Filament\Actions;
use Filament\Resources\Pages\ViewRecord;

class ViewContributionCampaign extends ViewRecord
{
    protected static string $resource = ContributionCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\EditAction::make()];
    }
}
