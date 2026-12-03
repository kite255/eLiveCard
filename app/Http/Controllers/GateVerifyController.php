<?php

namespace App\Http\Controllers;

use App\Models\CheckIn;
use App\Models\Invitee;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class GateVerifyController extends Controller
{
    /**
     * Display the QR verification and guest check-in page.
     */
    public function show(string $token): View
    {
        $invitee = $this->findInviteeByToken($token);

        if (! $invitee) {
            return view('gate.invalid', [
                'message' => 'Invalid or unknown QR code.',
            ]);
        }

        $this->authorizeGateAccess($invitee);

        $validationMessage = $this->validateInviteeForCheckIn($invitee);

        if ($validationMessage) {
            return view('gate.invalid', [
                'message' => $validationMessage,
                'invitee' => $invitee,
            ]);
        }

        $allowedGuests = $this->allowedGuests($invitee);
        $confirmedGuests = $this->confirmedGuests($invitee);
        $gateLimit = $this->gateGuestLimit($invitee);

        $checkedInCount = max(
            0,
            (int) ($invitee->checked_in_count ?? 0)
        );

        $remainingGuests = max(
            0,
            $gateLimit - $checkedInCount
        );

        return view('gate.verify', [
            'invitee' => $invitee,
            'token' => $token,
            'allowedGuests' => $allowedGuests,
            'confirmedGuests' => $confirmedGuests,
            'gateLimit' => $gateLimit,
            'checkedInCount' => $checkedInCount,
            'remainingGuests' => $remainingGuests,
        ]);
    }

    /**
     * Record a QR-based guest check-in.
     */
    public function checkIn(
        Request $request,
        string $token,
        \App\Services\CheckInService $checkInService
    ): RedirectResponse {
        $invitee = $this->findInviteeByToken($token);
        if (! $invitee) {
            return back()->with('error', 'Invalid or unknown QR code.');
        }
        $this->authorizeGateAccess($invitee);
        $validated = $request->validate([
            'guests_to_check_in' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        $result = $checkInService->checkIn(
            invitee: $invitee,
            guestsCount: (int) $validated['guests_to_check_in'],
            user: $request->user(),
            method: CheckIn::METHOD_QR,
            expectedEventId: (int) $invitee->event_id,
            expectedCheckedInCount: (int) $invitee->checked_in_count,
            expectedQrHash: hash('sha256', trim($token)),
        );
        if (! ($result['success'] ?? false)) {
            return back()->with('error', $result['message'] ?? 'Check-in failed.');
        }
        return redirect()->route('gate.verify.show', ['token' => $token])
            ->with('success', $result['message']);
    }

    /**
     * Locate an invitee using the stored SHA-256 QR token hash.
     */
    private function findInviteeByToken(string $token): ?Invitee
    {
        $token = trim($token);

        if ($token === '') {
            return null;
        }

        $tokenHash = hash('sha256', $token);

        return Invitee::query()
            ->with([
                'event',
                'cardType',
            ])
            ->where('qr_token_hash', $tokenHash)
            ->first();
    }

    /**
     * Ensure the authenticated user is allowed to scan for this event.
     */
    private function authorizeGateAccess(Invitee $invitee): void
    {
        $user = Auth::user();
        $event = $invitee->event;

        abort_unless(
            $user && $event,
            403,
            'You must sign in with an authorized event account.'
        );

        abort_unless(
            $user->canCheckInForEvent($event),
            403,
            'You are not assigned to manage check-in for this event.'
        );
    }

    /**
     * Validate the invitee and invitation before admission.
     */
    private function validateInviteeForCheckIn(
        Invitee $invitee
    ): ?string {
        if (! $invitee->event) {
            return 'The event connected to this invitation could not be found.';
        }

        $cardStatus = (string) (
            $invitee->card_status
            ?? Invitee::CARD_STATUS_ACTIVE
        );

        if ($cardStatus === Invitee::CARD_STATUS_BLOCKED) {
            return 'This invitation card is blocked.';
        }

        if ($cardStatus === Invitee::CARD_STATUS_CANCELLED) {
            return 'This invitation card is cancelled.';
        }

        $allowedCardStatuses = [
            Invitee::CARD_STATUS_ACTIVE,
            'generated',
            'sent',
        ];

        if (! in_array($cardStatus, $allowedCardStatuses, true)) {
            return 'This invitation card is not valid for check-in.';
        }

        if ($this->gateGuestLimit($invitee) <= 0) {
            return 'No guests are allowed for check-in on this invitation.';
        }

        return null;
    }

    private function allowedGuests(Invitee $invitee): int
    {
        $finalAllowedGuests = (int) (
            $invitee->final_allowed_guests
            ?? 0
        );

        if ($finalAllowedGuests > 0) {
            return $finalAllowedGuests;
        }

        $inviteeAllowedGuests = (int) (
            $invitee->allowed_guests
            ?? 0
        );

        if ($inviteeAllowedGuests > 0) {
            return $inviteeAllowedGuests;
        }

        $cardTypeAllowedGuests = (int) (
            $invitee->cardType?->allowed_guests
            ?? 0
        );

        if ($cardTypeAllowedGuests > 0) {
            return $cardTypeAllowedGuests;
        }

        $cardTypeAllowedPeople = (int) (
            $invitee->cardType?->allowed_people
            ?? 0
        );

        if ($cardTypeAllowedPeople > 0) {
            return $cardTypeAllowedPeople;
        }

        return 1;
    }

    private function confirmedGuests(Invitee $invitee): int
    {
        return max(
            0,
            (int) ($invitee->confirmed_guests ?? 0)
        );
    }

    private function gateGuestLimit(Invitee $invitee): int
    {
        return $this->allowedGuests($invitee);
    }

    private function successRemarks(Invitee $invitee): string
    {
        return match ($invitee->rsvp_status) {
            Invitee::RSVP_ATTENDING, 'confirmed' =>
                'Checked in by QR code. RSVP was confirmed; invitation guest limit applied.',
            Invitee::RSVP_NOT_ATTENDING, 'declined' =>
                'Checked in by QR code. Invitee had declined RSVP; gate override allowed using invitation guest limit.',
            default =>
                'Checked in by QR code. RSVP was pending; invitation guest limit applied.',
        };
    }

    private function recordFailedAttempt(
        Invitee $invitee,
        string $message
    ): void {
        $gateLimit = $this->gateGuestLimit($invitee);

        $previousCount = max(
            0,
            (int) ($invitee->checked_in_count ?? 0)
        );

        $remainingGuests = max(
            0,
            $gateLimit - $previousCount
        );

        $invitee->checkIns()->create([
            'event_id' => $invitee->event_id,
            'checked_in_by' => Auth::id(),
            'checkin_method' => CheckIn::METHOD_QR,
            'guests_checked_in' => 0,
            'previous_checked_in_count' => $previousCount,
            'remaining_guests' => $remainingGuests,
            'status' => CheckIn::STATUS_FAILED,
            'remarks' => $message,
            'checked_in_at' => now(),
            'device_name' => request()->userAgent(),
            'ip_address' => request()->ip(),
        ]);
    }

    private function recordDuplicateAttempt(
        Invitee $invitee,
        string $message
    ): void {
        $previousCount = max(
            0,
            (int) ($invitee->checked_in_count ?? 0)
        );

        $invitee->checkIns()->create([
            'event_id' => $invitee->event_id,
            'checked_in_by' => Auth::id(),
            'checkin_method' => CheckIn::METHOD_QR,
            'guests_checked_in' => 0,
            'previous_checked_in_count' => $previousCount,
            'remaining_guests' => 0,
            'status' => defined(CheckIn::class.'::STATUS_DUPLICATE')
                ? CheckIn::STATUS_DUPLICATE
                : 'duplicate',
            'remarks' => $message,
            'checked_in_at' => now(),
            'device_name' => request()->userAgent(),
            'ip_address' => request()->ip(),
        ]);
    }
}
