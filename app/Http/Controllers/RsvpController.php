<?php

namespace App\Http\Controllers;

use App\Models\Invitee;
use App\Support\PrivateInvitationAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class RsvpController extends Controller
{
    public function show(string $token): View
    {
        $invitee = $this->findInvitee($token);

        return view('rsvp.show', compact('invitee'));
    }

    public function submit(Request $request, string $token): RedirectResponse
    {
        $invitee = $this->findInvitee($token);

        if ($invitee->event->isCompleted()) {
            if ($request->routeIs('invitee.rsvp')) {
                $language = $request->input('lang') === 'sw' ? 'sw' : 'en';

                return redirect()->to(route('invitee.page', [
                    'shortCode' => $invitee->short_code,
                    'lang' => $language,
                    'section' => 'rsvp',
                ]).'#rsvp')->with('warning', $language === 'sw'
                    ? 'Tukio limekamilika. Uthibitisho umefungwa.'
                    : 'This event has ended. Attendance confirmation is closed.');
            }

            return back()->with('warning', 'This event has ended. Attendance confirmation is closed.');
        }

        /*
         * Support both form field names:
         * - status (used by the private invitee page)
         * - rsvp_status (used by the standalone RSVP page)
         */
        $request->merge([
            'rsvp_status' => $request->input(
                'rsvp_status',
                $request->input('status')
            ),
        ]);

        $validated = $request->validate([
            'rsvp_status' => [
                'required',
                'in:attending,not_attending,pending',
            ],
        ]);

        $status = (string) $validated['rsvp_status'];
        $allowedGuests = $this->allowedGuests($invitee);
        // RSVP is an invitation-level response, not a guest-count selector.
        $selectedGuests = $allowedGuests;
        if ($invitee->rsvp_status === Invitee::RSVP_ATTENDING
            && (int) $invitee->confirmed_guests > 0) {
            $selectedGuests = min($allowedGuests, (int) $invitee->confirmed_guests);
        }

        $confirmedGuests = match ($status) {
            Invitee::RSVP_ATTENDING, 'attending' => $selectedGuests,
            Invitee::RSVP_NOT_ATTENDING, 'not_attending' => 0,
            default => null,
        };

        $invitee->forceFill([
            'rsvp_status' => $status,
            'confirmed_guests' => $confirmedGuests,
            'rsvp_confirmed_at' => $status === 'pending'
                ? null
                : now(),
        ])->save();

        $message = match ($status) {
            'attending' => "Attendance confirmed for {$selectedGuests} guest(s).",
            'not_attending' => 'Your response has been recorded as not attending.',
            default => 'Your RSVP remains pending. You can confirm later.',
        };

        $redirectToken = $invitee->rsvp_token
            ?: $invitee->short_code
            ?: $token;

        if (request()->routeIs('invitee.rsvp')) {
            $language = $request->input('lang') === 'sw' ? 'sw' : 'en';
            $message = match ($status) {
                'attending' => $language === 'sw'
                    ? 'Asante kwa kuthibitisha kuwa utahudhuria.'
                    : 'Thank you for confirming your attendance.',
                'not_attending' => $language === 'sw'
                    ? 'Asante. Jibu lako limehifadhiwa.'
                    : 'Thank you. Your response has been recorded.',
                default => $language === 'sw'
                    ? 'Unaweza kuthibitisha baadaye.'
                    : 'You can confirm your attendance later.',
            };

            return redirect()->to(route('invitee.page', [
                'shortCode' => $invitee->short_code,
                'lang' => $language,
                'section' => 'rsvp',
            ]).'#rsvp')->with('success', $message);
        }

        return redirect()
            ->route('rsvp.thank-you', $redirectToken)
            ->with('success', $message);
    }

    public function thankYou(string $token): View
    {
        $invitee = $this->findInvitee($token);

        return view('rsvp.thank-you', compact('invitee'));
    }

    private function findInvitee(string $token): Invitee
    {
        $token = trim($token);

        abort_if($token === '', 404);

        $invitee = Invitee::query()
            ->with(['event', 'cardType'])
            ->where(function ($query) use ($token): void {
                if (request()->routeIs('invitee.rsvp')) {
                    $query->where('short_code', $token);
                    return;
                }
                $query->where('rsvp_token', $token)
                    ->orWhere('short_code', $token);
            })
            ->firstOrFail();

        abort_unless(PrivateInvitationAccess::allows($invitee), 403);

        return $invitee;
    }

    private function allowedGuests(Invitee $invitee): int
    {
        return max(1, (int) (
            $invitee->final_allowed_guests
            ?: $invitee->allowed_guests
            ?: $invitee->cardType?->allowed_guests
            ?: $invitee->cardType?->allowed_people
            ?: 1
        ));
    }
}
