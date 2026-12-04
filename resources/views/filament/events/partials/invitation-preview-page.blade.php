<div class="mx-auto w-full" style="max-width:420px;color-scheme:light"
    x-data="{ failed: false, section: @js($completed ? (isset($sections['gallery']) ? 'gallery' : (isset($sections['wishes']) ? 'wishes' : 'details')) : ($inProgress ? 'details' : 'rsvp')) }">
    <p class="mb-3 text-xs text-gray-500 dark:text-gray-400">English preview with sample guest details. Buttons do not submit, download or contact anyone.</p>
    <div class="overflow-hidden rounded-xl border border-gray-200" style="background:#F8FAFC;color:#111827">
        <header class="flex items-center justify-between px-4 py-2" style="background:#213B73;color:white">
            <img src="{{ asset('images/elive-cardw-logo.png') }}" alt="eLive Card" style="height:24px;width:auto">
            <span class="rounded-full px-2 py-1 text-xs font-semibold" style="background:white;color:#213B73">EN</span>
        </header>
        <div class="space-y-3 p-3">
            @include('filament.events.partials.invitation-preview-hero')

            @if ($completed && (isset($sections['gallery']) || isset($sections['wishes'])))
                <div class="flex gap-2">
                    @if (isset($sections['gallery']))
                        <button type="button" x-on:click="section = 'gallery'" class="flex-1 rounded-xl border bg-white p-3 text-sm font-semibold" style="color:#213B73"><span class="inline-flex items-center gap-2">@include('invitees.partials.outline-icon', ['iconName' => 'gallery']) Photo gallery</span></button>
                    @endif
                    @if (isset($sections['wishes']))
                        <button type="button" x-on:click="section = 'wishes'" class="flex-1 rounded-xl border bg-white p-3 text-sm font-semibold" style="color:#213B73"><span class="inline-flex items-center gap-2">@include('invitees.partials.outline-icon', ['iconName' => 'wishes']) Share wishes</span></button>
                    @endif
                </div>
            @endif

            <section class="rounded-xl border bg-white p-4" style="border-color:#E5E7EB;color:#213B73">
                <div class="flex items-center gap-3">
                    <x-heroicon-o-ticket class="h-6 w-6"/>
                    <div><h3 class="font-semibold">Your invitation</h3><p class="text-sm" style="color:#64748B">Hello, Sample Guest</p></div>
                </div>
                <div class="mt-3 flex gap-2">
                    <button type="button" disabled class="flex items-center justify-center gap-2 rounded-xl px-3 py-3 text-sm font-semibold" style="flex:2;background:#213B73;color:white"><x-heroicon-o-eye class="h-4 w-4"/> {{ $inProgress ? 'Open card for entry' : 'View card' }}</button>
                    <button type="button" disabled class="flex flex-1 items-center justify-center gap-2 rounded-xl border px-3 py-3 text-sm font-semibold"><x-heroicon-o-arrow-down-tray class="h-4 w-4"/> Save</button>
                </div>
            </section>

            @php
                $navigation = array_diff_key($sections, array_flip(['details', 'countdown', ...($completed ? ['rsvp', 'gallery', 'wishes'] : [])]));
            @endphp
            @if ($navigation)
                <nav class="flex flex-wrap gap-2" aria-label="Preview sections">
                    @foreach ($navigation as $key => $label)
                        <button type="button" x-on:click="section = @js($key)" x-bind:style="section === @js($key) ? 'background:#213B73;color:white;flex:1 1 calc((100% - 1rem) / 3)' : 'background:white;color:#213B73;flex:1 1 calc((100% - 1rem) / 3)'" class="flex min-h-[44px] min-w-0 items-center justify-center gap-1.5 break-words rounded-xl border px-2 py-2 text-sm font-semibold" style="flex:1 1 calc((100% - 1rem) / 3)">@include('invitees.partials.outline-icon', ['iconName' => $key]) <span class="min-w-0 break-words">{{ $label }}</span></button>
                    @endforeach
                </nav>
            @endif

            @if (filled($welcomeMessage))
                <div class="rounded-xl border bg-white p-3">
                    @include('invitees.partials.expandable-welcome', ['message' => $welcomeMessage, 'language' => 'en'])
                </div>
            @endif

            @if (!$completed)
                <section x-show="section === 'rsvp'" class="rounded-xl border bg-white p-4" style="color:#213B73">
                    <h3 class="font-semibold">Confirm Attendance</h3>
                    <button type="button" disabled class="mt-3 w-full rounded-xl p-3 text-sm font-semibold" style="background:#213B73;color:white">Confirm Attendance</button>
                    <button type="button" disabled class="mt-2 w-full rounded-xl border p-3 text-sm font-semibold" style="color:#B91C1C;border-color:#FECACA">I Will Not Attend</button>
                </section>
            @endif

            @if ($countdown)
                <div class="rounded-xl border bg-white p-3 text-center" x-data="{
                    target: new Date(@js($countdown)).getTime(), remaining: 0,
                    update() { this.remaining = Math.max(0, Math.floor((this.target - Date.now()) / 1000)) }
                }" x-init="update()">
                    <p class="text-xs" style="color:#64748B">Event starts in</p>
                    <div class="mt-2 grid grid-cols-4 gap-2" style="color:#213B73">
                        <div><strong x-text="Math.floor(remaining / 86400)"></strong><p class="text-xs">Days</p></div>
                        <div><strong x-text="Math.floor(remaining / 3600) % 24"></strong><p class="text-xs">Hours</p></div>
                        <div><strong x-text="Math.floor(remaining / 60) % 60"></strong><p class="text-xs">Minutes</p></div>
                        <div><strong x-text="remaining % 60"></strong><p class="text-xs">Seconds</p></div>
                    </div>
                </div>
            @endif

            <details class="rounded-xl border bg-white p-3 text-sm" style="color:#213B73">
                <summary class="cursor-pointer font-semibold">Event Details</summary>
                <dl class="mt-3 space-y-2" style="color:#475569">
                    <div class="flex justify-between"><dt>Card Type</dt><dd>Single (sample)</dd></div>
                    <div class="flex justify-between"><dt>Allowed Guests</dt><dd>1</dd></div>
                    @if (!$completed && filled($dressCode))
                        <div class="flex justify-between gap-2"><dt>Dress Code</dt><dd>{{ $dressCode }}</dd></div>
                    @endif
                    <div class="flex justify-between"><dt>Serial Number</dt><dd>PREVIEW</dd></div>
                </dl>
            </details>

            @if (isset($sections['story']))
                <section x-show="section === 'story'" class="rounded-xl border bg-white p-4">
                    <h3 class="font-semibold" style="color:#213B73">Our Story</h3>
                    <p class="mt-2 whitespace-pre-line text-sm">{{ $story }}</p>
                </section>
            @endif
            @if (isset($sections['program']))
                <section x-show="section === 'program'" class="rounded-xl border bg-white p-4">
                    <h3 class="font-semibold" style="color:#213B73">Program</h3>
                    <ul class="mt-2 divide-y text-sm">@foreach ($programItems as $item)<li class="py-2">{{ $item }}</li>@endforeach</ul>
                </section>
            @endif
            @if (isset($sections['wishes']))
                <section x-show="section === 'wishes'" class="rounded-xl border bg-white p-4">
                    <h3 class="font-semibold" style="color:#213B73">Wishes</h3>
                    <textarea disabled rows="3" placeholder="Write your wishes" class="mt-2 w-full rounded-lg border p-2 text-sm"></textarea>
                    <button type="button" disabled class="mt-2 w-full rounded-xl p-3 text-sm" style="background:#213B73;color:white">Submit wish</button>
                </section>
            @endif
            @if (isset($sections['gallery']))
                <section x-show="section === 'gallery'" class="rounded-xl border bg-white p-4">
                    <h3 class="font-semibold" style="color:#213B73">Photo gallery</h3>
                    <p class="mt-2 text-sm" style="color:#64748B">Guest photos appear here when approved.</p>
                    <button type="button" disabled class="mt-2 w-full rounded-xl border p-3 text-sm" style="color:#213B73">Upload photo</button>
                </section>
            @endif
            @if (isset($sections['contact']))
                <section x-show="section === 'contact'" class="rounded-xl border bg-white p-4">
                    <h3 class="font-semibold" style="color:#213B73">Organizer Contact</h3>
                    <div class="mt-2 flex gap-2">
                        <button type="button" disabled class="flex-1 rounded-xl p-3 text-sm" style="background:#213B73;color:white">Call Organizer</button>
                        <button type="button" disabled class="flex-1 rounded-xl p-3 text-sm" style="background:#047857;color:white">WhatsApp</button>
                    </div>
                </section>
            @endif
            @include('invitees.partials.company-footer', ['language' => 'en'])
        </div>
    </div>
</div>
