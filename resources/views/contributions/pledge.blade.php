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
        :root{color-scheme:light;--blue:#213b73;--orange:#fd9618;--text:#111827;--muted:#64748b;--line:#cbd5e1;--green:#15803d;--green-bg:#ecfdf3}
        body{background:#f8fafc;color:var(--text);font:16px/1.5 system-ui,sans-serif;margin:0;padding:24px 12px}
        main{max-width:540px;margin:auto;background:#fff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;box-shadow:0 8px 32px #213b7310}
        header{background:var(--blue);color:white;padding:24px;text-align:center}
        header img{display:block;width:180px;max-width:75%;height:auto;margin:0 auto 18px;object-fit:contain}
        h1{font-size:24px;line-height:1.25;margin:15px 0 6px;overflow-wrap:anywhere}
        header p{margin:8px 0;white-space:pre-wrap;overflow-wrap:anywhere}
        .body{padding:22px}.language{text-align:right;font-size:14px}.muted{font-size:14px;color:var(--muted)}a{color:var(--blue)}
        h2{font-size:24px;line-height:1.3;margin:20px 0 15px;overflow-wrap:anywhere}
        .greeting{margin-bottom:18px}.greeting p{margin:8px 0;overflow-wrap:anywhere}
        .notice{padding:12px;border-radius:9px;margin:0 0 18px;font-size:14px}
        .notice-success{background:var(--green-bg);color:var(--green);border:1px solid #bbf7d0;font-weight:600;display:flex;gap:9px;align-items:flex-start}
        .notice-success svg{width:20px;height:20px;flex-shrink:0;margin-top:1px}
        .notice-info{background:#f8fafc;border:1px solid #e2e8f0;color:var(--muted)}
        .summary{background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;padding:18px;margin:0 0 20px;text-align:center}
        .summary dl{margin:0}.summary dt{font-size:14px;color:var(--muted);margin-bottom:3px}
        .summary dd{margin:0;font-variant-numeric:tabular-nums;font-weight:700;overflow-wrap:anywhere}
        .main-value{color:var(--blue);font-size:clamp(23px,6vw,32px)}
        .summary .stats{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:12px;border-top:1px solid var(--line);padding-top:13px;margin-top:14px}
        .stats dd{font-size:clamp(15px,4vw,20px);color:var(--blue)}.stats .paid{color:var(--green)}
        .progress-label{display:flex;justify-content:space-between;align-items:baseline;gap:10px;margin:17px 0 6px;color:var(--muted);font-size:13px}
        progress{display:block;width:100%;height:8px;appearance:none;border:0;border-radius:99px;overflow:hidden;background:#dce3ec;color:var(--green)}
        progress::-webkit-progress-bar{background:#dce3ec;border-radius:99px}
        progress::-webkit-progress-value{background:var(--green);border-radius:99px}
        progress::-moz-progress-bar{background:var(--green);border-radius:99px}
        label{font-weight:600;display:block;margin:13px 0 5px}
        input:not([type=radio]){font:inherit;padding:12px;border:1px solid var(--line);border-radius:9px;width:100%;background:#fff;color:var(--text)}
        .amount-field{display:flex;align-items:stretch;border:1px solid var(--line);border-radius:9px;overflow:hidden}
        .amount-field:focus-within{outline:3px solid var(--orange);outline-offset:2px}
        .amount-field .currency{display:grid;place-items:center;background:#f8fafc;color:var(--blue);font-weight:600;padding:0 13px;border-right:1px solid var(--line)}
        .amount-field input{border:0;border-radius:0;min-width:0;flex:1}.amount-field input:focus-visible{outline:none}
        input::placeholder{color:#64748b}.hint{font-size:14px;color:var(--muted);margin:8px 0 0}
        button{display:block;width:100%;padding:13px;background:var(--blue);color:white;text-align:center;font:600 16px system-ui;border:0;border-radius:9px;margin-top:15px;cursor:pointer}
        button:disabled{opacity:.65;cursor:wait}
        .presets{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:9px}
        .presets button{width:auto;background:#fff;border:1px solid var(--line);color:var(--blue);margin:0;padding:8px 12px;overflow-wrap:anywhere}
        .presets button[aria-pressed=true]{background:var(--blue);color:#fff;border-color:var(--blue)}
        .error{color:#b91c1c;font-size:14px;margin:8px 0}
        footer{text-align:center;color:var(--muted);font-size:13px;margin-top:18px}
        :focus-visible{outline:3px solid var(--orange);outline-offset:2px}
        @media(max-width:360px){.body,header{padding-left:16px;padding-right:16px}.summary{padding:12px}.stats{gap:8px}}
    </style>
</head>
<body>
<main>
    <header>
        <img src="{{ asset('images/elive-cardw-logo.png') }}" alt="eLive Card">
        <h1>{{ $campaign->name }}</h1>
        @if($campaign->deadline)
            <p>{{ $en ? 'Planned pledge deadline' : 'Mwisho uliopangwa wa kuwasilisha ahadi' }}: {{ $en ? $campaign->deadline->format('j F Y') : $campaign->deadline->copy()->locale('sw')->translatedFormat('j F Y') }}</p>
        @else
            <p>{{ $en ? 'Contribution Pledge' : 'Ahadi ya Mchango' }}</p>
        @endif
    </header>
    <div class="body">
        <div class="language"><a href="{{ route('contribution.pledge.show', ['token'=>$token,'lang'=>$en?'sw':'en']) }}" lang="{{ $en ? 'sw' : 'en' }}">{{ $en ? 'Kiswahili' : 'English' }}</a></div>
        <h2>{{ $hasPledge ? ($en ? 'Your contribution pledge' : 'Ahadi yako ya mchango') : ($en ? 'Make a pledge' : 'Weka ahadi ya mchango') }}</h2>
        <div class="greeting">
            <p><strong>{{ $en ? 'Dear' : 'Ndugu' }} {{ $recipient->name }},</strong></p>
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
            <label for="amount">{{ $en ? 'Pledged amount (TZS)' : 'Kiasi cha ahadi (TZS)' }} *</label>
            @if($campaign->suggestedPledgeAmounts())
                <div class="presets" aria-label="{{ $en ? 'Suggested amounts' : 'Viwango vilivyopendekezwa' }}">
                    @foreach($campaign->suggestedPledgeAmounts() as $amount)
                        <button class="preset" type="button" data-amount="{{ $amount }}" aria-pressed="false">{{ number_format($amount) }}</button>
                    @endforeach
                </div>
            @endif
            <div class="amount-field">
                <span class="currency" aria-hidden="true">TZS</span>
                <input id="amount" type="number" inputmode="numeric" name="amount" min="{{ $campaign->effectiveMinimumPledgeAmount() }}" max="{{ \App\Models\ContributionCampaign::MAX_PLEDGE_AMOUNT }}" step="1" required value="{{ is_scalar($amountValue) ? $amountValue : '' }}" placeholder="{{ $en ? 'Enter amount' : 'Weka kiasi' }}" @error('amount') aria-invalid="true" aria-describedby="amount-error" @enderror>
            </div>
            @error('amount')<p id="amount-error" class="error" role="alert">{{ $message }}</p>@enderror
            @error('revision')<p class="error" role="alert">{{ $message }}</p>@enderror
            @if($campaign->minimum_pledge_enabled)
                <p class="hint">{{ $en ? 'Minimum pledge' : 'Kiasi cha chini' }}: TZS {{ number_format($campaign->effectiveMinimumPledgeAmount()) }}</p>
            @endif
            <p class="hint">{{ $en ? 'No payment is required to submit this pledge.' : 'Hakuna malipo yanayohitajika ili kuwasilisha ahadi hii.' }}</p>
            <button id="submit-pledge" type="submit" data-loading-label="{{ $en ? 'Submitting…' : 'Inawasilisha…' }}">{{ $hasPledge ? ($en ? 'Update Pledge' : 'Badilisha Ahadi') : ($en ? 'Submit Pledge' : 'Wasilisha Ahadi') }}</button>
            <p class="muted">{{ $en ? 'Keep your private pledge link confidential.' : 'Hifadhi kiungo chako binafsi. Usimpe mtu mwingine.' }}</p>
        </form>
        <footer>eLive Card</footer>
    </div>
</main>
<script>
    const amount = document.getElementById('amount');
    const presets = document.querySelectorAll('.preset');
    function sync(){presets.forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.amount===amount.value)));}
    presets.forEach(button=>button.addEventListener('click',()=>{amount.value=button.dataset.amount;sync();}));
    amount.addEventListener('input',sync);sync();
    const form = document.getElementById('pledge-form');
    const submit = document.getElementById('submit-pledge');
    const label = submit.textContent;
    form.addEventListener('submit',event=>{
        if(submit.disabled){event.preventDefault();return;}
        submit.disabled=true;submit.textContent=submit.dataset.loadingLabel;form.setAttribute('aria-busy','true');
    });
    window.addEventListener('pageshow',()=>{submit.disabled=false;submit.textContent=label;form.removeAttribute('aria-busy');});
</script>
</body>
</html>
