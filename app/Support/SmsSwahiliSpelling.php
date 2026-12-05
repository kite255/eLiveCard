<?php

namespace App\Support;

final class SmsSwahiliSpelling
{
    public static function normalize(string $message): string
    {
        // Keep URLs, email addresses and placeholder identifiers intact.
        return preg_replace_callback(
            '~(?:https?://|www\.)\S+(*SKIP)(*F)|[\w.+-]+@[\w.-]+(*SKIP)(*F)|#[A-Za-z0-9_]+#(*SKIP)(*F)|(?<![\p{L}\p{N}_])maalum(?![\p{L}\p{N}_])~iu',
            static fn (array $match): string => $match[0].(str_ends_with($match[0], 'M') ? 'U' : 'u'),
            $message
        ) ?? $message;
    }
}
