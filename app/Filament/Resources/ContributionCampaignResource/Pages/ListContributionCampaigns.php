<?php

namespace App\Filament\Resources\ContributionCampaignResource\Pages;

use App\Filament\Resources\ContributionCampaignResource;
use App\Models\ContributionCampaign;
use App\Support\ContributionAccess;
use Filament\Actions;
use Filament\Resources\Components\Tab;
use Illuminate\Database\Eloquent\Builder;
use Filament\Resources\Pages\ListRecords;

class ListContributionCampaigns extends ListRecords
{
    protected static string $resource = ContributionCampaignResource::class;

    public function getTabs(): array
    {
        // Count only campaigns the current user may view; never aggregate financial values here.
        $counts = ContributionAccess::scope(ContributionCampaign::query(), auth()->user())
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        $tabs = ['all' => Tab::make('All')->badge((int) $counts->sum())];

        foreach (ContributionCampaign::statuses() as $status => $label) {
            $tabs[$status] = Tab::make($label)
                ->badge((int) ($counts[$status] ?? 0))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('contribution_campaigns.status', $status));
        }
        return $tabs;
    }

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()->label('New Campaign')];
    }
}
