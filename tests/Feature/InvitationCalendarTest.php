<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Support\InvitationCalendar;
use Tests\TestCase;

class InvitationCalendarTest extends TestCase
{
    public function test_calendar_availability_respects_event_lifecycle(): void
    {
        $event = new Event(['status' => Event::STATUS_ACTIVE, 'event_date' => now()->addDays(5)->toDateString()]);
        $this->assertTrue(InvitationCalendar::available($event));
        foreach ([Event::STATUS_COMPLETED, Event::STATUS_DRAFT, Event::STATUS_CANCELLED] as $status) {
            $event->status = $status;
            $this->assertFalse(InvitationCalendar::available($event));
        }
        $this->assertFalse(InvitationCalendar::available(null));
        $event->status = Event::STATUS_ACTIVE;
        $event->event_date = now()->subDays(2)->toDateString();
        $this->assertFalse(InvitationCalendar::available($event));
    }

    public function test_calendar_uses_configured_times_and_overnight_end(): void
    {
        $event = new Event([
            'title' => 'Evening celebration',
            'event_date' => '2027-01-15',
            'start_time' => '19:00',
            'end_time' => '01:00',
            'venue_name' => 'Celebration Hall',
        ]);
        $ics = InvitationCalendar::contents($event);
        $this->assertStringContainsString('DTSTART:'.$event->starts_at->copy()->utc()->format('Ymd\THis\Z'), $ics);
        $this->assertStringContainsString('DTEND:'.$event->starts_at->copy()->addHours(6)->utc()->format('Ymd\THis\Z'), $ics);
        $this->assertStringContainsString("LOCATION:Celebration Hall\r\n", $ics);
    }

    public function test_missing_times_do_not_invent_event_duration(): void
    {
        $event = new Event(['title' => 'Celebration', 'event_date' => '2027-01-15']);
        $this->assertStringContainsString("DTSTART;VALUE=DATE:20270115\r\n", InvitationCalendar::contents($event));
        $this->assertStringContainsString("DTEND;VALUE=DATE:20270116\r\n", InvitationCalendar::contents($event));
        $event->start_time = '16:00';
        $this->assertStringNotContainsString('DTEND', InvitationCalendar::contents($event));
    }

    public function test_calendar_escapes_text_and_excludes_guest_secrets(): void
    {
        $event = new Event(['title' => "Wedding, Reception\nVIP; Hall", 'event_date' => '2027-01-15']);
        $ics = InvitationCalendar::contents($event);
        $this->assertStringContainsString('SUMMARY:Wedding\\, Reception\\nVIP\\; Hall', $ics);
        $this->assertStringNotContainsString('URL:', $ics);
        $this->assertStringContainsString('CLASS:PRIVATE', $ics);
        foreach (explode("\r\n", $ics) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
        }
    }
    public function test_provider_links_contain_only_encoded_event_details(): void
    {
        $event = new Event([
            'status' => Event::STATUS_ACTIVE,
            'title' => 'Wedding & Reception',
            'event_date' => now()->addDays(5)->toDateString(),
            'start_time' => '19:00',
            'end_time' => '01:00',
            'venue_name' => 'Grand Hall',
        ]);

        $urls = InvitationCalendar::providerUrls($event);
        $this->assertSame('calendar.google.com', parse_url($urls['google'], PHP_URL_HOST));
        $this->assertSame('outlook.live.com', parse_url($urls['outlook'], PHP_URL_HOST));
        parse_str(parse_url($urls['google'], PHP_URL_QUERY), $google);
        parse_str(parse_url($urls['outlook'], PHP_URL_QUERY), $outlook);
        $this->assertSame('Wedding & Reception', $google['text']);
        $this->assertSame('Grand Hall', $google['location']);
        $this->assertSame($event->starts_at->copy()->utc()->format('Ymd\THis\Z').'/'.$event->ends_at->copy()->utc()->format('Ymd\THis\Z'), $google['dates']);
        $this->assertSame($event->ends_at->copy()->utc()->toIso8601String(), $outlook['enddt']);
        $this->assertSame(['action','text','dates','location'], array_keys($google));
        $this->assertArrayNotHasKey('body', $outlook);
    }

    public function test_provider_links_require_known_duration_or_all_day_event(): void
    {
        $event = new Event([
            'status' => Event::STATUS_ACTIVE,
            'event_date' => now()->addDays(5)->toDateString(),
            'start_time' => '16:00',
        ]);
        $this->assertSame([], InvitationCalendar::providerUrls($event));
        $event->start_time = null;
        $this->assertArrayHasKey('google', InvitationCalendar::providerUrls($event));
        $event->status = Event::STATUS_COMPLETED;
        $this->assertSame([], InvitationCalendar::providerUrls($event));
    }
}
