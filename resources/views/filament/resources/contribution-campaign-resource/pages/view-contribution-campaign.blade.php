<x-filament-panels::page>
    <style>
        .fi-page:has(.elive-campaign-workspace) .fi-header { flex-wrap: wrap; align-items: flex-start; gap: 1rem; }
        .fi-page:has(.elive-campaign-workspace) .fi-header > div:first-child { flex: 1 1 22rem; min-width: 0; max-width: 100%; }
        .fi-page:has(.elive-campaign-workspace) .fi-header-heading { overflow-wrap: anywhere; }
        .fi-page:has(.elive-campaign-workspace) .fi-header-actions { flex-wrap: wrap; flex: 0 1 auto; min-width: 0; max-width: 100%; }
        .fi-page:has(.elive-campaign-workspace) .fi-ta-header-actions { flex-wrap: wrap; min-width: 0; }
        @media (max-width: 767px) {
            .fi-page:has(.elive-campaign-workspace) .fi-header > div:first-child { flex-basis: 100%; }
            .fi-page:has(.elive-campaign-workspace) .fi-header-actions { width: 100%; justify-content: flex-start; }
        }
    </style>
    <div class="space-y-4 elive-campaign-workspace">
        <x-filament::section>
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0 space-y-1">
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        {{ \App\Models\ContributionCampaign::types()[$campaign->campaign_type] ?? $campaign->campaign_type }}
                        · {{ $campaign->event?->title ?? 'Standalone campaign' }}
                    </p>
                    <p class="font-medium text-gray-950 dark:text-white">{{ \App\Models\ContributionCampaign::modes()[$campaign->mode] ?? $campaign->mode }}</p>
                    <p class="text-sm text-gray-500 dark:text-gray-400">Deadline: {{ $campaign->deadline?->format('d M Y') ?? 'Not set' }}</p>
                    @if ($campaign->description)
                        <p class="text-sm text-gray-600 dark:text-gray-300">{{ $campaign->description }}</p>
                    @endif
                </div>
                <x-filament::badge :color="match ($campaign->status) { 'active' => 'success', 'paused' => 'warning', 'completed' => 'info', default => 'gray' }">
                    {{ \App\Models\ContributionCampaign::statuses()[$campaign->status] ?? $campaign->status }}
                </x-filament::badge>
            </div>
            <nav class="mt-4 flex flex-wrap items-center gap-2 border-t border-gray-200 pt-3 dark:border-gray-700" aria-label="Campaign workspace">
                @foreach ($tabs as $key => [$label, $url])
                    @if ($key === 'payment-claims')
                        @continue
                    @elseif ($key === 'payments' && isset($tabs['payment-claims']))
                        <x-filament::dropdown placement="bottom-start">
                            <x-slot name="trigger">
                                <x-filament::button size="sm" :color="$section === 'payment-claims' ? 'primary' : 'gray'" icon="heroicon-m-chevron-down" icon-position="after">Payments</x-filament::button>
                            </x-slot>
                            <x-filament::dropdown.list>
                                <x-filament::dropdown.list.item tag="a" :href="$url" icon="heroicon-o-banknotes">Recorded Payments</x-filament::dropdown.list.item>
                                <x-filament::dropdown.list.item tag="a" :href="$tabs['payment-claims'][1]" icon="heroicon-o-document-text">Reported Payments</x-filament::dropdown.list.item>
                            </x-filament::dropdown.list>
                        </x-filament::dropdown>
                    @else
                        <a href="{{ $url }}" @if($section === $key) aria-current="page" @endif
                            @class(['rounded-lg px-3 py-2 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2', 'bg-primary-600 text-white' => $section === $key, 'text-gray-600 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-800' => $section !== $key])>
                            {{ $label }}
                        </a>
                    @endif
                @endforeach
            </nav>
        </x-filament::section>

        @if ($section === 'overview')
            @if ($canViewPublicRegistration)
                <x-filament::section>
                    <x-slot name="heading">Public contribution link</x-slot>
                    <div class="mb-3 flex flex-wrap items-center gap-2">
                        <x-filament::badge :color="$publicRegistrationUrl ? 'success' : 'gray'">
                            {{ $publicRegistrationUrl ? 'Public link available' : 'Registration unavailable' }}
                        </x-filament::badge>
                        <span class="text-sm text-gray-500 dark:text-gray-400">{{ \App\Models\ContributionCampaign::registrationModes()[$campaign->registration_mode] ?? 'Private' }}</span>
                    </div>
                    @if ($publicRegistrationUrl)
                    <p class="text-sm text-gray-500 dark:text-gray-400">{{ $campaign->require_public_otp ? 'Share this link with new contributors. SMS verification is required before submission.' : 'Share this link with new contributors. They can submit pledges immediately without SMS verification.' }}</p>
                    @if($campaign->require_public_otp)
                        @unless(config('contribution_messaging.public_otp_enabled') && (config('contribution_messaging.public_sms_driver') ?: config('services.sms.driver')) === 'http')
                            <p class="mt-2 text-sm text-warning-700">SMS verification is not configured. Registration is unavailable until it is configured.</p>
                        @else
                            @unless(app()->environment('production') && config('contribution_messaging.public_otp_allow_live') && parse_url((string) config('app.url'), PHP_URL_HOST) === 'digital.elive.co.tz')
                                <p class="mt-2 text-sm text-warning-700">Test mode: only the configured test phone can receive verification codes.</p>
                            @endunless
                        @endunless
                    @endif
                    <div class="mt-3 flex flex-wrap items-center gap-2" x-data="{ copyStatus: '' }">
                        <input x-ref="publicLink" class="min-w-0 flex-1 rounded-lg border-gray-300 text-sm dark:bg-gray-800 dark:border-gray-700" aria-label="Public contribution link" readonly value="{{ $publicRegistrationUrl }}" onclick="this.select()">
                        <x-filament::button type="button" color="gray" icon="heroicon-o-clipboard-document" x-on:click="if (navigator.clipboard) { navigator.clipboard.writeText($refs.publicLink.value).then(() => copyStatus = 'Link copied').catch(() => { $refs.publicLink.select(); copyStatus = 'Link selected. Copy it manually.'; }); } else { $refs.publicLink.select(); copyStatus = 'Link selected. Copy it manually.'; }">Copy Link</x-filament::button>
                        <x-filament::button tag="a" color="success" :href="'https://wa.me/?text='.rawurlencode('Habari, tunaomba ushiriki wako kwa kutoa ahadi ya mchango kwa '.$campaign->name.'. Tafadhali wasilisha ahadi kupitia kiungo hiki: '.$publicRegistrationUrl.' Asante sana.')" target="_blank" rel="noopener noreferrer">Share via WhatsApp</x-filament::button>
                        <x-filament::button tag="a" :href="$publicRegistrationUrl" target="_blank" rel="noopener noreferrer">Open Public Page</x-filament::button>
                        <x-filament::button tag="a" color="gray" :href="route('contribution.public.qr', ['campaign' => $campaign->id])">Download QR</x-filament::button>
                        <p class="w-full text-sm text-gray-500 dark:text-gray-400" role="status" x-text="copyStatus"></p>
                    </div>
                    @elseif ($campaign->registration_mode === \App\Models\ContributionCampaign::REGISTRATION_PRIVATE)
                        <p class="text-sm text-gray-600 dark:text-gray-300">This campaign is private. Choose Hybrid to keep manually registered contributors and allow new contributors to register themselves.</p>
                        @if (isset($tabs['settings']))
                            <x-filament::button tag="a" class="mt-3" :href="$tabs['settings'][1]">Configure Registration</x-filament::button>
                            <p class="mt-2 text-sm text-gray-500 dark:text-gray-400">In Pledges &amp; payments, set Contributor registration to Hybrid and save. The campaign must also be active.</p>
                        @endif
                    @else
                        <p class="text-sm text-gray-600 dark:text-gray-300">Registration is closed. The public link becomes available when this campaign is active.</p>
                        @if (isset($tabs['settings']))
                            <x-filament::button tag="a" class="mt-3" :href="$tabs['settings'][1]">Campaign Settings</x-filament::button>
                        @endif
                    @endif
                </x-filament::section>
            @endif
            @if ($totals)
                @php
                    $target = (int) ($campaign->target_amount ?? 0);
                    $tzs = fn ($amount) => 'TZS '.number_format((int) $amount);
                    $metrics = [
                        'Campaign target' => $target > 0 ? $tzs($target) : 'No target',
                        'Total pledged' => $tzs($totals->pledged),
                        'Verified collected' => $tzs($totals->paid),
                        'Outstanding pledges' => $tzs($totals->outstanding),
                        'Excess contributions' => $tzs($totals->excess),
                    ];
                    $counts = [
                        'Contributors' => $totals->contributors,
                        'Settled pledges' => $totals->settled,
                        'Partially paid' => $totals->partial,
                        'Unpaid pledges' => $totals->unpaid,
                        'No pledge' => $totals->no_pledge,
                        'Direct contributions' => $totals->direct,
                        'Cancelled pledges' => $totals->cancelled,
                        'Pending verification' => $tzs($totals->pending),
                        'Unreviewed public payment claims' => $pendingClaims,
                    ];
                @endphp
                <x-filament::section>
                    <x-slot name="heading">Campaign overview</x-slot>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                        @foreach ($metrics as $label => $value)
                            <div class="min-w-0 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                                <p @class(['mt-1 break-words text-xl font-bold', 'text-success-700 dark:text-success-400' => $label === 'Verified collected', 'text-warning-700 dark:text-warning-400' => $label === 'Outstanding pledges', 'text-primary-700 dark:text-primary-400' => !in_array($label, ['Verified collected', 'Outstanding pledges'])])>{{ $value }}</p>
                            </div>
                        @endforeach
                    </div>
                    @if ($target > 0)
                        <div class="mt-5 space-y-4">
                            <h3 class="text-sm font-semibold">Campaign progress</h3>
                            @foreach (['Pledged against target' => $totals->pledged, 'Collected against target' => $totals->paid] as $label => $amount)
                                @php($percent = 100 * (float) $amount / $target)
                                <div>
                                    <div class="mb-1 flex justify-between gap-2 text-sm"><span>{{ $label }}</span><strong>{{ number_format($percent, 1) }}%</strong></div>
                                    <div class="h-2 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700" role="progressbar" aria-label="{{ $label }}" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, $percent) }}" aria-valuetext="{{ number_format($percent, 1) }}%">
                                        <div class="h-full rounded-full" style="width: {{ min(100, $percent) }}%; background: {{ $label === 'Collected against target' ? '#15803D' : '#213B73' }}"></div>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                    <div class="mt-5 grid grid-cols-2 gap-3 border-t border-gray-200 pt-4 dark:border-gray-700 sm:grid-cols-3 xl:grid-cols-4">
                        @foreach ($counts as $label => $value)
                            <div class="min-w-0">
                                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</p>
                                <p class="mt-1 break-words text-lg font-semibold">{{ is_numeric($value) ? number_format((int) $value) : $value }}</p>
                            </div>
                        @endforeach
                    </div>
                </x-filament::section>
            @else
                <x-filament::section>
                    <x-slot name="heading">Campaign overview</x-slot>
                    <p class="text-sm text-gray-500 dark:text-gray-400">Contributors</p>
                    <p class="text-xl font-bold">{{ number_format($contributorCount) }}</p>
                </x-filament::section>
            @endif
        @elseif ($section === 'contributors')
            @livewire($recipientsManager, ['ownerRecord' => $campaign, 'pageClass' => get_class($this)], key('workspace-recipients-'.$campaign->id))
        @elseif ($section === 'cards')
            <x-filament::section>
                <x-slot name="heading">Contribution cards</x-slot>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    @foreach (['Contributors' => $cardStats->total, 'Generated' => $cardStats->generated, 'Failed' => $cardStats->failed] as $label => $value)
                        <div><p class="text-sm text-gray-500">{{ $label }}</p><p class="text-xl font-semibold">{{ number_format((int) $value) }}</p></div>
                    @endforeach
                </div>
                <div class="mt-4 flex flex-wrap gap-2">
                    @if ($canDesign)
                        <x-filament::button tag="a" :href="\App\Filament\Resources\ContributionCampaignResource::getUrl('designer', ['record' => $campaign])">Open Designer</x-filament::button>
                    @endif
                    <x-filament::button tag="a" color="gray" :href="$tabs['contributors'][1]">Manage and send cards</x-filament::button>
                </div>
            </x-filament::section>
        @elseif ($section === 'payment-claims')
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="text-sm text-gray-500 dark:text-gray-400">Reported payments are not part of verified collections until reviewed and recorded.</p>
                <x-filament::button tag="a" color="gray" :href="$tabs['payments'][1]">Recorded Payments</x-filament::button>
            </div>
            @livewire($claimsManager, ['ownerRecord' => $campaign, 'pageClass' => get_class($this)], key('workspace-claims-'.$campaign->id))
        @elseif ($section === 'committee')
            @livewire($committeeManager, ['ownerRecord' => $campaign, 'pageClass' => get_class($this)], key('workspace-committee-'.$campaign->id))
        @endif
    </div>
</x-filament-panels::page>
