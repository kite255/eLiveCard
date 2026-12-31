<?php

namespace App\Jobs;

use App\Services\ContributionSmsService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendContributionSmsJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 90;

    public function __construct(public int $sendId)
    {
        $this->onQueue('communications');
    }

    public function handle(ContributionSmsService $service): void
    {
        $service->process($this->sendId);
    }
}
