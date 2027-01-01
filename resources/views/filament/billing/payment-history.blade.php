<div class="overflow-x-auto">
    <p class="mb-3 text-sm text-gray-500">Most recent 100 payments. Amounts in TZS.</p>
    <table class="w-full text-sm text-left">
        <thead><tr><th class="p-2">Date</th><th class="p-2">Method</th><th class="p-2">Reference</th><th class="p-2">Amount</th></tr></thead>
        <tbody>
        @forelse($payments as $payment)
            <tr class="border-t"><td class="p-2">{{ $payment->payment_date->toDateString() }}</td><td class="p-2">{{ str($payment->method)->headline() }}</td><td class="p-2">{{ $payment->reference ?? '—' }}</td><td class="p-2">{{ number_format($payment->amount) }}</td></tr>
        @empty
            <tr><td colspan="4" class="p-2 text-gray-500">No payments recorded.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
