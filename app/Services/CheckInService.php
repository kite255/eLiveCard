<?php

namespace App\Services;

use App\Jobs\SendWelcomeSmsJob;
use App\Models\CheckIn;
use App\Models\Invitee;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

class CheckInService
{
    public function checkIn(
        Invitee $invitee,
        int $guestsCount,
        ?User $user = null,
        string $method = CheckIn::METHOD_QR,
        ?int $expectedEventId = null,
        ?int $expectedCheckedInCount = null,
        ?string $expectedQrHash = null,
        bool $singleOnly = false,
        ?string $requestKey = null,
        ?int $gateOfficerLinkId = null,
        ?string $expectedShortCode = null
    ): array {
        if ($guestsCount < 1) {
            return [
                'success' => false,
                'title' => 'Invalid Guest Count',
                'message' => 'At least one guest must be selected for check-in.',
            ];
        }

        try {
            return DB::transaction(function () use (
                $invitee,
                $guestsCount,
                $user,
                $method,
                $expectedEventId,
                $expectedCheckedInCount,
                $expectedQrHash,
                $singleOnly,
                $requestKey,
                $gateOfficerLinkId,
                $expectedShortCode
            ): array {
                $lockedInvitee = Invitee::query()
                    ->whereKey($invitee->id)
                    ->with(['event', 'cardType'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    $expectedEventId !== null
                    && (int) $lockedInvitee->event_id !== $expectedEventId
                ) {
                    return [
                        'success' => false,
                        'title' => 'Wrong Event',
                        'message' => 'This invitation belongs to another event.',
                    ];
                }

                if ($requestKey !== null) {
                    $existing = CheckIn::query()->where('gate_request_key', $requestKey)->first();
                    if ($existing) {
                        if ((int) $existing->invitee_id !== (int) $lockedInvitee->id
                            || (int) $existing->guests_checked_in !== $guestsCount
                            || $existing->status !== CheckIn::STATUS_SUCCESS) {
                            return ['success' => false, 'title' => 'Request Already Used', 'message' => 'This admission request cannot be repeated. Verify attendance before continuing.'];
                        }
                        return ['success' => true, 'replayed' => true, 'title' => 'Already Recorded',
                            'message' => 'This admission was already recorded. No additional guests admitted.',
                            'check_in_id' => $existing->id];
                    }
                }

                $method = $this->normalizeMethod($method);

                $allowedGuests = $this->allowedGuests($lockedInvitee);
                $confirmedGuests = $this->confirmedGuests($lockedInvitee);
                $gateLimit = $this->gateGuestLimit(
                    invitee: $lockedInvitee,
                    allowedGuests: $allowedGuests,
                    confirmedGuests: $confirmedGuests,
                );

                $previousCheckedInCount = max(
                    0,
                    (int) ($lockedInvitee->checked_in_count ?? 0)
                );

                if (($expectedCheckedInCount !== null && $expectedCheckedInCount !== $previousCheckedInCount)
                    || ($expectedQrHash !== null && ! hash_equals((string) $lockedInvitee->qr_token_hash, $expectedQrHash))
                    || ($expectedShortCode !== null && ! hash_equals((string) $lockedInvitee->short_code, $expectedShortCode))
                    || ($singleOnly && ($gateLimit !== 1 || in_array($lockedInvitee->rsvp_status, ['not_attending', 'declined'], true)))) {
                    return ['success' => false, 'title' => 'Invitation Changed', 'message' => 'Scan or search again before admitting guests.'];
                }

                $remainingBeforeCheckIn = max(
                    0,
                    $gateLimit - $previousCheckedInCount
                );

                $cardStatus = $lockedInvitee->card_status ?? 'active';

                if (! in_array($cardStatus, ['active', 'generated', 'sent'], true)) {
                    $this->recordAttempt(
                        invitee: $lockedInvitee,
                        user: $user,
                        method: $method,
                        guestsCheckedIn: 0,
                        previousCheckedInCount: $previousCheckedInCount,
                        remainingGuests: $remainingBeforeCheckIn,
                        status: CheckIn::STATUS_BLOCKED,
                        remarks: 'Card is not active.',
                    );

                    return [
                        'success' => false,
                        'title' => 'Blocked Card',
                        'message' => 'This invitation card is not active.',
                    ];
                }

                if ($gateLimit <= 0) {
                    $this->recordAttempt(
                        invitee: $lockedInvitee,
                        user: $user,
                        method: $method,
                        guestsCheckedIn: 0,
                        previousCheckedInCount: $previousCheckedInCount,
                        remainingGuests: 0,
                        status: CheckIn::STATUS_BLOCKED,
                        remarks: 'No guests are allowed for this invitation.',
                    );

                    return [
                        'success' => false,
                        'title' => 'Check-in Not Allowed',
                        'message' => 'No guests are allowed for this invitation.',
                    ];
                }

                if ($remainingBeforeCheckIn <= 0) {
                    $this->recordAttempt(
                        invitee: $lockedInvitee,
                        user: $user,
                        method: $method,
                        guestsCheckedIn: 0,
                        previousCheckedInCount: $previousCheckedInCount,
                        remainingGuests: 0,
                        status: CheckIn::STATUS_DUPLICATE,
                        remarks: 'Guest limit already reached.',
                    );

                    return [
                        'success' => false,
                        'title' => 'Guest Limit Reached',
                        'message' => 'This card has already used all allowed entries.',
                    ];
                }

                if ($guestsCount > $remainingBeforeCheckIn) {
                    $this->recordAttempt(
                        invitee: $lockedInvitee,
                        user: $user,
                        method: $method,
                        guestsCheckedIn: 0,
                        previousCheckedInCount: $previousCheckedInCount,
                        remainingGuests: $remainingBeforeCheckIn,
                        status: CheckIn::STATUS_FAILED,
                        remarks: "Only {$remainingBeforeCheckIn} guest(s) remaining.",
                    );

                    return [
                        'success' => false,
                        'title' => 'Too Many Guests',
                        'message' => "Only {$remainingBeforeCheckIn} guest(s) remaining for this card.",
                    ];
                }

                $newCheckedInCount = $previousCheckedInCount + $guestsCount;
                $remainingAfterCheckIn = max(
                    0,
                    $gateLimit - $newCheckedInCount
                );

                $oldValues = $lockedInvitee->only([
                    'checked_in_count',
                    'check_in_status',
                    'checked_in_at',
                ]);

                $lockedInvitee->update([
                    'checked_in_count' => $newCheckedInCount,
                    'check_in_status' => $remainingAfterCheckIn <= 0
                        ? 'checked_in'
                        : 'partially_checked_in',
                    'checked_in_at' => now(),
                ]);

                $checkIn = $this->recordAttempt(
                    invitee: $lockedInvitee,
                    user: $user,
                    method: $method,
                    guestsCheckedIn: $guestsCount,
                    previousCheckedInCount: $previousCheckedInCount,
                    remainingGuests: $remainingAfterCheckIn,
                    status: CheckIn::STATUS_SUCCESS,
                    remarks: $this->successRemarks(
                        invitee: $lockedInvitee,
                        guestsCount: $guestsCount,
                    ),
                );

                if ($gateOfficerLinkId !== null) {
                    $checkIn->forceFill(['gate_officer_link_id' => $gateOfficerLinkId])->save();
                }

                if ($requestKey !== null) {
                    $checkIn->forceFill(['gate_request_key' => $requestKey])->save();
                }

                AuditLogService::updated(
                    subject: $lockedInvitee,
                    eventId: $lockedInvitee->event_id,
                    description: 'Invitee check-in details were updated.',
                    oldValues: $oldValues,
                    newValues: $lockedInvitee->only([
                        'checked_in_count',
                        'check_in_status',
                        'checked_in_at',
                    ]),
                    metadata: [
                        'check_in_id' => $checkIn->id,
                        'method' => $method,
                        'guests_checked_in' => $guestsCount,
                        'allowed_guests' => $allowedGuests,
                        'confirmed_guests' => $confirmedGuests,
                        'rsvp_status' => $lockedInvitee->rsvp_status ?? 'pending',
                        'gate_limit' => $gateLimit,
                        'previous_checked_in_count' => $previousCheckedInCount,
                        'remaining_guests' => $remainingAfterCheckIn,
                        'gate_user_id' => $user?->id,
                    ],
                    userId: $user?->id,
                );

                // A reversed first admission must not enqueue another welcome message.
                if (! CheckIn::query()->where('invitee_id', $lockedInvitee->id)
                    ->where('id', '<', $checkIn->id)
                    ->whereIn('status', [CheckIn::STATUS_SUCCESS, CheckIn::STATUS_CANCELLED])
                    ->where('guests_checked_in', '>', 0)->exists()) {
                    $this->dispatchWelcomeSmsAfterCommit(
                        invitee: $lockedInvitee,
                        previousCheckedInCount: $previousCheckedInCount,
                    );
                }

                return [
                    'success' => true,
                    'title' => 'Check-in Successful',
                    'message' => "{$guestsCount} guest(s) checked in successfully.",
                    'check_in_id' => $checkIn->id,
                    'event_id' => $lockedInvitee->event_id,
                    'invitee_id' => $lockedInvitee->id,
                    'allowed_guests' => $allowedGuests,
                    'confirmed_guests' => $confirmedGuests,
                    'gate_limit' => $gateLimit,
                    'checked_in_count' => $newCheckedInCount,
                    'remaining_guests' => $remainingAfterCheckIn,
                    'rsvp_status' => $lockedInvitee->rsvp_status ?? 'pending',
                ];
            });
        } catch (Throwable $e) {
            report($e);

            AuditLogService::record(
                action: 'invitee.check_in_exception',
                subject: $invitee,
                eventId: $invitee->event_id,
                description: 'Check-in failed because of an unexpected system error.',
                metadata: [
                    'method' => $method,
                    'requested_guests' => $guestsCount,
                    'gate_user_id' => $user?->id,
                    'error' => $e->getMessage(),
                ],
                userId: $user?->id,
            );

            return [
                'success' => false,
                'title' => 'Check-in Failed',
                'message' => 'Something went wrong while checking in this guest.',
            ];
        }
    }

    public function correctLatestAdmission(int $eventId, int $checkInId, int $correctedCount, ?User $user, ?int $gateOfficerLinkId = null): array
    {
        return DB::transaction(function () use ($eventId, $checkInId, $correctedCount, $user, $gateOfficerLinkId): array {
            $record = CheckIn::query()->where('event_id', $eventId)->findOrFail($checkInId);
            $invitee = Invitee::query()->where('event_id', $eventId)->whereKey($record->invitee_id)
                ->with('cardType')->lockForUpdate()->firstOrFail();
            $record = CheckIn::query()->whereKey($checkInId)->lockForUpdate()->firstOrFail();
            $original = (int) $record->guests_checked_in;
            $previous = (int) $record->previous_checked_in_count;
            $latest = CheckIn::query()->where('invitee_id', $invitee->id)->where('status', CheckIn::STATUS_SUCCESS)->max('id');
            if (($record->gate_officer_link_id === null ? null : (int) $record->gate_officer_link_id) !== $gateOfficerLinkId
                || $record->status !== CheckIn::STATUS_SUCCESS || ! $record->checked_in_at
                || $record->checked_in_at->lt(now()->subSeconds(30))
                || (int) $latest !== $checkInId || $correctedCount < 0 || $correctedCount >= $original
                || (int) $invitee->checked_in_count !== $previous + $original) {
                return ['success' => false, 'message' => 'Correction expired or admission changed. Contact the event administrator.'];
            }
            $newTotal = $previous + $correctedCount;
            $remaining = max(0, $this->allowedGuests($invitee) - $newTotal);
            $old = $invitee->only(['checked_in_count', 'check_in_status', 'checked_in_at']);
            $record->update(['status' => CheckIn::STATUS_CANCELLED]);
            if ($correctedCount > 0) {
                $replacement = $this->recordAttempt(
                    invitee: $invitee, user: $user, method: $record->checkin_method,
                    guestsCheckedIn: $correctedCount, previousCheckedInCount: $previous,
                    remainingGuests: $remaining, status: CheckIn::STATUS_SUCCESS,
                    remarks: 'Correction of admission #'.$record->id,
                );
                if ($gateOfficerLinkId !== null) {
                    $replacement->forceFill(['gate_officer_link_id' => $gateOfficerLinkId])->save();
                }
            }
            $invitee->update([
                'checked_in_count' => $newTotal,
                'check_in_status' => $newTotal === 0 ? 'not_checked_in' : ($remaining === 0 ? 'checked_in' : 'partially_checked_in'),
                'checked_in_at' => CheckIn::query()->where('invitee_id', $invitee->id)
                    ->where('status', CheckIn::STATUS_SUCCESS)->max('checked_in_at'),
            ]);
            AuditLogService::updated(
                subject: $invitee, eventId: $eventId, description: 'Gate admission corrected.',
                oldValues: $old, newValues: $invitee->only(['checked_in_count', 'check_in_status', 'checked_in_at']),
                metadata: ['original_check_in_id' => $checkInId, 'original_guests' => $original, 'corrected_guests' => $correctedCount],
                userId: $user?->id,
            );
            return ['success' => true, 'message' => 'Check-in corrected.', 'checked_in_count' => $newTotal];
        });
    }

    /**
     * Administrative reversal of all admissions for one invitee.
     * Keep original records and request keys for audit and replay protection.
     */
    public function uncheckInvitee(int $eventId, int $inviteeId, User $actor, int $expectedCount, int $expectedLatestId, string $reason = 'Administrative reversal'): array
    {
        $event = \App\Models\Event::query()->findOrFail($eventId);
        abort_unless($actor->is_active && $actor->canManageEvent($event), 403);
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            return ['success' => false, 'message' => 'Enter a reason of up to 500 characters.'];
        }

        return DB::transaction(function () use ($eventId, $inviteeId, $actor, $expectedCount, $expectedLatestId, $reason): array {
            $invitee = Invitee::query()->where('event_id', $eventId)->whereKey($inviteeId)->lockForUpdate()->firstOrFail();
            $records = CheckIn::query()->where('event_id', $eventId)->where('invitee_id', $inviteeId)
                ->whereIn('status', [CheckIn::STATUS_SUCCESS, 'checked_in', 'valid', 'partial'])
                ->orderBy('id')->lockForUpdate()->get();
            $count = (int) $invitee->checked_in_count;
            if ($count <= 0 || $count !== $expectedCount || (int) $records->max('id') !== $expectedLatestId) {
                return ['success' => false, 'message' => 'Attendance changed. Refresh and review the invitee before trying again.'];
            }
            if ((int) $records->sum('guests_checked_in') !== $count) {
                return ['success' => false, 'message' => 'Attendance records do not match the guest total. Contact the system administrator.'];
            }

            $old = $invitee->only(['checked_in_count', 'check_in_status', 'checked_in_at']);
            foreach ($records as $record) {
                $record->update(['status' => CheckIn::STATUS_CANCELLED]);
            }
            $invitee->update(['checked_in_count' => 0, 'check_in_status' => 'not_checked_in', 'checked_in_at' => null]);
            AuditLogService::updated(
                subject: $invitee, eventId: $eventId, description: 'Administrator reversed all invitee admissions.',
                oldValues: $old, newValues: $invitee->only(['checked_in_count', 'check_in_status', 'checked_in_at']),
                metadata: ['reason' => $reason, 'reversed_guests' => $count, 'check_in_ids' => $records->modelKeys()],
                userId: $actor->id,
            );

            return ['success' => true, 'message' => $count.' guest(s) unchecked.'];
        });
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

    private function confirmedGuests(Invitee $invitee): int
    {
        return max(0, (int) ($invitee->confirmed_guests ?? 0));
    }

    private function gateGuestLimit(
        Invitee $invitee,
        int $allowedGuests,
        int $confirmedGuests
    ): int {
        return $allowedGuests;
    }

    private function successRemarks(
        Invitee $invitee,
        int $guestsCount
    ): string {
        $rsvpStatus = (string) ($invitee->rsvp_status ?? 'pending');

        $rsvpNote = match ($rsvpStatus) {
            'attending', 'yes', 'confirmed' => 'RSVP confirmed.',
            'not_attending', 'declined' => 'RSVP was declined; gate override allowed.',
            default => 'RSVP was pending or not confirmed.',
        };

        return "{$guestsCount} guest(s) checked in successfully. {$rsvpNote} Invitation guest limit applied.";
    }

    private function normalizeMethod(string $method): string
    {
        $method = strtolower(trim($method));

        $allowedMethods = [
            'qr',
            'manual',
            'serial',
            'phone',
            'name',
            'gate_scanner',
        ];

        return in_array($method, $allowedMethods, true)
            ? $method
            : CheckIn::METHOD_QR;
    }

    private function dispatchWelcomeSmsAfterCommit(
        Invitee $invitee,
        int $previousCheckedInCount
    ): void {
        $event = $invitee->event;

        if (! $event || ! (bool) ($event->welcome_sms_enabled ?? false)) {
            return;
        }

        // Send the welcome SMS only after the invitee's first successful entry.
        // Additional guests checked in later must not trigger duplicate messages.
        if ($previousCheckedInCount > 0) {
            return;
        }

        $phone = trim((string) ($invitee->phone ?? ''));

        if ($phone === '') {
            Log::info('Welcome SMS skipped because invitee phone is missing', [
                'invitee_id' => $invitee->id,
                'event_id' => $invitee->event_id,
            ]);

            AuditLogService::record(
                action: 'invitee.welcome_sms_skipped',
                subject: $invitee,
                eventId: $invitee->event_id,
                description: 'Welcome SMS was skipped because the invitee has no phone number.',
                metadata: [
                    'invitee_id' => $invitee->id,
                    'reason' => 'missing_phone',
                ],
            );

            return;
        }

        if (! app(SmsService::class)->isTanzanianMobileNumber($phone)) {
            AuditLogService::record(
                action: 'invitee.welcome_sms_skipped',
                subject: $invitee,
                eventId: $invitee->event_id,
                description: 'Welcome SMS skipped: only Tanzania mobile numbers are supported.',
                metadata: ['reason' => 'unsupported_sms_destination'],
            );

            return;
        }

        $inviteeId = (int) $invitee->id;
        $eventId = (int) $invitee->event_id;

        DB::afterCommit(function () use (
            $invitee,
            $inviteeId,
            $eventId,
            $phone
        ): void {
            try {
                SendWelcomeSmsJob::dispatch($inviteeId)
                    ->onQueue('messages');

                AuditLogService::record(
                    action: 'invitee.welcome_sms_queued',
                    subject: $invitee,
                    eventId: $eventId,
                    description: 'Welcome SMS was queued after the first successful check-in.',
                    metadata: [
                        'invitee_id' => $inviteeId,
                        'phone' => $phone,
                        'queue' => 'messages',
                    ],
                );
            } catch (Throwable $exception) {
                Log::warning('Failed to dispatch welcome SMS job after check-in', [
                    'invitee_id' => $inviteeId,
                    'event_id' => $eventId,
                    'error' => $exception->getMessage(),
                ]);

                AuditLogService::record(
                    action: 'invitee.welcome_sms_queue_failed',
                    subject: $invitee,
                    eventId: $eventId,
                    description: 'Welcome SMS could not be queued after check-in.',
                    metadata: [
                        'invitee_id' => $inviteeId,
                        'phone' => $phone,
                        'error' => $exception->getMessage(),
                    ],
                );
            }
        });
    }

    private function recordAttempt(
        Invitee $invitee,
        ?User $user,
        string $method,
        int $guestsCheckedIn,
        int $previousCheckedInCount,
        int $remainingGuests,
        string $status,
        ?string $remarks = null
    ): CheckIn {
        $payload = [
            'event_id' => $invitee->event_id,
            'invitee_id' => $invitee->id,
            'checked_in_by' => $user?->id,
            'status' => $status,
            'remarks' => $remarks,
            'checked_in_at' => now(),
        ];

        $this->addFirstAvailableColumn(
            payload: $payload,
            columns: ['method', 'check_in_method', 'checkin_method'],
            value: $method,
        );

        $this->addFirstAvailableColumn(
            payload: $payload,
            columns: [
                'guest_count',
                'guests_count',
                'guests_checked_in',
                'checked_in_count',
                'quantity',
            ],
            value: $guestsCheckedIn,
        );

        $this->addFirstAvailableColumn(
            payload: $payload,
            columns: ['previous_checked_in_count'],
            value: $previousCheckedInCount,
        );

        $this->addFirstAvailableColumn(
            payload: $payload,
            columns: ['remaining_guests'],
            value: $remainingGuests,
        );

        $checkIn = CheckIn::query()->create($payload);

        AuditLogService::record(
            action: $this->auditActionForStatus($status),
            subject: $checkIn,
            eventId: $invitee->event_id,
            description: $this->auditDescriptionForStatus(
                status: $status,
                invitee: $invitee,
                remarks: $remarks,
            ),
            metadata: [
                'invitee_id' => $invitee->id,
                'invitee_name' => $invitee->name,
                'serial_number' => $invitee->serial_number,
                'method' => $method,
                'status' => $status,
                'guests_checked_in' => $guestsCheckedIn,
                'previous_checked_in_count' => $previousCheckedInCount,
                'remaining_guests' => $remainingGuests,
                'gate_user_id' => $user?->id,
                'remarks' => $remarks,
            ],
            userId: $user?->id,
        );

        return $checkIn;
    }

    private function addFirstAvailableColumn(
        array &$payload,
        array $columns,
        mixed $value
    ): void {
        foreach ($columns as $column) {
            if (Schema::hasColumn('check_ins', $column)) {
                $payload[$column] = $value;

                return;
            }
        }
    }

    private function auditActionForStatus(string $status): string
    {
        return match ($status) {
            CheckIn::STATUS_SUCCESS => 'check_in.success',
            CheckIn::STATUS_BLOCKED => 'check_in.blocked',
            CheckIn::STATUS_DUPLICATE => 'check_in.duplicate',
            CheckIn::STATUS_FAILED => 'check_in.failed',
            default => 'check_in.attempted',
        };
    }

    private function auditDescriptionForStatus(
        string $status,
        Invitee $invitee,
        ?string $remarks = null,
    ): string {
        $name = $invitee->name ?: 'Invitee #'.$invitee->id;

        return match ($status) {
            CheckIn::STATUS_SUCCESS => "{$name} was checked in successfully.",
            CheckIn::STATUS_BLOCKED => "{$name} check-in was blocked.",
            CheckIn::STATUS_DUPLICATE => "{$name} check-in was rejected because the guest limit was already reached.",
            CheckIn::STATUS_FAILED => "{$name} check-in failed validation.",
            default => "{$name} check-in was attempted.",
        }.($remarks ? " {$remarks}" : '');
    }
}
