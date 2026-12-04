<div class="mx-auto w-full" style="max-width:420px"
    wire:key="cover-preview-{{ sha1(($imageUrl ?? '').'|'.(int) $showCover.'|'.(int) $showGradient) }}"
    x-data="{ failed: false }">
    <div class="overflow-hidden rounded-xl border border-gray-200 bg-gray-50 p-2 dark:border-gray-700 dark:bg-gray-900">
        @include('filament.events.partials.invitation-preview-hero')
    </div>
    <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">
        Changes are shown before saving.
    </p>
    <div class="mt-3">
        <x-filament::button type="button" color="gray" icon="heroicon-o-eye"
            x-on:click="$dispatch('open-modal', { id: 'full-invitation-preview' })" class="w-full">
            Preview Invitation Page
        </x-filament::button>
    </div>
    <x-filament::modal id="full-invitation-preview" width="lg" heading="Invitation page preview">
        @include('filament.events.partials.invitation-preview-page')
    </x-filament::modal>
</div>
