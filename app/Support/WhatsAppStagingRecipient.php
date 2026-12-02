<?php

namespace App\Support;

use RuntimeException;

class WhatsAppStagingRecipient
{
    public static function ensureAllowed(string $phone): void
    {
        if (! app()->environment('staging')) {
            return;
        }

        $allowed = WhatsAppPhone::normalize((string) config('services.whatsapp.test_phone', ''));
        $recipient = WhatsAppPhone::normalize($phone);

        if (! $allowed || ! $recipient || $allowed !== $recipient) {
            throw new RuntimeException('Staging WhatsApp sending is restricted to the configured test phone.');
        }
    }
}
