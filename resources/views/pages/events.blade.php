@extends('layouts.public')

@section('title', ($language === 'sw' ? 'Matukio' : 'Events').' | eLive Card')
@section('description', 'Explore celebrations published by their organizers on eLive Card.')

@section('content')
<style>
    .public-event-preview {
        display: grid;
        grid-auto-flow: column;
        grid-auto-columns: minmax(0, 82%);
        gap: 12px;
        overflow-x: auto;
        scroll-snap-type: x proximity;
        overscroll-behavior-inline: contain;
        padding-bottom: 6px;
    }
    .public-event-preview > article { scroll-snap-align: start; }
    @media (min-width: 640px) {
        .public-event-preview {
            grid-auto-flow: row;
            grid-auto-columns: auto;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            overflow: visible;
            padding-bottom: 0;
        }
    }
    @media (min-width: 1024px) {
        .public-event-preview { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }
</style>
@php
    $sw = $language === 'sw';
    $tabs = ['all' => $sw ? 'Yote' : 'All Events', 'active' => $sw ? 'Yanayoendelea' : 'Happening Now', 'upcoming' => $sw ? 'Yajayo' : 'Upcoming', 'completed' => $sw ? 'Yaliyokamilika' : 'Completed'];
    $filters = array_filter(['lang' => $language, 'q' => $search, 'type' => $type], fn ($value) => $value !== '');
    $groups = ['active' => $activeEvents, 'upcoming' => $upcomingEvents, 'completed' => $completedEvents];
    $hasEvents = collect($groups)->contains(fn ($events) => $events && $events->total() > 0);
@endphp
<section class="bg-[#F8FAFC] py-4 sm:py-8">
    <div class="container-shell">
        <h1 class="text-2xl font-bold tracking-tight text-[#213B73] sm:text-4xl">{{ $sw ? 'Gundua Matukio' : 'Explore Events' }}</h1>
        <form method="GET" action="{{ route('events.index') }}" class="mt-6 grid gap-2 rounded-xl border border-slate-200 bg-white p-3 sm:grid-cols-[minmax(0,1fr)_minmax(160px,220px)_auto]">
            <input type="hidden" name="lang" value="{{ $language }}">
            <input type="hidden" name="status" value="{{ $status }}">
            <input type="search" name="q" maxlength="120" value="{{ $search }}" aria-label="{{ $sw ? 'Tafuta tukio' : 'Search events' }}" placeholder="{{ $sw ? 'Tafuta tukio au ukumbi...' : 'Search event or venue...' }}" class="min-h-[44px] min-w-0 rounded-lg border border-slate-300 px-3 text-sm">
            <select name="type" aria-label="{{ $sw ? 'Aina ya tukio' : 'Event type' }}" class="min-h-[44px] min-w-0 rounded-lg border border-slate-300 bg-white px-3 text-sm">
                <option value="">{{ $sw ? 'Aina zote' : 'All Event Types' }}</option>
                @foreach (\App\Models\Event::eventTypes() as $value => $label)
                    <option value="{{ $value }}" @selected($type === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <button class="min-h-[44px] rounded-lg bg-[#213B73] px-5 text-sm font-semibold text-white">{{ $sw ? 'Tafuta' : 'Search' }}</button>
        </form>
        <nav aria-label="{{ $sw ? 'Hali ya tukio' : 'Event status' }}" class="mt-3 flex flex-wrap items-center gap-2">
            @foreach ($tabs as $key => $label)
                <a href="{{ route('events.index', array_merge($filters, ['status' => $key])) }}" @if($status === $key) aria-current="page" @endif class="rounded-lg border px-3 py-2 text-sm font-semibold {{ $status === $key ? 'border-[#213B73] bg-[#213B73] text-white' : 'border-slate-200 bg-white text-slate-600' }}">{{ $label }}</a>
            @endforeach
            @if ($search !== '' || $type !== '')
                <a href="{{ route('events.index', ['lang' => $language, 'status' => $status]) }}" class="px-2 py-2 text-sm text-[#213B73]">{{ $sw ? 'Ondoa vichujio' : 'Clear filters' }}</a>
            @endif
        </nav>
        @foreach ($groups as $group => $events)
            @if ($events && $events->total() > 0)
                <section class="mt-6 min-w-0" aria-labelledby="group-{{ $group }}">
                    <div class="mb-3 flex items-center justify-between gap-2">
                        <h2 id="group-{{ $group }}" class="text-lg font-semibold text-[#213B73]">{{ $tabs[$group] }} <span class="text-sm font-normal text-slate-500">({{ $events->total() }})</span></h2>
                        @if ($overview && $events->total() > 1)
                            <a data-view-all="{{ $group }}" href="{{ route('events.index', array_merge($filters, ['status' => $group])) }}" class="inline-flex min-h-[44px] shrink-0 items-center gap-1 text-sm font-semibold text-[#213B73]">{{ $sw ? 'Tazama yote' : 'View all' }} <span aria-hidden="true">→</span></a>
                        @endif
                    </div>
                    @php
                        $scrollable = $overview && $events->count() >= 4;
                    @endphp
                    <div data-event-layout="{{ $scrollable ? 'preview-scroll' : 'grid' }}" class="{{ $scrollable ? 'public-event-preview' : 'grid gap-4 sm:grid-cols-2 lg:grid-cols-3' }}">
                        @foreach ($events as $event)
                            @include('pages.partials.public-event-card', ['group' => $group])
                        @endforeach
                    </div>
                    @if (!$overview && $events->hasPages())<div class="mt-4">{{ $events->links() }}</div>@endif
                </section>
            @endif
        @endforeach
        @unless ($hasEvents)
            <div class="mt-6 rounded-xl border border-slate-200 bg-white p-8 text-center">
                <h2 class="font-semibold text-[#213B73]">{{ $sw ? 'Hakuna matukio yanayolingana' : 'No matching public events' }}</h2>
                <p class="mt-2 text-sm text-slate-600">{{ $sw ? 'Jaribu kubadili vichujio au tembelea tena baadaye.' : 'Try changing your filters or check back later.' }}</p>
            </div>
        @endunless
    </div>
</section>
@endsection
