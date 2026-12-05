<x-filament-panels::page>
    <p class="text-sm text-gray-600 dark:text-gray-400">Edit global SMS defaults. Event-specific templates take priority. Reset changes the editor only until you save.</p>
    <form wire:submit="save" class="space-y-4">
        {{ $this->form }}
        <x-filament::button type="submit">Save changes</x-filament::button>
    </form>
</x-filament-panels::page>
