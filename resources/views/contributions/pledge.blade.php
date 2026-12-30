<!doctype html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $language === 'en' ? 'Contribution Pledge' : 'Ahadi ya Mchango' }} | eLive Card</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <style>
        *{box-sizing:border-box} :root{color-scheme:light dark;--bg:#f8fafc;--card:#fff;--text:#111827;--muted:#64748b;--line:#cbd5e1;--blue:#213b73}
        @media(prefers-color-scheme:dark){:root{--bg:#101010;--card:#1c1c1c;--text:#f8fafc;--muted:#cbd5e1;--line:#475569}}
        body{margin:0;padding:24px 14px;background:var(--bg);color:var(--text);font-family:system-ui,sans-serif;min-height:100vh;display:grid;place-items:center}
        main{width:min(100%,520px);background:var(--card);border:1px solid var(--line);border-radius:18px;padding:22px}
        header{text-align:center} .logo{display:block;width:150px;height:48px;object-fit:contain;margin:0 auto 16px;background:white;border-radius:6px;padding:5px}
        h1{font-size:22px;margin:0 0 6px} p{line-height:1.5} .subtitle,footer,.lang{color:var(--muted);font-size:14px}
        .lang{text-align:right;margin-bottom:12px} a{color:inherit} label{display:block;font-weight:600;margin:18px 0 10px}
        input,button{font:inherit} input[type=number]{width:100%;border:1px solid var(--line);border-radius:999px;padding:14px 18px;background:transparent;color:var(--text)}
        .presets{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:10px;margin-top:12px}
        .preset{background:transparent;color:var(--text);border:1px solid var(--line);border-radius:999px;padding:12px 4px;font-size:clamp(12px,3.2vw,16px);font-weight:600;cursor:pointer}
        .preset[aria-pressed=true]{background:var(--blue);color:#fff;border-color:var(--blue)}
        .submit{width:100%;padding:15px;color:white;border:0;background:var(--blue);border-radius:9px;font-weight:700;margin-top:16px;cursor:pointer}
        .error{color:#ef4444;font-size:14px} .success{color:#15803d;font-weight:600} footer{text-align:center;margin-top:14px}
        @media(prefers-color-scheme:dark){.success{color:#86efac}}
        :focus-visible{outline:3px solid #fd9618;outline-offset:2px}
    </style>
</head>
<body>
<main>
    <div class="lang"><a href="{{ route('contribution.pledge.show', ['token'=>$token,'lang'=>$language==='en'?'sw':'en']) }}">{{ $language==='en'?'Kiswahili':'English' }}</a></div>
    <header>
        <img class="logo" src="{{ asset('images/elive-card-logo.png') }}" alt="eLive Card">
        <h1>{{ $campaign->name }}</h1>
        <div class="subtitle">{{ $language === 'en' ? 'Contribution Pledge' : 'Ahadi ya Mchango' }}</div>
    </header>
    <p><strong>{{ $language === 'en' ? 'Dear' : 'Ndugu' }} {{ $recipient->name }},</strong></p>
    <p>{{ $language === 'en' ? 'Please enter the amount you pledge to contribute.' : 'Tafadhali weka kiasi unachoahidi kuchangia.' }}</p>
    @if($recipient->latestPledge?->source === 'cancelled')
        <p class="subtitle">{{ $language === 'en' ? 'Your previous pledge was cancelled. You may submit a new pledge.' : 'Ahadi yako ya awali ilifutwa. Unaweza kuwasilisha ahadi mpya.' }}</p>
    @endif
    @if($recipient->latestPledge || $verifiedAmount > 0)
        <dl class="subtitle" style="padding:12px;border:1px solid var(--line);border-radius:9px">
            <dt>{{ $language === 'en' ? 'Current pledge' : 'Ahadi ya sasa' }}</dt><dd>TZS {{ number_format($recipient->latestPledge?->amount ?? 0) }}</dd>
            <dt>{{ $language === 'en' ? 'Verified contributions' : 'Michango iliyothibitishwa' }}</dt><dd>TZS {{ number_format($verifiedAmount) }}</dd>
            <dt>{{ $language === 'en' ? 'Outstanding pledge' : 'Salio la ahadi' }}</dt><dd>TZS {{ number_format(max(0, (int) ($recipient->latestPledge?->amount ?? 0) - $verifiedAmount)) }}</dd>
        </dl>
    @endif
    @if(session('pledge_saved'))
        <p class="success" role="status">{{ $language === 'en' ? 'Your pledge has been saved. Thank you.' : 'Ahadi yako imehifadhiwa. Asante.' }}</p>
    @endif
    <form method="POST" action="{{ route('contribution.pledge.store', ['token'=>$token]) }}">
        @csrf
        <input type="hidden" name="revision" value="{{ $recipient->latestPledge?->id ?? 0 }}">
        <input type="hidden" name="lang" value="{{ $language }}">
        <label for="amount">{{ $language === 'en' ? 'Pledged amount (TZS)' : 'Kiasi cha ahadi (TZS)' }} *</label>
        <input id="amount" type="number" inputmode="numeric" name="amount" min="{{ $campaign->effectiveMinimumPledgeAmount() }}" max="{{ \App\Models\ContributionCampaign::MAX_PLEDGE_AMOUNT }}" step="1" required value="{{ is_scalar(old('amount', ($recipient->latestPledge?->amount ?: null))) ? old('amount', ($recipient->latestPledge?->amount ?: null)) : '' }}" placeholder="{{ $language === 'en' ? 'Enter amount' : 'Weka kiasi' }}">
        @error('amount')<p class="error" role="alert">{{ $message }}</p>@enderror
        @error('revision')<p class="error" role="alert">{{ $message }}</p>@enderror
        @if($campaign->minimum_pledge_enabled)
            <p class="subtitle">{{ $language === 'en' ? 'Minimum pledge' : 'Kiasi cha chini' }}: TZS {{ number_format($campaign->effectiveMinimumPledgeAmount()) }}</p>
        @endif
        @if($campaign->suggestedPledgeAmounts())
            <div class="presets">
                @foreach($campaign->suggestedPledgeAmounts() as $amount)
                    <button class="preset" type="button" data-amount="{{ $amount }}" aria-pressed="false">{{ number_format($amount) }}</button>
                @endforeach
            </div>
        @endif
        <button class="submit" type="submit">{{ $language === 'en' ? 'Submit Pledge' : 'Wasilisha Ahadi' }}</button>
    </form>
    <footer>Powered by eLive Card</footer>
</main>
<script>
    const amount = document.getElementById('amount');
    const presets = document.querySelectorAll('.preset');
    function sync(){presets.forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.amount===amount.value)));}
    presets.forEach(button=>button.addEventListener('click',()=>{amount.value=button.dataset.amount;sync();}));
    amount.addEventListener('input',sync);sync();
</script>
</body>
</html>
