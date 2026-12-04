<dialog id="calendar-options" class="calendar-dialog" aria-labelledby="calendar-title">
    <div class="flex items-center justify-between gap-3">
        <h2 id="calendar-title" class="text-base font-semibold">{{ $language === 'sw' ? 'Chagua kalenda' : 'Choose your calendar' }}</h2>
        <form method="dialog">
            <button type="submit" class="min-h-[44px] min-w-[44px] rounded-lg text-slate-600" aria-label="{{ $language === 'sw' ? 'Funga' : 'Close' }}">✕</button>
        </form>
    </div>
    <div class="mt-2 space-y-2">
        @foreach (['google' => 'Google Calendar', 'outlook' => 'Outlook Calendar'] as $provider => $label)
            @if (isset($providerUrls[$provider]))
                <a href="{{ $providerUrls[$provider] }}" target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer"
                    class="block rounded-xl border border-slate-200 p-3 text-sm font-semibold">{{ $label }}</a>
            @endif
        @endforeach
        <a href="{{ route('invitee.calendar', $invitee->short_code) }}" download="event.ics" class="block rounded-xl border border-slate-200 p-3">
            <span class="block text-sm font-semibold">Apple Calendar / Samsung Calendar</span>
            <span class="mt-1 block text-xs text-slate-600">{{ $language === 'sw' ? 'Pakua na ufungue faili la kalenda (.ics).' : 'Download calendar file (.ics) and open it in your calendar app.' }}</span>
        </a>
        @if (!$providerUrls)
            <p class="text-xs text-slate-600">{{ $language === 'sw' ? 'Muda wa kumalizika haujawekwa. Tumia faili la kalenda.' : 'An end time has not been specified. Use the calendar file without an invented duration.' }}</p>
        @endif
        <p class="text-xs leading-relaxed text-slate-600">{{ $language === 'sw' ? 'Hakiki tarehe na muda, kisha hifadhi tukio kwenye kalenda yako.' : 'Review the event details and save the event in your calendar.' }}</p>
    </div>
</dialog>
<script>
    (function () {
        const trigger = document.getElementById('calendar-open');
        const dialog = document.getElementById('calendar-options');
        if (!trigger || !dialog) return;
        trigger.addEventListener('click', function () {
            if (typeof dialog.showModal === 'function') dialog.showModal();
            else dialog.setAttribute('open', '');
        });
        dialog.addEventListener('click', function (event) {
            if (event.target === dialog && typeof dialog.close === 'function') dialog.close();
        });
        dialog.addEventListener('submit', function (event) {
            if (typeof dialog.close !== 'function') {
                event.preventDefault();
                dialog.removeAttribute('open');
            }
        });
    })();
</script>
<noscript>
    <a class="block mt-2 text-center text-sm font-semibold" href="{{ route('invitee.calendar', $invitee->short_code) }}">{{ $language === 'sw' ? 'Pakua kalenda' : 'Download calendar file' }}</a>
</noscript>
