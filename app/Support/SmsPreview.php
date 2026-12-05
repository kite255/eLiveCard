<?php

namespace App\Support;

final class SmsPreview
{
    public static function render(string $message): string
    {
        return strtr(EliveMessagePlaceholders::normalizeLegacyPlaceholders(SmsSwahiliSpelling::normalize($message)), [
            '#NAME#' => 'Michael Joseph',
            '#PHONE#' => '255700000000',
            '#EVENT_NAME#' => 'Harusi ya James na Anna',
            '#EVENT_DATE#' => '20 Dec 2026',
            '#EVENT_TIME#' => '04:00 PM',
            '#VENUE#' => 'Grand Hall',
            '#VENUE_ADDRESS#' => 'Dar es Salaam',
            '#LOCATION_LINK#' => 'https://example.com/map',
            '#DRESS_CODE#' => 'Formal',
            '#CARD_TYPE#' => 'DOUBLE',
            '#ALLOWED_GUESTS#' => '2',
            '#TABLE_NUMBER#' => '5',
            '#CATEGORY#' => 'Family',
            '#SERIAL_NUMBER#' => 'ELV-123456',
            '#PRIVATE_INVITATION_URL#' => rtrim(config('app.url'), '/').'/i/000000',
            '#RSVP_URL#' => rtrim(config('app.url'), '/').'/rsvp/'.str_repeat('0', 48),
            '#ORGANIZER_PHONE#' => '255700000001',
        ]);
    }

    public static function measure(string $message): array
    {
        $basic = '@£$¥èéùìòÇ'."\n".'Øø'."\r".'ÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&'."'".'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';
        $extended = '^{}\\[~]|€'."\f";
        $units = 0;
        $encoding = 'GSM-7';

        foreach (mb_str_split($message) as $char) {
            if (str_contains($basic, $char)) {
                $units++;
            } elseif (str_contains($extended, $char)) {
                $units += 2;
            } else {
                $encoding = 'Unicode';
                $units = strlen(mb_convert_encoding($message, 'UTF-16BE', 'UTF-8')) / 2;
                break;
            }
        }

        $single = $encoding === 'GSM-7' ? 160 : 70;
        $multi = $encoding === 'GSM-7' ? 153 : 67;
        // Count actual segment boundaries, including indivisible escape pairs
        // and UTF-16 surrogate pairs.
        $segments = $units === 0 ? 0 : 1;
        if ($units > $single) {
            $used = 0;
            foreach (mb_str_split($message) as $char) {
                $width = $encoding === 'GSM-7'
                    ? (str_contains($extended, $char) ? 2 : 1)
                    : strlen(mb_convert_encoding($char, 'UTF-16BE', 'UTF-8')) / 2;
                if ($used + $width > $multi) {
                    $segments++;
                    $used = 0;
                }
                $used += $width;
            }
        }

        return ['encoding' => $encoding, 'characters' => mb_strlen($message), 'units' => (int) $units, 'segments' => $segments];
    }

    public static function summary(string $message): string
    {
        $result = self::measure(self::render($message));

        return sprintf('%d characters · %s · %d estimated SMS segments', $result['characters'], $result['encoding'], $result['segments']);
    }
}
