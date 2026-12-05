@php
    use Illuminate\Support\Facades\Route;

    $pageTitle = trim($__env->yieldContent('title', 'eLive Card'));
    $pageDescription = trim($__env->yieldContent(
        'description',
        'Digital invitations, RSVP management, invitee engagement, QR check-in, and event reporting for social events.'
    ));

    $loginUrl = Route::has('filament.admin.auth.login')
        ? route('filament.admin.auth.login')
        : url('/admin/login');

    $homeUrl = Route::has('home')
        ? route('home')
        : url('/');

    $contactUrl = Route::has('contact')
        ? route('contact')
        : url('/contact');

    $eventsUrl = Route::has('events.index')
        ? route('events.index')
        : url('/events');

    $aboutUrl = Route::has('about')
        ? route('about')
        : url('/about');

    $privacyUrl = Route::has('privacy-policy')
        ? route('privacy-policy')
        : url('/privacy-policy');

    $termsUrl = Route::has('terms')
        ? route('terms')
        : url('/terms');

    $eventsLanguage = session('public_events_language') === 'sw' ? 'sw' : 'en';
    $showHomepageHero = request()->routeIs('home') || request()->is('/');
@endphp

<!DOCTYPE html>
<html lang="{{ ($language ?? 'en') === 'sw' ? 'sw' : 'en' }}">
<head>
    <meta charset="UTF-8">

    <title>{{ $pageTitle }}</title>

    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#213B73">
    <meta name="description" content="{{ $pageDescription }}">
    <meta name="robots" content="index,follow">

    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:url" content="{{ url()->current() }}">

    @if ($showHomepageHero)
        <meta property="og:image" content="{{ asset('images/elive-card-logo.png') }}">
    @endif

    <link rel="preconnect" href="https://cdn.tailwindcss.com">
    <script src="https://cdn.tailwindcss.com"></script>

    <style>
        :root {
            --elive-blue: #213B73;
            --elive-orange: #FD9618;
            --elive-dark: #111827;
            --elive-bg: #F8FAFC;
            --elive-white: #FFFFFF;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            background: var(--elive-bg);
            color: var(--elive-dark);
            font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            text-rendering: optimizeLegibility;
        }

        * {
            box-sizing: border-box;
            -webkit-tap-highlight-color: transparent;
        }

        a {
            text-decoration: none;
        }

        .container-shell {
            width: min(100% - 2rem, 1180px);
            margin-inline: auto;
        }

        .soft-card {
            background: var(--elive-white);
            border: 1px solid #E5E7EB;
            box-shadow: 0 18px 42px rgba(15, 23, 42, 0.07);
        }

        .section-kicker {
            color: var(--elive-orange);
            font-size: 0.75rem;
            font-weight: 650;
            letter-spacing: 0.16em;
            text-transform: uppercase;
        }

        .section-title {
            color: var(--elive-blue);
            font-weight: 650;
            letter-spacing: -0.035em;
        }

        .btn {
            display: inline-flex;
            min-height: 44px;
            align-items: center;
            justify-content: center;
            gap: 0.55rem;
            border-radius: 10px;
            padding: 0.8rem 1.15rem;
            font-weight: 650;
            line-height: 1;
            transition:
                transform .16s ease,
                box-shadow .16s ease,
                background-color .16s ease,
                color .16s ease,
                border-color .16s ease;
        }

        .btn:hover {
            transform: translateY(-1px);
        }

        .btn:active {
            transform: translateY(0) scale(.985);
        }

        a:focus-visible,
        button:focus-visible {
            outline: 3px solid rgba(253, 150, 24, .45);
            outline-offset: 3px;
        }

        .homepage-hero { background: linear-gradient(135deg,#F8FAFC,#E8EEF8); }
        .home-section { padding-block: 32px; }
        .home-scroll { display:flex; gap:12px; overflow-x:auto; scroll-snap-type:x mandatory; padding-bottom:6px; }
        .home-scroll > article { flex:0 0 82%; min-width:0; scroll-snap-align:start; }
        .home-scroll > article:last-child { scroll-snap-align:end; }
        main section[id] { scroll-margin-top: 80px; }
        .public-header a[aria-current="page"] { color:#213B73; font-weight:700; }
        @media (min-width:640px) {
            .home-section { padding-block:48px; }
            .home-scroll { display:grid; grid-template-columns:repeat(2,minmax(0,1fr)); overflow:visible; }
        }
        @media (min-width:1024px) {
            .home-section { padding-block:64px; }
            .home-scroll { grid-template-columns:repeat(3,minmax(0,1fr)); }
        }

        @media (max-width: 640px) {
            .container-shell {
                width: min(100% - 2rem, 1180px);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            html {
                scroll-behavior: auto;
            }

            *,
            *::before,
            *::after {
                transition-duration: 0.01ms !important;
                animation-duration: 0.01ms !important;
                animation-iteration-count: 1 !important;
            }
        }
    </style>

    @stack('styles')
</head>

<body>
<header class="public-header sticky top-0 z-50 border-b border-slate-200 bg-white" data-public-header>
    <div class="container-shell flex min-h-[64px] items-center justify-between gap-2 sm:gap-4">
        <a href="{{ $homeUrl }}" class="flex min-w-0 items-center" aria-label="eLive Card home">
            <img src="{{ asset('images/elive-card-logo.png') }}" alt="eLive Card" class="h-9 w-auto max-w-[132px] object-contain sm:h-11 sm:max-w-[170px]">
        </a>
        @php
            $navigation = [
                ['Home', $homeUrl, request()->routeIs('home')],
                ['Services', $homeUrl.'#features', false],
                ['Events', $eventsUrl, request()->routeIs('events.index', 'events.show')],
                ['About', $aboutUrl, request()->routeIs('about')],
            ];
        @endphp
        <nav class="hidden items-center gap-6 lg:flex" aria-label="Primary navigation">
            @foreach ($navigation as [$label, $url, $active])
                <a href="{{ $url }}" @if($active) aria-current="page" @endif class="text-sm font-medium text-slate-600 hover:text-[#213B73]">{{ $label }}</a>
            @endforeach
        </nav>
        <div class="ml-auto flex shrink-0 items-center gap-2">
            <div class="hidden lg:block">@include('layouts.partials.public-event-language', ['languageMenuPlacement' => 'desktop'])</div>
            <a href="{{ $contactUrl }}" class="inline-flex min-h-[44px] items-center rounded-lg bg-[#213B73] px-3 text-xs font-semibold text-white hover:bg-[#182e5b] sm:px-4 sm:text-sm">Get Started</a>
            <button id="mobileMenuButton" type="button" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-lg border border-slate-200 text-[#213B73] lg:hidden" aria-controls="mobileMenu" aria-expanded="false" aria-label="Open navigation menu">
                <svg id="menuOpenIcon" class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-width="2" d="M4 7h16M4 12h16M4 17h16"/></svg>
                <svg id="menuCloseIcon" class="hidden h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-width="2" d="M6 6l12 12M18 6L6 18"/></svg>
            </button>
        </div>
    </div>
    <div id="mobileMenu" class="hidden max-h-[75vh] overflow-y-auto border-t border-slate-200 bg-white lg:hidden">
        <nav class="container-shell grid gap-1 py-3" aria-label="Mobile navigation">
            @foreach ($navigation as [$label, $url, $active])
                <a href="{{ $url }}" @if($active) aria-current="page" @endif class="flex min-h-[44px] items-center rounded-lg px-3 text-sm font-medium text-slate-700 hover:bg-slate-50">{{ $label }}</a>
            @endforeach
            <a href="{{ $homeUrl }}#how-it-works" class="flex min-h-[44px] items-center px-3 text-sm text-slate-700">How It Works</a>
            <a href="{{ $contactUrl }}" class="flex min-h-[44px] items-center px-3 text-sm text-slate-700">Contact Us</a>
            @if(request()->routeIs('events.index', 'events.show'))
                @include('layouts.partials.public-event-language', ['languageMenuPlacement' => 'mobile'])
            @endif
            <a href="{{ $loginUrl }}" class="flex min-h-[44px] items-center border-t border-slate-200 px-3 text-sm font-semibold text-[#213B73]">Staff Login</a>
        </nav>
    </div>
</header>

<main>
    @if ($showHomepageHero)
        @include('pages.partials.homepage-hero')
    @endif

    @yield('content')
</main>

<footer class="bg-[#15294E] text-white" data-public-footer>
    <div class="container-shell grid gap-6 py-8 sm:grid-cols-3">
        <div>
            <a href="{{ $homeUrl }}" class="inline-flex rounded-lg bg-white px-3 py-2" aria-label="eLive Card home"><img src="{{ asset('images/elive-card-logo.png') }}" alt="eLive Card" class="h-9 w-auto max-w-[150px] object-contain"></a>
            <p class="mt-3 max-w-xs text-sm leading-6 text-slate-300">Celebrate beautifully. Manage effortlessly.</p>
        </div>
        <div class="grid grid-cols-2 gap-4 sm:col-span-2">
            <nav aria-label="Footer links" class="grid content-start gap-2 text-sm text-slate-300">
                <h2 class="mb-1 font-semibold text-white">Explore</h2>
                <a href="{{ $homeUrl }}">Home</a>
                <a href="{{ $homeUrl }}#features">Services</a>
                <a href="{{ $eventsUrl }}">Events</a>
                <a href="{{ $aboutUrl }}">About Us</a>
                <a href="{{ $loginUrl }}">Staff Login</a>
            </nav>
            <div class="grid min-w-0 content-start gap-2 text-sm text-slate-300">
                <h2 class="mb-1 font-semibold text-white">Contact</h2>
                <a href="tel:+255745939140">+255 745 939 140</a>
                <a href="https://wa.me/255745939140" rel="noopener noreferrer" target="_blank">WhatsApp</a>
                <a href="mailto:info@elive.co.tz" class="break-words">info@elive.co.tz</a>
                <a href="{{ $contactUrl }}">Contact Us</a>
            </div>
        </div>
    </div>
    <div class="border-t border-white/20">
        <div class="container-shell flex flex-col items-center justify-between gap-3 py-4 text-center text-xs text-slate-300 sm:flex-row">
            <p>&copy; {{ now()->year }} eLive Card. All rights reserved.</p>
            <nav aria-label="Legal" class="flex flex-wrap justify-center gap-4">
                <a href="{{ $privacyUrl }}">Privacy Policy</a><a href="{{ $termsUrl }}">Terms of Service</a>
            </nav>
        </div>
    </div>
</footer>

<script>
    (function () {
        const button = document.getElementById('mobileMenuButton');
        const menu = document.getElementById('mobileMenu');
        const openIcon = document.getElementById('menuOpenIcon');
        const closeIcon = document.getElementById('menuCloseIcon');

        if (!button || !menu) {
            return;
        }

        function setMenuState(isOpen) {
            menu.classList.toggle('hidden', !isOpen);
            button.setAttribute('aria-expanded', String(isOpen));
            button.setAttribute(
                'aria-label',
                isOpen ? 'Close navigation menu' : 'Open navigation menu'
            );

            openIcon?.classList.toggle('hidden', isOpen);
            closeIcon?.classList.toggle('hidden', !isOpen);
        }

        button.addEventListener('click', function () {
            const isOpen = button.getAttribute('aria-expanded') === 'true';
            setMenuState(!isOpen);
        });

        menu.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                setMenuState(false);
            });
        });

        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape') {
                setMenuState(false);
            }
        });

        window.addEventListener('resize', function () {
            if (window.innerWidth >= 1024) {
                setMenuState(false);
            }
        });
    })();
</script>

@stack('scripts')
</body>
</html>
