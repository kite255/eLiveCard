<?php

namespace App\Filament\Resources\ContributionContributorReportResource\Pages;

use App\Filament\Resources\ContributionContributorReportResource;
use Filament\Resources\Pages\ListRecords;

class ListContributionContributorReports extends ListRecords
{
    use \App\Filament\Concerns\ScopesContributionCampaign {
        getHeaderActions as private campaignHeaderActions;
    }

    protected static string $resource = ContributionContributorReportResource::class;

    protected function getHeaderActions(): array
    {
        return [...$this->campaignHeaderActions(),
            \Filament\Actions\Action::make('reports')->label('Back to Reports')
                ->visible(fn (): bool => $this->campaignId === null)
                ->url(\App\Filament\Resources\ContributionReportResource::getUrl('index')),
        ];
    }

    protected function campaignCapability(): string
    {
        return \App\Support\ContributionAccess::FINANCE_VIEW;
    }

}
