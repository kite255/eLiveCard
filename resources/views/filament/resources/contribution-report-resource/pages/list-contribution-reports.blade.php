<x-filament-panels::page>
    <x-filament::section>
        @if ($campaignOptions->isEmpty())
            <x-slot name="heading">No pledge-enabled campaigns available</x-slot>
            <p class="mb-4 text-sm text-gray-500 dark:text-gray-400">Create a campaign with Pledge Management Only or Full Contribution Management to view its financial statistics and reports.</p>
            <x-filament::button tag="a" :href="\App\Filament\Resources\ContributionCampaignResource::getUrl('index')">Go to Campaigns</x-filament::button>
        @else
        <form method="GET" action="{{ \App\Filament\Resources\ContributionReportResource::getUrl('index') }}" class="flex flex-wrap items-end gap-3">
            <div class="min-w-0 flex-1">
                <label for="report-campaign" class="mb-2 block text-sm font-medium text-gray-950 dark:text-white">Select campaign</label>
                <x-filament::input.wrapper>
                    <x-filament::input.select id="report-campaign" name="campaign" required>
                        <option value="" @selected(!$selectedCampaign)>Choose a campaign</option>
                        @foreach ($campaignOptions as $option)
                            <option value="{{ $option->id }}" @selected($selectedCampaign?->id === $option->id)>{{ $option->name }} ({{ \App\Models\ContributionCampaign::statuses()[$option->status] ?? $option->status }})</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>
            <x-filament::button type="submit">View campaign</x-filament::button>
        </form>
        @unless ($selectedCampaign)
            <p class="mt-4 text-sm text-gray-500 dark:text-gray-400">Select a campaign to view its financial statistics and reports.</p>
        @endunless
        @endif
    </x-filament::section>

    @if ($selectedCampaign && $totals)
        @php
            $target = (int) ($selectedCampaign->target_amount ?? 0);
            $pledgedPercent = $target > 0 ? 100 * (float) $totals->pledged / $target : null;
            $paidPercent = $target > 0 ? 100 * (float) $totals->paid / $target : null;
            $tzs = fn ($amount) => 'TZS '.number_format((int) $amount);
            $financial = [
                ['Campaign target', $target > 0 ? $tzs($target) : 'No target', '#213B73'],
                ['Total pledged', $tzs($totals->pledged), '#213B73'],
                ['Verified collected', $tzs($totals->paid), '#15803D'],
                ['Outstanding pledges', $tzs($totals->outstanding), '#B45309'],
            ];
            $counts = [
                'Contributors' => number_format((int) $totals->contributors),
                'Settled pledges' => number_format((int) $totals->settled),
                'Partially paid' => number_format((int) $totals->partial),
                'Unpaid pledges' => number_format((int) $totals->unpaid),
                'No pledge' => number_format((int) $totals->no_pledge),
                'Direct contributions' => number_format((int) $totals->direct),
                'Cancelled pledges' => number_format((int) $totals->cancelled),
                'Pending verification' => $tzs($totals->pending),
            ];
        @endphp
        <style>
            .contribution-report-amount { color: var(--contribution-report-accent); }
            .dark .contribution-report-amount { color: #f8fafc; }
        </style>
        <x-filament::section>
            <x-slot name="heading">{{ $selectedCampaign->name }}</x-slot>
            <x-slot name="description">Financial statistics for this campaign only.</x-slot>
            <div class="mb-3">
                <x-filament::button tag="a" color="gray" :href="\App\Filament\Resources\ContributionCampaignResource::getUrl('view', ['record' => $selectedCampaign])">Back to Campaign</x-filament::button>
            </div>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                @foreach ($financial as [$label, $value, $accent])
                    <div class="min-w-0 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="contribution-report-amount mt-1 break-words text-xl font-bold" style="--contribution-report-accent: {{ $accent }}">{{ $value }}</p>
                    </div>
                @endforeach
            </div>
            <div class="mt-5 space-y-4">
                @if ($target > 0)
                    <h3 class="text-sm font-semibold text-gray-950 dark:text-white">Campaign progress</h3>
                    @foreach ([['Pledged against target', $pledgedPercent, '#213B73'], ['Collected against target', $paidPercent, '#15803D']] as [$label, $percent, $color])
                        <div>
                            <div class="mb-1 flex justify-between gap-2 text-sm text-gray-700 dark:text-gray-300">
                                <span>{{ $label }}</span><span class="font-semibold">{{ number_format($percent, 1) }}%</span>
                            </div>
                            <div class="h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700" role="progressbar" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, $percent) }}" aria-valuetext="{{ number_format($percent, 1) }}%">
                                <div class="h-full rounded-full" style="width: {{ min(100, $percent) }}%; background-color: {{ $color }}"></div>
                            </div>
                        </div>
                    @endforeach
                @else
                    <p class="text-sm text-gray-500 dark:text-gray-400">Set a campaign target to track fundraising progress.</p>
                @endif
            </div>
            <div class="mt-5 grid grid-cols-2 gap-3 border-t border-gray-200 pt-4 dark:border-gray-700 sm:grid-cols-3 xl:grid-cols-4">
                @foreach ($counts as $label => $value)
                    <div class="min-w-0">
                        <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                        <p class="mt-1 break-words text-lg font-semibold text-gray-950 dark:text-white">{{ $value }}</p>
                    </div>
                @endforeach
            </div>
        </x-filament::section>
        {{ $this->table }}
    @endif
</x-filament-panels::page>
