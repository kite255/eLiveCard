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
        button,.button{display:block;width:100%;padding:13px;background:var(--blue);color:white;text-align:center;font:600 16px system-ui;border:0;border-radius:9px;margin-top:15px;text-decoration:none;cursor:pointer}
        button:disabled{opacity:.65;cursor:wait} .secondary{background:#fff;color:var(--blue);border:1px solid var(--line)}.presets{display:flex;flex-wrap:wrap;gap:8px}.presets button{width:auto;background:#fff;border:1px solid var(--line);color:var(--blue);margin:0;padding:8px 12px}
        .presets{margin-bottom:9px}.presets button[aria-pressed="true"]{background:var(--blue);color:#fff;border-color:var(--blue)}
        .amount-field{display:flex;align-items:stretch;border:1px solid var(--line);border-radius:9px;overflow:hidden}.amount-field:focus-within{outline:3px solid var(--orange);outline-offset:2px}
        .amount-field .currency{display:grid;place-items:center;background:#f8fafc;color:var(--blue);font-weight:600;padding:0 13px;border-right:1px solid var(--line)}
        .amount-field input{border:0;border-radius:0;min-width:0;flex:1}.amount-field input:focus-visible{outline:none}
        .notice{padding:12px;background:#f8fafc;border-radius:9px;white-space:pre-wrap;overflow-wrap:anywhere}.error{color:#b91c1c}.success{color:#15803d}a{color:var(--blue)}:focus-visible{outline:3px solid var(--orange);outline-offset:2px}
        .form-alert{display:flex;align-items:flex-start;gap:12px;margin:18px 0 22px;padding:15px 16px;background:#fff7ed;border:1px solid #fed7aa;border-radius:12px;color:#78350f}
        .form-alert-icon{display:grid;place-items:center;flex:0 0 32px;height:32px;border-radius:50%;background:#ffedd5;color:#9a3412;font-size:19px;font-weight:700;line-height:1}
        .form-alert-content{min-width:0;flex:1;overflow-wrap:anywhere}.form-alert-title{display:block;color:#78350f;font-size:15px;line-height:1.4;margin:0 0 4px}.form-alert-message{font-size:14px;line-height:1.55;margin:0}.form-alert-list{font-size:14px;line-height:1.55;margin:0;padding-left:18px}
        .receipt{text-align:center;padding:10px 0 4px}.receipt h2{font-size:27px;margin:12px 0 8px}.receipt p{margin:10px 0;overflow-wrap:anywhere}
        .receipt-check{display:grid;place-items:center;width:58px;height:58px;border-radius:50%;background:#eaf7ee;color:#15803d;font-size:32px;font-weight:700;margin:0 auto}
        .receipt-amount{padding:18px 12px;background:#f8fafc;border:1px solid #e2e8f0;border-radius:12px;margin:18px 0}
        .receipt-amount strong{display:block;color:var(--blue);font-size:clamp(23px,6vw,32px);overflow-wrap:anywhere}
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
        @if($campaign->deadline)<p>{{ $language === 'en' ? 'Planned pledge deadline' : 'Mwisho uliopangwa wa kuwasilisha ahadi' }}: {{ $language === 'en' ? $campaign->deadline->format('j F Y') : $campaign->deadline->copy()->locale('sw')->translatedFormat('j F Y') }}</p>@endif
    </header>
    <div class="body">
        <div class="language"><a href="{{ route('contribution.public.show', ['token'=>$token,'lang'=>$language==='en'?'sw':'en']) }}">{{ $language==='en'?'Kiswahili':'English' }}</a></div>
        @if($errors->any())
            <div role="alert" class="form-alert">
                <span class="form-alert-icon" aria-hidden="true">!</span>
                <div class="form-alert-content">
                    <strong class="form-alert-title">{{ !$pending && !$success ? ($language==='en'?'Pledge not submitted':'Ahadi haijawasilishwa') : ($language==='en'?'Action not completed':'Hatua haijakamilika') }}</strong>
                    @if(count($errors->all()) === 1)
                        <p class="form-alert-message">{{ $errors->first() }}</p>
                    @else
                        <ul class="form-alert-list">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    @endif
                </div>
            </div>
        @endif
        @if($success)
            <section class="receipt" aria-labelledby="receipt-title">
                <div class="receipt-check" aria-hidden="true">✓</div>
                <h2 id="receipt-title" class="success">{{ $language==='en'?'Thank you!':'Asante sana!' }}</h2>
                @if(!empty($success['name']))
                    <p><strong>{{ $success['name'] }}</strong></p>
                @endif
                <p>{{ $success['kind']==='payment' ? ($language==='en'?'Your previously reported payment awaits review.':'Taarifa ya malipo uliyowasilisha inasubiri uhakiki.') : ($language==='en'?'Your pledge has been received successfully.':'Ahadi yako ya mchango imepokelewa kwa mafanikio.') }}</p>
                @if($success['kind']==='pledge' && isset($success['amount']))
                    <div class="receipt-amount">
                        <span class="muted">{{ $language==='en'?'Your pledged amount':'Kiasi ulichoahidi' }}</span>
                        <strong>TZS {{ number_format($success['amount']) }}</strong>
                    </div>
                @endif
                <p class="muted">{{ $language==='en'?'We sincerely appreciate your generosity and support.':'Tunathamini sana moyo wako wa kujitoa na ushirikiano wako.' }}</p>
                @if($success['acknowledged'] ?? false)
                    <p class="success">{{ $language==='en'?'Your private link was also submitted by SMS.':'Kiungo chako binafsi kimetumwa pia kwa SMS.' }}</p>
                @endif
                @if(!empty($success['url']))
                    <p class="muted">{{ $language==='en'?'Save your private link to manage your pledge. Do not share it.':'Hifadhi kiungo chako binafsi. Usimpe mtu mwingine.' }}</p>
                    <a class="button secondary" href="{{ $success['url'] }}">{{ $language==='en'?'Open my private pledge page':'Fungua ukurasa wangu binafsi' }}</a>
                @endif
                <form method="POST" action="{{ route('contribution.public.restart', ['token'=>$token]) }}">
                    @csrf <input type="hidden" name="lang" value="{{ $language }}"><input type="hidden" name="new_submission" value="1">
                    <button type="submit">{{ $language==='en'?'Done':'Nimemaliza' }}</button>
                </form>
            </section>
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
            <h2>{{ $language==='en'?'Make a pledge':'Weka ahadi ya mchango' }}</h2>
            @if(blank($campaign->description))
                <p class="muted">{{ $language==='en'?'You are warmly invited to support this campaign by making a pledge.':'Tunakualika kwa heshima kushiriki nasi kwa kutoa ahadi ya mchango.' }}</p>
            @endif
            <form method="POST" action="{{ route('contribution.public.start', ['token'=>$token]) }}">
                <input type="hidden" name="kind" value="pledge">
                @csrf <input type="hidden" name="lang" value="{{ $language }}">
                <label for="name">{{ $language==='en'?'Full name':'Jina kamili' }}</label>
                <input id="name" name="name" maxlength="255" autocomplete="name" required value="{{ is_string(old('name')) ? old('name') : '' }}" placeholder="{{ $language==='en'?'Enter your full name':'Andika jina lako kamili' }}">
                <label for="phone">{{ $language==='en'?'Mobile number':'Namba ya simu' }}</label>
                <input id="phone" type="tel" name="phone" maxlength="32" inputmode="tel" autocomplete="tel-national" required value="{{ is_string(old('phone')) ? old('phone') : '' }}" placeholder="0712345678" aria-describedby="phone-help" @if($errors->has('phone')) aria-invalid="true" @endif>
                <p id="phone-help" class="muted" style="margin:5px 0 0" aria-live="polite"
                    data-invalid="{{ $language==='en'?'Enter a valid Tanzanian mobile number, e.g. 0712345678 or 0612345678.':'Weka namba sahihi ya simu ya Tanzania, mfano 0712345678 au 0612345678.' }}">{{ $language==='en'?'Example: 0712345678 or 0612345678.':'Mfano: 0712345678 au 0612345678.' }}</p>
                <label for="amount">{{ $language==='en'?'Pledge amount':'Kiasi cha ahadi' }}</label>
                @if($campaign->suggestedPledgeAmounts() !== [])
                    <div class="presets" aria-label="{{ $language==='en'?'Suggested amounts':'Viwango vilivyopendekezwa' }}">
                        @foreach($campaign->suggestedPledgeAmounts() as $preset)
                            <button type="button" data-amount="{{ $preset }}" aria-pressed="false">{{ number_format($preset) }}</button>
                        @endforeach
                    </div>
                @endif
                <div class="amount-field">
                    <span class="currency" aria-hidden="true">TZS</span>
                    <input type="text" id="amount" name="amount" inputmode="numeric" autocomplete="off" required
                        aria-label="{{ $language==='en'?'Pledge amount in TZS':'Kiasi cha ahadi (TZS)' }}"
                        placeholder="{{ $language==='en'?'Enter amount':'Andika kiasi' }}"
                        data-min="{{ $campaign->effectiveMinimumPledgeAmount() }}" data-max="{{ \App\Models\ContributionCampaign::MAX_PLEDGE_AMOUNT }}"
                        data-invalid="{{ $language==='en'?'Enter a valid whole amount within the allowed range.':'Weka kiasi halali cha shilingi nzima kinachokubalika.' }}"
                        value="{{ is_scalar(old('amount')) ? old('amount') : '' }}">
                </div>
                <p class="muted">{{ $language==='en'?'No payment is required now.':'Hakuna malipo yanayohitajika kwa sasa.' }}</p>
                @if($campaign->require_public_otp)
                    <p class="muted">{{ $language==='en'?'An SMS verification code is required.':'Utathibitisha namba yako ya simu kwa SMS.' }}</p>
                @endif
                <button type="submit" data-loading-label="{{ $campaign->require_public_otp ? ($language==='en'?'Sending code…':'Inatuma msimbo…') : ($language==='en'?'Submitting…':'Inawasilisha…') }}">{{ $campaign->require_public_otp ? ($language==='en'?'Get verification code':'Pata msimbo wa uthibitisho') : ($language==='en'?'Submit my pledge':'Wasilisha ahadi yangu') }}</button>
                <p class="muted">{{ $language==='en'?'Your details are shared only with authorized campaign staff.':'Taarifa zako zitaonekana kwa wasimamizi wenye ruhusa pekee.' }}</p>
            </form>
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
    // Validate local or pasted international numbers; the server independently normalizes and validates.
    const phone = document.getElementById('phone');
    const phoneHelp = document.getElementById('phone-help');
    if (phone && phoneHelp) {
        const hint = phoneHelp.textContent.trim();
        const check = (showError = false) => {
            const raw = phone.value.trim();
            const digits = raw.replace(/[^0-9]/g, '');
            const international = raw.startsWith('+') || digits.startsWith('00');
            const normalized = !raw.startsWith('+') && digits.startsWith('00') ? digits.slice(2) : digits;
            const valid = raw === '' || (/^\+?[0-9\s().-]+$/.test(raw) && (
                international ? /^255[67][0-9]{8}$/.test(normalized)
                    : /^(?:0?[67][0-9]{8}|255[67][0-9]{8})$/.test(normalized)
            ));
            phone.setCustomValidity(valid ? '' : phoneHelp.dataset.invalid);
            if (showError || valid) {
                phoneHelp.textContent = valid ? hint : phoneHelp.dataset.invalid;
                phoneHelp.classList.toggle('error', !valid);
                if (valid) phone.removeAttribute('aria-invalid');
                else phone.setAttribute('aria-invalid', 'true');
            }
        };
        phone.addEventListener('input', () => check(phone.getAttribute('aria-invalid') === 'true'));
        phone.addEventListener('blur', () => check(true));
        phone.addEventListener('invalid', () => check(true));
        check(phone.getAttribute('aria-invalid') === 'true');
    }
    const amount = document.getElementById('amount');
    if (amount) {
        const presets = document.querySelectorAll('[data-amount]');
        const digitsOnly = value => /^[0-9]+$/.test(value) || /^[1-9][0-9]{0,2}(?:,[0-9]{3})+$/.test(value) ? value.replace(/,/g, '') : null;
        const format = value => value.replace(/\B(?=(\d{3})+(?!\d))/g, ',');
        const refresh = () => {
            const digits = digitsOnly(amount.value.trim());
            const valid = digits !== null && Number(digits) >= Number(amount.dataset.min) && Number(digits) <= Number(amount.dataset.max);
            amount.setCustomValidity(amount.value.trim() === '' || valid ? '' : amount.dataset.invalid);
            presets.forEach(button => button.setAttribute('aria-pressed', String(valid && Number(digits) === Number(button.dataset.amount))));
        };
        const group = () => {
            const digits = digitsOnly(amount.value.trim());
            if (digits !== null && Number(digits) >= Number(amount.dataset.min) && Number(digits) <= Number(amount.dataset.max)) {
                amount.value = format(String(Number(digits)));
            }
            refresh();
        };
        amount.addEventListener('focus', () => {
            const digits = digitsOnly(amount.value.trim());
            if (digits !== null) amount.value = digits;
        });
        amount.addEventListener('input', refresh);
        amount.addEventListener('blur', group);
        presets.forEach(button => button.addEventListener('click', () => { amount.value = format(button.dataset.amount); refresh(); }));
        group();
    }
</script>
</body>
</html>
