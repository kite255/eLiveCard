<?php

namespace App\Http\Controllers;

use App\Models\CheckIn;
use App\Models\Event;
use App\Models\Invitee;
use App\Services\CheckInService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class GateCheckInController extends Controller
{
    /**
     * Display the professional gate check-in page.
     */
    public function show(Event $event)
    {
        $this->authorizeGateAccess($event);
        return view('gate.check-in', [
            'event' => $event,
            'guestTotals' => $this->guestTotals($event),
            'usingSharedLink' => request()->routeIs('gate.share.*'),
            'gateOfficerLink' => request()->attributes->get('gate_officer_link'),
        ]);
    }

    /**
     * Paginated attendee roster and recent admissions for the scanner.
     * Query is always scoped to the authorized event.
     */
    public function attendees(Request $request, Event $event): JsonResponse
    {
        $this->authorizeGateAccess($event);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:all,checked_in,partial,not_checked_in'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $query = Invitee::query()->with('cardType')->where('invitees.event_id', $event->id);
        $search = trim($validated['search'] ?? '');
        if ($search !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($search)).'%';
            $query->where(function ($q) use ($pattern): void {
                $q->whereRaw("LOWER(COALESCE(invitees.name, '')) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(invitees.phone, '')) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(invitees.serial_number) LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        $status = $validated['status'] ?? 'all';
        if ($status === 'not_checked_in') {
            $query->where(function ($q): void {
                $q->whereNull('checked_in_count')->orWhere('checked_in_count', 0);
            });
        } elseif (in_array($status, ['partial', 'checked_in'], true)) {
            $allowed = 'CASE WHEN invitees.allowed_guests > 0 THEN invitees.allowed_guests WHEN card_types.allowed_people > 0 THEN card_types.allowed_people ELSE 1 END';
            $operator = $status === 'checked_in' ? '>=' : '<';
            $query->leftJoin('card_types', 'card_types.id', '=', 'invitees.card_type_id')
                ->select('invitees.*')->where('invitees.checked_in_count', '>', 0)
                ->whereRaw("invitees.checked_in_count $operator ($allowed)");
        }

        $page = $query->orderBy('invitees.name')->orderBy('invitees.id')->paginate(25);
        $items = $page->getCollection()->map(function (Invitee $invitee): array {
            $allowed = $this->allowedGuests($invitee);
            $checked = max(0, (int) $invitee->checked_in_count);

            return [
                'id' => $invitee->id,
                'name' => $invitee->name,
                'serial_number' => $invitee->serial_number,
                'card_type' => $invitee->cardType?->name ?? 'N/A',
                'allowed_guests' => $allowed,
                'checked_in_count' => $checked,
                'status' => $checked <= 0 ? 'Not Checked In'
                    : ($checked >= $allowed ? 'Checked In' : 'Partially Checked In'),
                'checked_in_at' => $invitee->checked_in_at?->copy()->setTimezone('Africa/Dar_es_Salaam')->format('d M Y, H:i'),
            ];
        });

        $recent = CheckIn::query()
            ->with(['invitee.cardType'])
            ->where('event_id', $event->id)
            ->when(! $request->routeIs('gate.share.*'), fn ($query) =>
                $query->where('checked_in_by', $request->user()->id))
            ->when($request->attributes->get('gate_officer_link'), fn ($query, $officer) =>
                $query->where('gate_officer_link_id', $officer->id))
            ->where('status', CheckIn::STATUS_SUCCESS)
            ->latest('id')->limit(10)->get()
            ->map(fn (CheckIn $record): array => [
                'name' => $record->invitee?->name ?? 'Invitee',
                'card_type' => $record->invitee?->cardType?->name ?? 'N/A',
                'guests' => $record->guests_checked_in,
                'time' => $record->checked_in_at?->copy()->setTimezone('Africa/Dar_es_Salaam')->format('d M Y, H:i'),
            ]);

        return response()->json([
            'data' => $items->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
            'recent' => $recent->values(),
            'guest_totals' => $this->guestTotals($event),
        ]);
    }

    public function scans(Request $request, Event $event): JsonResponse
    {
        $this->authorizeGateAccess($event);

        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $search = mb_strtolower(trim($validated['search'] ?? ''));
        $query = CheckIn::query()
            ->with('invitee.cardType')
            ->where('event_id', $event->id)
            ->where('status', CheckIn::STATUS_SUCCESS);
        if ($officer = $request->attributes->get('gate_officer_link')) {
            $query->where('gate_officer_link_id', $officer->id);
        }

        if ($search !== '') {
            $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $search).'%';
            $query->whereHas('invitee', fn ($invitees) => $invitees
                ->whereRaw("LOWER(COALESCE(name, '')) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(serial_number) LIKE ? ESCAPE '!'", [$pattern]));
        }

        $page = $query->latest('id')->paginate(25);

        return response()->json([
            'data' => $page->getCollection()->map(fn (CheckIn $scan): array => [
                'name' => $scan->invitee?->name ?? 'Invitee',
                'serial_number' => $scan->invitee?->serial_number,
                'card_type' => $scan->invitee?->cardType?->name,
                'guests' => $scan->guests_checked_in,
                'time' => $scan->checked_in_at?->copy()->setTimezone('Africa/Dar_es_Salaam')->format('d M Y, H:i'),
            ]),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'total' => $page->total(),
        ]);
    }

    /**
     * Event-specific, shareable scanner URL. The ID uniquely selects the event
     * and the slug makes the link understandable to gate officers.
     */
    public function showNamed(Event $event, string $slug)
    {
        $this->authorizeGateAccess($event);

        $expectedSlug = Str::slug($event->title) ?: 'event';

        if ($slug !== $expectedSlug) {
            return redirect()->route('gate.check-in.named', [
                'event' => $event->getKey(),
                'slug' => $expectedSlug,
            ]);
        }

        return $this->show($event);
    }

    /**
     * Verify scanned QR code or manual search value.
     *
     * Accepts:
     * - scanned_value from QR scanner
     * - search from manual search form
     * - serial number
     * - phone number
     * - invitee name
     * - short code
     * - raw QR token
     * - full /gate/verify/{token} URL
     * - full /i/{shortCode} URL
     */
    public function verify(Request $request, Event $event, CheckInService $checkInService): JsonResponse
    {
        $this->authorizeGateAccess($event);
        $validated = $request->validate([
            'scanned_value' => ['nullable', 'string', 'max:255'],
            'source' => ['nullable', 'in:scanner,manual'],
            'request_id' => ['nullable', 'uuid'],
            'selected_invitee_id' => ['nullable', 'integer'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $rawValue = trim((string) ($validated['scanned_value'] ?? $validated['search'] ?? ''));

        if ($rawValue === '') {
            return response()->json([
                'status' => 'error',
                'title' => 'Search Required',
                'message' => 'Please scan a QR code or enter serial number, phone number, name, or short code.',
            ], 422);
        }

        $searchValue = $this->extractSearchValue($rawValue);

        $isScan = ($validated['source'] ?? null) === 'scanner';
        $matchedShortCode = false;
        if ($isScan) {
            $base = Invitee::query()->with('cardType')->where('event_id', $event->id);
            $invitee = (clone $base)->where('qr_token_hash', hash('sha256', $searchValue))->first();
            // Generated invitation cards encode the private /i/{shortCode} URL.
            // Only accept the exact invitation route, never a fuzzy name or serial match.
            if (! $invitee && $this->isInvitationQrUrl($rawValue, $searchValue)) {
                $invitee = (clone $base)->where('short_code', $searchValue)->first();
                $matchedShortCode = $invitee !== null;
            }
        } else {
            $matches = $this->findInvitees($event, $searchValue);
            if (isset($validated['selected_invitee_id'])) {
                $invitee = $matches->firstWhere('id', (int) $validated['selected_invitee_id']);
            } elseif ($matches->count() > 1) {
                return response()->json([
                    'status' => 'multiple_matches',
                    'title' => 'Select Invitee',
                    'message' => $matches->count() > 25 ? 'Too many matches. Refine your search.' : 'Select the correct invitation.',
                    'matches' => $matches->take(25)->map(fn (Invitee $item) => [
                        'id' => $item->id, 'name' => $item->name,
                        'serial_number' => $item->serial_number, 'card_type' => $item->cardType?->name,
                        'checked_in_count' => (int) $item->checked_in_count,
                        'allowed_guests' => $this->allowedGuests($item),
                    ])->values(),
                ]);
            } else {
                $invitee = $matches->first();
            }
        }

        if (! $invitee && $isScan) {
            // Temporary diagnostics: never record raw QR values or access links.
            \Illuminate\Support\Facades\Log::warning('gate.scanner_lookup_miss', [
                'event_id' => (int) $event->id,
                'officer_link_id' => $request->attributes->get('gate_officer_link')?->id,
                'source' => 'scanner',
                'raw_length' => strlen($rawValue),
                'identifier_length' => strlen($searchValue),
                'url_valid' => filter_var($rawValue, FILTER_VALIDATE_URL) !== false,
                'invitation_url_accepted' => $this->isInvitationQrUrl($rawValue, $searchValue),
                'identifier_is_six_alphanumeric' => preg_match('/^[A-Za-z0-9]{6}$/D', $searchValue) === 1,
                'token_hash_match' => false,
                'short_code_match' => false,
                'reason' => 'no_event_scoped_match',
            ]);
        }

        if (! $invitee) {
            $otherEventInvitee = $request->routeIs('gate.share.*') || isset($validated['selected_invitee_id'])
                ? null
                : $this->findInviteeInAnotherEvent(
                    currentEvent: $event,
                    searchValue: $searchValue,
                );

            if ($otherEventInvitee && $request->user() && $otherEventInvitee->event?->canBeCheckedInBy($request->user())) {
                return response()->json([
                    'status' => 'error',
                    'title' => 'Wrong Event',
                    'message' => 'This invitation belongs to '
                        .($otherEventInvitee->event?->title ?? 'another event')
                        .'. Open the correct event scanner before checking in.',
                    'other_event' => [
                        'id' => $otherEventInvitee->event_id,
                        'title' => $otherEventInvitee->event?->title
                            ?? $otherEventInvitee->event?->name
                            ?? 'Another event',
                        'date' => $otherEventInvitee->event?->event_date
                            ? $otherEventInvitee->event->event_date->format('d M Y')
                            : null,
                        'venue' => $otherEventInvitee->event?->venue_name
                            ?? $otherEventInvitee->event?->venue
                            ?? null,
                    ],
                ], 422);
            }

            return response()->json([
                'status' => 'error',
                'title' => 'Invitee Not Found',
                'message' => 'No matching invitation was found for this event.',
            ], 404);
        }

        $requestKey = $isScan ? $this->admissionRequestKey($request, $event, $invitee, $validated['request_id'] ?? null) : null;
        if ($requestKey && ($replay = $this->admissionReplay($event, $invitee, $requestKey, 1))) {
            return $replay;
        }

        $validationMessage = $this->validateInviteeForGate($invitee);

        $allowedGuests = $this->allowedGuests($invitee);
        $confirmedGuests = $this->confirmedGuests($invitee);
        $gateLimit = $this->gateGuestLimit($invitee);
        $checkedInCount = (int) ($invitee->checked_in_count ?? 0);
        $remainingGuests = max($gateLimit - $checkedInCount, 0);

        if ($validationMessage) {
            return response()->json([
                'status' => 'error',
                'title' => 'Check-in Not Allowed',
                'message' => $validationMessage,
                'invitee' => $this->inviteePayload(
                    invitee: $invitee,
                    allowedGuests: $allowedGuests,
                    confirmedGuests: $confirmedGuests,
                    gateLimit: $gateLimit,
                    checkedInCount: $checkedInCount,
                    remainingGuests: $remainingGuests
                ),
            ], 422);
        }

        if ($remainingGuests <= 0) {
            return response()->json([
                'status' => 'warning',
                'title' => 'Already Checked In',
                'message' => 'This card has already used all allowed guest entries.',
                'invitee' => $this->inviteePayload(
                    invitee: $invitee,
                    allowedGuests: $allowedGuests,
                    confirmedGuests: $confirmedGuests,
                    gateLimit: $gateLimit,
                    checkedInCount: $checkedInCount,
                    remainingGuests: $remainingGuests
                ),
            ]);
        }

        // Only exact QR matches with a single total entry can auto-admit.
        if ($isScan && $gateLimit === 1 && $checkedInCount === 0
            && ! in_array($invitee->rsvp_status, ['not_attending', 'declined'], true)) {
            $result = $checkInService->checkIn(
                invitee: $invitee, guestsCount: 1, user: $request->user(),
                method: CheckIn::METHOD_QR, expectedEventId: (int) $event->id,
                expectedCheckedInCount: 0, expectedQrHash: $matchedShortCode ? null : hash('sha256', $searchValue), singleOnly: true,
                expectedShortCode: $matchedShortCode ? $searchValue : null,
                requestKey: $requestKey,
                gateOfficerLinkId: $request->attributes->get('gate_officer_link')?->id,
            );
            if ($requestKey && (! empty($result['replayed']) || ! ($result['success'] ?? false))
                && ($replay = $this->admissionReplay($event, $invitee, $requestKey, 1))) {
                return $replay;
            }
            $invitee->refresh()->load('cardType');
            $currentLimit = $this->gateGuestLimit($invitee);
            $currentCount = (int) $invitee->checked_in_count;
            return response()->json([
                'status' => $result['success'] ? 'success' : 'warning',
                'auto_checked_in' => $result['success'],
                'guest_totals' => $this->guestTotals($event),
                'title' => $result['title'],
                'message' => $result['message'],
                'check_in_id' => $result['check_in_id'] ?? null,
                'correction_token' => $result['success'] ? $this->correctionToken($request, $event, (int) $result['check_in_id']) : null,
                'success_message' => ['guests_checked_in_now' => 1, 'total_checked_in' => $currentCount, 'allowed_guests' => $currentLimit],
                'invitee' => $this->inviteePayload($invitee, $this->allowedGuests($invitee),
                    $this->confirmedGuests($invitee), $currentLimit, $currentCount, max(0, $currentLimit - $currentCount)),
            ], $result['success'] ? 200 : 409);
        }

        $verificationMessage = match ($invitee->rsvp_status ?? 'pending') {
            'attending', 'confirmed', 'yes' =>
                'Attendance was confirmed. Select the number of guests entering now.',
            'not_attending', 'declined' =>
                'This invitee previously declined attendance, but the invitation is valid. Confirm before admitting guests.',
            default =>
                'Attendance was not confirmed, but the invitation is valid. Select the number of guests entering now.',
        };

        return response()->json([
            'status' => 'success',
            'title' => 'Valid Card',
            'message' => $verificationMessage,
            'event' => [
                'id' => $event->id,
                'title' => $event->title,
                'date' => $event->event_date?->format('d M Y'),
                'venue' => $event->venue_name ?? $event->venue ?? null,
            ],
            'invitee' => $this->inviteePayload(
                invitee: $invitee,
                allowedGuests: $allowedGuests,
                confirmedGuests: $confirmedGuests,
                gateLimit: $gateLimit,
                checkedInCount: $checkedInCount,
                remainingGuests: $remainingGuests
            ),
        ]);
    }

    /**
     * Confirm invitee check-in and enforce the invitation guest limit.
     */
    public function confirm(
        Request $request,
        Event $event,
        CheckInService $checkInService
    ): JsonResponse {
        $this->authorizeGateAccess($event);

        $validated = $request->validate([
            'invitee_id' => ['required', 'integer'],
            'guest_count' => ['required', 'integer', 'min:1'],
            'expected_checked_in_count' => ['nullable', 'integer', 'min:0'],
            'request_id' => ['nullable', 'uuid'],
            'checkin_method' => [
                'nullable',
                'string',
                'in:qr,manual,serial,phone,name,gate_scanner',
            ],
        ]);

        $invitee = Invitee::query()
            ->with(['event', 'cardType'])
            ->where('event_id', $event->id)
            ->whereKey($validated['invitee_id'])
            ->first();

        if (! $invitee) {
            return response()->json([
                'status' => 'error',
                'title' => 'Invitee Not Found',
                'message' => 'This invitee does not belong to the selected event.',
            ], 404);
        }

        $requestKey = $this->admissionRequestKey($request, $event, $invitee, $validated['request_id'] ?? null);
        if ($requestKey && ($replay = $this->admissionReplay($event, $invitee, $requestKey, (int) $validated['guest_count']))) {
            return $replay;
        }

        $validationMessage = $this->validateInviteeForGate($invitee);

        $allowedGuests = $this->allowedGuests($invitee);
        $confirmedGuests = $this->confirmedGuests($invitee);
        $gateLimit = $this->gateGuestLimit($invitee);
        $checkedInCount = (int) ($invitee->checked_in_count ?? 0);
        $remainingGuests = max($gateLimit - $checkedInCount, 0);
        $guestCount = (int) $validated['guest_count'];

        if ($validationMessage) {
            return response()->json([
                'status' => 'error',
                'title' => 'Check-in Not Allowed',
                'message' => $validationMessage,
                'invitee' => $this->inviteePayload(
                    invitee: $invitee,
                    allowedGuests: $allowedGuests,
                    confirmedGuests: $confirmedGuests,
                    gateLimit: $gateLimit,
                    checkedInCount: $checkedInCount,
                    remainingGuests: $remainingGuests,
                ),
            ], 422);
        }

        if ($remainingGuests <= 0) {
            return response()->json([
                'status' => 'warning',
                'title' => 'Already Checked In',
                'message' => 'This card has already used all allowed guest entries.',
                'invitee' => $this->inviteePayload(
                    invitee: $invitee,
                    allowedGuests: $allowedGuests,
                    confirmedGuests: $confirmedGuests,
                    gateLimit: $gateLimit,
                    checkedInCount: $checkedInCount,
                    remainingGuests: $remainingGuests,
                ),
            ], 422);
        }

        if ($guestCount > $remainingGuests) {
            return response()->json([
                'status' => 'error',
                'title' => 'Guest Limit Exceeded',
                'message' => "Only {$remainingGuests} guest(s) remaining for this card.",
                'invitee' => $this->inviteePayload(
                    invitee: $invitee,
                    allowedGuests: $allowedGuests,
                    confirmedGuests: $confirmedGuests,
                    gateLimit: $gateLimit,
                    checkedInCount: $checkedInCount,
                    remainingGuests: $remainingGuests,
                ),
            ], 422);
        }

        $method = $validated['checkin_method'] ?? CheckIn::METHOD_QR;

        $result = $checkInService->checkIn(
            invitee: $invitee,
            guestsCount: $guestCount,
            user: $request->user(),
            method: $method,
            expectedEventId: (int) $event->id,
            expectedCheckedInCount: $validated['expected_checked_in_count'] ?? null,
            requestKey: $requestKey,
                gateOfficerLinkId: $request->attributes->get('gate_officer_link')?->id,
        );

        if ($requestKey && (! empty($result['replayed']) || ! ($result['success'] ?? false))
            && ($replay = $this->admissionReplay($event, $invitee, $requestKey, $guestCount))) {
            return $replay;
        }
        $invitee->refresh()->loadMissing('cardType');

        $newCheckedInCount = (int) ($invitee->checked_in_count ?? 0);
        $newRemainingGuests = max($gateLimit - $newCheckedInCount, 0);

        $inviteePayload = $this->inviteePayload(
            invitee: $invitee,
            allowedGuests: $allowedGuests,
            confirmedGuests: $confirmedGuests,
            gateLimit: $gateLimit,
            checkedInCount: $newCheckedInCount,
            remainingGuests: $newRemainingGuests,
        );

        if (! ($result['success'] ?? false)) {
            return response()->json([
                'status' => $this->responseStatusForServiceResult($result),
                'title' => $result['title'] ?? 'Check-in Failed',
                'message' => $result['message'] ?? 'The invitee could not be checked in.',
                'invitee' => $inviteePayload,
            ], $this->responseCodeForServiceResult($result));
        }

        return response()->json([
            'status' => 'success',
            'title' => $result['title'] ?? 'Check-in Successful',
            'message' => "{$invitee->name} has been checked in successfully.",
            'check_in_id' => $result['check_in_id'] ?? null,
            'correction_token' => $this->correctionToken($request, $event, (int) $result['check_in_id']),
            'guest_totals' => $this->guestTotals($event),
            'success_message' => [
                'heading' => 'Check-in Successful',
                'body' => "{$guestCount} guest(s) checked in successfully.",
                'invitee_name' => $invitee->name,
                'card_type' => $invitee->cardType?->name ?? 'N/A',
                'rsvp_status' => $this->formatStatus(
                    $invitee->rsvp_status ?? 'pending',
                ),
                'confirmed_guests' => $confirmedGuests,
                'guests_checked_in_now' => $guestCount,
                'total_checked_in' => $newCheckedInCount,
                'allowed_guests' => $allowedGuests,
                'gate_limit' => $gateLimit,
                'remaining_guests' => $newRemainingGuests,
                'table_number' => $invitee->table_number ?? 'N/A',
                'category' => $invitee->category ?? 'N/A',
                'serial_number' => $invitee->serial_number ?? 'N/A',
                'checked_in_time' => optional(
                    $invitee->checked_in_at?->copy()->setTimezone('Africa/Dar_es_Salaam'),
                )->format('d M Y, h:i A') ?? now('Africa/Dar_es_Salaam')->format('d M Y, h:i A'),
            ],
            'invitee' => $inviteePayload,
        ]);
    }

    private function admissionRequestKey(Request $request, Event $event, Invitee $invitee, ?string $requestId): ?string
    {
        if ($requestId === null) {
            return null; // Existing clients remain compatible.
        }
        return hash('sha256', implode('|', [
            $event->id, $invitee->id, $request->attributes->get('gate_officer_link') ? 'officer:'.$request->attributes->get('gate_officer_link')->id : ($request->user()?->id ?? 'shared'),
            hash('sha256', $request->session()->token()), strtolower($requestId),
        ]));
    }

    private function admissionReplay(Event $event, Invitee $invitee, string $key, int $count): ?JsonResponse
    {
        $record = CheckIn::query()->where('event_id', $event->id)
            ->where('invitee_id', $invitee->id)->where('gate_request_key', $key)->first();
        if (! $record) {
            return null;
        }
        if ($record->status !== CheckIn::STATUS_SUCCESS || (int) $record->guests_checked_in !== $count) {
            return response()->json([
                'status' => 'error', 'title' => 'Request Already Used',
                'message' => 'This admission was corrected or does not match the original request. Verify attendance before continuing.',
            ], 409);
        }
        $invitee->refresh()->load('cardType');
        $limit = $this->gateGuestLimit($invitee);
        $admitted = (int) $invitee->checked_in_count;
        return response()->json([
            'status' => 'success', 'replayed' => true,
            'title' => 'Already Recorded',
            'message' => 'This admission was already recorded. No additional guests admitted.',
            'check_in_id' => $record->id,
            'guest_totals' => $this->guestTotals($event),
            'invitee' => $this->inviteePayload($invitee, $this->allowedGuests($invitee),
                $this->confirmedGuests($invitee), $limit, $admitted, max(0, $limit - $admitted)),
        ]);
    }

    private function correctionToken(Request $request, Event $event, int $recordId): string
    {
        return \Illuminate\Support\Facades\Crypt::encryptString(json_encode([
            'event' => $event->id, 'record' => $recordId,
            'session' => hash('sha256', $request->session()->token()),
            'user' => $request->user()?->id,
            'officer' => $request->attributes->get('gate_officer_link')?->id,
            'expires' => now()->addSeconds(30)->timestamp,
        ], JSON_THROW_ON_ERROR));
    }

    public function correct(Request $request, Event $event, CheckInService $service): JsonResponse
    {
        $this->authorizeGateAccess($event);
        $validated = $request->validate([
            'correction_token' => ['required', 'string', 'max:4096'],
            'guest_count' => ['required', 'integer', 'min:0'],
        ]);
        try {
            $token = json_decode(\Illuminate\Support\Facades\Crypt::decryptString($validated['correction_token']), true, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable) {
            abort(403);
        }
        abort_unless((int) ($token['event'] ?? 0) === (int) $event->id
            && ($token['user'] ?? null) === $request->user()?->id
            && ($token['officer'] ?? null) === $request->attributes->get('gate_officer_link')?->id
            && hash_equals(hash('sha256', $request->session()->token()), (string) ($token['session'] ?? ''))
            && (int) ($token['expires'] ?? 0) >= now()->timestamp, 403);
        $result = $service->correctLatestAdmission((int) $event->id, (int) $token['record'], (int) $validated['guest_count'], $request->user(), $request->attributes->get('gate_officer_link')?->id);
        return response()->json([
            'status' => $result['success'] ? 'success' : 'error',
            'message' => $result['message'],
            'guest_totals' => $this->guestTotals($event),
        ], $result['success'] ? 200 : 409);
    }

    private function responseStatusForServiceResult(array $result): string
    {
        $title = strtolower((string) ($result['title'] ?? ''));

        return str_contains($title, 'limit')
            || str_contains($title, 'already')
            || str_contains($title, 'duplicate')
                ? 'warning'
                : 'error';
    }

    private function responseCodeForServiceResult(array $result): int
    {
        return ($result['title'] ?? null) === 'Invitation Changed'
            || $this->responseStatusForServiceResult($result) === 'warning'
            ? 409
            : 422;
    }

    /**
     * Find invitee by QR token, QR hash, serial, phone, name, or short code.
     */
    private function findInvitees(Event $event, string $value): \Illuminate\Support\Collection
    {
        $base = Invitee::query()->with('cardType')->where('event_id', $event->id);
        $exact = (clone $base)->where(function ($q) use ($value): void {
            $q->where('serial_number', $value)->orWhere('short_code', $value)
                ->orWhere('qr_token_hash', hash('sha256', $value));
        })->orderBy('id')->limit(26)->get();
        if ($exact->isNotEmpty()) {
            return $exact;
        }
        $pattern = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower($value)).'%';
        $phone = preg_match('/^[+0-9 ()-]+$/', $value) ? preg_replace('/\D+/', '', $value) : '';
        return $base->where(function ($q) use ($pattern, $phone): void {
            $q->whereRaw("LOWER(COALESCE(name, '')) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(serial_number) LIKE ? ESCAPE '!'", [$pattern])
                ->orWhereRaw("LOWER(short_code) LIKE ? ESCAPE '!'", [$pattern]);
            if (strlen($phone) >= 4) {
                $q->orWhereRaw("LOWER(COALESCE(phone, '')) LIKE ?", ['%'.$phone.'%']);
            }
        })->orderBy('name')->orderBy('id')->limit(26)->get();
    }

    /**
     * Detect an exact invitation identifier that belongs to another event.
     *
     * Name and phone are intentionally excluded because one person may
     * legitimately have invitations for multiple events.
     */
    private function findInviteeInAnotherEvent(
        Event $currentEvent,
        string $searchValue
    ): ?Invitee {
        $searchValue = trim($searchValue);

        if ($searchValue === '') {
            return null;
        }

        $tokenHash = hash('sha256', $searchValue);

        return Invitee::query()
            ->with('event')
            ->where('event_id', '!=', $currentEvent->id)
            ->where(function ($query) use ($searchValue, $tokenHash): void {
                $query
                    ->where('qr_token', $searchValue)
                    ->orWhere('qr_token_hash', $tokenHash)
                    ->orWhere('serial_number', $searchValue)
                    ->orWhere('short_code', $searchValue);
            })
            ->first();
    }

    /**
     * Extract token, short code, or serial from scanned QR/manual content.
     */
    private function isInvitationQrUrl(string $rawValue, string $shortCode): bool
    {
        if (! preg_match('/^[A-Za-z0-9]{6}$/D', $shortCode)) {
            return false;
        }

        $parts = parse_url($rawValue);
        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)
            || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        // Old distributed cards may use a previous deployment domain.
        // The exact short code and event scope, not the hostname, identify the invitee.
        return ($parts['path'] ?? '') === '/i/'.$shortCode;
    }

    private function extractSearchValue(string $value): string
    {
        $value = trim($value);

        if (filter_var($value, FILTER_VALIDATE_URL)) {
            $path = parse_url($value, PHP_URL_PATH);

            if ($path) {
                $segments = array_values(array_filter(explode('/', $path)));

                if (! empty($segments)) {
                    return trim((string) end($segments));
                }
            }
        }

        return $value;
    }

    private function validateInviteeForGate(Invitee $invitee): ?string
    {
        $cardStatus = $invitee->card_status ?? 'active';

        if ($cardStatus === 'blocked') {
            return 'This invitation card is blocked.';
        }

        if ($cardStatus === 'cancelled') {
            return 'This invitation card is cancelled.';
        }

        $allowedCardStatuses = [
            'active',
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

    /**
     * Original invitation/card allowed guest count.
     */
    private function allowedGuests(Invitee $invitee): int
    {
        if (isset($invitee->final_allowed_guests) && (int) $invitee->final_allowed_guests > 0) {
            return (int) $invitee->final_allowed_guests;
        }

        if ((int) ($invitee->allowed_guests ?? 0) > 0) {
            return (int) $invitee->allowed_guests;
        }

        if ((int) ($invitee->cardType?->allowed_guests ?? 0) > 0) {
            return (int) $invitee->cardType->allowed_guests;
        }

        if ((int) ($invitee->cardType?->allowed_people ?? 0) > 0) {
            return (int) $invitee->cardType->allowed_people;
        }

        return 1;
    }

    public function statistics(Event $event): JsonResponse
    {
        $this->authorizeGateAccess($event);
        return response()->json(['guest_totals' => $this->guestTotals($event)])
            ->header('Cache-Control', 'no-store');
    }

    /** Event-wide guest counts, independent of roster filters and pagination. */
    private function guestTotals(Event $event): array
    {
        // Use the same allowance precedence as Invitee and CheckInService.
        // Card types use allowed_people in the current database schema.
        $allowed = 'CASE WHEN invitees.allowed_guests > 0 THEN invitees.allowed_guests WHEN card_types.allowed_people > 0 THEN card_types.allowed_people ELSE 1 END';
        $admitted = 'CASE WHEN invitees.checked_in_count > 0 THEN invitees.checked_in_count ELSE 0 END';
        $remaining = "CASE WHEN COALESCE(invitees.card_status, 'active') IN ('active', 'generated', 'sent') AND ($allowed) > ($admitted) THEN ($allowed) - ($admitted) ELSE 0 END";
        $totals = Invitee::query()->where('invitees.event_id', $event->id)
            ->leftJoin('card_types', 'card_types.id', '=', 'invitees.card_type_id')
            ->selectRaw("COALESCE(SUM($admitted), 0) AS admitted_total, COALESCE(SUM($remaining), 0) AS remaining_total")
            ->toBase()->first();
        $checkedIn = (int) $totals->admitted_total;
        $remainingCount = (int) $totals->remaining_total;
        return ['expected' => $checkedIn + $remainingCount, 'checked_in' => $checkedIn, 'remaining' => $remainingCount];
    }

    private function confirmedGuests(Invitee $invitee): int
    {
        return max(0, (int) ($invitee->confirmed_guests ?? 0));
    }

    /**
     * Actual guest limit to enforce at the gate.
     */
    private function gateGuestLimit(Invitee $invitee): int
    {
        return $this->allowedGuests($invitee);
    }

    /**
     * Format invitee response for frontend.
     */
    private function inviteePayload(
        Invitee $invitee,
        int $allowedGuests,
        int $confirmedGuests,
        int $gateLimit,
        int $checkedInCount,
        int $remainingGuests
    ): array {
        $visibleFields = $this->visibleCardFields($invitee);

        return [
            'visible_card_fields' => $visibleFields,
            'id' => $invitee->id,
            'name' => $invitee->name,
            'serial_number' => $invitee->serial_number,
            ...(! request()->routeIs('gate.share.*') ? [
                'phone' => $invitee->phone,
                'short_code' => $invitee->short_code,
            ] : []),
            'card_type' => $invitee->cardType?->name ?? 'N/A',
            'card_status' => $this->formatStatus($invitee->card_status ?? 'active'),
            'rsvp_status' => $invitee->rsvp_status ?? 'pending',
            'rsvp_status_label' => $this->formatStatus($invitee->rsvp_status ?? 'pending'),
            'confirmed_guests' => $confirmedGuests,
            'allowed_guests' => $allowedGuests,
            'gate_limit' => $gateLimit,
            'checked_in_count' => $checkedInCount,
            'remaining_guests' => $remainingGuests,
            'table_number' => $invitee->table_number ?? 'N/A',
            'category' => $invitee->category ?? 'N/A',
            'checked_in_at' => $invitee->checked_in_at
                ? $invitee->checked_in_at->copy()->setTimezone('Africa/Dar_es_Salaam')->format('d M Y, h:i A')
                : null,
            'check_in_status' => $this->hasColumn('check_in_status')
                ? ($invitee->check_in_status ?? null)
                : null,
        ];
    }

    /**
     * Read visible placeholders from the latest successfully generated card.
     * No generated template means optional card fields are not displayed.
     */
    private function visibleCardFields(Invitee $invitee): array
    {
        $generated = $invitee->latestSuccessfulGeneratedCard()
            ->with('cardTemplate.visiblePlaceholders')->first();

        return $generated?->cardTemplate?->visiblePlaceholders
            ?->pluck('placeholder_key')->values()->all() ?? [];
    }

    private function formatStatus(?string $status): string
    {
        return $status
            ? str($status)->replace('_', ' ')->title()->toString()
            : 'Pending';
    }

    /**
     * Safe check before setting optional columns.
     */
    private function hasColumn(string $column): bool
    {
        static $columns = [];
        return $columns[$column] ??= Schema::hasColumn('invitees', $column);
    }
    private function authorizeGateAccess(Event $event): void
    {
        if (request()->routeIs('gate.share.*')) {
            return;
        }

        abort_unless(
            $event->canBeCheckedInBy(auth()->user()),
            403,
            'You are not assigned to scan this event.'
        );
    }

}
