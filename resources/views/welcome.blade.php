@extends('layouts.public')

@section('title', 'eLive Card | Digital Invitations, RSVP & QR Check-in')
@section('description', 'Create personalized digital invitations, manage invitees, track RSVP responses, send cards through WhatsApp or SMS, and validate guests using secure QR check-in.')

@section('content')
@php
    use Illuminate\Support\Facades\Route;

    $contactUrl = Route::has('contact')
        ? route('contact')
        : url('/contact');

    $eventTypes = [
        ['name' => 'Wedding', 'icon' => 'rings'],
        ['name' => 'Send-off', 'icon' => 'sparkles'],
        ['name' => 'Kitchen Party', 'icon' => 'gift'],
        ['name' => 'Engagement', 'icon' => 'heart'],
        ['name' => 'Birthday', 'icon' => 'cake'],
        ['name' => 'Graduation', 'icon' => 'graduation'],
        ['name' => 'Anniversary', 'icon' => 'calendar'],
        ['name' => 'Baby Shower', 'icon' => 'baby'],
        ['name' => 'Religious Celebration', 'icon' => 'church'],
        ['name' => 'Private Family Event', 'icon' => 'home'],
    ];

    $features = [
        ['title'=>'Digital Invitations','description'=>'Personalized cards for every guest.','icon'=>'card'],
        ['title'=>'WhatsApp & SMS','description'=>'Send invitations and reminders.','icon'=>'message'],
        ['title'=>'RSVP Tracking','description'=>'Know who is attending.','icon'=>'check'],
        ['title'=>'Guest Experience','description'=>'Private invitation pages.','icon'=>'phone'],
        ['title'=>'QR Check-in','description'=>'Fast, controlled guest entry.','icon'=>'qr'],
        ['title'=>'Event Reports','description'=>'Understand your attendance.','icon'=>'chart'],
    ];
    $recentEvents = \App\Models\Event::query()->pastPublic()->orderByDesc('id')->limit(3)->get();
    $language = 'en';
    $sw = false;
    $tabs = ['completed' => 'Completed'];
@endphp


{{-- Features --}}
<section id="features" class="bg-[#F8FAFC] home-section">
    <div class="container-shell">
        <div class="text-center">
            <h2 class="section-title text-2xl sm:text-3xl">Your event, simplified.</h2>
            <p class="mt-2 text-sm text-slate-600">Everything you need in one place.</p>
        </div>
        <div class="mt-5 grid grid-cols-2 gap-3 lg:grid-cols-3">
            @foreach ($features as $feature)
                <article class="rounded-xl border border-slate-200 bg-white p-3 sm:p-5">
                    <div class="flex h-10 w-10 items-center justify-center rounded-lg bg-[#E8EDF5] text-[#213B73]">
                        @switch($feature['icon'])
                            @case('card')
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7h18M5 5h14a2 2 0 012 2v10a2 2 0 01-2 2H5a2 2 0 01-2-2V7a2 2 0 012-2z"/></svg>
                                @break
                            @case('check')
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                @break
                            @case('message')
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h8M8 14h5m8-2a9 9 0 11-4-7.5L21 4l-.5 4A9 9 0 0121 12z"/></svg>
                                @break
                            @case('phone')
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 2h10a2 2 0 012 2v16a2 2 0 01-2 2H7a2 2 0 01-2-2V4a2 2 0 012-2zm3 17h4"/></svg>
                                @break
                            @case('qr')
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4h6v6H4V4zm10 0h6v6h-6V4zM4 14h6v6H4v-6zm10 0h2v2h-2v-2zm4 0h2v6h-6v-2h4v-4z"/></svg>
                                @break
                            @default
                                <svg class="h-6 w-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 19V9m5 10V5m5 14v-7m5 7V3"/></svg>
                        @endswitch
                    </div>

                    <h3 class="mt-3 text-sm font-semibold sm:text-lg text-[#213B73]">
                        {{ $feature['title'] }}
                    </h3>

                    <p class="mt-1 text-sm leading-5 text-slate-600">
                        {{ $feature['description'] }}
                    </p>
                </article>
            @endforeach
        </div>
    </div>
</section>


{{-- Supported events --}}
<section id="events" class="home-section bg-white">
    <div class="container-shell">
        <h2 class="section-title text-center text-2xl sm:text-3xl">Every celebration matters</h2>
        <div class="mt-5 grid grid-cols-3 gap-2 sm:grid-cols-5">
            @foreach ($eventTypes as $eventType)
                <article class="rounded-xl bg-[#F8FAFC] px-2 py-3 text-center">
                    
                    <div class="mx-auto flex h-10 w-10 items-center justify-center rounded-lg bg-[#E8EDF5] text-[#213B73]">
                        @switch($eventType['icon'])
                            @case('rings')
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <circle cx="8.5" cy="13" r="4" stroke-width="1.9"/>
                                    <circle cx="15.5" cy="13" r="4" stroke-width="1.9"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M10.2 8.8L12 5.5l1.8 3.3M10.8 5.5h2.4"/>
                                </svg>
                                @break

                            @case('sparkles')
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M5 17l4.4-9.5 4.1 8.7M7.8 11.3h4.7M16.8 5.2l.8 1.9 1.9.8-1.9.8-.8 1.9-.8-1.9-1.9-.8 1.9-.8.8-1.9zM5.2 5.4l.5 1.2 1.2.5-1.2.5-.5 1.2-.5-1.2-1.2-.5 1.2-.5.5-1.2zM5 18.5h14"/>
                                </svg>
                                @break

                            @case('gift')
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M4 9h16v11H4V9zm-1-4h18v4H3V5zm9 0v15M8.5 5C7 5 6 4.2 6 3.2S7 1.8 8.2 2.3C9.6 3 11 5 11 5m4.5 0C17 5 18 4.2 18 3.2s-1-1.4-2.2-.9C14.4 3 13 5 13 5"/>
                                </svg>
                                @break

                            @case('heart')
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M12 20s-6.8-4.3-6.8-9.7A3.8 3.8 0 0112 7.9a3.8 3.8 0 016.8 2.4C18.8 15.7 12 20 12 20z"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.7" d="M14.7 5.8l1-1.8 1 1.8"/>
                                </svg>
                                @break

                            @case('cake')
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M5 11h14v9H5v-9zm-2 4h18M9 11V8m6 3V8"/>
                                    <path stroke-linecap="round" stroke-width="1.7" d="M9 6c.8-.9.8-1.7 0-2.6M15 6c.8-.9.8-1.7 0-2.6"/>
                                </svg>
                                @break

                            @case('graduation')
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M3 9l9-5 9 5-9 5-9-5zm4 2.5V16c3 2 7 2 10 0v-4.5M21 9v6"/>
                                </svg>
                                @break

                            @case('calendar')
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <rect x="4" y="5" width="16" height="15" rx="2" stroke-width="1.9"/>
                                    <path stroke-linecap="round" stroke-width="1.9" d="M8 3v4M16 3v4M4 9h16"/>
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M8.7 13.8c.9-.9 2.1-.8 3.3.4 1.2-1.2 2.4-1.3 3.3-.4 1.6 1.6-.6 3.7-3.3 5-2.7-1.3-4.9-3.4-3.3-5z"/>
                                </svg>
                                @break

                            @case('baby')
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M7 11h9a4 4 0 01-4 4H9.5A2.5 2.5 0 017 12.5V11zm0 0l2.2-4.8h3.4A4.4 4.4 0 0117 10.6V11"/>
                                    <circle cx="8.2" cy="18" r="1.4" stroke-width="1.7"/>
                                    <circle cx="15.8" cy="18" r="1.4" stroke-width="1.7"/>
                                </svg>
                                @break

                            @case('church')
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M12 3v4m-2-2h4M6 10l6-4 6 4v10H6V10zm4 10v-4h4v4M3 20h18"/>
                                </svg>
                                @break

                            @default
                                <svg class="h-7 w-7" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.9" d="M3 11l9-7 9 7M5 10v10h14V10"/>
                                    <circle cx="9.5" cy="14" r="1.5" stroke-width="1.6"/>
                                    <circle cx="14.5" cy="14" r="1.5" stroke-width="1.6"/>
                                    <path stroke-linecap="round" stroke-width="1.6" d="M7.8 19c.5-1.8 1.8-2.8 4.2-2.8s3.7 1 4.2 2.8"/>
                                </svg>
                        @endswitch
                    </div>

                    <h3 class="mt-2 text-xs font-semibold leading-5 text-[#1B3568]">
                        {{ $eventType['name'] }}
                    </h3>
                </article>
            @endforeach
        </div>
    </div>
</section>


<section id="how-it-works" class="home-section bg-[#F8FAFC]">
    <div class="container-shell">
        <h2 class="section-title text-center text-2xl sm:text-3xl">How it works</h2>
        <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ([
                ['Event setup','Our team helps configure your celebration.'],
                ['Add guests','Add or import your guest list.'],
                ['Send invitations','Share cards through WhatsApp or SMS.'],
                ['Celebrate','Track RSVP and scan guests at the gate.'],
            ] as [$title, $description])
                <article class="flex items-start gap-3 rounded-xl border border-slate-200 bg-white p-3">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg bg-[#213B73] text-sm font-semibold text-white">{{ $loop->iteration }}</span>
                    <div><h3 class="font-semibold text-[#213B73]">{{ $title }}</h3><p class="mt-1 text-sm text-slate-600">{{ $description }}</p></div>
                </article>
            @endforeach
        </div>
    </div>
</section>
@if($recentEvents->isNotEmpty())
<section class="home-section bg-white" data-home-recent-events>
    <div class="container-shell min-w-0">
        <div class="mb-4 flex items-center justify-between gap-2">
            <h2 class="section-title text-xl sm:text-3xl">Recent Celebrations</h2>
            <a href="{{ route('events.index', ['status'=>'completed']) }}" class="inline-flex min-h-[44px] shrink-0 items-center text-sm font-semibold text-[#213B73]">View all →</a>
        </div>
        <div class="{{ $recentEvents->count() > 1 ? 'home-scroll' : 'grid sm:grid-cols-2 lg:grid-cols-3' }}">
            @foreach($recentEvents as $event)
                @include('pages.partials.public-event-card', ['group'=>'completed'])
            @endforeach
        </div>
    </div>
</section>
@endif
<section class="bg-[#213B73] py-8 text-center text-white sm:py-12">
    <div class="container-shell">
        <h2 class="text-2xl font-semibold sm:text-3xl">Make your next event extraordinary.</h2>
        <p class="mt-2 text-sm text-slate-200">Beautiful celebrations start here.</p>
        <div class="mt-5 flex flex-wrap justify-center gap-3">
            <a href="https://wa.me/255745939140" target="_blank" rel="noopener noreferrer" class="btn bg-[#FD9618] text-sm text-[#111827]">Chat on WhatsApp</a>
            <a href="{{ $contactUrl }}" class="btn border border-white/50 text-sm text-white">Contact Us</a>
        </div>
    </div>
</section>
@endsection
