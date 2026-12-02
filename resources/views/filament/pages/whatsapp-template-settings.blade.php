<x-filament-panels::page>
    <x-filament::section heading="Automatic WhatsApp template routing">
        <p class="text-sm text-gray-600 dark:text-gray-300">
            {{ $this->automaticRoutingEnabled() ? 'Automatic routing is enabled.' : 'Automatic routing is disabled.' }}
            Mappings are managed in the backend configuration. Existing event selections and historical delivery records are preserved.
        </p>
        <div class="mt-4 space-y-4">
            @foreach ($this->getMappings() as $mapping)
                <div class="rounded-lg border border-gray-200 p-4 dark:border-gray-700">
                    <div class="font-semibold">{{ ucfirst(str_replace('_', ' ', $mapping['purpose'])) }}</div>
                    <div class="mt-1 text-sm break-all">{{ $mapping['name'] }} ({{ $mapping['language'] }})</div>
                    <div class="mt-1 text-sm text-gray-500">{{ $mapping['status'] }}</div>
                </div>
            @endforeach
        </div>
        <p class="mt-4 text-sm text-gray-500">Registration status is local; run whatsapp:verify-templates to check current Meta compatibility.</p>
    </x-filament::section>
</x-filament-panels::page>
