<?php

namespace App\Support;

use App\Models\Event;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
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

    public static function guestDisplayName(?string $name): string
    {
        $name = trim((string) $name);

        // Preserve deliberately mixed-case spelling; normalize all-caps names for display only.
        return $name === Str::upper($name) ? Str::title(Str::lower($name)) : Str::ucfirst($name);
    }

    public static function classicPhotoGradient(?Event $event): string
    {
        $color = $event?->effectiveCoverGradientColor() ?? Event::DEFAULT_COVER_GRADIENT_COLOR;
        $rgb = implode(', ', array_map('hexdec', str_split(substr($color, 1), 2)));
        $top = $color === Event::DEFAULT_COVER_GRADIENT_COLOR ? '15, 23, 42' : $rgb;
        $bottom = $color === Event::DEFAULT_COVER_GRADIENT_COLOR ? '12, 23, 44' : $rgb;
        $alpha = $event?->coverGradientAlphaStops()[2] ?? 0.94;
        // Scale the configured opacity rather than clamp it, so the slider stays responsive.
        $end = round($alpha * 0.76, 3);
        $middle = round($end * 0.48, 3);
        $start = round($end * 0.12, 3);

        return "linear-gradient(180deg, rgba($top, 0) 0%, rgba($top, $start) 25%, rgba($top, $middle) 58%, rgba($bottom, $end) 100%)";
    }

    public static function appearance(array $state): array
    {
        $event = new Event([
            'show_hero_message' => array_key_exists('show_hero_message', $state) ? (bool) $state['show_hero_message'] : true,
            'cover_image_position' => $state['cover_image_position'] ?? 'center',
            'cover_image_horizontal_position' => $state['cover_image_horizontal_position'] ?? 'center',
            'cover_image_fit' => $state['cover_image_fit'] ?? 'cover',
            'hero_layout' => $state['hero_layout'] ?? 'modern',
            'hero_text_alignment' => $state['hero_text_alignment'] ?? 'auto',
            'show_cover_image' => (bool) ($state['show_cover_image'] ?? true),
            'show_cover_gradient' => array_key_exists('show_cover_gradient', $state) ? (bool) $state['show_cover_gradient'] : true,
            'cover_gradient_color' => $state['cover_gradient_color'] ?? null,
            'cover_gradient_opacity' => $state['cover_gradient_opacity'] ?? null,
        ]);

        $color = $event->effectiveCoverGradientColor();
        $alphas = $event->coverGradientAlphaStops();
        $rgb = implode(', ', array_map('hexdec', str_split(substr($color, 1), 2)));
        $top = $color === Event::DEFAULT_COVER_GRADIENT_COLOR ? '15, 23, 42' : $rgb;
        $bottom = $color === Event::DEFAULT_COVER_GRADIENT_COLOR ? '12, 23, 44' : $rgb;

        return [
            'showHeroMessage' => $event->shouldShowHeroMessage(),
            'coverPosition' => $event->effectiveCoverImagePosition(),
            'coverObjectPosition' => $event->effectiveCoverImageObjectPosition(),
            'coverFit' => $event->effectiveCoverImageFit(),
            'heroLayout' => $event->effectiveHeroLayout(),
            'heroAlignment' => $event->effectiveHeroTextAlignment(),
            'showCover' => $event->shouldShowCoverImage(),
            'showGradient' => $event->shouldShowCoverGradient(),
            'gradient' => "linear-gradient(180deg, rgba($top, {$alphas[0]}) 0%, rgba($top, {$alphas[1]}) 40%, rgba($bottom, {$alphas[2]}) 100%)",
            'classicPhotoGradient' => self::classicPhotoGradient($event),
            'photoGradient' => "linear-gradient(180deg, rgba($top, 0) 0%, rgba($top, 0) 45%, rgba($bottom, {$alphas[2]}) 100%)",
            'lowOpacity' => $alphas[2] < 0.75,
        ];
    }

    public static function headingParts(string $title): array
    {
        // Only separate explicit known prefixes; never infer names or alter stored titles.
        if (preg_match('/^(The wedding of|Wedding of|Harusi ya)\s+(.+)$/iu', trim($title), $matches)) {
            return [$matches[1], $matches[2]];
        }

        return ['', $title];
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
    public static function pageSections(array $state): array
    {
        $completed = ($state['status'] ?? null) === Event::STATUS_COMPLETED;
        $startsAt = null;
        try {
            if (filled($state['event_date'] ?? null) && filled($state['start_time'] ?? null)) {
                $startsAt = Carbon::parse(Carbon::parse($state['event_date'])->toDateString().' '.Carbon::parse($state['start_time'])->format('H:i:s'));
            }
        } catch (Throwable) {
            // Incomplete form dates do not prevent previewing.
        }

        $story = ($state['love_story_en'] ?? null) ?: ($state['love_story_sw'] ?? null);
        $program = trim((string) ($state['program'] ?? ''));
        $phone = preg_replace('/\D+/', '', (string) ($state['organizer_phone'] ?? ''));
        $enabled = fn (string $key): bool => (bool) ($state[$key] ?? true);
        $sections = [];

        if (! $completed) {
            $sections['rsvp'] = 'RSVP';
        }
        if (($state['show_love_story'] ?? false) && filled($story)) {
            $sections['story'] = 'Our Story';
        }
        if ($enabled('show_program') && $program !== '') {
            $sections['program'] = 'Program';
        }
        if ($enabled('show_wishes')) {
            $sections['wishes'] = 'Wishes';
        }
        if ($enabled('show_photo_upload')) {
            $sections['gallery'] = 'Gallery';
        }
        if ($enabled('show_organizer_contact') && $phone !== '') {
            $sections['contact'] = 'Contact';
        }

        $calendarAvailable = false;
        try {
            $previewEvent = new Event([
                'status' => $state['status'] ?? Event::STATUS_DRAFT,
                'event_date' => $state['event_date'] ?? null,
                'start_time' => $state['start_time'] ?? null,
                'end_time' => $state['end_time'] ?? null,
            ]);
            $calendarAvailable = InvitationCalendar::available($previewEvent);
        } catch (Throwable) {
            // Incomplete date inputs should not interrupt the preview.
        }

        return [
            'calendarAvailable' => $calendarAvailable,
            'completed' => $completed,
            'inProgress' => ! $completed && ($state['status'] ?? null) === Event::STATUS_ACTIVE && $startsAt && $startsAt->lte(now()),
            'sections' => $sections,
            'story' => $story,
            'programItems' => $program === '' ? [] : preg_split('/\r\n|\r|\n/', $program),
            'countdown' => ! $completed && $enabled('show_countdown') && $startsAt?->isFuture() ? $startsAt->toIso8601String() : null,
        ];
    }
}
