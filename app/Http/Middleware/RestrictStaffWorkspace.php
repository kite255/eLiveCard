<?php

namespace App\Http\Middleware;

use App\Services\ScopedFeaturePermissionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class RestrictStaffWorkspace
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->role === ScopedFeaturePermissionService::ROLE) {
            // Exact route names only; never rely on navigation visibility.
            if ($request->routeIs('staff.logout')) {
                return $next($request);
            }
            abort_unless(config('restricted_staff.enabled') && $request->user()->is_active, 403);
            abort_unless($request->routeIs('staff.home', 'staff.event', 'staff.invitees', 'staff.campaign', 'staff.contributors', 'staff.billing', 'staff.billing.payment', 'staff.billing.record', 'staff.billing.history'), 403);
        }

        return $next($request);
    }
}
