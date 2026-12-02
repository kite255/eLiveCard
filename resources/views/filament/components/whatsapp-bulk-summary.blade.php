<div class="space-y-3">
    <div class="grid grid-cols-2 gap-3">
        @foreach ([$scope => $total, 'Eligible to send' => $eligible, 'Already submitted' => $alreadySent, 'Excluded' => $excluded] as $label => $count)
            <div class="rounded-lg bg-gray-50 p-3 dark:bg-gray-950">
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ $label }}</p>
                <p @class(['text-xl font-semibold', 'text-success-600 dark:text-success-400' => $label === 'Eligible to send', 'text-gray-950 dark:text-white' => $label !== 'Eligible to send'])>{{ $count }}</p>
            </div>
        @endforeach
    </div>
    <p class="text-sm text-gray-600 dark:text-gray-300">Only eligible unsent invitations will be queued. Previously submitted invitations will not be resent. Eligibility is checked again before sending.</p>
</div>
