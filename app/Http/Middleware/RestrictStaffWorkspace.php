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
        if ($request->user()?->role === \App\Services\DelegatedUserAdministration::ROLE) {
            if ($request->routeIs('staff.logout')) {
                return $next($request);
            }
            abort_unless(config('restricted_staff.enabled') && $request->user()->is_active, 403);
            abort_unless($request->routeIs('staff.admin.index', 'staff.admin.create', 'staff.admin.edit', 'staff.admin.grant', 'staff.admin.revoke', 'staff.admin.status', 'staff.admin.profile'), 403);
        }
        if (in_array($request->user()?->role, [ScopedFeaturePermissionService::ROLE, \App\Services\DelegatedUserAdministration::ADMIN_ROLE], true)) {
            // Exact route names only; never rely on navigation visibility.
            if ($request->routeIs('staff.logout')) {
                return $next($request);
            }
            abort_unless(config('restricted_staff.enabled') && $request->user()->is_active, 403);
            if ($request->user()->role === \App\Services\DelegatedUserAdministration::ADMIN_ROLE && $request->routeIs('staff.admin.index', 'staff.admin.create', 'staff.admin.edit', 'staff.admin.grant', 'staff.admin.revoke', 'staff.admin.status', 'staff.admin.profile')) {
                abort_unless(\App\Services\DelegatedUserAdministration::isAdministrator($request->user()), 403);

                return $next($request);
            }
            abort_unless($request->routeIs('staff.home', 'staff.event', 'staff.invitees', 'staff.event.edit', 'staff.event.update', 'staff.invitees.create', 'staff.invitees.store', 'staff.invitees.edit-list', 'staff.invitees.edit', 'staff.invitees.update', 'staff.rsvp', 'staff.report', 'staff.campaign', 'staff.contributors', 'staff.billing', 'staff.billing.payment', 'staff.billing.record', 'staff.billing.history', 'staff.billing.quantity', 'staff.billing.pricing'), 403);
        }

        return $next($request);
    }
}
