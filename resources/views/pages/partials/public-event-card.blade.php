@php
    $title = $event->invitationTitle($language);
    $url = route('events.show', ['event' => $event, 'lang' => $language]);
    $image = $event->shouldShowCoverImage() ? $event->cover_image_url : null;
@endphp
<article class="flex min-w-0 flex-col overflow-hidden rounded-xl border border-slate-200 bg-white">
    <a href="{{ $url }}" class="block overflow-hidden bg-[#E8EDF5]">
        @if ($image)
            <img src="{{ $image }}" alt="{{ $title }}" loading="lazy" decoding="async" referrerpolicy="no-referrer" class="aspect-video w-full object-cover" style="object-position:{{ $event->effectiveCoverImageObjectPosition() }}">
        @else
            <div class="flex aspect-video items-center justify-center bg-[#213B73] text-white" aria-hidden="true">
                <svg width="42" height="42" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.4"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/></svg>
            </div>
        @endif
    </a>
    <div class="flex flex-1 flex-col gap-2 p-4">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <span class="text-slate-600">{{ $event->event_type_display }}</span>
            <span class="font-semibold {{ $group === 'active' ? 'text-emerald-700' : ($group === 'upcoming' ? 'text-orange-700' : 'text-slate-600') }}">{{ $tabs[$group] }}</span>
        </div>
        <h3 class="break-words text-lg font-semibold leading-tight text-[#213B73]"><a href="{{ $url }}">{{ $title }}</a></h3>
        @if ($event->event_date)
            <p class="text-sm text-slate-600">{{ $event->event_date->format('d M Y') }}@if($event->start_time) · {{ $event->start_time->format('h:i A') }}@endif</p>
        @endif
        @if (filled($event->venue_name))<p class="break-words text-sm text-slate-600">{{ $event->venue_name }}</p>@endif
        @if (filled($event->public_summary))<p class="line-clamp-2 break-words text-sm text-slate-600">{{ $event->public_summary }}</p>@endif
        <a href="{{ $url }}" class="mt-auto flex min-h-[44px] items-center justify-between border-t border-slate-100 pt-2 text-sm font-semibold text-[#213B73]">{{ $sw ? 'Tazama Tukio' : 'View Event' }} <span aria-hidden="true">→</span></a>
    </div>
</article>
