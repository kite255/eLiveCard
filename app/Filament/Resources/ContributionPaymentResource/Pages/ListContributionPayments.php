<?php

namespace App\Filament\Resources\ContributionPaymentResource\Pages;

use App\Filament\Resources\ContributionPaymentResource;
use Filament\Resources\Pages\ListRecords;

class ListContributionPayments extends ListRecords
{
    use \App\Filament\Concerns\ScopesContributionCampaign {
        getHeaderActions as protected campaignHeaderActions;
    }

    protected static string $resource = ContributionPaymentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...$this->campaignHeaderActions(),
            \Filament\Actions\Action::make('reported_payments')
                ->label('Reported Payments')->color('gray')->icon('heroicon-o-document-text')
                ->visible(fn (): bool => $this->campaignId !== null && $this->authorizedCampaign()->supportsPledges())
                ->url(fn (): ?string => $this->campaignId === null ? null : \App\Filament\Resources\ContributionCampaignResource::getUrl('view', ['record' => $this->campaignId, 'section' => 'payment-claims'])),
        ];
    }

    protected function campaignCapability(): string
    {
        return \App\Support\ContributionAccess::FINANCE_VIEW;
    }
}
