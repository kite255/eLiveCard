<?php

namespace App\Support;

final class SmsSegmentEstimate
{
    public static function count(string $message): int
    {
        if ($message === '') {
            return 0;
        }

        // GSM 03.38 default alphabet and extension table. Extension
        // characters consume two septets. Otherwise estimate UTF-16 units.
        $basic = '@£$¥èéùìòÇ'."\n".'Øø'."\r".'ÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !"#¤%&\'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà';
        $extension = "\f".'^{}\\[~]|€';
        $septets = 0;
        foreach (mb_str_split($message) as $character) {
            if (str_contains($basic, $character)) {
                $septets++;
            } elseif (str_contains($extension, $character)) {
                $septets += 2;
            } else {
                $units = intdiv(strlen(mb_convert_encoding($message, 'UTF-16BE', 'UTF-8')), 2);
                return $units <= 70 ? 1 : (int) ceil($units / 67);
            }
        }

        return $septets <= 160 ? 1 : (int) ceil($septets / 153);
    }
}
