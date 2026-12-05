        @php
            [$heroEyebrow, $heroTitle] = \App\Support\InvitationCoverPreview::headingParts($eventTitle);
        @endphp
        @include('invitees.partials.hero-layout-styles')
        <div data-hero-layout="{{ $heroLayout ?? 'modern' }}" data-hero-alignment="{{ $heroAlignment ?? 'center' }}" class="relative overflow-hidden rounded-xl text-white"
            x-bind:class="{ 'hero-overlay-grid': {{ ($heroLayout ?? 'modern') === 'classic' && $imageUrl ? 'true' : 'false' }} && !failed }"
            style="background:#213B73;overflow-wrap:anywhere;">
            @if ($imageUrl)
                <div x-show="!failed" data-cover-fit="{{ $coverFit }}" data-cover-position="{{ $coverObjectPosition }}" class="relative overflow-hidden hero-preview-photo {{ $coverFit === 'original' ? 'is-original' : '' }}" style="{{ $coverFit === 'original' ? '' : (($showGradient || ($heroLayout ?? 'modern') === 'classic') ? 'height:220px' : 'background:white') }}">
                    @if ($coverFit === 'contain' && ($showGradient || ($heroLayout ?? 'modern') === 'classic'))
                        <img class="hero-blend-backdrop" src="{{ $imageUrl }}" alt="" aria-hidden="true" referrerpolicy="no-referrer">
                    @endif
                    <img class="hero-preview-foreground" src="{{ $imageUrl }}" alt="Event cover" referrerpolicy="no-referrer" x-on:error="failed = true"
                        style="{{ $coverFit === 'original' ? 'display:block;width:100%;height:auto' : (($showGradient || ($heroLayout ?? 'modern') === 'classic') ? 'width:100%;height:100%;object-fit:'.$coverFit.';object-position:'.$coverObjectPosition : 'width:100%;max-height:224px;object-fit:contain') }}">
                    @if ($showGradient && ($heroLayout ?? 'modern') !== 'classic')
                        <div aria-hidden="true" style="position:absolute;inset:0;pointer-events:none;background:{{ $photoGradient }}"></div>
                    @endif
                </div>
            @endif
            @if (($heroLayout ?? 'modern') === 'classic' && $imageUrl && $showGradient)
                <div x-show="!failed" class="classic-hero-gradient" data-classic-gradient aria-hidden="true" style="background:{{ $classicPhotoGradient }}"></div>
            @endif
            <div class="p-4 hero-layout-info" style="text-align:{{ $heroAlignment ?? 'center' }}">
                @if (($heroLayout ?? 'modern') !== 'classic' && $heroEyebrow !== '')<p class="text-xs font-medium uppercase tracking-wide text-white/80">{{ $heroEyebrow }}</p>@endif
                <p class="text-2xl font-semibold leading-tight">{{ ($heroLayout ?? 'modern') === 'classic' ? $eventTitle : $heroTitle }}</p>
                @if (filled($dateLabel) || filled($timeLabel ?? null))
                    <div class="mt-2 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 text-sm">
                        @if (filled($dateLabel))<span class="inline-flex items-center gap-1.5">@include('invitees.partials.outline-icon', ['iconName' => 'date']) {{ $dateLabel }}</span>@endif
                        @if (filled($timeLabel ?? null))<span class="inline-flex items-center gap-1.5">@include('invitees.partials.outline-icon', ['iconName' => 'time']) {{ $timeLabel }}</span>@endif
                    </div>
                @endif
                @if (filled($venue) || filled($venueAddress ?? null))
                    <div class="mt-2 flex items-center justify-center gap-2 text-sm">
                        @include('invitees.partials.outline-icon', ['iconName' => 'location'])
                        <div class="min-w-0">
                            @if (filled($venue))<p class="font-medium">{{ $venue }}</p>@endif
                            @if (filled($venueAddress ?? null) && $venueAddress !== $venue)<p class="text-xs text-white/80">{{ $venueAddress }}</p>@endif
                        </div>
                    </div>
                @endif
                @if ($showHeroMessage)<p class="mt-2 text-sm">{{ $message }}</p>@endif
            </div>
        </div>
        @if (($directionsAvailable ?? false) || $calendarAvailable)
            <div class="mt-2 flex gap-2">
                @if ($directionsAvailable ?? false)
                    <button type="button" disabled class="flex min-h-[44px] min-w-0 flex-1 items-center justify-center gap-1 rounded-xl border px-2 text-xs font-semibold" style="color:#213B73;border-color:#CBD5E1;background:white">@include('invitees.partials.outline-icon', ['iconName' => 'location']) Directions</button>
                @endif
                @if ($calendarAvailable)
                    <button type="button" disabled class="flex min-h-[44px] min-w-0 flex-1 items-center justify-center gap-1 rounded-xl border px-2 text-xs font-semibold" style="color:#213B73;border-color:#CBD5E1;background:white">@include('invitees.partials.outline-icon', ['iconName' => 'calendar']) Add to calendar</button>
                @endif
            </div>
        @endif
