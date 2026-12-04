<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Support\Carbon;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;

final class InvitationCoverPreview
{
    public static function imageUrl(mixed $state, ?Event $record): ?string
    {
        $cover = is_array($state) ? reset($state) : $state;

        if ($cover instanceof TemporaryUploadedFile) {
            try {
                return $cover->temporaryUrl();
            } catch (Throwable) {
                return null;
            }
        }

        // Only resolve the current event's stored image, never an arbitrary form-supplied path.
        $stored = $record?->cover_image;
        $stored = is_array($stored) ? reset($stored) : $stored;

        if (! is_string($cover) || $cover === '' || $cover !== $stored) {
            return null;
        }

        $url = $record?->cover_image_url;

        if (! is_string($url)) {
            return null;
        }

        return in_array(parse_url($url, PHP_URL_SCHEME), ['http', 'https'], true)
            || (str_starts_with($url, '/') && ! str_starts_with($url, '//'))
            ? $url
            : null;
    }

    public static function appearance(array $state): array
    {
        $event = new Event([
            'show_cover_image' => (bool) ($state['show_cover_image'] ?? true),
            'show_cover_gradient' => (bool) ($state['show_cover_gradient'] ?? true),
            'cover_gradient_color' => $state['cover_gradient_color'] ?? null,
            'cover_gradient_opacity' => $state['cover_gradient_opacity'] ?? null,
        ]);

        $color = $event->effectiveCoverGradientColor();
        $alphas = $event->coverGradientAlphaStops();
        $rgb = implode(', ', array_map('hexdec', str_split(substr($color, 1), 2)));
        $top = $color === Event::DEFAULT_COVER_GRADIENT_COLOR ? '15, 23, 42' : $rgb;
        $bottom = $color === Event::DEFAULT_COVER_GRADIENT_COLOR ? '12, 23, 44' : $rgb;

        return [
            'showCover' => $event->shouldShowCoverImage(),
            'showGradient' => $event->shouldShowCoverGradient(),
            'gradient' => "linear-gradient(180deg, rgba($top, {$alphas[0]}) 0%, rgba($top, {$alphas[1]}) 40%, rgba($bottom, {$alphas[2]}) 100%)",
            'lowOpacity' => $alphas[2] < 0.75,
        ];
    }

    public static function dateLabel(mixed $date, mixed $time, bool $completed): string
    {
        try {
            $parts = [];
            if (filled($date)) {
                $parts[] = Carbon::parse($date)->format('d F Y');
            }
            if (! $completed && filled($time)) {
                $parts[] = Carbon::parse($time)->format('h:i A');
            }

            return implode(' · ', $parts);
        } catch (Throwable) {
            return '';
        }
    }
}
