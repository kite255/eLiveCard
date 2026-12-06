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
        :root { color-scheme:light; --blue:#213B73; --orange:#FD9618; --text:#111827; --muted:#475569; --bg:#F8FAFC; --surface:#FFFFFF; --border:#E2E8F0; --heading:#213B73; }
        * { box-sizing:border-box; }
        body { margin:0; min-height:100vh; font-family:system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; color:var(--text); background:var(--bg); }
        main { min-height:100vh; min-height:100dvh; display:grid; place-items:center; padding:24px 16px; }
        .panel { width:min(100%,530px); border:1px solid var(--border); border-top:3px solid var(--blue); border-radius:20px; background:var(--surface); padding:40px 36px 28px; text-align:center; box-shadow:0 16px 48px rgba(15,23,42,.07); }
        .brand { display:flex; justify-content:center; align-items:center; margin:0 auto; width:fit-content; max-width:100%; }
        .brand img { display:block; width:auto; height:54px; max-width:100%; object-fit:contain; }
        .brand { padding:8px 12px; background:#FFFFFF; border-radius:10px; }
        .symbol { margin:22px auto 18px; width:64px; height:64px; display:grid; place-items:center; border-radius:18px; background:#FFF7ED; color:#9A4C08; }
        .symbol svg { width:32px; height:32px; }
        .code { color:var(--muted); font-size:12px; font-weight:750; letter-spacing:.15em; text-transform:uppercase; margin:0 0 10px; }
        h1 { color:var(--heading); font-size:clamp(25px,5vw,35px); line-height:1.2; letter-spacing:-.035em; margin:0; overflow-wrap:anywhere; }
        .message { margin:16px auto 0; font-size:15px; line-height:1.7; max-width:390px; color:var(--muted); }
        .actions { display:flex; flex-wrap:wrap; justify-content:center; gap:10px; margin-top:28px; }
        .button { display:inline-flex; align-items:center; justify-content:center; min-height:46px; padding:10px 20px; border-radius:9px; font-weight:650; font-size:14px; text-decoration:none; border:1px solid var(--border); color:var(--heading); }
        .primary { background:var(--blue); color:white; border-color:var(--blue); }
        .primary:hover { background:#192F60; }
        .secondary:hover { text-decoration:underline; }
        a:focus-visible { outline:3px solid var(--orange); outline-offset:4px; }
        footer { border-top:1px solid var(--border); margin-top:30px; padding-top:20px; font-size:12px; line-height:1.6; color:var(--muted); }
        footer a { color:inherit; text-underline-offset:3px; }
        @media(max-width:480px) { .panel { padding:30px 20px 24px; border-radius:16px; } .brand img { height:46px; } .actions { flex-direction:column; } .button { width:100%; } }
        @media(prefers-color-scheme:dark) { :root { color-scheme:dark; --text:#F1F5F9; --muted:#CBD5E1; --bg:#0F172A; --surface:#111827; --border:#334155; --heading:#E2E8F0; } .symbol { background:#422C1D; color:#FDBA74; } .primary { border-color:#7391D0; } }
    </style>
</head>
<body>
<main>
    <section class="panel" aria-labelledby="error-title">
        <div class="brand"><img src="/images/elive-card-logo.png" alt="eLive Card" decoding="async"></div>
        <div class="symbol" aria-hidden="true">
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
        <footer>Secure digital invitations and event check-in<br><a href="https://www.elive.co.tz" rel="noreferrer">Elive Company Limited</a></footer>
    </section>
</main>
</body>
</html>
