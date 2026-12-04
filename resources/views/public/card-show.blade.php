@php
    $language = request()->query('lang') === 'sw' ? 'sw' : 'en';
    $sw = $language === 'sw';
    $eventTitle = $invitee->event?->title ?: ($sw ? 'Kadi ya mwaliko' : 'Invitation card');
    $backUrl = filled($invitee->short_code)
        ? route('invitee.page', ['shortCode' => $invitee->short_code, 'lang' => $language])
        : $invitee->private_invitation_url;
    $guestName = \App\Support\InvitationCoverPreview::guestDisplayName($invitee->name);
@endphp
<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="referrer" content="no-referrer">
    <title>{{ $eventTitle }} — {{ $sw ? 'Kadi ya mwaliko' : 'Invitation card' }}</title>
    <style>
        :root { color-scheme:light; --blue:#213B73; --muted:#64748B; --line:#E2E8F0; }
        * { box-sizing:border-box; }
        body { margin:0; font: 14px/1.45 system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif; background:#F8FAFC; color:#111827; }
        a { color:inherit; text-decoration:none; }
        button { font:inherit; cursor:pointer; }
        a:focus-visible,button:focus-visible { outline:2px solid #FD9618; outline-offset:3px; }
        .top { background:var(--blue); color:white; }
        .top-inner { max-width:640px; margin:auto; padding:8px 12px; display:flex; align-items:center; justify-content:space-between; gap:10px; }
        .logo { width:118px; height:auto; display:block; }
        .back,.languages a { display:inline-flex; align-items:center; justify-content:center; min-height:44px; min-width:44px; }
        .languages { display:flex; gap:2px; font-weight:600; font-size:12px; }
        .languages a[aria-current] { background:white; color:var(--blue); border-radius:20px; }
        main { max-width:600px; margin:auto; padding:14px 12px 12px; }
        .info { text-align:center; margin:0 0 12px; overflow-wrap:anywhere; }
        h1 { font-size:20px; line-height:1.3; margin:0; color:var(--blue); }
        .guest { font-size:14px; margin:4px 0; color:var(--muted); }
        .meta { display:flex; flex-wrap:wrap; justify-content:center; gap:6px 16px; color:var(--blue); font-weight:600; font-size:13px; }
        .meta span,.action { display:inline-flex; align-items:center; justify-content:center; gap:6px; }
        .card-preview { display:block; width:100%; border:0; padding:0; background:transparent; border-radius:12px; overflow:hidden; }
        .card-preview img { display:block; width:100%; height:auto; border-radius:12px; }
        .hint { text-align:center; color:var(--muted); margin:6px 0 10px; font-size:12px; }
        .actions { display:grid; grid-template-columns:minmax(0,1fr) minmax(0,1fr); gap:8px; }
        .action { min-height:48px; padding:9px; border-radius:10px; border:1px solid var(--line); background:white; color:var(--blue); font-weight:650; text-align:center; }
        .primary { background:var(--blue); color:white; border-color:var(--blue); }
        .serial { margin:12px 0 2px; text-align:center; font-size:12px; color:var(--muted); overflow-wrap:anywhere; }
        .note { margin:3px 0 0; text-align:center; color:var(--muted); font-size:12px; }
        footer { padding:14px 0; text-align:center; font-size:12px; color:var(--muted); }
        footer p { margin:2px 0; } footer strong { color:var(--blue); }
        dialog { border:0; padding:0; margin:0; width:100%; height:100%; max-width:none; max-height:none; background:#111827; color:white; }
        dialog::backdrop { background:#111827; }
        .viewer { height:100%; display:flex; flex-direction:column; }
        .viewer-bar { flex:none; display:flex; align-items:center; justify-content:space-between; padding:8px 14px; gap:10px; }
        .viewer-bar button { min-height:44px; min-width:44px; border:1px solid #64748B; border-radius:10px; background:#213B73; color:white; padding:8px 12px; }
        .viewer-image { flex:1; min-height:0; overflow:auto; display:flex; justify-content:center; align-items:center; padding:4px; }
        .viewer-image img { display:block; max-width:100%; max-height:100%; width:auto; height:auto; object-fit:contain; }
        @media(max-width:360px){ .actions { grid-template-columns:1fr; } }
    </style>
</head>
<body>
<header class="top">
    <div class="top-inner">
        <a class="back" href="{{ $backUrl }}" aria-label="{{ $sw ? 'Rudi kwenye mwaliko' : 'Back to invitation' }}">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><path d="m14 6-6 6 6 6M8 12h13"/></svg>
        </a>
        <img class="logo" src="{{ asset('images/elive-cardw-logo.png') }}" alt="eLive Card">
        <nav class="languages" aria-label="{{ $sw ? 'Lugha' : 'Language' }}">
            <a href="{{ request()->fullUrlWithQuery(['lang'=>'en']) }}" @if (!$sw) aria-current="page" @endif>EN</a>
            <a href="{{ request()->fullUrlWithQuery(['lang'=>'sw']) }}" @if ($sw) aria-current="page" @endif>SW</a>
        </nav>
    </div>
</header>
<main>
    <div class="info">
        <h1>{{ $eventTitle }}</h1>
        <p class="guest">{{ $guestName }}</p>
        <div class="meta">
            <span><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M3 6h18v4a2 2 0 0 0 0 4v4H3v-4a2 2 0 0 0 0-4Z"/><path d="M15 6v3m0 3v2m0 3v1"/></svg>{{ $invitee->cardType?->name ?? $invitee->card_type ?? ($sw ? 'Kawaida' : 'Standard') }}</span>
            <span><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="9" cy="7" r="3"/><path d="M3 20v-3a6 6 0 0 1 12 0v3M16 4a3 3 0 0 1 0 6m1 4a5 5 0 0 1 4 5"/></svg>{{ $invitee->final_allowed_guests }} {{ $sw ? 'wageni' : ($invitee->final_allowed_guests === 1 ? 'guest' : 'guests') }}</span>
        </div>
    </div>
    <a id="card-preview" class="card-preview" href="{{ route('public.card.download', $invitee->serial_number) }}" aria-label="{{ $sw ? 'Panua kadi' : 'Enlarge invitation card' }}">
        <img src="{{ $cardUrl }}" alt="{{ $sw ? 'Kadi yako ya mwaliko' : 'Your invitation card' }}" referrerpolicy="no-referrer" fetchpriority="high">
    </a>
    <p class="hint" id="card-hint" hidden>{{ $sw ? 'Gusa kadi ili kuipanua.' : 'Tap the card to enlarge.' }}</p>
    <div class="actions">
        <a class="action primary" href="{{ route('public.card.download', $invitee->serial_number) }}"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>{{ $sw ? 'Pakua kadi' : 'Save card' }}</a>
        <a class="action" href="{{ $backUrl }}"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m14 6-6 6 6 6M8 12h13"/></svg>{{ $sw ? 'Rudi kwenye mwaliko' : 'Back to invitation' }}</a>
    </div>
    <p class="serial">{{ $invitee->serial_number }}</p>
    <p class="note">{{ $sw ? 'Onyesha kadi yako langoni.' : 'Present your card at the entrance.' }}</p>
    <footer><p>© {{ now()->year }} {{ $sw ? 'Haki zote zimehifadhiwa.' : 'All rights reserved.' }}</p><strong>eLive Company Limited</strong></footer>
</main>
<dialog id="card-viewer" aria-label="{{ $sw ? 'Kadi iliyopanuliwa' : 'Enlarged invitation card' }}">
    <div class="viewer">
        <div class="viewer-bar">
            <span>{{ $sw ? 'Kadi ya mwaliko' : 'Invitation card' }}</span>
            <form method="dialog"><button type="submit" autofocus>{{ $sw ? 'Funga' : 'Close' }}</button></form>
        </div>
        <div class="viewer-image"><img id="viewer-image" alt="{{ $sw ? 'Kadi yako ya mwaliko' : 'Your invitation card' }}"></div>
    </div>
</dialog>
<script>
(function () {
    const preview = document.getElementById('card-preview');
    const dialog = document.getElementById('card-viewer');
    if (!preview || !dialog || typeof dialog.showModal !== 'function') return;
    document.getElementById('card-hint').hidden = false;
    preview.addEventListener('click', function (event) {
        if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        document.getElementById('viewer-image').src = preview.querySelector('img').src;
        dialog.showModal();
    });
    dialog.addEventListener('close', function () { preview.focus(); });
})();
</script>
</body>
</html>
