@extends('layouts.public')

@section('title', $event->invitationTitle($language).' | eLive Card')
@section('description', $event->public_summary ?: 'Public event information on eLive Card.')

@section('content')
@php
    $sw = $language === 'sw';
    $title = $event->invitationTitle($language);
    $completed = $event->display_status === \App\Models\Event::STATUS_COMPLETED;
    $active = $event->display_status === \App\Models\Event::STATUS_ACTIVE;
    $upcoming = $event->display_status === \App\Models\Event::STATUS_UPCOMING;
    $startsAt = $event->starts_at;
    $statusLabel = $completed ? ($sw ? 'Imekamilika' : 'Completed') : ($active ? ($sw ? 'Inaendelea' : 'Happening Now') : ($sw ? 'Inakuja' : 'Upcoming'));
    $image = $event->shouldShowCoverImage() ? $event->cover_image_url : null;
    $map = !$completed && in_array(parse_url((string) $event->google_maps_link, PHP_URL_SCHEME), ['http','https'], true) && filled(parse_url((string) $event->google_maps_link, PHP_URL_HOST)) ? $event->google_maps_link : null;
    $phone = $event->public_show_contact && !$completed ? preg_replace('/\D+/', '', (string) $event->effective_organizer_phone) : '';
@endphp
<section class="bg-[#F8FAFC] py-6 sm:py-10">
    <div class="container-shell">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <a href="{{ route('events.index', ['lang'=>$language]) }}" class="text-sm font-semibold text-[#213B73]">← {{ $sw ? 'Rudi kwenye Matukio' : 'Back to Events' }}</a>
            <nav aria-label="Language" class="flex gap-2 text-sm font-semibold">
                @foreach(['en'=>'EN','sw'=>'SW'] as $code=>$label)
                    <a href="{{ route('events.show',['event'=>$event,'lang'=>$code]) }}" @if($language===$code) aria-current="page" @endif class="rounded-lg px-3 py-2 {{ $language===$code ? 'bg-[#213B73] text-white' : 'bg-white text-[#213B73]' }}">{{ $label }}</a>
                @endforeach
            </nav>
        </div>
        <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white">
            @if($image)<img src="{{ $image }}" alt="{{ $title }}" class="max-h-96 w-full bg-[#E8EDF5] object-contain" referrerpolicy="no-referrer">@endif
            <div class="bg-[#213B73] p-5 text-white sm:p-7">
                <p class="text-sm font-medium text-white/80">{{ $event->event_type_display }} · {{ $statusLabel }}</p>
                <h1 class="mt-2 break-words text-2xl font-bold sm:text-4xl">{{ $title }}</h1>
                @if(filled($event->public_summary))<p class="mt-3 whitespace-pre-line break-words text-sm text-white/90">{{ $event->public_summary }}</p>@endif
            </div>
        </div>
        <div class="mt-4 grid gap-4 lg:grid-cols-[minmax(0,1fr)_320px]">
            <div class="space-y-4">
                @if($upcoming && $startsAt && $event->shouldShowCountdown())
                    <section id="eventCountdown" data-event-time="{{ $startsAt->toIso8601String() }}" class="rounded-xl border bg-white p-4">
                        <h2 class="font-semibold text-[#213B73]">{{ $sw ? 'Muda uliobaki' : 'Time remaining' }}</h2>
                        <div class="mt-3 grid grid-cols-4 gap-2 text-center">
                            @foreach(['days'=>$sw?'Siku':'Days','hours'=>$sw?'Saa':'Hours','minutes'=>$sw?'Dakika':'Minutes','seconds'=>$sw?'Sekunde':'Seconds'] as $key=>$label)
                                <div class="rounded-lg bg-slate-50 p-2"><p id="countdown-{{ $key }}" class="text-xl font-semibold tabular-nums text-[#213B73]">--</p><p class="text-xs text-slate-600">{{ $label }}</p></div>
                            @endforeach
                        </div>
                    </section>
                @elseif($completed || $active)
                    <p class="rounded-xl border bg-white p-4 text-sm font-semibold text-[#213B73]">{{ $completed ? ($sw ? 'Tukio hili limekamilika.' : 'This event has been completed.') : ($sw ? 'Tukio hili linaendelea.' : 'This event is happening now.') }}</p>
                @endif
                <section class="rounded-xl border bg-white p-4">
                    <h2 class="font-semibold text-[#213B73]">{{ $sw ? 'Taarifa za Tukio' : 'Event Information' }}</h2>
                    <dl class="mt-3 divide-y text-sm">
                        @foreach([($sw?'Tarehe':'Date')=>$event->event_date_display,($sw?'Muda':'Time')=>$event->time_display,($sw?'Ukumbi':'Venue')=>$event->full_venue_display,($sw?'Mavazi':'Dress Code')=>!$completed?$event->dress_code:null] as $label=>$value)
                            @if(filled($value))<div class="flex justify-between gap-3 py-3"><dt class="text-slate-600">{{ $label }}</dt><dd class="min-w-0 break-words text-right font-medium text-[#213B73]">{{ $value }}</dd></div>@endif
                        @endforeach
                    </dl>
                </section>
                @if($event->public_show_welcome && filled($event->welcome_message))
                    <section class="rounded-xl border bg-white p-4"><h2 class="font-semibold text-[#213B73]">{{ $sw?'Ujumbe wa Karibu':'Welcome Message' }}</h2><p class="mt-2 whitespace-pre-line break-words text-sm text-slate-600">{{ $event->welcome_message }}</p></section>
                @endif
                @if($event->public_show_program && filled($event->program))
                    <section class="rounded-xl border bg-white p-4"><h2 class="font-semibold text-[#213B73]">{{ $sw?'Ratiba':'Event Program' }}</h2><p class="mt-2 whitespace-pre-line break-words text-sm text-slate-600">{{ $event->program }}</p></section>
                @endif
            </div>
            @if($map || $phone)
                <aside class="self-start rounded-xl border bg-white p-4">
                    <h2 class="font-semibold text-[#213B73]">{{ $sw?'Msaada':'Event Actions' }}</h2>
                    <div class="mt-3 grid gap-2">
                        @if($map)<a href="{{ $map }}" target="_blank" rel="noopener noreferrer" class="btn bg-[#213B73] text-white">{{ $sw?'Maelekezo':'Directions' }}</a>@endif
                        @if($phone)<a href="tel:+{{ $phone }}" class="btn border text-[#213B73]">{{ $sw?'Wasiliana na Mwandalizi':'Contact Organizer' }}</a>@endif
                    </div>
                </aside>
            @endif
        </div>
    </div>
</section>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const box = document.getElementById('eventCountdown');
    if (!box) return;
    const target = new Date(box.dataset.eventTime).getTime();
    let timer;
    const update = () => {
        const remaining = Math.max(0, Math.floor((target - Date.now()) / 1000));
        if (!Number.isFinite(remaining)) { box.hidden = true; clearInterval(timer); return; }
        const values = {days:Math.floor(remaining/86400),hours:Math.floor(remaining/3600)%24,minutes:Math.floor(remaining/60)%60,seconds:remaining%60};
        for (const [key,value] of Object.entries(values)) document.getElementById('countdown-'+key).textContent = String(value).padStart(2,'0');
        if (!remaining) { box.hidden = true; clearInterval(timer); }
    };
    timer = setInterval(update,1000);
    update();
});
</script>
@endpush
