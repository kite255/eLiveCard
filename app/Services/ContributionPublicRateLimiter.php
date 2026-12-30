<?php

namespace App\Services;

use Illuminate\Cache\RateLimiter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ContributionPublicRateLimiter
{
    /** Consume shared limits before doing any protected work. Never fall back to local memory or file cache. */
    public function consume(array $limits): bool
    {
        $store = config('contribution_messaging.public_rate_limiter_store', 'database');
        if (! in_array($store, ['database', 'redis'], true)) {
            throw new RuntimeException('Unsupported public contribution rate limiter store.');
        }
        $limiter = new RateLimiter(Cache::store($store));

        foreach ($limits as [$key, $maximum]) {
            if ($limiter->tooManyAttempts($key, $maximum)) {
                return false;
            }
        }
        foreach ($limits as [$key, $maximum, $seconds]) {
            $attempts = $limiter->hit($key, $seconds);
            if ($attempts < 1) {
                throw new RuntimeException('Public contribution rate limiter failed to record an attempt.');
            }
            // The increment is atomic on the shared store; reject concurrent requests beyond the limit.
            if ($attempts > $maximum) {
                return false;
            }
        }

        return true;
    }

    public static function logUnavailable(string $operation, \Throwable $error): void
    {
        // Avoid logging request URLs, phone numbers, tokens or exception payloads.
        try {
            Log::warning('Public contribution rate limiter unavailable.', ['operation' => $operation, 'exception_type' => get_class($error)]);
        } catch (\Throwable) {
            // A logging failure must never bypass verification or expose a debug exception.
        }
    }
}
