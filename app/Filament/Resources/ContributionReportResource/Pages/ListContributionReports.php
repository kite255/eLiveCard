<?php

namespace App\Filament\Resources\ContributionReportResource\Pages;

use App\Filament\Resources\ContributionReportResource;
use App\Models\ContributionCampaign;
use App\Services\ContributionReportService;
use Filament\Resources\Pages\ListRecords;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Locked;

class ListContributionReports extends ListRecords
{
    protected static string $resource = ContributionReportResource::class;

    protected static string $view = 'filament.resources.contribution-report-resource.pages.list-contribution-reports';

    #[Locked]
    public ?int $campaignId = null;

    public function mount(): void
    {
        parent::mount();

        $campaigns = app(ContributionReportService::class)->campaigns(auth()->user());
        $requested = request()->query('campaign');

        if ($requested !== null && $requested !== '') {
            $id = is_scalar($requested)
                ? filter_var($requested, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
                : false;
            abort_unless($id !== false && (clone $campaigns)->whereKey($id)->exists(), 404);
            $this->campaignId = (int) $id;
        } else {
            $ids = $campaigns->limit(2)->pluck('contribution_campaigns.id');
            if ($ids->count() === 1) {
                $this->campaignId = (int) $ids->first();
            }
        }
    }

    protected function getTableQuery(): ?Builder
    {
        $query = app(ContributionReportService::class)->campaignReports(auth()->user(), $this->campaignId);

        return $this->campaignId === null ? $query->whereRaw('1 = 0') : $query;
    }

    protected function getViewData(): array
    {
        $service = app(ContributionReportService::class);
        $campaigns = $service->campaigns(auth()->user())->orderBy('name')->orderBy('id')->get(['id', 'name', 'status']);
        $campaign = $this->campaignId === null ? null : $campaigns->firstWhere('id', $this->campaignId);
        if ($this->campaignId !== null) {
            abort_unless($campaign instanceof ContributionCampaign, 404);
            $campaign = $service->campaigns(auth()->user())->whereKey($this->campaignId)->firstOrFail();
        }

        return [
            'campaignOptions' => $campaigns,
            'selectedCampaign' => $campaign,
            'totals' => $campaign ? $service->totals(auth()->user(), (int) $campaign->id) : null,
        ];
    }
}
