@php
    $onPublicEventPage = request()->routeIs('events.index', 'events.show');
    $menuLanguage = $onPublicEventPage ? ($language ?? $eventsLanguage) : $eventsLanguage;
@endphp
@if ($onPublicEventPage)
    <div data-public-event-language-menu="{{ $languageMenuPlacement }}" class="flex flex-wrap items-center gap-2 text-sm">
        <span class="font-medium text-slate-600">{{ $menuLanguage === 'sw' ? 'Lugha' : 'Language' }}</span>
        @foreach (['en' => 'English', 'sw' => 'Kiswahili'] as $code => $label)
            <a href="{{ request()->fullUrlWithQuery(['lang' => $code]) }}" lang="{{ $code }}" @if($menuLanguage === $code) aria-current="true" @endif class="inline-flex min-h-[44px] items-center rounded-lg px-2 font-semibold {{ $menuLanguage === $code ? 'bg-[#213B73] text-white' : 'text-[#213B73]' }}">{{ $label }}</a>
        @endforeach
    </div>
@endif
