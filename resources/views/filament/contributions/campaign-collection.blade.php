@php($collection = $getState())
<div class="px-3 py-2 text-sm" style="min-width: 8.5rem; max-width: 13rem; white-space: normal; overflow-wrap: anywhere;">
    @if ($collection === null)
        <span class="text-gray-500 dark:text-gray-400">—</span>
    @else
        <div class="font-semibold text-gray-950 dark:text-white">TZS {{ number_format($collection['paid']) }}</div>
        @if ($collection['percent'] !== null)
            <div class="text-xs text-gray-500 dark:text-gray-400">of {{ number_format($collection['target']) }}</div>
            <div class="mt-1 overflow-hidden rounded-full bg-gray-200 dark:bg-gray-700" style="height: 5px;" role="progressbar" aria-label="Verified collections against target" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, max(0, $collection['percent'])) }}" aria-valuetext="{{ number_format($collection['percent'], 1) }}%">
                <div style="height: 100%; background: #15803d; width: {{ min(100, max(0, $collection['percent'])) }}%;"></div>
            </div>
            <div class="mt-1 text-xs font-medium text-gray-600 dark:text-gray-300">{{ number_format($collection['percent'], 1) }}%</div>
        @else
            <div class="text-xs text-gray-500 dark:text-gray-400">No target</div>
        @endif
    @endif
</div>
