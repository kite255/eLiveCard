<?php

namespace App\Jobs;

use App\Models\Event;
use App\Models\Invitee;
use App\Models\ScheduledEventSms;
use App\Models\ScheduledEventSmsRecipient;
use App\Services\ScheduledEventSmsService;
use App\Services\SmsService;
use App\Services\ScheduledSmsDeliveryEvidence;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class SendScheduledEventSmsRecipient implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 120;

    public function __construct(public int $scheduleId, public int $recipientId)
    {
        $this->onQueue(config('messaging.sms_queue', 'communications'));
    }

    public function handle(ScheduledEventSmsService $service, SmsService $sms): void
    {
        if (! config('scheduled_sms.enabled', false)) {
            return;
        }

        $claimed = DB::transaction(function () {
            $schedule = ScheduledEventSms::query()->lockForUpdate()->find($this->scheduleId);
            if (! $schedule || $schedule->status !== 'processing') {
                return false;
            }

            return ScheduledEventSmsRecipient::query()->where('schedule_id', $schedule->id)
                ->whereKey($this->recipientId)->where('status', 'pending')
                ->update(['status' => 'sending', 'claimed_at' => now()]) === 1;
        });

        if (! $claimed) {
            return;
        }

        try {
            $schedule = ScheduledEventSms::query()->with(['event', 'creator'])->findOrFail($this->scheduleId);
            $recipient = $schedule->recipients()->findOrFail($this->recipientId);
            $event = $schedule->event;
            $creator = $schedule->creator;

            if (! $event || ! $creator || ! $creator->canSendMessages() || ! $creator->canManageEvent($event)
                || in_array($event->status, [Event::STATUS_DRAFT, Event::STATUS_CANCELLED], true)) {
                $this->finish('skipped', 'Event or sender is no longer eligible.');
                return;
            }

            // Standard reminders use the common claim inside SmsService.
            if (! in_array($schedule->purpose, [...ScheduledSmsDeliveryEvidence::REMINDER_TYPES, 'custom_reminder', 'thank_you'], true)) {
                $this->finish('skipped', 'Message type is not yet enabled for scheduled delivery.');
                return;
            }

            $invitee = $service->audienceQuery($event, $schedule->audience)
                ->whereKey($recipient->invitee_id)->first();

            if (! $invitee || ! $sms->isTanzanianMobileNumber($invitee->phone)
                || $sms->formatPhone($invitee->phone) !== $recipient->phone_snapshot
                || (int) $invitee->invitation_phone_generation !== $recipient->phone_generation) {
                $this->finish('skipped', 'Recipient eligibility or phone number changed.');
                return;
            }

            // Recheck sharing without the request-level cached phone groups.
            $shared = Invitee::query()->where('event_id', $event->id)
                ->whereKeyNot($invitee->id)->whereNotNull('phone')->select(['id', 'phone'])
                ->lazyById(500)->contains(fn (Invitee $other): bool =>
                    $sms->isTanzanianMobileNumber($other->phone)
                    && $sms->formatPhone($other->phone) === $recipient->phone_snapshot);

            if ($shared) {
                $this->finish('skipped', 'Phone number is now shared.');
                return;
            }

            if (($schedule->purpose === 'rsvp_pending_reminder'
                    && ! in_array($invitee->rsvp_status, [null, '', Invitee::RSVP_PENDING, Invitee::RSVP_MAYBE], true))
                || (in_array($schedule->purpose, ['attending_reminder', 'event_day_reminder'], true)
                    && $invitee->rsvp_status !== Invitee::RSVP_ATTENDING)) {
                $this->finish('skipped', 'Recipient no longer matches the reminder type.');
                return;
            }

            if ($schedule->purpose === 'thank_you') {
                // Share the existing automatic thank-you claim. Do not
                // release it after an uncertain provider response.
                $claimed = DB::table('automatic_thank_you_sends')->insertOrIgnore([
                    'event_id' => $event->id,
                    'invitee_id' => $invitee->id,
                    'channel' => 'sms',
                    'status' => 'attempted',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if (! $claimed) {
                    $this->finish('skipped', 'Thank-you SMS already attempted.');
                    return;
                }
            }

            $result = $sms->sendCustomMessage($invitee, $schedule->message, $schedule->purpose);

            if (($result['status'] ?? '') === 'skipped') {
                $this->finish('skipped', 'A prior reminder attempt already exists.');
                return;
            }

            if ($schedule->purpose === 'thank_you') {
                DB::table('automatic_thank_you_sends')
                    ->where('event_id', $event->id)
                    ->where('invitee_id', $invitee->id)
                    ->where('channel', 'sms')
                    ->update([
                        'status' => ($result['success'] ?? false) ? 'sent' : 'failed',
                        'error' => ($result['success'] ?? false) ? null : 'Submission not confirmed; manual review required.',
                        'updated_at' => now(),
                    ]);
            }
            // A negative outcome can be ambiguous after a provider timeout.
            // Never automatically release a sending claim for retry.
            $this->finish(
                ($result['success'] ?? false) ? (($result['status'] ?? '') === 'logged' ? 'logged' : 'submitted') : 'review_required',
                ($result['success'] ?? false) ? null : 'Submission not confirmed; review SMS logs before retry.',
                $result['message_id'] ?? null,
            );
        } catch (Throwable $exception) {
            report($exception);
            $this->finish('review_required', 'Processing interrupted; verify provider and logs before retry.');
        }
    }

    private function finish(string $status, ?string $reason = null, ?string $providerId = null): void
    {
        ScheduledEventSmsRecipient::query()->where('schedule_id', $this->scheduleId)
            ->whereKey($this->recipientId)->where('status', 'sending')
            ->update(['status' => $status, 'failure_reason' => $reason, 'provider_message_id' => $providerId]);
    }
}
