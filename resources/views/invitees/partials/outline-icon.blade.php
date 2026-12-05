<svg class="shrink-0" width="{{ $iconSize ?? 16 }}" height="{{ $iconSize ?? 16 }}" style="width:{{ $iconSize ?? 16 }}px;height:{{ $iconSize ?? 16 }}px" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
    @switch($iconName)
        @case('view')
            <path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Z"/><circle cx="12" cy="12" r="3"/>
            @break
        @case('download')
            <path d="M12 3v12m-5-5 5 5 5-5M4 16v4h16v-4"/>
            @break
        @case('ticket')
            <path d="M3 6h18v4a2 2 0 0 0 0 4v4H3v-4a2 2 0 0 0 0-4Z"/><path d="M15 6v3m0 3v2m0 3v1"/>
            @break
        @case('dress')
            <path d="m8 3-5 3-2 5 5 2v8h12v-8l5-2-2-5-5-3c0 5-8 5-8 0Z"/>
            @break
        @case('camera')
            <rect x="3" y="6" width="18" height="15" rx="2"/><path d="m8 6 2-3h4l2 3"/><circle cx="12" cy="13" r="4"/>
            @break
        @case('date')
        @case('calendar')
            <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M7 3v4m10-4v4M3 10h18"/>
            @if ($iconName === 'calendar')<path d="M12 13v5m-2.5-2.5h5"/>@endif
            @break
        @case('time')
            <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
            @break
        @case('location')
            <path d="M20 10c0 5-8 11-8 11S4 15 4 10a8 8 0 1 1 16 0Z"/><circle cx="12" cy="10" r="2.5"/>
            @break
        @case('rsvp')
            <circle cx="12" cy="12" r="9"/><path d="m8 12 3 3 5-6"/>
            @break
        @case('story')
            <path d="M12 6c-3-3-7-3-10-2v15c4-1 7 0 10 2 3-2 6-3 10-2V4c-3-1-7-1-10 2Zm0 0v15"/>
            @break
        @case('program')
            <rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V2h6v2M9 10h6m-6 4h6m-6 4h4"/>
            @break
        @case('wishes')
            <path d="M21 11a8 8 0 0 1-8 8H8l-5 3 1-6a8 8 0 1 1 17-5Z"/><path d="M8 11h8"/>
            @break
        @case('contact')
            <path d="M7 3 4 4c-3 3 1 10 4 13s10 7 13 4l1-3-5-3-2 2c-3-1-6-4-7-7l2-2Z"/>
            @break
        @case('gallery')
            <rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8" cy="8" r="2"/><path d="m3 18 6-6 4 4 3-3 5 5"/>
            @break
        @default
            <circle cx="12" cy="12" r="9"/><path d="M12 11v5m0-8v.1"/>
    @endswitch
</svg>
