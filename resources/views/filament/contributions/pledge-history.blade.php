<div class="overflow-x-auto">
    <table class="w-full text-left text-sm text-gray-700 dark:text-gray-200">
        <thead class="border-b border-gray-200 dark:border-gray-700">
            <tr><th class="p-3">Amount (TZS)</th><th class="p-3">Recorded at</th><th class="p-3">Source</th><th class="p-3">Reason</th></tr>
        </thead>
        <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
            @forelse ($entries as $entry)
                <tr><td class="p-3 font-medium">{{ number_format($entry->amount) }}</td><td class="p-3">{{ $entry->created_at->format('d M Y, H:i') }}</td><td class="p-3">{{ ucfirst($entry->source) }}</td><td class="p-3 break-words">{{ $entry->reason ?? '—' }}</td></tr>
            @empty
                <tr><td class="p-3" colspan="4">No pledge history.</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">Showing up to 50 most recent revisions.</p>
</div>
