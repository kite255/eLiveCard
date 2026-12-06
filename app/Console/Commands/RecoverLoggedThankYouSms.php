<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\SmsLog;
use App\Services\LoggedThankYouRecovery;
use App\Services\SmsService;
use Illuminate\Console\Command;
use Throwable;

class RecoverLoggedThankYouSms extends Command
{
    protected $signature = 'sms:recover-logged-thank-you
        {--event= : Required event ID}
        {--invitee= : Optional specific invitee ID}
        {--dry-run : Preview only (also the default)}
        {--execute : Explicitly allow a live submission}
        {--confirm-event= : Repeat the event ID to authorize live submission}
        {--limit= : Maximum recipients for execution (1-100)}';

    protected $description = 'Recover only provably log-only automatic thank-you SMS with single-use audited claims.';

    public function handle(LoggedThankYouRecovery $recovery, SmsService $sms): int
    {
        $eventId = filter_var($this->option('event'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $inviteeOption = $this->option('invitee');
        $inviteeId = $inviteeOption === null ? null
            : filter_var($inviteeOption, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $execute = (bool) $this->option('execute');

        if (! $eventId || $inviteeId === false || ! Event::query()->whereKey($eventId)->exists()) {
            $this->error('Specify a valid event ID and, if supplied, invitee ID.');

            return self::FAILURE;
        }

        if ($execute && $this->option('dry-run')) {
            $this->error('Dry-run and execute are mutually exclusive.');

            return self::FAILURE;
        }

        $limitOption = $this->option('limit');
        $limit = $limitOption === null ? null : filter_var($limitOption, FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => 100]]);
        if ($limit === false || ($execute && ($limit === null
                || (string) $this->option('confirm-event') !== (string) $eventId
                || ! $recovery->liveAllowed()))) {
            $this->error('Live execution requires the configured production Card HTTP sender, --confirm-event matching --event, and --limit between 1 and 100.');

            return self::FAILURE;
        }

        $ids = SmsLog::query()->where('event_id', $eventId)
            ->where('sms_type', 'thank_you')->where('status', 'logged')->whereNotNull('invitee_id')
            ->when($inviteeId !== null, fn ($query) => $query->where('invitee_id', $inviteeId))
            ->select('invitee_id')->distinct()->orderBy('invitee_id')->pluck('invitee_id');

        $eligible = [];
        foreach ($ids as $id) {
            $log = $recovery->candidate($eventId, (int) $id, $sms);
            if ($log) {
                $eligible[(int) $id] = (int) $log->id;
            }
        }

        $this->info("Event {$eventId}: logged invitees={$ids->count()}, eligible=".count($eligible)
            .', excluded or already processed='.($ids->count() - count($eligible)).'.');

        if (! $execute) {
            $this->info('Dry run only; no provider calls or writes were made.');
            $this->line('Eligible invitee IDs (first 20): '.implode(', ', array_slice(array_keys($eligible), 0, 20)));
            $this->line('Live recovery configuration: '.($recovery->liveAllowed() ? 'ready' : 'blocked').'.');

            return self::SUCCESS;
        }

        $submitted = 0;
        $skipped = 0;
        foreach (array_slice($eligible, 0, $limit, true) as $id => $logId) {
            try {
                $result = $sms->recoverLoggedThankYou($eventId, $id, $logId);
            } catch (Throwable $exception) {
                report($exception);
                $this->error("Recovery stopped at invitee {$id}; reconcile the claim and provider evidence. Previously submitted={$submitted}.");

                return self::FAILURE;
            }

            if (($result['status'] ?? null) === 'skipped') {
                $skipped++;
                continue;
            }
            if (! ($result['success'] ?? false) || ($result['status'] ?? null) !== 'sent') {
                $this->error("Invitee {$id} requires manual review; batch stopped. Previously submitted={$submitted}.");

                return self::FAILURE;
            }
            $submitted++;
        }

        $this->info("Submitted={$submitted}; skipped after revalidation={$skipped}. Delivery is not yet confirmed.");

        return self::SUCCESS;
    }
}
