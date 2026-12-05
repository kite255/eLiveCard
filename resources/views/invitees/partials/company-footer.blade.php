<footer class="py-4 text-center" style="line-height:1.5;padding:14px 0;text-align:center">
    <p style="display:flex;align-items:center;justify-content:center;flex-wrap:wrap;gap:5px;margin:0;font-size:12px;color:#64748B">
        <span>{{ ($language ?? 'en') === 'sw' ? 'Inaendeshwa na' : 'Powered by' }}</span>
        <a data-company-website href="https://www.elive.co.tz" target="_blank" rel="noopener noreferrer" class="hover:underline focus-visible:underline" style="display:inline-flex;align-items:center;gap:3px;color:#213B73;font-size:13px;font-weight:600;text-decoration:none">
            <span>eLive Company Limited</span>
            <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M7 17 17 7M7 7h10v10"/></svg>
        </a>
    </p>
    <p class="mt-1 text-xs" style="margin:3px 0 0;color:#64748B;font-size:12px">
        © {{ now()->year }} {{ ($language ?? 'en') === 'sw' ? 'Haki zote zimehifadhiwa.' : 'All rights reserved.' }}
    </p>
</footer>
