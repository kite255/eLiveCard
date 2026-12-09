<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow, noarchive">
    <meta name="referrer" content="no-referrer">
    <meta name="color-scheme" content="light dark">
    <title>{{ $errorTitle }} | eLive Card</title>
    <link rel="icon" href="/favicon.ico">
    <style>
        :root { color-scheme:light; --blue:#213B73; --orange:#FD9618; --ink:#111827; --muted:#475569; --bg:#F8FAFC; --surface:#FFF; --line:#E2E8F0; --heading:#213B73; }
        * { box-sizing:border-box; }
        body { margin:0; min-height:100vh; display:flex; flex-direction:column; font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; color:var(--ink); background:var(--bg); }
        .shell { width:min(1120px,100%); margin-inline:auto; padding-inline:32px; }
        header { background:var(--surface); border-bottom:1px solid var(--line); }
        .header-inner { min-height:86px; display:flex; align-items:center; justify-content:space-between; gap:20px; }
        .brand { display:inline-flex; align-items:center; padding:8px 0; max-width:100%; }
        .brand img { display:block; width:210px; max-width:100%; height:auto; object-fit:contain; }
        .support { color:var(--heading); font-size:13px; font-weight:650; text-decoration:none; white-space:nowrap; }
        .support:hover { text-decoration:underline; }
        main { flex:1; display:grid; align-items:center; padding-block:54px; }
        .panel { display:grid; grid-template-columns:minmax(0,1fr) minmax(0, .76fr); overflow:hidden; border:1px solid var(--line); border-radius:18px; background:var(--surface); box-shadow:0 18px 60px rgba(33,59,115,.07); }
        .content { padding:clamp(32px,5vw,70px); align-self:center; }
        .code { display:flex; align-items:center; gap:9px; font-size:12px; font-weight:750; letter-spacing:.15em; text-transform:uppercase; color:var(--muted); margin:0 0 22px; }
        .code::before { content:""; width:24px; height:3px; background:var(--orange); border-radius:2px; }
        h1 { color:var(--heading); font-size:clamp(30px,4vw,48px); line-height:1.12; letter-spacing:-.045em; margin:0; font-weight:750; overflow-wrap:anywhere; }
        .message { margin:20px 0 0; max-width:450px; font-size:16px; line-height:1.75; color:var(--muted); }
        .actions { display:flex; flex-wrap:wrap; gap:12px; margin-top:34px; }
        .button { display:inline-flex; align-items:center; justify-content:center; min-height:46px; padding:11px 20px; border-radius:8px; font-size:14px; font-weight:650; text-decoration:none; border:1px solid var(--line); color:var(--heading); }
        .primary { background:var(--blue); color:#FFF; border-color:var(--blue); }
        .primary:hover { background:#192F60; }
        .secondary:hover { text-decoration:underline; }
        a:focus-visible { outline:3px solid var(--orange); outline-offset:4px; }
        .visual { position:relative; min-height:370px; overflow:hidden; background:#213B73; color:#FFF; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:34px 24px; isolation:isolate; }
        .visual::before,.visual::after { content:""; position:absolute; z-index:-1; pointer-events:none; border:1px solid rgba(255,255,255,.15); border-radius:50%; width:410px; height:410px; }
        .visual::before { top:-220px; right:-180px; box-shadow:0 0 0 38px rgba(255,255,255,.035),0 0 0 76px rgba(255,255,255,.025); }
        .visual::after { bottom:-295px; left:-140px; box-shadow:0 0 0 38px rgba(255,255,255,.035); }
        .visual-number { font-size:clamp(76px,10vw,130px); font-weight:750; letter-spacing:-.065em; font-variant-numeric:tabular-nums; line-height:1; margin:10px 0 0; color:#FFF; }
        .symbol { display:grid; place-items:center; width:54px; height:54px; background:rgba(255,255,255,.10); border:1px solid rgba(255,255,255,.2); border-radius:14px; color:#FD9618; }
        .symbol svg { width:29px; height:29px; }
        .visual-rule { width:34px; height:3px; background:var(--orange); margin-top:24px; border-radius:2px; }
        .visual-label { margin:13px 0 0; font-size:11px; color:#DCE5FA; letter-spacing:.16em; text-transform:uppercase; font-weight:650; text-align:center; }
        footer { border-top:1px solid var(--line); background:var(--surface); }
        .footer-inner { display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px; padding-block:22px; font-size:12px; color:var(--muted); }
        footer a { color:inherit; text-underline-offset:3px; }
        @media(max-width:760px) {
            .shell { padding-inline:20px; }
            .header-inner { min-height:72px; }
            .brand img { width:175px; }
            main { padding-block:28px; }
            .panel { grid-template-columns:1fr; }
            .visual { grid-row:1; min-height:180px; padding:22px; flex-direction:row; gap:20px; }
            .visual-number { font-size:72px; margin:0; }
            .visual-rule,.visual-label { display:none; }
            .content { padding:32px 24px; }
            h1 { font-size:32px; }
            .message { font-size:15px; }
            .footer-inner { justify-content:center; text-align:center; }
        }
        @media(max-width:420px) { .actions { flex-direction:column; } .button { width:100%; } .brand img { width:150px; } }
        @media(prefers-color-scheme:dark) {
            :root { color-scheme:dark; --ink:#F1F5F9; --muted:#CBD5E1; --bg:#0B1220; --surface:#111827; --line:#334155; --heading:#E2E8F0; }
            .brand { background:#FFF; padding:9px 12px; border-radius:7px; }
            .primary { border-color:#7391D0; }
        }
    </style>
</head>
<body>
<header>
    <div class="shell header-inner">
        <a class="brand" href="/" aria-label="eLive Card home"><img src="/images/elive-card-logo.png" alt="eLive Card" decoding="async"></a>
        <a class="support" href="/contact">Help &amp; support</a>
    </div>
</header>
<main class="shell">
    <section class="panel" aria-labelledby="error-title">
        <div class="content">
            <p class="code">Error {{ $errorCode }}</p>
            <h1 id="error-title">{{ $errorTitle }}</h1>
            <p class="message">{{ $errorMessage }}</p>
        <nav class="actions" aria-label="Recovery options">
            @if (in_array($errorCode, ['401', '419'], true) && request()->is('admin', 'admin/*'))
                <a class="button primary" href="/admin/login">Sign in</a>
                <a class="button secondary" href="/">Home</a>
            @elseif (request()->is('admin', 'admin/*') && ! str_starts_with($errorCode, '5'))
                <a class="button primary" href="/admin">Return to Dashboard</a>
                <a class="button secondary" href="/">Home</a>
            @else
                <a class="button primary" href="/">Return to Home</a>
                <a class="button secondary" href="/contact">Contact Support</a>
            @endif
        </nav>
        </div>
        <div class="visual" aria-hidden="true">
            <div class="symbol">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                    @switch($errorIcon)
                        @case('lock')
                            <rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3m-4 4v3"/>
                            @break
                        @case('search')
                            <circle cx="10.5" cy="10.5" r="6.5"/><path d="m16 16 5 5m-12-12h3"/>
                            @break
                        @case('clock')
                            <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
                            @break
                        @default
                            <path d="M10.3 4.5 2.8 18a1.5 1.5 0 0 0 1.3 2.2h15.8a1.5 1.5 0 0 0 1.3-2.2L13.3 4.5a1.7 1.7 0 0 0-3 0Z"/><path d="M12 9v4m0 3h.01"/>
                    @endswitch
                </svg>
            </div>
            <div class="visual-number">{{ $errorCode }}</div>
            <div class="visual-rule"></div>
            <p class="visual-label">eLive Card</p>
        </div>
    </section>
</main>
<footer>
    <div class="shell footer-inner">
        <span>Secure digital invitations and event check-in</span>
        <a href="https://www.elive.co.tz" rel="noreferrer">Elive Company Limited</a>
    </div>
</footer>
</body>
</html>
