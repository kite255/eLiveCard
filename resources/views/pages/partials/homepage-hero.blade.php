<section class="homepage-hero py-8 sm:py-14" aria-labelledby="homepage-hero-title" data-home-hero>
    <div class="container-shell grid items-center gap-7 lg:grid-cols-2 lg:gap-14">
        <div class="min-w-0">
            <p class="text-xs font-semibold uppercase tracking-widest text-[#9A5107]">Celebrate smarter</p>
            <h1 id="homepage-hero-title" class="mt-3 text-[32px] font-bold leading-tight tracking-tight text-[#213B73] sm:text-5xl">Beautiful invitations.<br>Unforgettable moments.</h1>
            <p class="mt-4 max-w-xl text-base leading-7 text-slate-600">Create digital invitations, manage guests, track RSVP and simplify event entry.</p>
            <div class="mt-5 flex flex-wrap gap-2">
                <a href="{{ $contactUrl }}" class="btn bg-[#213B73] text-sm text-white">Plan Your Event <span aria-hidden="true">→</span></a>
                <a href="{{ $eventsUrl }}" class="btn border border-slate-300 bg-white text-sm text-[#213B73]">Explore Events</a>
            </div>
            <p class="mt-5 text-xs font-medium text-slate-600">Personalized cards · RSVP · Secure QR check-in</p>
        </div>
        <div class="relative grid min-w-0 justify-items-center rounded-2xl bg-[#DDE6F5] px-4 py-6 sm:py-8">
            <div class="w-full max-w-[270px] rounded-[26px] border-[5px] border-[#111827] bg-white p-2 shadow-xl">
                <div class="rounded-[18px] border border-[#E7DCC8] bg-[#FAF5EA] px-4 py-6 text-center">
                    <p class="text-[10px] font-semibold uppercase tracking-[.2em] text-[#85683F]">Invitation preview</p>
                    <div class="mx-auto my-4 h-10 w-10 text-[#92774E]" aria-hidden="true"><svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="1.5"><circle cx="18" cy="24" r="11"/><circle cx="30" cy="24" r="11"/><path d="M18 10l6-6 6 6"/></svg></div>
                    <p class="font-serif text-3xl italic text-[#213B73]">James &amp; Anna</p>
                    <p class="mt-2 text-xs uppercase tracking-widest text-[#85683F]">Wedding celebration</p>
                    <p class="mt-4 text-sm text-slate-600">17 December 2026</p>
                    <div class="mt-5 rounded-lg bg-[#213B73] px-2 py-3 text-xs font-semibold text-white">Confirm Attendance</div>
                </div>
            </div>
            <div class="-mt-2 flex items-center gap-3 rounded-xl bg-white px-4 py-3 shadow-md">
                <span class="grid h-9 w-9 place-items-center rounded-full bg-emerald-50 font-bold text-emerald-700" aria-hidden="true">✓</span>
                <div><p class="text-sm font-semibold text-emerald-800">RSVP confirmed</p><p class="text-xs text-slate-500">Example guest experience</p></div>
            </div>
            <p class="mt-3 text-xs text-slate-600">Illustrative product preview</p>
        </div>
    </div>
</section>
