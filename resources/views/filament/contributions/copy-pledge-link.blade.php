<div class="space-y-3" x-data="{ copied: false, error: false }">
    <label for="private-pledge-link" class="block text-sm font-medium text-gray-700 dark:text-gray-200">Private pledge link</label>
    <input id="private-pledge-link" x-ref="link" type="text" readonly value="{{ $link }}"
           class="block w-full rounded-lg border-gray-300 bg-white text-sm text-gray-900 shadow-sm dark:border-gray-600 dark:bg-gray-900 dark:text-white"
           x-on:focus="$el.select()" />
    <x-filament::button type="button" color="primary" x-on:click="copied = false; error = false; try { await navigator.clipboard.writeText($refs.link.value); copied = true } catch (_) { $refs.link.select(); error = true }">
        Copy Pledge Link
    </x-filament::button>
    <p x-show="copied" x-cloak role="status" class="text-sm text-green-600 dark:text-green-400">Link copied.</p>
    <p x-show="error" x-cloak role="status" class="text-sm text-gray-600 dark:text-gray-300">Select and copy the link manually.</p>
</div>
