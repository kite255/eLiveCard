<?php

namespace App\Filament\Resources\ContributionReportResource\Widgets;

use App\Filament\Resources\ContributionReportResource;
use App\Services\ContributionReportService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class ContributionFinancialOverview extends StatsOverviewWidget
{
    protected static ?string $pollingInterval = null;

    public ?int $campaignId = null;

    public static function canView(): bool
    {
        return ContributionReportResource::canViewAny();
    }

    protected function getStats(): array
    {
        $service = app(ContributionReportService::class);
        if ($this->campaignId === null || ! $service->campaigns(auth()->user())->whereKey($this->campaignId)->exists()) {
            return [];
        }
        $totals = $service->totals(auth()->user(), $this->campaignId);
        $tzs = fn ($amount) => 'TZS '.number_format((int) $amount);

        return [
            Stat::make('Total pledged', $tzs($totals->pledged))->description('Latest pledges in selected campaign')->icon('heroicon-o-hand-raised'),
            Stat::make('Verified collected', $tzs($totals->paid))->description('Verified manual payments only')->color('success')->icon('heroicon-o-banknotes'),
            Stat::make('Outstanding', $tzs($totals->outstanding))->description('Unpaid pledged balances')->color('warning')->icon('heroicon-o-clock'),
            Stat::make('Pending verification', $tzs($totals->pending))->description('Not included in collected')->color('warning')->icon('heroicon-o-document-check'),
            Stat::make('Contributors', number_format((int) $totals->contributors))->description('In selected campaign')->icon('heroicon-o-users'),
            Stat::make('Settled pledges', number_format((int) $totals->settled))->description('Fully paid or exceeded pledge')->color('success')->icon('heroicon-o-check-circle'),
            Stat::make('Partially paid', number_format((int) $totals->partial))->color('warning')->icon('heroicon-o-clock'),
            Stat::make('Cancelled pledges', number_format((int) $totals->cancelled))->icon('heroicon-o-x-circle'),
        ];
    }
}
