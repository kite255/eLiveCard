<?php

namespace App\Filament\Resources\ContributionMessageSendResource\Pages;

use App\Filament\Resources\ContributionMessageSendResource;
use Filament\Resources\Pages\ListRecords;

class ListContributionMessageSends extends ListRecords
{
    use \App\Filament\Concerns\ScopesContributionCampaign;

    protected static string $resource = ContributionMessageSendResource::class;

    protected function campaignCapability(): string
    {
        return \App\Support\ContributionAccess::COMMUNICATION;
    }
}
