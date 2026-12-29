<?php

namespace App\Filament\Resources\ContributionReportResource\Pages;

use App\Filament\Resources\ContributionReportResource;
use App\Filament\Resources\ContributionReportResource\Widgets\ContributionFinancialOverview;
use Filament\Resources\Pages\ListRecords;

class ListContributionReports extends ListRecords
{
    protected static string $resource = ContributionReportResource::class;

    protected function getHeaderWidgets(): array
    {
        return [ContributionFinancialOverview::class];
    }

    public function getHeaderWidgetsColumns(): int | array
    {
        return 1;
    }
}
