<span class="flex flex-wrap items-center gap-1.5 pt-1" role="group" aria-label="Filter contributors by contribution status">
    @foreach ($counts as $key => [$label, $description])
        <button
            type="button"
            wire:key="contributor-status-{{ $key }}"
            wire:click="applyContributorStatusFilter('{{ $key }}')"
            wire:loading.attr="disabled"
            wire:target="applyContributorStatusFilter"
            aria-pressed="{{ $selected === $key ? 'true' : 'false' }}"
            title="{{ $description }}"
            @class([
                'inline-flex items-center rounded-lg border px-2.5 py-1 text-xs font-medium whitespace-nowrap transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2',
                'border-gray-200 bg-white text-gray-700 hover:bg-gray-100 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700' => $selected !== $key,
            ])
            @if ($selected === $key) style="color: #fff; background: #213B73; border-color: #213B73;" @endif
        >{{ $label }}</button>
    @endforeach
</span>
