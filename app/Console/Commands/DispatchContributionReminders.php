<?php

namespace App\Console\Commands;

use App\Services\ContributionReminderScheduleService;
use Illuminate\Console\Command;

class DispatchContributionReminders extends Command
{
    protected $signature = 'contributions:dispatch-reminders';
    protected $description = 'Queue due opt-in contribution balance reminders';

    public function handle(ContributionReminderScheduleService $service): int
    {
        $this->info('Contribution SMS requests queued: '.$service->dispatchDue());
        return self::SUCCESS;
    }
}
