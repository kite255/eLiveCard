@php
    $en = $language === 'en';
    $pledged = (int) ($recipient->latestPledge?->amount ?? 0);
    $paid = max(0, (int) $verifiedAmount);
    $cancelled = $recipient->latestPledge?->source === 'cancelled';
    $hasPledge = $pledged > 0 && ! $cancelled;
    $balance = max(0, $pledged - $paid);
    $progress = $hasPledge ? min(100, (int) floor($paid / $pledged * 100)) : 0;
    $amountValue = old('amount', $hasPledge ? $pledged : null);
@endphp
<!doctype html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title>{{ $en ? 'Contribution Pledge' : 'Ahadi ya Mchango' }} | eLive Card</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <style>
        *{box-sizing:border-box}
        :root{color-scheme:light;--blue:#213B73;--orange:#FD9618;--text:#111827;--muted:#53657a;--bg:#F8FAFC;--card:#fff;--line:#dce3ec;--soft:#f3f6fb;--green:#166534;--green-bg:#ecfdf3;--error:#b42318;--error-bg:#fef3f2}
        body{margin:0;min-height:100vh;background:var(--bg);color:var(--text);font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;line-height:1.55;font-size:15px}
        .page{width:min(100%,568px);margin:0 auto;padding:clamp(16px,5vw,40px) clamp(14px,4vw,24px)}
        .shell{background:var(--card);border:1px solid var(--line);border-radius:24px;overflow:hidden;box-shadow:0 16px 42px rgba(33,59,115,.07)}
        .brand{display:flex;justify-content:space-between;align-items:center;gap:12px;padding:18px 24px;border-top:4px solid var(--orange)}
        .logo{width:132px;height:43px;object-fit:contain;display:block}
        .lang{color:var(--blue);font-size:13px;font-weight:650;text-decoration:none;border:1px solid var(--line);border-radius:999px;padding:8px 13px;white-space:nowrap}
        .hero{background:var(--blue);color:white;padding:25px 24px 28px}
        .hero-label{font-size:13px;font-weight:600;color:#e0e8f7;margin:0 0 7px;display:flex;align-items:center;gap:8px}
        .hero-label::before{content:"";width:21px;height:3px;border-radius:3px;background:var(--orange);flex-shrink:0}
        h1{font-size:clamp(24px,5vw,31px);line-height:1.22;letter-spacing:-.035em;margin:0;overflow-wrap:anywhere}
        .content{padding:24px}
        h2{font-size:18px;letter-spacing:-.02em;line-height:1.4;margin:0 0 6px;overflow-wrap:anywhere}
        p{margin:0 0 14px}
        .muted{color:var(--muted)}
        .greeting{margin-bottom:20px}
        .greeting p{margin:0}
        .notice{padding:12px 14px;border-radius:12px;margin:0 0 18px;font-size:14px}
        .notice-success{background:var(--green-bg);color:var(--green);border:1px solid #bbf7d0;font-weight:600;display:flex;gap:9px;align-items:flex-start}
        .notice-success svg{width:20px;height:20px;flex-shrink:0;margin-top:1px}
        .notice-info{background:var(--soft);border:1px solid var(--line);color:var(--muted)}
        .summary{border:1px solid var(--line);border-radius:16px;padding:18px;margin:0 0 24px;background:var(--soft)}
        .summary dl{margin:0}
        .summary dt{font-size:13px;color:var(--muted);margin-bottom:3px}
        .summary dd{margin:0;font-variant-numeric:tabular-nums;font-weight:700;overflow-wrap:anywhere}
        .main-value{font-size:clamp(24px,5vw,32px);color:var(--blue);letter-spacing:-.04em}
        .summary .stats{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:14px;border-top:1px solid var(--line);padding-top:13px;margin-top:14px}
        .stats dd{font-size:clamp(15px,3.5vw,19px)}
        .paid{color:var(--green)}
        .progress-label{display:flex;justify-content:space-between;align-items:baseline;gap:10px;margin:17px 0 6px;color:var(--muted);font-size:12px}
        progress{display:block;width:100%;height:8px;appearance:none;border:0;border-radius:99px;overflow:hidden;background:#dce3ec;color:var(--green)}
        progress::-webkit-progress-bar{background:#dce3ec;border-radius:99px}
        progress::-webkit-progress-value{background:var(--green);border-radius:99px}
        progress::-moz-progress-bar{background:var(--green);border-radius:99px}
        .form-title{margin-bottom:16px}
        label{display:block;font-size:14px;font-weight:650;margin-bottom:8px}
        .amount-field{display:flex;align-items:center;border:1px solid #aebbc9;background:white;border-radius:12px;overflow:hidden}
        .amount-field:focus-within{outline:2px solid var(--orange);outline-offset:2px}
        .amount-field span{font-weight:750;color:var(--blue);padding:12px 14px;border-right:1px solid var(--line);font-size:14px}
        input,button{font:inherit}
        input[type=number]{min-width:0;width:100%;font-size:17px;border:0;padding:14px 12px;background:white;color:var(--text);outline:none;font-variant-numeric:tabular-nums}
        input::placeholder{color:#718096}
        .hint{font-size:13px;color:var(--muted);margin:8px 0 0}
        .presets{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:8px;margin-top:9px}
        .preset{min-height:44px;border-radius:10px;border:1px solid var(--line);background:white;color:var(--blue);font-size:clamp(12px,3vw,14px);padding:8px 4px;font-weight:650;cursor:pointer;overflow-wrap:anywhere}
        .preset[aria-pressed=true]{background:var(--blue);color:white;border-color:var(--blue)}
        .submit{margin-top:18px;width:100%;min-height:52px;display:flex;align-items:center;justify-content:center;gap:10px;border:0;background:var(--blue);color:white;border-radius:12px;padding:14px;font-weight:700;cursor:pointer}
        .submit:hover{background:#192f5d}
        .submit:disabled{opacity:.65;cursor:wait}
        .submit svg{width:18px;height:18px}
        .error{font-size:13px;margin:8px 0;color:var(--error);background:var(--error-bg);border-radius:8px;padding:9px 12px}
        footer{display:flex;justify-content:center;align-items:center;gap:6px;color:var(--muted);font-size:12px;text-align:center;margin:18px 0 0}
        footer svg{width:15px;height:15px}
        :focus-visible{outline:3px solid var(--orange);outline-offset:3px}
        @media(max-width:380px){.brand,.hero,.content{padding-left:17px;padding-right:17px}.summary{padding:14px}.stats{gap:10px}}
        @media(prefers-reduced-motion:no-preference){.submit,.preset,.lang{transition:background .15s ease,border-color .15s ease}}
    </style>
</head>
<body>
<main class="page">
    <article class="shell">
        <div class="brand">
            <img class="logo" src="{{ asset('images/elive-card-logo.png') }}" alt="eLive Card">
            <a class="lang" href="{{ route('contribution.pledge.show', ['token'=>$token,'lang'=>$en?'sw':'en']) }}" lang="{{ $en ? 'sw' : 'en' }}">{{ $en ? 'Kiswahili' : 'English' }}</a>
        </div>
        <header class="hero">
            <p class="hero-label">{{ $en ? 'Contribution Pledge' : 'Ahadi ya Mchango' }}</p>
            <h1>{{ $campaign->name }}</h1>
        </header>
        <div class="content">
            <div class="greeting">
                <h2>{{ $en ? 'Dear' : 'Ndugu' }} {{ $recipient->name }},</h2>
                <p class="muted">{{ $hasPledge ? ($en ? 'Thank you for your pledge. You can review or update it below.' : 'Asante kwa ahadi yako. Unaweza kuangalia au kubadilisha ahadi yako hapa chini.') : ($en ? 'Please enter the amount you pledge to contribute.' : 'Tafadhali weka kiasi unachoahidi kuchangia.') }}</p>
            </div>
            @if(session('pledge_saved'))
                <div class="notice notice-success" role="status">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                    <span>{{ $en ? 'Your pledge has been saved. Thank you.' : 'Ahadi yako imehifadhiwa. Asante.' }}</span>
                </div>
            @endif
            @if($cancelled)
                <p class="notice notice-info">{{ $en ? 'Your previous pledge was cancelled. You may submit a new pledge.' : 'Ahadi yako ya awali ilifutwa. Unaweza kuwasilisha ahadi mpya.' }}</p>
            @endif
            @if($hasPledge || $paid > 0)
                <section class="summary" aria-label="{{ $en ? 'Pledge summary' : 'Muhtasari wa ahadi' }}">
                    <dl>
                        <dt>{{ $en ? 'Current pledge' : 'Ahadi ya sasa' }}</dt>
                        <dd class="main-value">TZS {{ number_format($pledged) }}</dd>
                    </dl>
                    <dl class="stats">
                            <div>
                                <dt>{{ $en ? 'Verified contributions' : 'Michango iliyothibitishwa' }}</dt>
                                <dd class="paid">TZS {{ number_format($paid) }}</dd>
                            </div>
                            <div>
                                <dt>{{ $en ? 'Outstanding pledge' : 'Salio la ahadi' }}</dt>
                                <dd>TZS {{ number_format($balance) }}</dd>
                            </div>
                    </dl>
                    @if($hasPledge)
                        <div class="progress-label">
                            <span id="progress-label">{{ $en ? 'Pledge fulfilled' : 'Ahadi iliyokamilika' }}</span>
                            <strong>{{ $progress }}%</strong>
                        </div>
                        <progress aria-labelledby="progress-label" value="{{ $progress }}" max="100">{{ $progress }}%</progress>
                    @endif
                </section>
            @endif
            <form id="pledge-form" method="POST" action="{{ route('contribution.pledge.store', ['token'=>$token]) }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $recipient->latestPledge?->id ?? 0 }}">
                <input type="hidden" name="lang" value="{{ $language }}">
                <h2 class="form-title">{{ $hasPledge ? ($en ? 'Update your pledge' : 'Badilisha ahadi yako') : ($en ? 'Make a pledge' : 'Toa ahadi yako') }}</h2>
                <label for="amount">{{ $en ? 'Pledged amount (TZS)' : 'Kiasi cha ahadi (TZS)' }} *</label>
                <div class="amount-field">
                    <span aria-hidden="true">TZS</span>
                    <input id="amount" type="number" inputmode="numeric" name="amount" min="{{ $campaign->effectiveMinimumPledgeAmount() }}" max="{{ \App\Models\ContributionCampaign::MAX_PLEDGE_AMOUNT }}" step="1" required value="{{ is_scalar($amountValue) ? $amountValue : '' }}" placeholder="{{ $en ? 'Enter amount' : 'Weka kiasi' }}" @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror>
                </div>
                @error('amount')<p id="amount-error" class="error" role="alert">{{ $message }}</p>@enderror
                @error('revision')<p class="error" role="alert">{{ $message }}</p>@enderror
                @if($campaign->minimum_pledge_enabled)
                    <p class="hint">{{ $en ? 'Minimum pledge' : 'Kiasi cha chini' }}: TZS {{ number_format($campaign->effectiveMinimumPledgeAmount()) }}</p>
                @endif
                @if($campaign->suggestedPledgeAmounts())
                    <p class="hint">{{ $en ? 'Suggested amounts' : 'Kiasi kilichopendekezwa' }}</p>
                    <div class="presets">
                        @foreach($campaign->suggestedPledgeAmounts() as $amount)
                            <button class="preset" type="button" data-amount="{{ $amount }}" aria-pressed="false">{{ number_format($amount) }}</button>
                        @endforeach
                    </div>
                @endif
                <button id="submit-pledge" class="submit" type="submit">
                    <span>{{ $hasPledge ? ($en ? 'Update Pledge' : 'Badilisha Ahadi') : ($en ? 'Submit Pledge' : 'Wasilisha Ahadi') }}</span>
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14m-6-6 6 6-6 6"/></svg>
                </button>
            </form>
        </div>
    </article>
    <footer>
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
        {{ $en ? 'Private pledge page' : 'Ukurasa binafsi wa ahadi' }} · Powered by eLive Card
    </footer>
</main>
<script>
    const amount = document.getElementById('amount');
    const presets = document.querySelectorAll('.preset');
    function sync(){presets.forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.amount===amount.value)));}
    presets.forEach(button=>button.addEventListener('click',()=>{amount.value=button.dataset.amount;sync();}));
    amount.addEventListener('input',sync);sync();
    const form = document.getElementById('pledge-form');
    const submit = document.getElementById('submit-pledge');
    form.addEventListener('submit',()=>{submit.disabled=true;form.setAttribute('aria-busy','true');});
    window.addEventListener('pageshow',()=>{submit.disabled=false;form.removeAttribute('aria-busy');});
</script>
</body>
</html>
