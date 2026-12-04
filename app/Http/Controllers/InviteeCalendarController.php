<?php

namespace App\Http\Controllers;

use App\Models\Invitee;
use App\Support\InvitationCalendar;
use App\Support\PrivateInvitationAccess;
use Illuminate\Http\Response;

class InviteeCalendarController extends Controller
{
    public function __invoke(string $shortCode): Response
    {
        $invitee = Invitee::query()->with('event')->where('short_code', $shortCode)->firstOrFail();

        abort_unless(PrivateInvitationAccess::allows($invitee), 403);
        abort_unless(InvitationCalendar::available($invitee->event), 404);

        return response(InvitationCalendar::contents($invitee->event), 200, [
            'Content-Type' => 'text/calendar; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="event.ics"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
