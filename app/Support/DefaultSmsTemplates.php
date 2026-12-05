<?php

namespace App\Support;

use App\Models\MessageTemplate;
use App\Models\Event;

final class DefaultSmsTemplates
{
    public const ORIGINALS = [
        'invitation' => "Ndugu #NAME#,\n\nTunayo furaha kukualika kwenye #EVENT_NAME#.\n\nTarehe: #EVENT_DATE#\nMuda: #EVENT_TIME#\nUkumbi: #VENUE#\nKadi: #CARD_TYPE#\nCode: #SERIAL_NUMBER#\n\nFungua kadi yako na uthibitishe mahudhurio:\n#PRIVATE_INVITATION_URL#",
        'rsvp_pending_reminder' => "Ndugu #NAME#,\n\nTunakukumbusha kuthibitisha mahudhurio yako kwenye #EVENT_NAME#.\n\nTafadhali thibitisha kupitia:\n#RSVP_URL#\n\nAsante.",
        'attending_reminder' => "Ndugu #NAME#,\n\nTunakukumbusha kuhusu #EVENT_NAME#.\n\nTarehe: #EVENT_DATE#\nMuda: #EVENT_TIME#\nUkumbi: #VENUE#\nKadi: #CARD_TYPE#\nCode: #SERIAL_NUMBER#\n\nKadi yako:\n#PRIVATE_INVITATION_URL#\n\nTunakusubiri kwa furaha.",
        'event_day_reminder' => "Ndugu #NAME#,\n\nLeo ni siku ya #EVENT_NAME#.\n\nMuda: #EVENT_TIME#\nUkumbi: #VENUE#\nKadi: #CARD_TYPE#\nCode: #SERIAL_NUMBER#\n\nTafadhali wasilisha kadi yako au Code unapowasili.\n\n#PRIVATE_INVITATION_URL#\n\nKaribu sana.",
        'welcome_checkin' => "Karibu #NAME# kwenye #EVENT_NAME#.\n\nTunafurahi kuwa nawe. Tunakutakia wakati mzuri na wenye furaha.",
        'thank_you' => "Ndugu #NAME#,\n\nTunapenda kukushukuru kwa upendo na ushirikiano wako katika #EVENT_NAME#.\n\nTunathamini mchango wako katika kufanikisha tukio letu. Asante sana.",
    ];

    // An explicit sentinel survives Filament's conversion of empty strings to null.
    public const INHERIT = '__system_default__';

    public static function inheritedOverrides(): array
    {
        return array_fill_keys(array_keys(self::ORIGINALS), self::INHERIT);
    }

    public static function source(Event $event, string $type): string
    {
        $overrides = $event->sms_template_overrides ?? [];
        if (array_key_exists($type, $overrides)) {
            return filled($overrides[$type]) && $overrides[$type] !== self::INHERIT
                ? 'Event custom' : 'System default';
        }

        return ($type === 'welcome_checkin' && filled($event->welcome_sms_message))
            || MessageTemplate::query()->sms()->active()->ofType($type)->where('event_id', $event->id)->exists()
                ? 'Legacy event template' : 'System default';
    }

    public static function original(string $type): string
    {
        return self::ORIGINALS[$type] ?? throw new \InvalidArgumentException('Unknown SMS type.');
    }

    public static function global(string $type): string
    {
        $content = MessageTemplate::query()->sms()->active()->ofType($type)
            ->whereNull('event_id')->latest('updated_at')->orderByDesc('id')->value('content');

        return filled($content) ? $content : self::original($type);
    }

    public static function resolve(string $type, int $eventId): string
    {
        $event = Event::query()->find($eventId);
        $overrides = $event?->sms_template_overrides ?? [];
        if (array_key_exists($type, $overrides)) {
            return filled($overrides[$type]) && $overrides[$type] !== self::INHERIT ? (string) $overrides[$type] : self::global($type);
        }

        if ($type === 'welcome_checkin' && filled($event?->welcome_sms_message)) {
            return (string) $event->welcome_sms_message;
        }

        $content = MessageTemplate::activeSmsTemplate($eventId, $type)?->content;

        return filled($content) ? $content : self::original($type);
    }
}
