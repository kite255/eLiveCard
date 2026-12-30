<!doctype html>
<html lang="{{ $language }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <meta name="referrer" content="no-referrer">
    <title>eLive Card</title>
    <style>
        body{margin:0;padding:24px 12px;background:#f8fafc;color:#111827;font:16px/1.5 system-ui,sans-serif}
        main{max-width:480px;margin:40px auto;background:white;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden}
        header{background:#213b73;padding:24px;text-align:center}header img{width:180px;max-width:75%;height:auto}
        section{padding:24px;text-align:center}h1{font-size:22px}
    </style>
</head>
<body><main>
    <header><img src="{{ asset('images/elive-cardw-logo.png') }}" alt="eLive Card"></header>
    <section>
        <h1>{{ $language === 'en' ? 'Please try again later' : 'Tafadhali jaribu tena baadaye' }}</h1>
        <p>{{ $limited ? ($language === 'en' ? 'Too many requests. Wait a minute before reopening your contribution link.' : 'Maombi ni mengi. Subiri dakika moja kabla ya kufungua tena kiungo cha mchango.') : ($language === 'en' ? 'Verification is temporarily unavailable. Please reopen your contribution link shortly.' : 'Samahani, huduma ya uthibitisho haipatikani kwa sasa. Tafadhali fungua tena kiungo cha mchango baada ya muda mfupi.') }}</p>
    </section>
</main></body></html>
