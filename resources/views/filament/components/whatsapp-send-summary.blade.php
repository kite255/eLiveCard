<div class="space-y-3">
    <dl class="rounded-lg bg-gray-50 p-3 text-sm dark:bg-gray-950">
        @foreach (['Recipient' => $recipient, 'Phone number' => $phone, 'Card type' => $cardType, 'Guest allowance' => $guests, 'WhatsApp status' => 'Not Sent', 'Invitation card' => $ready ? 'Ready' : 'Generate Card First'] as $label => $value)
            <div class="flex items-start justify-between gap-3 py-1">
                <dt class="text-gray-600 dark:text-gray-300">{{ $label }}</dt>
                <dd class="text-right font-medium break-words text-gray-950 dark:text-white">{{ $value }}</dd>
            </div>
        @endforeach
    </dl>
    <p class="text-sm text-gray-600 dark:text-gray-300">{{ $ready ? 'The personalized invitation will be sent directly to this recipient via WhatsApp.' : 'Generate the invitation card before sending.' }}</p>
</div>
