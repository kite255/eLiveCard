@php
    use App\Models\ContributionCampaign;
    use App\Models\ContributionMessageSend;
    use App\Services\ContributionWhatsAppTemplateRegistry as Registry;
@endphp
<div class="space-y-3 text-sm">
    @if ($mode !== ContributionCampaign::MODE_PLEDGES)
        <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <span class="font-medium">Contribution card</span>
            <div class="mt-1 break-words text-gray-600 dark:text-gray-300">{{ Registry::defaultLabel('card') }}</div>
        </div>
    @endif
    @if ($mode !== ContributionCampaign::MODE_CARDS)
        <div class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <span class="font-medium">Pledge request</span>
            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                @foreach (['sw' => 'Kiswahili', 'en' => 'English'] as $language => $label)
                    <div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ $label }}</div>
                        <div class="mt-1 break-words text-gray-700 dark:text-gray-300">{{ Registry::defaultLabel('pledge_request_'.$language) }}</div>
                    </div>
                @endforeach
            </div>
        </div>
        <details class="rounded-lg border border-gray-200 p-3 dark:border-gray-700">
            <summary class="cursor-pointer font-medium">Other message defaults</summary>
            <dl class="mt-3 space-y-3">
                @foreach (ContributionMessageSend::kinds() as $kind => $label)
                    @continue($kind === 'pledge_request')
                    <div class="border-t border-gray-200 pt-3 dark:border-gray-700">
                        <dt class="font-medium">{{ $label }}</dt>
                        <dd class="mt-2 grid gap-3 sm:grid-cols-2">
                            @foreach (['sw' => 'Kiswahili', 'en' => 'English'] as $language => $languageLabel)
                                <div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">{{ $languageLabel }}</div>
                                    <div class="mt-1 break-words text-gray-700 dark:text-gray-300">{{ Registry::defaultLabel($kind.'_'.$language) }}</div>
                                </div>
                            @endforeach
                        </dd>
                    </div>
                @endforeach
            </dl>
        </details>
    @endif
</div>
