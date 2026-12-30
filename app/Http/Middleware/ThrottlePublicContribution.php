<?php

namespace App\Http\Middleware;

use App\Services\ContributionPublicRateLimiter;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ThrottlePublicContribution
{
    public function __construct(private ContributionPublicRateLimiter $limiter) {}

    public function handle(Request $request, Closure $next): Response
    {
        try {
            $allowed = $this->limiter->consume([
                ['public-contribution-http:'.hash('sha256', (string) $request->ip()), 60, 60],
            ]);
        } catch (\Throwable $error) {
            ContributionPublicRateLimiter::logUnavailable('http', $error);

            return $this->unavailable($request, 503);
        }

        if (! $allowed) {
            return $this->unavailable($request, 429);
        }

        return $next($request);
    }

    private function unavailable(Request $request, int $status): Response
    {
        return response()->view('contributions.public-unavailable', [
            'language' => $request->input('lang') === 'en' ? 'en' : 'sw',
            'limited' => $status === 429,
        ], $status)->header('Retry-After', '60')->header('Cache-Control', 'private, no-store')
            ->header('Referrer-Policy', 'no-referrer')->header('X-Robots-Tag', 'noindex, nofollow');
    }
}
