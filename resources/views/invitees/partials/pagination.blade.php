@if ($paginator instanceof \Illuminate\Pagination\Paginator && ($paginator->hasMorePages() || ! $paginator->onFirstPage()))
    @php
        $otherPages = collect(request()->only(['my_wishes_page', 'wishes_page', 'my_photos_page', 'gallery_page']))
            ->filter(fn ($value, $key) => $key !== $paginator->getPageName() && is_scalar($value) && filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false)
            ->all();
        $paginator->appends($otherPages)->appends(['lang' => $language]);
    @endphp
    <nav class="mt-4 flex items-center justify-between gap-2 border-t border-slate-100 pt-3" aria-label="{{ $paginationLabel }}">
        @if ($paginator->onFirstPage())
            <span class="rounded-lg px-3 py-2 text-sm text-slate-400" aria-disabled="true">{{ $language === 'sw' ? 'Iliyotangulia' : 'Previous' }}</span>
        @else
            <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="rounded-lg border border-slate-200 px-3 py-2 text-sm font-semibold text-[#213B73]">{{ $language === 'sw' ? 'Iliyotangulia' : 'Previous' }}</a>
        @endif
        <span class="text-xs text-slate-600">{{ $language === 'sw' ? 'Ukurasa' : 'Page' }} {{ $paginator->currentPage() }}</span>
        @if ($paginator->hasMorePages())
            <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="rounded-lg bg-[#213B73] px-3 py-2 text-sm font-semibold text-white">{{ $language === 'sw' ? 'Inayofuata' : 'Next' }}</a>
        @else
            <span class="rounded-lg px-3 py-2 text-sm text-slate-400" aria-disabled="true">{{ $language === 'sw' ? 'Inayofuata' : 'Next' }}</span>
        @endif
    </nav>
@endif
