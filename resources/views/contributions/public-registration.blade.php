<!doctype html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
    <title>{{ $campaign->name }} | eLive Card</title>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <style>
        *{box-sizing:border-box}:root{--blue:#213b73;--orange:#fd9618;--text:#111827;--muted:#64748b;--line:#cbd5e1}
        body{background:#f8fafc;color:var(--text);font:16px/1.5 system-ui,sans-serif;margin:0;padding:24px 12px}
        main{max-width:540px;margin:auto;background:#fff;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;box-shadow:0 8px 32px #213b7310}
        header{background:var(--blue);color:white;padding:24px;text-align:center}header img{display:block;width:180px;max-width:75%;height:auto;margin:0 auto 18px;object-fit:contain}
        h1{font-size:24px;line-height:1.25;margin:15px 0 6px}header p{margin:8px 0;white-space:pre-wrap;overflow-wrap:anywhere}
        .body{padding:22px}.language{text-align:right;font-size:14px}.muted{font-size:14px;color:var(--muted)}
        label{font-weight:600;display:block;margin:13px 0 5px}input:not([type=radio]),select{font:inherit;padding:12px;border:1px solid var(--line);border-radius:9px;width:100%;background:#fff}
        .choices{display:grid;gap:8px;margin:16px 0}.choice{display:flex;align-items:center;justify-content:space-between;gap:10px;border:1px solid var(--line);border-radius:10px;padding:12px;text-decoration:none;color:var(--text)}
        .choice[aria-current="page"]{border-color:var(--blue);background:#f1f5ff;box-shadow:inset 3px 0 var(--blue)}.choice strong,.choice small{display:block}.choice small{font-size:13px;color:var(--muted);margin-top:2px}.choice .arrow{color:var(--blue);font-size:20px}
        button,.button{display:block;width:100%;padding:13px;background:var(--blue);color:white;text-align:center;font:600 16px system-ui;border:0;border-radius:9px;margin-top:15px;text-decoration:none;cursor:pointer}
        button:disabled{opacity:.65;cursor:wait} .secondary{background:#fff;color:var(--blue);border:1px solid var(--line)}.presets{display:flex;flex-wrap:wrap;gap:8px}.presets button{width:auto;background:#fff;border:1px solid var(--line);color:var(--blue);margin:0;padding:8px 12px}
        .notice{padding:12px;background:#f8fafc;border-radius:9px;white-space:pre-wrap;overflow-wrap:anywhere}.error{color:#b91c1c}.success{color:#15803d}a{color:var(--blue)}:focus-visible{outline:3px solid var(--orange);outline-offset:2px}
        [hidden]{display:none!important}footer{text-align:center;color:var(--muted);font-size:13px;margin-top:18px}
    </style>
</head>
<body>
<main>
    <header>
        <img src="{{ asset('images/elive-cardw-logo.png') }}" alt="eLive Card">
        <h1>{{ $campaign->name }}</h1>
        @if($campaign->description)<p>{{ $campaign->description }}</p>@endif
        @if($campaign->show_public_target && $campaign->target_amount)<p>{{ $language === 'en' ? 'Campaign target' : 'Lengo la mchango' }}: <strong>TZS {{ number_format($campaign->target_amount) }}</strong></p>@endif
        @if($campaign->deadline)<p>{{ $language === 'en' ? 'Planned deadline' : 'Tarehe ya mwisho iliyopangwa' }}: {{ $campaign->deadline->format('d M Y') }}</p>@endif
    </header>
    <div class="body">
        <div class="language"><a href="{{ route('contribution.public.show', ['token'=>$token,'lang'=>$language==='en'?'sw':'en','intent'=>$intent]) }}">{{ $language==='en'?'Kiswahili':'English' }}</a></div>
        @if($errors->any())
            <div role="alert" class="error"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        @if($success)
            <h2 class="success">{{ $language==='en'?'Thank you!':'Asante!' }}</h2>
            <p>{{ $success['kind']==='payment' ? ($language==='en'?'Your payment claim awaits review. It is not yet verified.':'Taarifa ya malipo imepokelewa na inasubiri uthibitisho.') : ($language==='en'?'Your pledge has been saved.':'Ahadi yako imehifadhiwa.') }}</p>
            @if($success['acknowledged'] ?? false)
                <p class="success">{{ $language==='en'?'Your private link was also submitted by SMS.':'Kiungo chako binafsi kimetumwa pia kwa SMS.' }}</p>
            @endif
            @if(!empty($success['url']))
                <p class="muted">{{ $language==='en'?'Save your private link to manage your pledge. Do not share it.':'Hifadhi kiungo chako binafsi. Usimpe mtu mwingine.' }}</p>
                <a class="button" href="{{ $success['url'] }}">{{ $language==='en'?'Open my private pledge page':'Fungua ukurasa wangu binafsi' }}</a>
            @elseif($optionalVerification)
                <p class="muted">{{ $language==='en'?'Your submission is complete. Phone verification is optional if you want to open your private contribution record now.':'Umekamilisha kuwasilisha mchango wako. Unaweza kuthibitisha simu yako ukitaka kufungua taarifa zako binafsi za mchango.' }}</p>
                <form method="POST" action="{{ route('contribution.public.verify-phone', ['token'=>$token]) }}">
                    @csrf <input type="hidden" name="lang" value="{{ $language }}">
                    <button type="submit" data-loading-label="{{ $language==='en'?'Sending code…':'Inatuma msimbo…' }}">{{ $language==='en'?'Verify phone (optional)':'Thibitisha simu (hiari)' }}</button>
                </form>
                <form method="POST" action="{{ route('contribution.public.restart', ['token'=>$token]) }}">
                    @csrf <input type="hidden" name="lang" value="{{ $language }}"><input type="hidden" name="new_submission" value="1">
                    <button class="secondary">{{ $language==='en'?'Done':'Nimemaliza' }}</button>
                </form>
            @endif
        @elseif($pending)
            <h2>{{ $language==='en'?'Verify your phone':'Thibitisha simu yako' }}</h2>
            <p>{{ $language==='en'?'Enter the six-digit SMS code within five minutes.':'Weka namba sita ulizotumiwa kwa SMS ndani ya dakika tano.' }}</p>
            <form method="POST" action="{{ route('contribution.public.verify', ['token'=>$token]) }}">
                @csrf <input type="hidden" name="lang" value="{{ $language }}">
                <label for="code">{{ $language==='en'?'Verification code':'Namba ya uthibitisho' }}</label>
                <input id="code" name="code" inputmode="numeric" autocomplete="one-time-code" maxlength="6" pattern="[0-9]{6}" required>
                <button type="submit" data-loading-label="{{ $language==='en'?'Verifying…':'Inathibitisha…' }}">{{ $language==='en'?'Verify and submit':'Thibitisha na wasilisha' }}</button>
            </form>
            <form method="POST" action="{{ route('contribution.public.restart', ['token'=>$token]) }}">
                @csrf <input type="hidden" name="lang" value="{{ $language }}">
                <button class="secondary">{{ $optionalVerification ? ($language==='en'?'Skip verification':'Ruka uthibitisho') : ($language==='en'?'Start again':'Anza upya') }}</button>
            </form>
        @else
            <h2>{{ $language==='en'?'Make a contribution':'Changia' }}</h2>
            <nav class="choices" aria-label="{{ $language==='en'?'Choose how to contribute':'Chagua jinsi ya kuchangia' }}">
                @foreach([
                    'pledge' => [$language==='en'?'Make a pledge':'Weka ahadi ya mchango', $language==='en'?'Promise an amount to contribute later.':'Ahidi kiasi utakachochangia baadaye.'],
                    'pay' => [$language==='en'?'Contribute now':'Toa mchango sasa', $language==='en'?'View the campaign’s payment instructions.':'Pata maelekezo ya jinsi ya kutoa mchango.'],
                    'payment' => [$language==='en'?'I have already paid':'Tayari nimetoa mchango', $language==='en'?'Submit your payment details for review.':'Wasilisha taarifa za malipo yako.'],
                ] as $choice => [$title, $description])
                    <a class="choice" href="{{ route('contribution.public.show', ['token'=>$token,'lang'=>$language,'intent'=>$choice]) }}" @if($intent===$choice) aria-current="page" @endif>
                        <span><strong>{{ $title }}</strong><small>{{ $description }}</small></span><span aria-hidden="true" class="arrow">›</span>
                    </a>
                @endforeach
            </nav>
            @if($intent === 'pay')
                <h3>{{ $language==='en'?'Payment instructions':'Maelekezo ya malipo' }}</h3>
                @if(filled($campaign->public_payment_instructions))
                    <div class="notice">{{ $campaign->public_payment_instructions }}</div>
                @else
                    <div class="notice">{{ $language==='en'?'Payment instructions are not available. Please contact the campaign organizer before sending money.':'Maelekezo ya malipo hayajawekwa. Tafadhali wasiliana na msimamizi wa kampeni kabla ya kutuma fedha.' }}</div>
                @endif
                <p class="muted">{{ $language==='en'?'No money is collected on this page. After paying using the organizer’s instructions, submit your payment details for review.':'Hakuna fedha zinazokatwa kupitia ukurasa huu. Baada ya kufuata maelekezo ya msimamizi na kulipa, wasilisha taarifa za malipo yako ili zihakikiwe.' }}</p>
                <a class="button" href="{{ route('contribution.public.show', ['token'=>$token,'lang'=>$language,'intent'=>'payment']) }}">{{ $language==='en'?'Report my payment':'Wasilisha taarifa za malipo' }}</a>
            @else
            @if($intent === 'payment' && filled($campaign->public_payment_instructions))
                <div class="notice"><strong>{{ $language==='en'?'Payment instructions':'Maelekezo ya malipo' }}</strong><p>{{ $campaign->public_payment_instructions }}</p></div>
            @endif
            <form method="POST" action="{{ route('contribution.public.start', ['token'=>$token]) }}">
                <input type="hidden" name="kind" value="{{ $intent }}">
                @csrf <input type="hidden" name="lang" value="{{ $language }}">
                <label for="name">{{ $language==='en'?'Full name':'Jina kamili' }}</label>
                <input id="name" name="name" maxlength="255" autocomplete="name" required value="{{ is_string(old('name')) ? old('name') : '' }}">
                <label for="phone">{{ $language==='en'?'Tanzanian mobile number':'Namba ya simu ya Tanzania' }}</label>
                <input id="phone" type="tel" name="phone" maxlength="32" autocomplete="tel" required value="{{ is_string(old('phone')) ? old('phone') : '' }}" placeholder="07XXXXXXXX">
                <label for="amount">{{ $language==='en'?'Amount (TZS)':'Kiasi (TZS)' }}</label>
                <div class="presets">
                    @foreach($campaign->suggestedPledgeAmounts() as $preset)
                        <button type="button" data-amount="{{ $preset }}">{{ number_format($preset) }}</button>
                    @endforeach
                </div>
                <input type="number" id="amount" name="amount" inputmode="numeric" min="1" max="{{ \App\Models\ContributionCampaign::MAX_PLEDGE_AMOUNT }}" step="1" required value="{{ is_scalar(old('amount')) ? old('amount') : '' }}">
                @if($intent === 'payment')
                <div id="payment-fields">
                    <label for="method">{{ $language==='en'?'Payment method':'Njia ya malipo' }}</label>
                    <select id="method" name="method">@foreach(\App\Models\ContributionPayment::methods() as $key=>$label)<option value="{{ $key }}" @selected(old('method')===$key)>{{ $label }}</option>@endforeach</select>
                    <label for="payment_date">{{ $language==='en'?'Payment date':'Tarehe ya malipo' }}</label>
                    <input type="date" id="payment_date" name="payment_date" max="{{ today()->toDateString() }}" value="{{ is_string(old('payment_date')) ? old('payment_date') : today()->toDateString() }}">
                    <label for="reference">{{ $language==='en'?'Transaction reference (if not cash)':'Namba ya muamala (isipokuwa taslimu)' }}</label>
                    <input id="reference" name="reference" maxlength="100" value="{{ is_string(old('reference')) ? old('reference') : '' }}">
                    <p class="muted">{{ $language==='en'?'Reported payments are reviewed by the campaign team; no money is collected on this page.':'Malipo yatathibitishwa na kamati. Hakuna fedha zinazokatwa kupitia ukurasa huu.' }}</p>
                </div>
                @endif
                <p class="muted">{{ $campaign->require_public_otp ? ($language==='en'?'Your details are shared only with authorized campaign staff. An SMS code is required.':'Taarifa zako zitaonekana kwa wasimamizi wenye ruhusa pekee. Utathibitisha simu kwa SMS.') : ($language==='en'?'Your details are shared only with authorized campaign staff. You can submit without SMS verification.':'Taarifa zako zitaonekana kwa wasimamizi wenye ruhusa pekee. Unaweza kuwasilisha bila uthibitisho wa SMS.') }}</p>
                <button type="submit" data-loading-label="{{ $campaign->require_public_otp ? ($language==='en'?'Sending code…':'Inatuma msimbo…') : ($language==='en'?'Submitting…':'Inawasilisha…') }}">{{ $campaign->require_public_otp ? ($language==='en'?'Get verification code':'Pata msimbo wa uthibitisho') : ($intent === 'payment' ? ($language==='en'?'Submit payment details':'Wasilisha taarifa za malipo') : ($language==='en'?'Submit contribution':'Wasilisha mchango')) }}</button>
            </form>
            @endif
        @endif
        <footer>eLive Card</footer>
    </div>
</main>
<script>
    document.querySelectorAll('button[data-loading-label]').forEach(button=>{
        const form=button.form, label=button.textContent;
        form.addEventListener('submit',event=>{
            if(button.disabled){event.preventDefault();return;}
            button.disabled=true;button.textContent=button.dataset.loadingLabel;form.setAttribute('aria-busy','true');
        });
        window.addEventListener('pageshow',()=>{button.disabled=false;button.textContent=label;form.removeAttribute('aria-busy');});
    });
    document.querySelectorAll('[data-amount]').forEach(el=>el.addEventListener('click',()=>{document.getElementById('amount').value=el.dataset.amount;}));
</script>
</body>
</html>
