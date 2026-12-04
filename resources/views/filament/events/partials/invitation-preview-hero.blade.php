        @if ($imageUrl && !$showGradient)
            <div x-show="!failed" class="mb-2 overflow-hidden rounded-xl bg-white">
                <img src="{{ $imageUrl }}" alt="Event cover" referrerpolicy="no-referrer"
                    x-on:error="failed = true" style="width:100%;{{ $coverFit === 'original' ? 'height:auto' : 'max-height:224px;object-fit:contain' }}">
            </div>
        @endif

        <div class="relative isolate overflow-hidden rounded-xl p-4 text-white"
            style="background:#213B73;overflow-wrap:anywhere;"
            x-bind:style="{{ $imageUrl && $showGradient ? ($coverFit === 'original' ? "!failed ? 'display:grid;grid-template-columns:minmax(0,1fr);padding:0' : ''" : "!failed ? 'display:flex;flex-direction:column;justify-content:flex-end;min-height:220px;padding-top:5rem' : ''") : "''" }}">
            @if ($imageUrl && $showGradient)
                <img src="{{ $imageUrl }}" alt="" referrerpolicy="no-referrer"
                    x-show="!failed" x-on:error="failed = true"
                    style="{{ $coverFit === 'original' ? 'position:relative;grid-area:1/1;align-self:start;width:100%;height:auto;object-fit:contain' : 'position:absolute;inset:0;width:100%;height:100%;object-fit:'.$coverFit.';object-position:'.$coverObjectPosition }};z-index:-2">
                <div x-show="!failed" aria-hidden="true"
                    style="position:absolute;inset:0;z-index:-1;background:{{ $gradient }}"></div>
            @endif
            <div x-bind:style="{{ $imageUrl && $showGradient ? ($coverFit === 'original' ? "!failed ? 'text-align:left;grid-area:1/1;align-self:end;min-width:0;padding:1rem' : 'text-align:center'" : "!failed ? 'text-align:left' : 'text-align:center'") : "'text-align:center'" }}"
                @if ($imageUrl && $showGradient && $lowOpacity) style="text-shadow:0 1px 3px #000,0 0 7px rgba(0,0,0,.9)" @endif>
                <p class="text-xl font-semibold leading-tight">{{ $eventTitle }}</p>
                @if (filled($dateLabel))
                    <p class="mt-2 text-sm">{{ $dateLabel }}</p>
                @endif
                @if (filled($venue) || filled($venueAddress ?? null))
                    <p class="mt-2 text-sm">{{ $venue }}</p>
                    @if (filled($venueAddress ?? null) && $venueAddress !== $venue)
                        <p class="text-xs">{{ $venueAddress }}</p>
                    @endif
                @endif
                @if (($directionsAvailable ?? false) || $calendarAvailable)
                    <div class="mt-3 flex gap-2">
                        @if ($directionsAvailable ?? false)
                            <button type="button" disabled class="flex flex-1 min-h-[44px] items-center justify-center gap-1 rounded-lg border px-2 text-xs font-semibold" style="color:white;border-color:rgba(255,255,255,.55);background:rgba(12,23,44,.35)">
                                <x-heroicon-o-map-pin class="h-4 w-4"/> Directions
                            </button>
                        @endif
                        @if ($calendarAvailable)
                            <button type="button" disabled class="flex flex-1 min-h-[44px] items-center justify-center gap-1 rounded-lg border px-2 text-xs font-semibold" style="color:white;border-color:rgba(255,255,255,.55);background:rgba(12,23,44,.35)">
                                <x-heroicon-o-calendar-days class="h-4 w-4"/> Add to calendar
                            </button>
                        @endif
                    </div>
                @endif
                @if ($showHeroMessage)
                    <p class="mt-2 text-sm">{{ $message }}</p>
                @endif
            </div>
        </div>
