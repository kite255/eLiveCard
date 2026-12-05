<div class="fi-resource-relation-manager">
    <x-filament::section>
        <x-slot name="heading">Message Templates</x-slot>
        <div class="flex flex-wrap items-center gap-2 mb-4">
            @foreach (['standard' => 'Standard SMS', 'whatsapp' => 'WhatsApp', 'custom' => 'Custom', 'legacy' => 'Legacy records'] as $key => $label)
                <x-filament::button size="sm" :color="$templateSection === $key ? 'primary' : 'gray'" wire:click="selectTemplateSection('{{ $key }}')">
                    {{ $label }}
                </x-filament::button>
            @endforeach
        </div>
        @if ($templateSection === 'standard')
            <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                <p class="text-sm text-gray-500 dark:text-gray-400">Six standard messages. Edit or inherit the system default.</p>
                <x-filament::button size="sm" color="gray" icon="heroicon-m-arrow-path" wire:click="mountTableAction('reset_all_standard_sms')">Reset all SMS to system defaults</x-filament::button>
            </div>
            <div class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach ($this->standardSmsRows() as $row)
                    <div class="flex flex-wrap items-center justify-between gap-2 py-3" wire:key="standard-sms-{{ $row['type'] }}">
                        <div class="min-w-0 flex-1">
                            <div class="text-sm font-medium text-gray-950 dark:text-white">{{ $row['label'] }}</div>
                            <div class="text-xs text-gray-500 dark:text-gray-400">{{ $row['usage'] }}</div>
                        </div>
                        <span class="text-xs text-gray-500 dark:text-gray-400">{{ $row['source'] }}</span>
                        <x-filament::button size="sm" color="gray" icon="heroicon-m-pencil-square" wire:click="mountTableAction('standard_{{ $row['type'] }}')">Edit / Preview</x-filament::button>
                    </div>
                @endforeach
            </div>
        @else
            @if ($templateSection === 'legacy')
                <p class="text-sm text-gray-500 dark:text-gray-400 mb-3">Historical standard SMS records are preserved. Use Standard SMS to change effective wording.</p>
            @endif
            {{ $this->table }}
        @endif
    </x-filament::section>
    @if ($templateSection === 'standard')
        <x-filament-actions::modals />
    @endif
</div>
