<dialog id="calendar-options" class="calendar-dialog" aria-labelledby="calendar-title" aria-describedby="calendar-description">
    <div class="flex items-center justify-between gap-3">
        <h2 id="calendar-title" class="text-base font-semibold">{{ $language === 'sw' ? 'Ongeza kwenye kalenda' : 'Add to calendar' }}</h2>
        <form method="dialog">
            <button type="submit" class="flex min-h-[44px] min-w-[44px] items-center justify-center rounded-lg text-slate-600" aria-label="{{ $language === 'sw' ? 'Funga' : 'Close' }}">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m6 6 12 12M18 6 6 18"/></svg>
            </button>
        </form>
    </div>
    <p id="calendar-description" class="mb-3 text-sm text-slate-600">{{ $language === 'sw' ? 'Chagua kalenda unayopendelea.' : 'Choose your calendar' }}</p>
    @php
        $calendarItems = [
            ['key' => 'google', 'label' => 'Google Calendar', 'url' => $providerUrls['google'] ?? null, 'download' => false],
            ['key' => 'apple', 'label' => 'Apple Calendar', 'url' => route('invitee.calendar', $invitee->short_code), 'download' => true],
            ['key' => 'outlook', 'label' => 'Outlook Calendar', 'url' => $providerUrls['outlook'] ?? null, 'download' => false],
            ['key' => 'other', 'label' => $language === 'sw' ? 'Kalenda nyingine' : 'Other calendars', 'url' => route('invitee.calendar', $invitee->short_code), 'download' => true],
        ];
    @endphp
    <div class="space-y-2">
        @foreach ($calendarItems as $item)
            @if ($item['url'])
                <a href="{{ $item['url'] }}" data-calendar-provider="{{ $item['key'] }}"
                    @if ($item['download']) download="event.ics" @else target="_blank" rel="noopener noreferrer" referrerpolicy="no-referrer" @endif
                    class="flex min-h-[52px] items-center gap-3 rounded-xl border border-slate-200 px-3 py-2 text-sm font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2">
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center" aria-hidden="true">
                        @switch($item['key'])
                            @case('google')
                                <svg viewBox="0 0 32 32" class="h-7 w-7" fill="none"><path fill="#4285F4" d="M4 4h24v24H4z"/><path fill="#fff" d="M9 9h14v14H9z"/><path fill="#34A853" d="M4 23h19v5H4z"/><path fill="#FBBC04" d="M23 4h5v19h-5z"/><path fill="#EA4335" d="m23 28 5-5h-5z"/><text x="16" y="19" font-size="10" font-weight="700" text-anchor="middle" fill="#4285F4">31</text></svg>
                                @break
                            @case('apple')
                                <svg viewBox="0 0 32 32" class="h-7 w-7" fill="none"><rect x="3" y="3" width="26" height="26" rx="6" fill="#fff" stroke="#CBD5E1"/><path d="M3 10h26V9a6 6 0 0 0-6-6H9a6 6 0 0 0-6 6z" fill="#E5484D"/><text x="16" y="23" font-size="15" font-weight="600" text-anchor="middle" fill="#1E293B">31</text></svg>
                                @break
                            @case('outlook')
                                <svg viewBox="0 0 32 32" class="h-7 w-7" fill="none"><rect x="10" y="5" width="19" height="22" rx="3" fill="#0078D4"/><path d="M13 10h13v4H13zm0 7h5v4h-5zm8 0h5v4h-5z" fill="#D5ECFF"/><rect x="2" y="9" width="15" height="15" rx="2" fill="#106EBE"/><text x="9.5" y="20" font-size="12" font-weight="700" text-anchor="middle" fill="white">O</text></svg>
                                @break
                            @default
                                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-9 3v5m-2.5-2.5 2.5 2.5 2.5-2.5"/></svg>
                        @endswitch
                    </span>
                    <span class="min-w-0 flex-1">
                        <span class="block">{{ $item['label'] }}</span>
                        @if ($item['download'])
                            <span class="block text-xs font-normal text-slate-600">{{ $language === 'sw' ? 'Pakua faili la .ics' : 'Download .ics file' }}</span>
                        @endif
                    </span>
                    @if ($item['download'])
                        <svg class="h-4 w-4 shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
                    @else
                        <svg class="h-4 w-4 shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m9 5 7 7-7 7"/></svg>
                    @endif
                </a>
            @endif
        @endforeach
        @if (!$providerUrls)
            <p class="text-xs text-slate-600">{{ $language === 'sw' ? 'Muda wa kumalizika haujawekwa. Tumia faili la kalenda.' : 'End time not specified. Use the calendar file.' }}</p>
        @endif
        <p class="pt-1 text-xs leading-relaxed text-slate-600">{{ $language === 'sw' ? 'Fungua faili la .ics au hakiki na uhifadhi tukio kwenye kalenda.' : 'Open the .ics file or review and save the event in your calendar.' }}</p>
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
