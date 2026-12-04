<?php

namespace App\Http\Controllers;

use App\Models\Invitee;
use App\Support\PrivateInvitationAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class InviteeLocationController extends Controller
{
    public function __invoke(string $shortCode): RedirectResponse|Response
    {
        $invitee = Invitee::query()
            ->with('event')
            ->where('short_code', $shortCode)
            ->first();

        if (! $invitee || ! $invitee->event) {
            return response('Location not found.', 404);
        }

        abort_unless(PrivateInvitationAccess::allows($invitee), 403);

        $event = $invitee->event;

        $mapUrl = $event->google_maps_link ?? $event->map_link;
        if (is_string($mapUrl) && filter_var($mapUrl, FILTER_VALIDATE_URL)
            && in_array(parse_url($mapUrl, PHP_URL_SCHEME), ['http', 'https'], true)) {
            return redirect()->away($mapUrl);
        }

        $query = trim(($event->venue_name ?? '') . ' ' . ($event->venue_address ?? ''));

        if (filled($query)) {
            return redirect()->away(
                'https://www.google.com/maps/search/?api=1&query=' . urlencode($query)
            );
        }

        return response('Location is not available for this event.', 404);
    }
}