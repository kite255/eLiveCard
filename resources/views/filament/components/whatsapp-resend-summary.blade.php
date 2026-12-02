<div class="space-y-3">
    <dl class="rounded-lg bg-gray-50 p-3 text-sm dark:bg-gray-950">
        @foreach (['Recipient' => $recipient, 'Card type' => $cardType, 'Previous status' => ucfirst(str_replace('_', ' ', $status)), 'Previous invitation' => $lastSent] as $label => $value)
            <div class="flex items-start justify-between gap-3 py-1">
                <dt class="text-gray-600 dark:text-gray-300">{{ $label }}</dt>
                <dd @class(['text-right font-medium break-words', 'text-success-600 dark:text-success-400' => $label === 'Previous status' && in_array($status, ['read', 'delivered']), 'text-gray-950 dark:text-white' => $label !== 'Previous status' || ! in_array($status, ['read', 'delivered'])])>{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
    <p class="text-sm text-gray-600 dark:text-gray-300">Another invitation will be sent to this recipient. Additional charges may apply.</p>
</div>
