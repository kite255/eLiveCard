<?php

namespace App\Filament\Resources\ContributionReminderScheduleResource\Pages;

use App\Filament\Resources\ContributionReminderScheduleResource;
use Filament\Resources\Pages\ListRecords;

class ListContributionReminderSchedules extends ListRecords
{
    use \App\Filament\Concerns\ScopesContributionCampaign;

    protected static string $resource = ContributionReminderScheduleResource::class;

    protected function campaignCapability(): string
    {
        return \App\Support\ContributionAccess::COMMUNICATION;
    }
}
