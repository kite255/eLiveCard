<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'Staff workspace') | eLive Card</title>
    <style>
        *{box-sizing:border-box}body{margin:0;background:#F8FAFC;color:#111827;font:15px/1.55 system-ui,sans-serif}
        header{background:#213B73;color:white;padding:14px 24px;display:flex;align-items:center;justify-content:space-between;gap:12px}
        header img{width:128px;max-height:52px;object-fit:contain;background:white;border-radius:7px;padding:6px}
        main{max-width:1050px;margin:28px auto;padding:0 20px}h1{font-size:26px;margin:0 0 18px}h2{font-size:18px;margin:0 0 12px}
        section{background:white;padding:22px;border:1px solid #E2E8F0;border-radius:12px;margin-bottom:16px}
        a{color:#213B73}header a{color:white}button,.button{background:#213B73;color:white;padding:10px 17px;border:0;border-radius:7px;cursor:pointer;font:inherit;text-decoration:none;display:inline-block}
        header button{background:white;color:#213B73}label{display:block;font-weight:600;margin:7px 0}input,select{width:100%;padding:10px 12px;border:1px solid #CBD5E1;border-radius:7px;font:inherit}
        .grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}.links{display:flex;gap:10px;flex-wrap:wrap}
        table{width:100%;border-collapse:collapse}td,th{text-align:left;padding:12px 8px;border-bottom:1px solid #E2E8F0}
        .muted{color:#64748B}.notice{padding:12px;background:#ECFDF5;border-radius:8px}.error{color:#B91C1C}
        .scroll{overflow:auto}.danger{background:#B91C1C}.inline{display:inline}form+form{margin-top:12px}
        @media(max-width:550px){header{padding:12px}main{padding:0 12px;margin:18px auto}section{padding:16px}}
    </style>
</head>
<body>
<header>
    <img src="{{ asset('images/elive-card-logo.png') }}" alt="eLive Card">
    @if(in_array(auth()->user()?->role, [\App\Services\ScopedFeaturePermissionService::ROLE, \App\Services\DelegatedUserAdministration::ROLE, \App\Services\DelegatedUserAdministration::ADMIN_ROLE], true))
        <form method="POST" action="{{ route('staff.logout') }}">@csrf<button>Sign out</button></form>
    @endif
</header>
<main>
    @if(session('status'))<p class="notice">{{ session('status') }}</p>@endif
    @if($errors->any())<ul class="error">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>@endif
    @yield('content')
</main>
</body>
</html>
