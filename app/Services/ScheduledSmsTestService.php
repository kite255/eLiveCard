<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Invitee;
use App\Models\User;
use App\Support\EliveMessagePlaceholders;
use App\Support\SmsSegmentEstimate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class ScheduledSmsTestService
{
    public function __construct(private SmsService $sms)
    {
    }

    public function preview(Event $event, string $message, string $phone): string
    {
        // A synthetic, unsaved recipient. Nonempty dummy tokens prevent
        // URL accessors from creating or changing any invitee record.
        $sample = new Invitee;
        $sample->forceFill([
            'name' => 'Sample Guest',
            'phone' => $phone,
            'short_code' => 'TEST00',
            'rsvp_token' => 'test-only',
            'serial_number' => 'SAMPLE-001',
            'allowed_guests' => 1,
            'category' => 'Sample',
            'table_number' => '1',
        ]);
        $sample->setRelation('event', $event);
        $sample->setRelation('cardType', null);
        $values = EliveMessagePlaceholders::replacements($sample, readOnly: true);
        $values['#PRIVATE_INVITATION_URL#'] = 'https://example.invalid/invitation';
        $values['#RSVP_URL#'] = 'https://example.invalid/rsvp';
        $values['#CARD_TYPE#'] = 'Sample Card';

        return '[TEST] '.trim(strtr(EliveMessagePlaceholders::normalizeLegacyPlaceholders($message), $values));
    }

    public function send(User $actor, Event $event, string $message, string $phone, bool $confirmed): string
    {
        abort_unless(config('scheduled_sms.enabled', false), 403);
        app(ScheduledEventSmsService::class)->authorize($actor, $event);
        if (! $confirmed || trim($message) === '' || mb_strlen($message) > 5000
            || ! $this->sms->isTanzanianMobileNumber($phone)) {
            throw ValidationException::withMessages(['test_phone' => 'Enter a valid Tanzanian mobile number, message and confirmation.']);
        }

        $phone = $this->sms->formatPhone($phone);
        $body = $this->preview($event, $message, $phone);

        // Throttle repeated clicks across events for this account; retain
        // the throttle on failure because submission may be ambiguous.
        if (! Cache::add('scheduled-sms-test:'.$actor->id, true, 60)) {
            throw ValidationException::withMessages(['test_phone' => 'A test was recently requested. Review its result before sending another.']);
        }

        $reference = 'elive_test_'.Str::uuid();
        $metadata = [
            'reference' => $reference,
            'phone_last_four' => substr($phone, -4),
            'segments' => SmsSegmentEstimate::count($body),
        ];
        $audit = AuditLogService::record('sms.test_requested', $event, $event->id,
            'Administrator requested an isolated test SMS.', metadata: $metadata, userId: $actor->id);
        if (! $audit) {
            throw ValidationException::withMessages(['test_phone' => 'Test not sent: audit logging unavailable.']);
        }

        try {
            // Never call sendCustomMessage: it changes invitee delivery state.
            $result = $this->sms->send($phone, $body, $reference);
            $status = ! ($result['success'] ?? false) ? 'review_required'
                : (($result['driver'] ?? '') === 'log' ? 'logged' : 'submitted');
        } catch (Throwable $exception) {
            report($exception);
            $status = 'review_required';
        }

        AuditLogService::record('sms.test_'.$status, $event, $event->id,
            'Test SMS result; no campaign or invitee delivery state was changed.',
            metadata: $metadata, userId: $actor->id);

        return $status;
    }
}
