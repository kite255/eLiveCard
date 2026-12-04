<?php

namespace App\Support;

use App\Models\Event;

final class InvitationCalendar
{
    public static function available(?Event $event): bool
    {
        return $event !== null
            && in_array($event->display_status, [Event::STATUS_ACTIVE, Event::STATUS_UPCOMING], true)
            && $event->event_date !== null;
    }

    public static function providerUrls(Event $event): array
    {
        if (! self::available($event)) {
            return [];
        }

        $start = $event->starts_at;
        // Provider compose forms require an end. Do not silently invent a duration.
        if ($event->start_time && ! $event->end_time) {
            return [];
        }

        $allDay = ! $event->start_time;
        $end = $allDay ? $start->copy()->addDay() : $event->ends_at;
        $location = implode(', ', array_filter(array_unique([
            trim((string) $event->venue_name),
            trim((string) $event->venue_address),
        ])));
        $utcFormat = 'Ymd\\THis\\Z';
        $dates = $allDay
            ? $start->format('Ymd').'/'.$end->format('Ymd')
            : $start->copy()->utc()->format($utcFormat).'/'.$end->copy()->utc()->format($utcFormat);
        $google = [
            'action' => 'TEMPLATE',
            'text' => (string) $event->title,
            'dates' => $dates,
            'location' => $location,
        ];
        $outlook = [
            'path' => '/calendar/action/compose',
            'rru' => 'addevent',
            'subject' => (string) $event->title,
            'startdt' => $allDay ? $start->toDateString() : $start->copy()->utc()->toIso8601String(),
            'enddt' => $allDay ? $end->toDateString() : $end->copy()->utc()->toIso8601String(),
            'allday' => $allDay ? 'true' : 'false',
            'location' => $location,
        ];

        return [
            'google' => 'https://calendar.google.com/calendar/render?'.http_build_query($google, '', '&', PHP_QUERY_RFC3986),
            'outlook' => 'https://outlook.live.com/calendar/0/deeplink/compose?'.http_build_query($outlook, '', '&', PHP_QUERY_RFC3986),
        ];
    }

    public static function contents(Event $event): string
    {
        $start = $event->starts_at;
        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//eLive Company Limited//eLive Card//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:'.hash('sha256', config('app.url').'|event|'.$event->getKey()).'@elive.co.tz',
            'DTSTAMP:'.now()->utc()->format('Ymd\THis\Z'),
            'SUMMARY:'.self::escape((string) $event->title),
        ];

        if ($event->start_time) {
            $lines[] = 'DTSTART:'.$start->copy()->utc()->format('Ymd\THis\Z');
            if ($event->end_time) {
                $lines[] = 'DTEND:'.$event->ends_at->copy()->utc()->format('Ymd\THis\Z');
            }
        } else {
            $lines[] = 'DTSTART;VALUE=DATE:'.$start->format('Ymd');
            $lines[] = 'DTEND;VALUE=DATE:'.$start->copy()->addDay()->format('Ymd');
        }

        $location = implode(', ', array_filter(array_unique([
            trim((string) $event->venue_name),
            trim((string) $event->venue_address),
        ])));
        if ($location !== '') {
            $lines[] = 'LOCATION:'.self::escape($location);
        }

        $lines[] = 'CLASS:PRIVATE';
        $lines[] = 'END:VEVENT';
        $lines[] = 'END:VCALENDAR';

        return implode("\r\n", array_map([self::class, 'fold'], $lines))."\r\n";
    }

    private static function escape(string $value): string
    {
        return str_replace(
            ["\\", "\r\n", "\r", "\n", ';', ','],
            ["\\\\", '\\n', '\\n', '\\n', '\\;', '\\,'],
            $value
        );
    }

    private static function fold(string $line): string
    {
        $parts = [];
        while (strlen($line) > 75) {
            $part = mb_strcut($line, 0, 75, 'UTF-8');
            $parts[] = $part;
            $line = ' '.substr($line, strlen($part));
        }
        $parts[] = $line;

        return implode("\r\n", $parts);
    }
}
