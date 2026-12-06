<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Invitee;
use App\Models\MessageTemplate;
use App\Models\SmsLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Explicit, single-use recovery of a provably local-only automatic SMS.
 * Never release a consumed claim after a provider call or uncertain outcome.
 */
class LoggedThankYouRecovery
{
    public const ORIGINAL_ERROR = 'No confirmed provider submission; review before retry.';

    public const REVIEW_ERROR = 'Thank-you recovery attempted; reconcile provider evidence before any further submission.';

    public function liveAllowed(): bool
    {
        // This incident-recovery operation is intentionally restricted to the
        // production Card application, not staging (which may also use APP_ENV=production).
        return app()->environment('production')
            && rtrim((string) config('app.url'), '/') === 'https://digital.elive.co.tz'
            && config('scheduled_sms.enabled', false)
            && config('services.sms.driver') === 'http'
            && filled(config('services.sms.api_key') ?: config('services.elive_sms.api_key') ?: env('SMS_API_KEY') ?: env('ELIVE_SMS_API_KEY'))
            && filled(config('services.sms.api_secret') ?: config('services.elive_sms.api_secret') ?: env('SMS_API_SECRET') ?: env('ELIVE_SMS_API_SECRET'));
    }

    /**
     * Read-only eligibility check. One typed attempt, explicit log-driver
     * response and local reference, no legacy automatic custom SMS evidence.
     * A merely failed or ambiguous gateway attempt is never recoverable here.
     */
    public function candidate(int $eventId, int $inviteeId, SmsService $sms, bool $reserved = false): ?SmsLog
    {
        $invitee = Invitee::query()->with('event')->where('event_id', $eventId)->find($inviteeId);
        $event = $invitee?->event;
        if (! $invitee || ! $event || ! $this->eligibleEvent($event)
            || ! in_array($invitee->card_status, [Invitee::CARD_STATUS_ACTIVE, Invitee::CARD_STATUS_USED], true)
            || ! $sms->isTanzanianMobileNumber($invitee->phone)) {
            return null;
        }

        $scope = $event->auto_thank_you_scope ?: 'checked_in';
        if (! match ($scope) {
            'all_active' => true,
            'checked_in' => $invitee->checked_in_count > 0,
            'attending' => $invitee->rsvp_status === Invitee::RSVP_ATTENDING,
            default => false,
        }) {
            return null;
        }

        $logs = SmsLog::query()->where('event_id', $eventId)->where('invitee_id', $inviteeId)
            ->whereIn('sms_type', ['thank_you', 'thank_you_sms'])->limit(2)->get();
        if ($logs->count() !== 1) {
            return null;
        }

        $log = $logs->first();
        if ($log->sms_type !== 'thank_you' || $log->status !== 'logged'
            || $log->provider_status !== 'logged'
            || ! in_array($log->send_source, [SmsLog::SOURCE_SYSTEM, SmsLog::SOURCE_AUTOMATIC], true)
            || $log->delivered_at !== null || $log->failed_at !== null
            || $log->delivery_report_checked_at !== null || blank($log->message)
            || ! $sms->isTanzanianMobileNumber($log->phone)
            || $sms->formatPhone($log->phone) !== $sms->formatPhone($invitee->phone)
            || ! preg_match('/^elive_thank_you_'. $inviteeId .'_[A-Z0-9]{8}$/D', (string) $log->provider_message_id)
            || ! $this->isLocalResponse($log->provider_response, $log->provider_message_id)
            || ($log->provider_request !== null && ! $this->isLocalResponse($log->provider_request, $log->provider_message_id))) {
            return null;
        }

        if (SmsLog::query()->where('event_id', $eventId)->where('invitee_id', $inviteeId)
            ->where('sms_type', 'custom')->where('send_source', SmsLog::SOURCE_AUTOMATIC)->exists()) {
            return null;
        }

        $claim = $this->claimQuery($eventId, $inviteeId)->first();
        if (! $claim || $claim->status !== ($reserved ? 'attempted' : 'failed')
            || $claim->error !== ($reserved ? $this->reservationError((int) $log->id) : self::ORIGINAL_ERROR)) {
            return null;
        }

        $log->setRelation('invitee', $invitee);

        return $log;
    }

    private function eligibleEvent(Event $event): bool
    {
        if ($event->status !== Event::STATUS_COMPLETED || $event->thank_you_mode !== 'automatic'
            || ! $event->allowsSms('thank_you') || ! $event->event_date) {
            return false;
        }

        $due = Carbon::parse($event->event_date->toDateString(), 'Africa/Dar_es_Salaam')
            ->addDay()->setTimeFromTimeString($event->auto_thank_you_time?->format('H:i') ?? '09:00');
        if (Carbon::now('Africa/Dar_es_Salaam')->lt($due)) {
            return false;
        }

        if ($event->thank_you_sms_enabled === true
            || array_key_exists('thank_you', $event->sms_template_overrides ?? [])) {
            return true;
        }

        $template = MessageTemplate::query()->where('channel', 'sms')->where('type', 'thank_you')
            ->where('status', MessageTemplate::STATUS_ACTIVE)
            ->where(fn ($query) => $query->where('event_id', $event->id)->orWhereNull('event_id'))
            ->orderByRaw('CASE WHEN event_id = ? THEN 0 ELSE 1 END', [$event->id])->first();

        return $template && filled($template->content);
    }

    private function isLocalResponse(mixed $response, string $reference): bool
    {
        return is_array($response)
            && ($response['driver'] ?? null) === 'log'
            && ($response['success'] ?? null) === true
            && ($response['message_id'] ?? null) === $reference
            && array_key_exists('response', $response) && $response['response'] === null;
    }

    private function claimQuery(int $eventId, int $inviteeId): \Illuminate\Database\Query\Builder
    {
        return DB::table('automatic_thank_you_sends')
            ->where('event_id', $eventId)->where('invitee_id', $inviteeId)->where('channel', 'sms');
    }

    private function reservationError(int $logId): string
    {
        return "Verified log-only recovery reserved for SMS log {$logId}; do not retry automatically.";
    }

    /**
     * Commit the reservation and audit before any gateway request. A second
     * worker will see the consumed state, even if the first worker crashes.
     */
    public function reserve(int $eventId, int $inviteeId, int $originalLogId, SmsService $sms): ?SmsLog
    {
        if (! $this->liveAllowed()) {
            return null;
        }

        return DB::transaction(function () use ($eventId, $inviteeId, $originalLogId, $sms): ?SmsLog {
            $claim = $this->claimQuery($eventId, $inviteeId)->lockForUpdate()->first();
            if (! $claim || $claim->status !== 'failed' || $claim->error !== self::ORIGINAL_ERROR) {
                return null;
            }

            $log = $this->candidate($eventId, $inviteeId, $sms);
            if (! $log || (int) $log->id !== $originalLogId) {
                return null;
            }

            if ($this->claimQuery($eventId, $inviteeId)->where('status', 'failed')
                ->where('error', self::ORIGINAL_ERROR)->update([
                    'status' => 'attempted',
                    'error' => $this->reservationError($originalLogId),
                    'updated_at' => now(),
                ]) !== 1) {
                return null;
            }

            if (! AuditLogService::record(
                action: 'sms.thank_you_recovery_reserved',
                subject: $log->invitee,
                eventId: $eventId,
                description: 'Single-use recovery of verified log-only thank-you SMS reserved before submission.',
                oldValues: ['claim_status' => 'failed', 'claim_error' => self::ORIGINAL_ERROR],
                newValues: ['claim_status' => 'attempted'],
                metadata: ['original_sms_log_id' => $originalLogId],
            )) {
                throw new RuntimeException('Recovery reservation could not be audited.');
            }

            return $log;
        });
    }

    public function canSubmit(SmsLog $original, Invitee $snapshot, SmsService $sms): bool
    {
        if (! $this->liveAllowed()) {
            return false;
        }

        $current = $this->candidate((int) $original->event_id, (int) $original->invitee_id, $sms, reserved: true);

        return $current && (int) $current->id === (int) $original->id
            && (string) $current->message === (string) $original->message
            && (int) $snapshot->id === (int) $current->invitee_id
            && (int) $snapshot->event_id === (int) $current->event_id
            && $sms->isTanzanianMobileNumber($snapshot->phone)
            && $sms->formatPhone($snapshot->phone) === $sms->formatPhone($current->invitee->phone)
            && (int) $snapshot->invitation_phone_generation === (int) $current->invitee->invitation_phone_generation;
    }

    public function finish(SmsLog $original, array $result): bool
    {
        $submitted = ($result['success'] ?? false) === true
            && ($result['driver'] ?? null) === 'http' && ($result['status'] ?? null) === 'sent';

        $updated = $this->claimQuery((int) $original->event_id, (int) $original->invitee_id)
            ->where('status', 'attempted')->where('error', $this->reservationError((int) $original->id))
            ->update([
                'status' => $submitted ? 'sent' : 'failed',
                'error' => $submitted ? null : self::REVIEW_ERROR,
                'updated_at' => now(),
            ]);

        if ($updated !== 1) {
            throw new RuntimeException('Recovery claim changed; reconcile before attempting any further send.');
        }

        AuditLogService::record(
            action: 'sms.thank_you_recovery_finished',
            subject: $original->invitee,
            eventId: (int) $original->event_id,
            description: $submitted ? 'Recovery submitted to the SMS provider.' : 'Recovery requires manual review; automatic retry blocked.',
            metadata: ['original_sms_log_id' => (int) $original->id, 'submitted' => $submitted,
                'provider_message_id' => $result['message_id'] ?? null],
        );

        return $submitted;
    }
}
