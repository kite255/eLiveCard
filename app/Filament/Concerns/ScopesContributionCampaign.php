<?php

namespace App\Filament\Concerns;

use App\Filament\Resources\ContributionCampaignResource;
use App\Models\ContributionCampaign;
use App\Support\ContributionAccess;
use Filament\Actions;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

trait ScopesContributionCampaign
{
    #[Locked]
    public ?int $campaignId = null;

    abstract protected function campaignCapability(): string;

    private function authorizedCampaign(): ContributionCampaign
    {
        return ContributionAccess::scope(ContributionCampaign::query(), auth()->user(), $this->campaignCapability())
            ->whereKey($this->campaignId)->firstOrFail();
    }

    public function mount(): void
    {
        parent::mount();

        $requested = request()->query('campaign');
        if ($requested !== null) {
            $id = is_scalar($requested) ? filter_var($requested, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;
            abort_unless($id !== false, 404);
            $this->campaignId = (int) $id;
            $this->authorizedCampaign();
        }
    }

    protected function getTableQuery(): ?Builder
    {
        $query = parent::getTableQuery();

        if ($this->campaignId !== null) {
            $this->authorizedCampaign();
            $query?->where($query->getModel()->qualifyColumn('contribution_campaign_id'), $this->campaignId);
        }

        return $query;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('campaign_workspace')
                ->label('Back to Campaign')
                ->visible(fn (): bool => $this->campaignId !== null)
                ->url(fn (): string => ContributionCampaignResource::getUrl('view', ['record' => $this->campaignId])),
        ];
    }
}
