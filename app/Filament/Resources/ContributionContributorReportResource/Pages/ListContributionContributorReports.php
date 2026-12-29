<?php

namespace App\Filament\Resources\ContributionContributorReportResource\Pages;

use App\Filament\Resources\ContributionContributorReportResource;
use App\Filament\Resources\ContributionReportResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListContributionContributorReports extends ListRecords
{
    protected static string $resource = ContributionContributorReportResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\Action::make('reports')->label('Back to Reports')->url(ContributionReportResource::getUrl('index'))];
    }
}
