@php
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Facades\Route;
    use Illuminate\Support\Facades\Storage;

    $event = $event ?? $invitee->event ?? null;

    $language = in_array(($language ?? 'en'), ['en', 'sw'], true)
        ? $language
        : 'en';

    $eventName = $event?->title
        ?? $event?->name
        ?? 'eLive Event';

    $eventDate = $event?->event_date ?? $event?->date ?? null;
    $eventTime = $event?->start_time ?? $event?->time ?? null;
    $eventEndTime = $event?->end_time ?? null;

    $formattedDate = $eventDate
        ? Carbon::parse($eventDate)->locale($language)->translatedFormat('d F Y')
        : ($language === 'sw' ? 'Tarehe itatolewa' : 'Date will be shared');

    $formattedTime = $eventTime
        ? Carbon::parse($eventTime)->format('h:i A')
        : ($language === 'sw' ? 'Muda utatolewa' : 'Time will be shared');

    $formattedEndTime = $eventEndTime
        ? Carbon::parse($eventEndTime)->format('h:i A')
        : null;

    $timeDisplay = $formattedEndTime
        ? $formattedTime.' - '.$formattedEndTime
        : $formattedTime;

    $venue = collect([$event?->venue_name, $event?->venue, $event?->location])->first(fn ($value) => filled($value));

    $venueAddress = $event?->venue_address ?? null;
    $hasVenue = filled($venue) || filled($venueAddress);
    $dressCode = $event?->dress_code ?? null;
    $googleMapsLink = $event?->google_maps_link
        ?? $event?->map_link
        ?? null;

    $hasDirections = (is_string($googleMapsLink) && filter_var($googleMapsLink, FILTER_VALIDATE_URL) && in_array(parse_url($googleMapsLink, PHP_URL_SCHEME), ['https', 'http'], true));

    $cardTypeName = $invitee->cardType->name
        ?? $invitee->card_type
        ?? $invitee->card_type_name
        ?? 'Invitation';

    $allowedGuests = (int) (
        $allowedGuests
        ?? $invitee->final_allowed_guests
        ?? $invitee->allowed_guests
        ?? $invitee->cardType->allowed_guests
        ?? $invitee->cardType->allowed_people
        ?? 1
    );

    $allowedGuests = max(1, $allowedGuests);

    $confirmedGuests = (int) ($invitee->confirmed_guests ?? 0);
    $rsvpStatus = $invitee->rsvp_status ?? 'pending';
    $isAttending = in_array($rsvpStatus, ['attending', 'confirmed'], true);

    $rsvpLabel = match ($rsvpStatus) {
        'attending', 'confirmed' => 'Attending',
        'not_attending', 'declined' => 'Not Attending',
        default => 'Pending Response',
    };

    $rsvpColorClass = match ($rsvpStatus) {
        'attending', 'confirmed' => 'background:#ECFDF5;color:#047857;border-color:#A7F3D0;',
        'not_attending', 'declined' => 'background:#FEF2F2;color:#B91C1C;border-color:#FECACA;',
        default => 'background:#FFF7ED;color:#C2410C;border-color:#FED7AA;',
    };

    $tableNumber = $invitee->table_number ?? null;

    $serialNumber = $invitee->serial_number
        ?? $invitee->serial
        ?? $invitee->short_code
        ?? null;

    $generatedCardUrl = $generatedCardUrl ?? null;

    if (! $generatedCardUrl && filled($invitee->generated_card_url ?? null)) {
        $generatedCardUrl = $invitee->generated_card_url;
    }

    if (! $generatedCardUrl && filled($invitee->generated_card_path ?? null)) {
        $generatedCardUrl = Storage::disk('public')->url(
            $invitee->generated_card_path
        );
    }

    if (! $generatedCardUrl && filled($invitee->card_path ?? null)) {
        $generatedCardUrl = Storage::disk('public')->url(
            $invitee->card_path
        );
    }

    if (! $generatedCardUrl && method_exists($invitee, 'generatedCards')) {
        $latestGeneratedCard = $invitee->generatedCards()
            ->whereNotNull('file_path')
            ->latest()
            ->first();

        if ($latestGeneratedCard && filled($latestGeneratedCard->file_path)) {
            $generatedCardUrl = Storage::disk('public')->url(
                $latestGeneratedCard->file_path
            );
        }
    }

    $publicCardUrl = $generatedCardUrl;

    if ($serialNumber && Route::has('public.card.show')) {
        $publicCardUrl = route('public.card.show', $serialNumber);
    }

    $organizerPhone = $organizerPhone
        ?? $event?->organizer_phone
        ?? $event?->contact_person_phone
        ?? $event?->contact_phone
        ?? $event?->phone
        ?? config('services.elive.contact_phone')
        ?? null;

    $organizerPhoneClean = $organizerPhone
        ? preg_replace('/\D+/', '', $organizerPhone)
        : null;

    $whatsAppOrganizerUrl = $whatsAppOrganizerUrl
        ?? ($organizerPhoneClean
            ? 'https://wa.me/'.$organizerPhoneClean
            : null);

    $coverImageUrl = $coverImageUrl ?? null;

    // Use the event-specific cover resolved by the controller; never substitute a stock image.
    $coverImageUrl = is_string($coverImageUrl) && filled($coverImageUrl) ? $coverImageUrl : null;

    $showCoverImage = (bool) (
        $showCoverImage
        ?? $event?->show_cover_image
        ?? true
    );

    $showHeroMessage = $event?->shouldShowHeroMessage() ?? true;
    $coverPosition = $event?->effectiveCoverImageObjectPosition() ?? 'center center';
    $coverFit = $event?->effectiveCoverImageFit() ?? 'cover';
    $showCoverGradient = $event?->shouldShowCoverGradient() ?? true;
    $gradientColor = $event?->effectiveCoverGradientColor() ?? \App\Models\Event::DEFAULT_COVER_GRADIENT_COLOR;
    $gradientAlphas = $event?->coverGradientAlphaStops() ?? [0.10, 0.56, 0.94];
    $hasCover = $showCoverImage && filled($coverImageUrl);
    $hasGradientCover = $hasCover && $showCoverGradient;
    $customGradientRgb = $gradientColor !== \App\Models\Event::DEFAULT_COVER_GRADIENT_COLOR
        ? implode(', ', array_map('hexdec', str_split(substr($gradientColor, 1), 2)))
        : null;

    $showCountdown = (bool) (
        $showCountdown
        ?? $event?->show_countdown
        ?? true
    );

    $showOrganizerContact = (bool) (
        $showOrganizerContact
        ?? $event?->show_organizer_contact
        ?? true
    );

    $showLoveStory = (bool) (
        $showLoveStory
        ?? $event?->show_love_story
        ?? false
    );

    $eventDateTime = $event?->starts_at;
    $countdownTarget = $eventDateTime?->toIso8601String();
    $eventCompleted = $event?->isCompleted() ?? false;
    $eventInProgress = ($event?->isActive() ?? false) && $eventDateTime && $eventDateTime->lte(now());
    $hasCountdown = $showCountdown && !$eventCompleted && $eventDateTime?->isFuture() && filled($eventTime);



    $loveStory = $loveStory
        ?? ($language === 'sw'
            ? ($event?->love_story_sw
                ?? $event?->love_story
                ?? $event?->love_story_en)
            : ($event?->love_story_en
                ?? $event?->love_story
                ?? $event?->love_story_sw));

    $translations = [
        'en' => [
            'private_invitation' => 'Private Invitation',
            'you_are_invited' => 'You are invited',
            'hello' => 'Hello',
            'date' => 'Date',
            'time' => 'Time',
            'venue' => 'Venue',
            'welcome' => 'Welcome',
            'rsvp' => 'RSVP',
            'confirm_attendance' => 'Confirm Attendance',
            'confirm_or_decline' => 'Confirm or decline this invitation.',
            'allowed_guests' => 'Allowed Guests',
            'rsvp_result' => 'RSVP Result',
            'attendance_confirmed' => 'Attendance Confirmed',
            'confirm_button' => 'Confirm Attendance',
            'decline_button' => 'I Will Not Attend',
            'invitation_card' => 'Invitation Card',
            'view_card_help' => 'View your personalized invitation card.',
            'view_invitation_card' => 'View Invitation Card',
            'card_preparing' => 'Your invitation card is being prepared.',
            'check_later' => 'Please check again later or contact the organizer.',
            'event_details' => 'Event Details',
            'card_type' => 'Card Type',
            'table' => 'Table',
            'dress_code' => 'Dress Code',
            'serial_number' => 'Serial Number',
            'not_assigned' => 'Not assigned',
            'open_location' => 'Open Venue Location',
            'our_story' => 'Our Story',
            'love_story' => 'Love Story',
            'countdown' => 'Countdown',
            'event_starts_in' => 'Event starts in',
            'days' => 'Days',
            'hours' => 'Hours',
            'minutes' => 'Minutes',
            'organizer_contact' => 'Organizer Contact',
            'contact_help' => 'Contact the organizer for assistance.',
            'call_organizer' => 'Call Organizer',
            'whatsapp_organizer' => 'WhatsApp Organizer',
            'contact_soon' => 'Organizer contact will be shared soon.',
            'powered_by' => 'Powered by',
        ],
        'sw' => [
            'private_invitation' => 'Mwaliko Binafsi',
            'you_are_invited' => 'Umealikwa',
            'hello' => 'Habari',
            'date' => 'Tarehe',
            'time' => 'Muda',
            'venue' => 'Mahali',
            'welcome' => 'Karibu',
            'rsvp' => 'THIBITISHA',
            'confirm_attendance' => 'Thibitisha Ushiriki',
            'confirm_or_decline' => 'Thibitisha au kataa mwaliko huu.',
            'allowed_guests' => 'Idadi ya Wageni',
            'rsvp_result' => 'Hali ya Uthibitisho',
            'attendance_confirmed' => 'Ushiriki Umethibitishwa',
            'confirm_button' => 'Nitahudhuria',
            'decline_button' => 'Sitahudhuria',
            'invitation_card' => 'Kadi ya Mwaliko',
            'view_card_help' => 'Fungua kadi yako binafsi ya mwaliko.',
            'view_invitation_card' => 'Fungua Kadi ya Mwaliko',
            'card_preparing' => 'Kadi yako ya mwaliko inaandaliwa.',
            'check_later' => 'Tafadhali angalia tena baadaye au wasiliana na mratibu.',
            'event_details' => 'Taarifa za Tukio',
            'card_type' => 'Aina ya Kadi',
            'table' => 'Meza',
            'dress_code' => 'Mavazi',
            'serial_number' => 'Namba ya Kadi',
            'not_assigned' => 'Haijapangwa',
            'open_location' => 'Fungua Mahali kwenye Ramani',
            'our_story' => 'Hadithi Yetu',
            'love_story' => 'Simulizi Yetu',
            'countdown' => 'Muda Uliobaki',
            'event_starts_in' => 'Tukio linaanza baada ya',
            'days' => 'Siku',
            'hours' => 'Saa',
            'minutes' => 'Dakika',
            'organizer_contact' => 'Mawasiliano ya Mratibu',
            'contact_help' => 'Wasiliana na mratibu kwa msaada.',
            'call_organizer' => 'Mpigie Mratibu',
            'whatsapp_organizer' => 'WhatsApp Mratibu',
            'contact_soon' => 'Mawasiliano ya mratibu yatashirikishwa hivi karibuni.',
            'powered_by' => 'Inaendeshwa na',
        ],
    ];

    $t = $translations[$language] ?? $translations['en'];

    $logoUrl = asset('images/elive-cardw-logo.png');
@endphp

<!DOCTYPE html>
<html lang="{{ $language }}">
<head>
    <meta charset="UTF-8">
    <title>{{ $eventName }} - {{ $t['private_invitation'] }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#213B73">
    <meta name="robots" content="noindex,nofollow,noarchive">
    <meta name="description" content="Private invitation for {{ $eventName }}">

    @vite('resources/css/app.css')
    <meta name="referrer" content="no-referrer">

    <style>
        :root {
            --elive-blue: #213B73;
            --elive-orange: #FD9618;
            --elive-dark: #111827;
            --elive-bg: #F8FAFC;
        }

        * {
            -webkit-tap-highlight-color: transparent;
        }

        html {
            scroll-behavior: smooth;
        }

        body {
            margin: 0;
            background: var(--elive-bg);
            color: var(--elive-dark);
        }

        .page-shell {
            width: min(100%, 720px);
            margin: 0 auto;
        }

        .safe-x {
            padding-left: max(1rem, env(safe-area-inset-left));
            padding-right: max(1rem, env(safe-area-inset-right));
        }

        .soft-card {
            background: #FFFFFF;
            border: 1px solid #E5E7EB;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.035);
        }

        .hero-card {
            position: relative;
            isolation: isolate;
            overflow: hidden;
            background: var(--elive-blue);
            overflow-wrap: anywhere;
        }

        .hero-cover {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: var(--hero-cover-fit, cover);
            object-position: var(--hero-cover-position, center center);
            z-index: -2;
        }

        .hero-card.has-cover {
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            min-height: clamp(220px, 48vw, 310px);
            background: var(--elive-blue);
        }

        .hero-card.has-cover::before {
            content: "";
            position: absolute;
            inset: 0;
            z-index: -1;
            background: linear-gradient(180deg, rgba(var(--hero-gradient-top, 15, 23, 42), var(--hero-alpha-top, .10)) 0%, rgba(var(--hero-gradient-top, 15, 23, 42), var(--hero-alpha-middle, .56)) 40%, rgba(var(--hero-gradient-bottom, 12, 23, 44), var(--hero-alpha-bottom, .94)) 100%);
            pointer-events: none;
        }

        .hero-action {
            display: inline-flex; align-items: center; justify-content: center; gap: .375rem;
            flex: 1 1 0; min-width: 0; min-height: 44px; padding: .5rem .625rem;
            border: 1px solid rgba(255,255,255,.55); border-radius: .625rem;
            color: #fff; background: rgba(12,23,44,.35); font-size: .75rem; font-weight: 600;
            text-align: center;
        }
        .hero-action:focus-visible { outline: 2px solid white; outline-offset: 2px; }
        .hero-card.has-cover { padding-top: 5rem; }
        .calendar-dialog { width: min(92vw, 400px); max-height: 85dvh; margin: auto; border: 0; border-radius: 1rem; padding: 1rem; color: #213B73; background: white; }
        .calendar-dialog::backdrop { background: rgba(15,23,42,.55); }

        .hero-card.has-cover .hero-heading {
            text-shadow: 0 1px 5px rgba(0, 0, 0, .35);
        }

        /* At lighter settings give the text a localized shadow, without dimming the photo itself. */
        .hero-card.has-cover.low-opacity {
            text-shadow: 0 1px 3px #000, 0 0 7px rgba(0, 0, 0, .9);
        }

        .hero-card.has-cover.low-opacity .hero-heading {
            text-shadow: inherit;
        }

        .hero-card.has-cover .hero-heading,
        .hero-card.has-cover .hero-date,
        .hero-card.has-cover .hero-message {
            text-align: left;
        }

        .hero-card.has-cover .hero-date {
            justify-content: flex-start;
        }

        .hero-card.has-cover .hero-message {
            color: #fff;
        }

        @media (min-width: 640px) {
            .hero-card.has-cover {
                padding: 1.5rem;
                min-height: 310px;
            }
        }

        .hero-card.has-cover.has-original-cover {
            display: grid;
            grid-template-columns: minmax(0, 1fr);
            min-height: 0;
            padding: 0;
        }

        .hero-card.has-cover.has-original-cover .hero-cover {
            position: relative;
            grid-area: 1 / 1;
            align-self: start;
            width: 100%;
            height: auto;
            object-fit: contain;
        }

        .hero-card.has-cover.has-original-cover .hero-original-content {
            grid-area: 1 / 1;
            align-self: end;
            min-width: 0;
            padding: 1rem;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 44px;
            border-radius: 16px;
            padding: 0.75rem 1rem;
            font-size: 0.92rem;
            font-weight: 600;
            text-align: center;
            transition: transform 0.16s ease, opacity 0.16s ease;
        }

        .btn:active {
            transform: scale(0.985);
        }

        .section-title {
            color: var(--elive-blue);
            font-size: 1.08rem;
            font-weight: 600;
            line-height: 1.3;
        }

        .muted {
            color: #64748B;
        }

        .details-grid,
        .countdown-grid {
            display: grid;
            gap: 0.75rem;
        }

        .details-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .countdown-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .detail-tile {
            padding: 1rem;
            border: 1px solid #EEF2F7;
            border-radius: 18px;
            background: #F8FAFC;
        }

        .detail-label {
            color: #94A3B8;
            font-size: 0.68rem;
            font-weight: 900;
            letter-spacing: 0.08em;
            text-transform: uppercase;
        }

        .detail-value {
            margin-top: 0.3rem;
            color: #0F172A;
            font-weight: 900;
            line-height: 1.25;
        }

        .invitation-summary { list-style: none; }
        .invitation-summary::-webkit-details-marker { display: none; }
        details[open] > .invitation-summary .summary-chevron { transform: rotate(180deg); }

        @media (max-width: 390px) {
            .details-grid {
                grid-template-columns: 1fr;
            }

            .countdown-grid {
                gap: 0.45rem;
            }
        }
    </style>
</head>

<body>
<header class="sticky top-0 z-40 border-b border-white/10 bg-[#213B73] shadow-sm">
    <div class="page-shell safe-x flex items-center justify-between gap-3 py-2 sm:py-2.5">
        <a href="#top" class="flex items-center">
            <img
                src="{{ $logoUrl }}"
                alt="eLive Card"
                class="h-6 w-auto sm:h-8"
            >
        </a>

        <div class="flex shrink-0 items-center gap-2">
            <div class="flex rounded-full bg-white/10 p-1 ring-1 ring-white/15">
                <a
                    href="{{ request()->fullUrlWithQuery(['lang' => 'en']) }}"
                    class="rounded-full px-2.5 py-1.5 text-xs font-black transition
                        {{ $language === 'en'
                            ? 'bg-white text-[#213B73]'
                            : 'text-white'
                        }}"
                >
                    EN
                </a>

                <a
                    href="{{ request()->fullUrlWithQuery(['lang' => 'sw']) }}"
                    class="rounded-full px-2.5 py-1.5 text-xs font-black transition
                        {{ $language === 'sw'
                            ? 'bg-white text-[#213B73]'
                            : 'text-white'
                        }}"
                >
                    SW
                </a>
            </div>

        </div>
    </div>
</header>

<main id="top" class="page-shell safe-x pb-4 pt-3">
    @if ($hasCover && !$showCoverGradient)
        <div id="plain-event-cover" class="mb-3 overflow-hidden rounded-2xl bg-white">
            <img id="event-hero-cover" src="{{ $coverImageUrl }}" alt="{{ $language === 'sw' ? 'Picha ya' : 'Cover image for' }} {{ $eventName }}" class="{{ $coverFit === 'original' ? 'w-full h-auto' : 'max-h-56 w-full object-contain' }}" referrerpolicy="no-referrer" fetchpriority="high">
        </div>
    @endif
    <section id="event-hero" class="hero-card rounded-2xl p-4 text-white {{ $hasGradientCover ? 'has-cover' : '' }} {{ $hasGradientCover && $coverFit === 'original' ? 'has-original-cover' : '' }} {{ $hasGradientCover && $gradientAlphas[2] < 0.75 ? 'low-opacity' : '' }}"
        @if ($hasGradientCover) style="--hero-cover-fit: {{ $coverFit === 'original' ? 'contain' : $coverFit }}; --hero-cover-position: {{ $coverPosition }}; --hero-alpha-top: {{ $gradientAlphas[0] }}; --hero-alpha-middle: {{ $gradientAlphas[1] }}; --hero-alpha-bottom: {{ $gradientAlphas[2] }}; @if ($customGradientRgb !== null) --hero-gradient-top: {{ $customGradientRgb }}; --hero-gradient-bottom: {{ $customGradientRgb }}; @endif" @endif>
        @if ($hasGradientCover)
            <img id="event-hero-cover" src="{{ $coverImageUrl }}" alt="" class="hero-cover" referrerpolicy="no-referrer" fetchpriority="high">
        @endif
        @if ($hasGradientCover && $coverFit === 'original')<div class="hero-original-content">@endif
        <h1 class="hero-heading text-center text-xl font-semibold leading-tight sm:text-2xl">{{ $eventName }}</h1>
        @if ($eventDate || (!$eventCompleted && $eventTime))
            <div class="hero-date mt-2 flex flex-wrap items-center justify-center gap-2 text-sm">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></svg>
                <span>{{ $eventDate ? $formattedDate : '' }}{{ $eventDate && !$eventCompleted && $eventTime ? ' · ' : '' }}{{ !$eventCompleted && $eventTime ? $formattedTime : '' }}</span>
            </div>
        @endif
        @if ($hasVenue)
            <div class="mt-2 flex items-center gap-2">
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                    <div class="min-w-0 flex-1 text-sm">
                        @if (filled($venue))<p class="font-medium break-words">{{ $venue }}</p>@endif
                        @if (filled($venueAddress) && $venueAddress !== $venue)<p class="text-xs text-white/80 break-words">{{ $venueAddress }}</p>@endif
                    </div>

            </div>
        @endif
        @php
            $calendarAvailable = \App\Support\InvitationCalendar::available($event);
        @endphp
        @if ((!$eventCompleted && $hasDirections) || $calendarAvailable)
            <div class="mt-3 flex flex-wrap gap-2">
                @if (!$eventCompleted && $hasDirections)
                    <a href="{{ route('invitee.location', $invitee->short_code) }}" target="_blank" rel="noopener noreferrer" class="hero-action">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/></svg>
                        {{ $language === 'sw' ? 'Maelekezo' : 'Directions' }}
                    </a>
                @endif
                @if ($calendarAvailable)
                    <button type="button" class="hero-action" id="calendar-open" aria-haspopup="dialog" aria-controls="calendar-options">
                        <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18m-9 3v5m-2.5-2.5h5"/></svg>
                        {{ $language === 'sw' ? 'Ongeza kwenye kalenda' : 'Add to calendar' }}
                    </button>
                @endif
            </div>
        @endif
        @if ($showHeroMessage)
        <p class="hero-message mt-2 text-center text-sm text-white/90">
            {{ $eventCompleted ? ($language === 'sw' ? 'Asante kwa kuwa sehemu ya tukio letu.' : 'Thank you for being part of our celebration.') : ($eventInProgress ? ($language === 'sw' ? 'Karibu kwenye tukio letu.' : 'Welcome to our celebration.') : ($language === 'sw' ? 'Tunatarajia kusherehekea pamoja nawe.' : 'We look forward to celebrating with you.')) }}
        </p>
        @endif
        @if ($hasGradientCover && $coverFit === 'original')</div>@endif
    </section>
    @if ($calendarAvailable)
        @include('invitees.partials.calendar-options', ['providerUrls' => \App\Support\InvitationCalendar::providerUrls($event)])
    @endif
    @if ($eventCompleted && (($showPhotoUpload ?? false) || ($showWishes ?? false)))
        <nav class="mt-3 flex gap-2" aria-label="{{ $language === 'sw' ? 'Kumbukumbu' : 'Memories' }}">
            @if ($showPhotoUpload ?? false)
                <a href="{{ request()->fullUrlWithQuery(['section' => 'gallery']) }}#gallery" class="soft-card flex-1 rounded-xl p-3 text-center text-sm font-semibold text-[#213B73]">{{ $language === 'sw' ? 'Picha' : 'Photo gallery' }}</a>
            @endif
            @if ($showWishes ?? false)
                <a href="{{ request()->fullUrlWithQuery(['section' => 'wishes']) }}#wishes" class="soft-card flex-1 rounded-xl p-3 text-center text-sm font-semibold text-[#213B73]">{{ $language === 'sw' ? 'Salamu' : 'Share wishes' }}</a>
            @endif
        </nav>
    @endif

    <section id="invitation" class="soft-card mt-3 rounded-2xl p-4">
        <div class="flex items-center gap-3">
            <div class="flex h-10 w-10 shrink-0 items-center justify-center rounded-lg bg-slate-100 text-[#213B73]">
                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M4 5h16a2 2 0 0 1 2 2v3a2 2 0 0 0 0 4v3a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2v-3a2 2 0 0 0 0-4V7a2 2 0 0 1 2-2Z"/><path d="M15 5v3m0 3v2m0 3v3"/></svg>
            </div>
            <div class="min-w-0">
                <h2 class="section-title">{{ $language === 'sw' ? 'Mwaliko wako' : 'Your invitation' }}</h2>
                <p class="mt-1 text-sm muted break-words">{{ $t['hello'] }}, {{ \App\Support\InvitationCoverPreview::guestDisplayName($invitee->name) }}</p>
            </div>
        </div>

        @if ($generatedCardUrl)
            <div class="mt-3 flex gap-2">
            <a
                href="{{ $publicCardUrl ?: $generatedCardUrl }}"
                target="_blank"
                rel="noopener noreferrer"
                class="btn min-w-0 flex-[2] gap-2 bg-[#213B73] text-white"
            >
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                {{ $eventInProgress ? ($language === 'sw' ? 'Fungua kadi kwa ajili ya kuingia' : 'Open card for entry') : ($language === 'sw' ? 'Fungua kadi' : 'View card') }}
            </a>
            @if (filled($invitee->serial_number))
                <a href="{{ route('public.card.download', $invitee->serial_number) }}" class="btn flex-1 gap-2 ring-1 ring-slate-200 text-[#213B73]">
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/></svg>
                    {{ $language === 'sw' ? 'Pakua' : 'Save' }}
                </a>
            @endif
            </div>
        @else
            <div class="mt-3 flex items-start gap-2 rounded-xl bg-slate-50 p-3 ring-1 ring-slate-200">
                <svg class="mt-0.5 h-4 w-4 shrink-0 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
                <div class="min-w-0">
                    <p class="text-sm font-medium text-slate-800">{{ $language === 'sw' ? 'Kadi yako inaandaliwa.' : 'Your card is being prepared.' }}</p>
                    <p class="mt-1 text-xs muted">{{ $t['check_later'] }}</p>
                </div>
            </div>
        @endif
    </section>


    @if ($eventInProgress && filled($tableNumber))
        <section class="soft-card mt-3 rounded-xl p-3 text-sm">
            <span class="text-slate-500">{{ $t['table'] }}</span>
            <strong class="ml-2 text-[#213B73]">{{ $tableNumber }}</strong>
        </section>
    @endif

    @php
        $labels = [
            'rsvp' => $eventCompleted ? ($language === 'sw' ? 'Jibu lako' : 'Your response') : $t['rsvp'],
            'details' => $t['event_details'],
            'countdown' => $t['countdown'],
            'story' => $t['our_story'],
            'program' => $language === 'sw' ? 'Ratiba' : 'Program',
            'wishes' => $language === 'sw' ? 'Salamu' : 'Wishes',
            'gallery' => $language === 'sw' ? 'Picha' : 'Gallery',
            'contact' => $language === 'sw' ? 'Mawasiliano' : 'Contact',
        ];
        $sections = array_intersect_key($labels, array_flip($availableSections));
        $navigation = array_diff_key($sections, array_flip(['details', 'countdown', ...($eventCompleted ? ['rsvp', 'gallery', 'wishes'] : [])]));
    @endphp
    @if ($navigation)
    <nav aria-label="{{ $language === 'sw' ? 'Sehemu za mwaliko' : 'Invitation sections' }}" class="mt-3 flex flex-wrap gap-2">
        @foreach ($navigation as $key => $label)
            <a href="{{ request()->fullUrlWithQuery(['section' => $key]) }}#{{ $key }}"
                @if ($activeSection === $key) aria-current="page" @endif
                style="flex:1 1 calc((100% - 1rem) / 3)" class="flex min-h-[44px] min-w-0 items-center justify-center break-words rounded-xl px-2 py-2 text-center text-sm font-semibold {{ $activeSection === $key ? 'bg-[#213B73] text-white' : 'bg-white text-slate-700 ring-1 ring-slate-200' }}">
                {{ $label }}
            </a>
        @endforeach
    </nav>
    @endif
    @if (session('success') || session('warning') || $errors->any())
    <div class="mt-4 space-y-3">
        @if (session('success'))
            <div class="rounded-3xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-bold text-emerald-800">
                {{ session('success') }}
            </div>
        @endif

        @if (session('warning'))
            <div class="rounded-3xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm font-bold text-amber-800">
                {{ session('warning') }}
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-3xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                <p class="font-black">
                    {{ $language === 'sw' ? 'Tafadhali hakiki taarifa zako na ujaribu tena.' : 'Please check the form and try again.' }}
                </p>

                <ul class="mt-2 list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
    @endif

    @if (filled($event?->welcome_message))
        <section class="soft-card mt-3 rounded-xl p-3">
            @include('invitees.partials.expandable-welcome', ['message' => $event->welcome_message, 'language' => $language])
        </section>
    @endif

    @if (!$eventCompleted && $activeSection === 'rsvp')
    <section id="rsvp" class="soft-card mt-4 rounded-[28px] p-5 scroll-mt-24">
        @if ($eventCompleted)
            <h2 class="section-title">{{ $language === 'sw' ? 'Uthibitisho umefungwa' : 'Attendance confirmation closed' }}</h2>
            <p class="mt-2 text-sm muted">{{ $language === 'sw' ? 'Tukio limekamilika.' : 'This event has ended.' }}</p>
            <p class="mt-2 text-sm font-semibold">{{ $isAttending ? ($language === 'sw' ? 'Ulishathibitisha kuhudhuria' : 'Attendance confirmed') : (in_array($rsvpStatus, ['not_attending', 'declined'], true) ? ($language === 'sw' ? 'Hukuthibitisha kuhudhuria' : 'Not attending') : ($language === 'sw' ? 'Hakuna jibu' : 'No response')) }}</p>
        @else
        @php
            $hasResponse = $isAttending || in_array($rsvpStatus, ['not_attending', 'declined'], true);
        @endphp
        <h2 class="section-title">
            {{ $hasResponse
                ? ($isAttending ? $t['attendance_confirmed'] : ($language === 'sw' ? 'Hutahudhuria' : 'Unable to attend'))
                : $t['confirm_attendance'] }}
        </h2>

        @if ($hasResponse)
            <p class="mt-2 text-sm leading-6 muted" role="status">
                {{ $isAttending
                    ? ($language === 'sw' ? 'Asante kwa kuthibitisha kuwa utahudhuria.' : 'Thank you for confirming your attendance.')
                    : ($language === 'sw' ? 'Asante. Jibu lako limehifadhiwa.' : 'Thank you. Your response has been recorded.') }}
            </p>
            <details class="mt-4">
                <summary class="cursor-pointer text-sm font-semibold text-[#213B73]">
                    {{ $language === 'sw' ? 'Badili jibu lako' : 'Change response' }}
                </summary>
        @endif

        <form method="POST" action="{{ route('invitee.rsvp', $invitee->short_code) }}" class="mt-4">
            @csrf
            <input type="hidden" name="lang" value="{{ $language }}">
            <button type="submit" name="status" value="attending"
                class="btn w-full bg-[#213B73] text-white">
                {{ $t['confirm_button'] }}
            </button>
            <button type="submit" name="status" value="not_attending"
                class="btn mt-2 w-full bg-white text-red-700 ring-1 ring-red-200">
                {{ $t['decline_button'] }}
            </button>
        </form>

        @if ($hasResponse)
            </details>
        @endif
        @endif
    </section>
    @endif

    @if ($hasCountdown)
        <section id="countdown" class="soft-card mt-3 rounded-xl p-3">
            <p class="text-center text-xs text-slate-500">{{ $t['event_starts_in'] }}</p>
            <div id="countdownBox" data-target="{{ $countdownTarget }}" class="mt-2 grid grid-cols-4 gap-2 text-center">
                @foreach (['Days' => $t['days'], 'Hours' => $t['hours'], 'Minutes' => $t['minutes'], 'Seconds' => ($language === 'sw' ? 'Sekunde' : 'Seconds')] as $unit => $label)
                    <div class="rounded-lg bg-slate-50 py-2">
                        <p id="countdown{{ $unit }}" class="text-xl font-semibold tabular-nums text-[#213B73]">--</p>
                        <p class="text-[10px] text-slate-500">{{ $label }}</p>
                    </div>
                @endforeach
            </div>
            <p id="countdownMessage" class="sr-only"></p>
        </section>
    @endif

    <details id="details" class="soft-card mt-3 rounded-xl p-3 scroll-mt-20" @if(request()->query('section') === 'details') open @endif>
        <summary class="invitation-summary cursor-pointer text-sm font-semibold text-[#213B73]">
            <span class="flex items-center gap-2">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8h.01"/></svg>
                <span class="flex-1">{{ $t['event_details'] }}</span>
                <svg class="summary-chevron h-4 w-4 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
            </span>
        </summary>
        <dl class="mt-3 divide-y divide-slate-100 text-sm">
            <div class="flex justify-between gap-3 py-2"><dt class="muted">{{ $t['card_type'] }}</dt><dd class="text-right font-medium">{{ $cardTypeName }}</dd></div>
            <div class="flex justify-between gap-3 py-2"><dt class="muted">{{ $t['allowed_guests'] }}</dt><dd class="font-medium">{{ $allowedGuests }}</dd></div>
            @if (!$eventCompleted && !$eventInProgress && filled($tableNumber))
                <div class="flex justify-between gap-3 py-2"><dt class="muted">{{ $t['table'] }}</dt><dd>{{ $tableNumber }}</dd></div>
            @endif
            @if (!$eventCompleted && filled($dressCode))
                <div class="flex justify-between gap-3 py-2"><dt class="muted">{{ $t['dress_code'] }}</dt><dd class="text-right">{{ $dressCode }}</dd></div>
            @endif
            @if (filled($serialNumber))
                <div class="flex justify-between gap-3 py-2"><dt class="muted">{{ $t['serial_number'] }}</dt><dd class="break-all text-right font-medium">{{ $serialNumber }}</dd></div>
            @endif
        </dl>
    </details>

    @if ($activeSection === 'story' && $showLoveStory && filled($loveStory))
        <section id="story" class="soft-card mt-4 rounded-[28px] p-5">
            <p class="text-xs font-black uppercase tracking-[0.22em] text-[#FD9618]">
                {{ $t['our_story'] }}
            </p>

            <h2 class="section-title mt-1">
                {{ $t['love_story'] }}
            </h2>

            <div class="mt-4 space-y-3">
                @foreach (preg_split('/\r\n|\r|\n/', $loveStory) as $paragraph)
                    @if (trim($paragraph) !== '')
                        <p class="text-sm font-semibold leading-7 text-slate-600">
                            {{ trim($paragraph) }}
                        </p>
                    @endif
                @endforeach
            </div>
        </section>
    @endif

    @if ($activeSection === 'contact' && $showOrganizerContact && $organizerPhoneClean)
        <section id="contact" class="soft-card mt-4 rounded-[28px] p-5">
            <h2 class="section-title">
                {{ $t['organizer_contact'] }}
            </h2>

            <p class="mt-1 text-sm muted">
                {{ $t['contact_help'] }}
            </p>

            @if ($organizerPhone)
                <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <a
                        href="tel:{{ $organizerPhoneClean }}"
                        class="btn bg-[#213B73] text-white"
                        rel="nofollow"
                    >
                        {{ $t['call_organizer'] }}
                    </a>

                    @if ($whatsAppOrganizerUrl)
                        <a
                            href="{{ $whatsAppOrganizerUrl }}"
                            target="_blank"
                            rel="noopener noreferrer nofollow"
                            class="btn bg-emerald-600 text-white"
                        >
                            {{ $t['whatsapp_organizer'] }}
                        </a>
                    @endif
                </div>
            @else
                <div class="mt-5 rounded-[22px] bg-slate-50 p-4 text-sm muted ring-1 ring-slate-100">
                    {{ $t['contact_soon'] }}
                </div>
            @endif
        </section>
    @endif

    @if ($activeSection === 'program' && ($showProgram ?? false) && !empty($programItems))
        <section id="program" class="soft-card mt-4 rounded-[28px] p-5">
            <h2 class="section-title">{{ $sections['program'] }}</h2>
            <ol class="mt-3 divide-y divide-slate-100">
                @foreach ($programItems as $item)
                    @if (is_string($item) && filled($item))
                        <li class="py-3 text-sm">{{ $item }}</li>
                    @elseif (is_array($item))
                        <li class="py-3 text-sm">{{ $item['time'] ?? '' }} {{ $item['title'] ?? $item['activity'] ?? $item['description'] ?? '' }}</li>
                    @endif
                @endforeach
            </ol>
        </section>
    @endif

    @if ($activeSection === 'wishes' && ($showWishes ?? false))
        <section id="wishes" class="soft-card mt-4 rounded-[28px] p-5">
            <h2 class="section-title">{{ $sections['wishes'] }}</h2>
            <form method="POST" action="{{ route('invitee.wish', $invitee->short_code) }}" class="mt-3">
                @csrf
                <label for="wish-message" class="text-sm font-semibold">{{ $language === 'sw' ? 'Andika salamu zako' : 'Write your wishes' }}</label>
                <textarea id="wish-message" name="message" required minlength="3" maxlength="1000" rows="3" class="mt-2 w-full rounded-xl border border-slate-200 p-3">{{ old('message') }}</textarea>
                <button class="btn mt-2 w-full bg-[#213B73] text-white">{{ $language === 'sw' ? 'Tuma salamu' : 'Submit wish' }}</button>
            </form>
            @if ($myWishes->isNotEmpty())
                <h3 class="mt-5 text-sm font-semibold">{{ $language === 'sw' ? 'Salamu zako' : 'Your wishes' }}</h3>
                @foreach ($myWishes as $wish)
                    <article class="mt-2 rounded-xl border border-slate-200 p-3">
                        <p class="text-xs font-semibold text-slate-600">{{ match($wish->status) {
                            'approved' => $language === 'sw' ? 'Imeidhinishwa' : 'Approved',
                            'rejected' => $language === 'sw' ? 'Haijaidhinishwa' : 'Not approved',
                            default => $language === 'sw' ? 'Inasubiri idhini' : 'Awaiting approval',
                        } }}</p>
                        <p class="mt-1 whitespace-pre-wrap text-sm">{{ $wish->message }}</p>
                        @if ($wish->isPending())
                            <details class="mt-2">
                                <summary class="cursor-pointer text-sm font-semibold text-[#213B73]">{{ $language === 'sw' ? 'Hariri' : 'Edit wish' }}</summary>
                                <form method="POST" action="{{ route('invitee.wish.update', ['shortCode' => $invitee->short_code, 'wish' => $wish->id]) }}" class="mt-2">
                                    @csrf
                                    @method('PUT')
                                    <textarea name="message" required minlength="3" maxlength="1000" rows="3" aria-label="{{ $language === 'sw' ? 'Salamu' : 'Wish' }}" class="w-full rounded-xl border border-slate-200 p-3">{{ $wish->message }}</textarea>
                                    <button class="btn mt-2 w-full bg-[#213B73] text-white">{{ $language === 'sw' ? 'Hifadhi' : 'Save changes' }}</button>
                                </form>
                            </details>
                        @endif
                    </article>
                @endforeach
            @endif
            @include('invitees.partials.pagination', ['paginator' => $myWishes, 'paginationLabel' => $language === 'sw' ? 'Salamu zako' : 'Your wishes'])
            @foreach ($approvedWishes ?? [] as $wish)
                @continue((int) $wish->invitee_id === (int) $invitee->id)
                <article class="mt-3 border-t border-slate-100 pt-3">
                    <p class="font-semibold text-sm">{{ $wish->display_name }}</p>
                    <p class="whitespace-pre-wrap text-sm">{{ $wish->message }}</p>
                </article>
            @endforeach
            @include('invitees.partials.pagination', ['paginator' => $approvedWishes, 'paginationLabel' => $language === 'sw' ? 'Salamu zilizoidhinishwa' : 'Approved wishes'])
        </section>
    @endif
    @if ($activeSection === 'gallery' && ($showPhotoUpload ?? false))
        <section id="gallery" class="soft-card mt-4 rounded-[28px] p-5">
            <h2 class="section-title">{{ $sections['gallery'] }}</h2>
            <div class="mt-3 grid grid-cols-2 gap-2">
                @foreach ($approvedPhotos ?? [] as $photo)
                    @if ($photo->hasStoredFile())
                        <figure><img src="{{ route('invitee.media', ['shortCode' => $invitee->short_code, 'photo' => $photo->id]) }}" alt="{{ $photo->message ?: ($language === 'sw' ? 'Picha ya tukio' : 'Event photo') }}" loading="lazy" class="aspect-square w-full rounded-xl object-cover">
                        @if (filled($photo->message))<figcaption class="text-xs">{{ $photo->message }}</figcaption>@endif</figure>
                    @endif
                @endforeach
            </div>
            @include('invitees.partials.pagination', ['paginator' => $approvedPhotos, 'paginationLabel' => $language === 'sw' ? 'Picha zilizoidhinishwa' : 'Approved photos'])
            @if ($myPhotos->isNotEmpty())
                <h3 class="mt-5 text-sm font-semibold">{{ $language === 'sw' ? 'Picha zako' : 'Your uploads' }}</h3>
                @foreach ($myPhotos as $photo)
                    <article class="mt-2 rounded-xl border border-slate-200 p-3">
                        <p class="text-xs font-semibold text-slate-600">{{ match($photo->status) {
                            'approved' => $language === 'sw' ? 'Imeidhinishwa' : 'Approved',
                            'rejected' => $language === 'sw' ? 'Haijaidhinishwa' : 'Not approved',
                            default => $language === 'sw' ? 'Inasubiri idhini' : 'Awaiting approval',
                        } }}</p>
                        @if ($photo->hasStoredFile())
                            <img src="{{ route('invitee.media', ['shortCode' => $invitee->short_code, 'photo' => $photo->id]) }}" alt="{{ $language === 'sw' ? 'Picha yako' : 'Your photo' }}" loading="lazy" class="mt-2 h-24 w-24 rounded-lg object-cover">
                        @endif
                        @if (filled($photo->message))<p class="mt-1 text-sm">{{ $photo->message }}</p>@endif
                        @if ($photo->isPending())
                            <details class="mt-2">
                                <summary class="cursor-pointer text-sm font-semibold text-[#213B73]">{{ $language === 'sw' ? 'Hariri picha' : 'Edit upload' }}</summary>
                                <form method="POST" enctype="multipart/form-data" action="{{ route('invitee.photo.update', ['shortCode' => $invitee->short_code, 'photo' => $photo->id]) }}" class="mt-2">
                                    @csrf
                                    @method('PUT')
                                    <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" aria-label="{{ $language === 'sw' ? 'Badili picha' : 'Replace photo' }}" class="block w-full text-sm">
                                    <input name="caption" maxlength="255" value="{{ $photo->message }}" aria-label="{{ $language === 'sw' ? 'Maelezo ya picha' : 'Photo caption' }}" class="mt-2 w-full rounded-xl border border-slate-200 p-3">
                                    <button class="btn mt-2 w-full bg-[#213B73] text-white">{{ $language === 'sw' ? 'Hifadhi' : 'Save changes' }}</button>
                                </form>
                                <form method="POST" action="{{ route('invitee.photo.delete', ['shortCode' => $invitee->short_code, 'photo' => $photo->id]) }}" class="mt-2" onsubmit="return confirm(this.dataset.confirm)" data-confirm="{{ $language === 'sw' ? 'Ufute picha hii?' : 'Delete this upload?' }}">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn w-full text-red-700 ring-1 ring-red-200">{{ $language === 'sw' ? 'Futa picha' : 'Delete upload' }}</button>
                                </form>
                            </details>
                        @endif
                    </article>
                @endforeach
            @endif
            @include('invitees.partials.pagination', ['paginator' => $myPhotos, 'paginationLabel' => $language === 'sw' ? 'Picha zako' : 'Your uploads'])
            <form method="POST" enctype="multipart/form-data" action="{{ route('invitee.photo', $invitee->short_code) }}" class="mt-4">
                @csrf
                <label for="guest-photo" class="text-sm font-semibold">{{ $language === 'sw' ? 'Chagua picha' : 'Choose photo' }}</label>
                <input id="guest-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" required class="mt-2 block w-full text-sm">
                <input name="caption" maxlength="255" aria-label="{{ $language === 'sw' ? 'Maelezo ya picha' : 'Photo caption' }}" placeholder="{{ $language === 'sw' ? 'Maelezo ya picha' : 'Photo caption' }}" class="mt-2 w-full rounded-xl border border-slate-200 p-3">
                <button class="btn mt-2 w-full bg-[#213B73] text-white">{{ $language === 'sw' ? 'Tuma picha' : 'Upload photo' }}</button>
            </form>
        </section>
    @endif

    @include('invitees.partials.company-footer', ['language' => $language])
</main>

<script>
    (function () {
        const cover = document.getElementById('event-hero-cover');
        if (cover) {
            const fallback = () => {
                document.getElementById('event-hero').classList.remove('has-cover');
                const plainCover = document.getElementById('plain-event-cover');
                if (plainCover) plainCover.remove();
                else cover.remove();
            };
            cover.addEventListener('error', fallback, { once: true });
            if (cover.complete && cover.naturalWidth === 0) fallback();
        }
    })();

    (function () {
        const countdownBox = document.getElementById('countdownBox');
        const message = document.getElementById('countdownMessage');

        if (!countdownBox || !message) {
            return;
        }

        const targetValue = countdownBox.dataset.target;
        const daysEl = document.getElementById('countdownDays');
        const hoursEl = document.getElementById('countdownHours');
        const minutesEl = document.getElementById('countdownMinutes');
        const secondsEl = document.getElementById('countdownSeconds');

        if (!targetValue) {
            message.textContent = @json($language === 'sw' ? 'Tarehe ya tukio itatolewa hivi karibuni.' : 'Event date will be shared soon.');
            return;
        }

        const target = new Date(targetValue).getTime();

        function twoDigits(value) {
            return String(value).padStart(2, '0');
        }

        function updateCountdown() {
            const distance = target - Date.now();

            if (Number.isNaN(target)) {
                message.textContent = @json($language === 'sw' ? 'Tarehe ya tukio itatolewa hivi karibuni.' : 'Event date will be shared soon.');
                return;
            }

            if (distance <= 0) {
                daysEl.textContent = '00';
                hoursEl.textContent = '00';
                minutesEl.textContent = '00';
                countdownBox.closest('section').hidden = true;
                return;
            }

            const days = Math.floor(distance / (1000 * 60 * 60 * 24));
            const hours = Math.floor(
                (distance / (1000 * 60 * 60)) % 24
            );
            const minutes = Math.floor(
                (distance / (1000 * 60)) % 60
            );

            daysEl.textContent = twoDigits(days);
            hoursEl.textContent = twoDigits(hours);
            minutesEl.textContent = twoDigits(minutes);
            secondsEl.textContent = twoDigits(Math.floor((distance / 1000) % 60));
            message.textContent = @json($language === 'sw' ? 'Tunatarajia kukuona.' : 'We look forward to seeing you.');
        }

        updateCountdown();
        setInterval(updateCountdown, 1000);
    })();
</script>
</body>
</html>
