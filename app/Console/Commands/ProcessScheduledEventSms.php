<?php

namespace App\Console\Commands;

use App\Jobs\SendScheduledEventSmsRecipient;
use App\Models\ScheduledEventSms;
use App\Services\ScheduledSmsDeliveryEvidence;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProcessScheduledEventSms extends Command
{
    protected $signature = 'sms:process-scheduled-events';

    protected $description = 'Dispatch due event reminder SMS recipients and reconcile campaign processing status.';

    public function handle(): int
    {
        if (! config('scheduled_sms.enabled', false)) {
            return self::SUCCESS;
        }

        // Thank-you dispatch remains disabled pending legacy manual reconciliation.
        $purposes = [...ScheduledSmsDeliveryEvidence::REMINDER_TYPES, 'custom_reminder'];
        ScheduledEventSms::query()->whereIn('purpose', $purposes)
            ->where('status', 'scheduled')->where('scheduled_at', '<=', now()->utc())
            ->chunkById(50, function ($schedules): void {
                foreach ($schedules as $schedule) {
                    ScheduledEventSms::query()->whereKey($schedule->id)
                        ->where('status', 'scheduled')->where('scheduled_at', '<=', now()->utc())
                        ->update(['status' => 'processing', 'claimed_at' => now()]);
                }
            });

        ScheduledEventSms::query()->whereIn('purpose', $purposes)
            ->where('status', 'processing')->chunkById(50, function ($schedules): void {
                foreach ($schedules as $schedule) {
                    // A durable sending claim is never automatically released.
                    // Stale claims are visible for manual reconciliation.
                    $schedule->recipients()->where('status', 'sending')
                        ->where('claimed_at', '<', now()->subMinutes(15))
                        ->update(['status' => 'review_required', 'failure_reason' => 'Worker claim expired; verify provider before retry.']);

                    $schedule->recipients()->where('status', 'pending')->chunkById(200, function ($recipients) use ($schedule): void {
                        foreach ($recipients as $recipient) {
                            SendScheduledEventSmsRecipient::dispatch($schedule->id, $recipient->id);
                        }
                    });

                    DB::transaction(function () use ($schedule): void {
                        $current = ScheduledEventSms::query()->lockForUpdate()->find($schedule->id);
                        if (! $current || $current->status !== 'processing'
                            || $current->recipients()->whereIn('status', ['pending', 'sending'])->exists()) {
                            return;
                        }

                        $review = $current->recipients()->where('status', 'review_required')->exists();
                        $current->update(['status' => $review ? 'review_required' : 'completed', 'completed_at' => now()]);
                    });
                }
            });

        return self::SUCCESS;
    }
}
