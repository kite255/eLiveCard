@php
    $message = trim((string) $message);
    $excerpt = \Illuminate\Support\Str::limit(\Illuminate\Support\Str::squish($message), 160, '…', preserveWords: true);
    $isLong = \Illuminate\Support\Str::length(\Illuminate\Support\Str::squish($message)) > 160;
    $sw = ($language ?? 'en') === 'sw';
@endphp
@if ($isLong)
    <details class="group">
        <summary class="cursor-pointer text-sm leading-6" style="color:#475569;list-style:none">
            <span class="group-open:hidden">{{ $excerpt }}</span>
            <span class="mt-1 block font-semibold" style="color:#213B73">
                <span class="group-open:hidden">{{ $sw ? 'Soma zaidi' : 'Read more' }}</span>
                <span class="hidden group-open:inline">{{ $sw ? 'Soma kidogo' : 'Read less' }}</span>
            </span>
        </summary>
        <p class="mt-2 whitespace-pre-line text-sm leading-6" style="color:#475569">{{ $message }}</p>
    </details>
@else
    <p class="whitespace-pre-line text-sm leading-6" style="color:#475569">{{ $message }}</p>
@endif
