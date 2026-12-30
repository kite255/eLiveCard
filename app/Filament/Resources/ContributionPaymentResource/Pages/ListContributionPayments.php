<?php

namespace App\Filament\Resources\ContributionPaymentResource\Pages;

use App\Filament\Resources\ContributionPaymentResource;
use Filament\Resources\Pages\ListRecords;

class ListContributionPayments extends ListRecords
{
    use \App\Filament\Concerns\ScopesContributionCampaign;

    protected static string $resource = ContributionPaymentResource::class;

    protected function campaignCapability(): string
    {
        return \App\Support\ContributionAccess::FINANCE_VIEW;
    }
}
