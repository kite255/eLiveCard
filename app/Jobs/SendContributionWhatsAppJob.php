<?php

namespace App\Jobs;

use App\Services\ContributionWhatsAppService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendContributionWhatsAppJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 90;

    public function __construct(public int $sendId)
    {
        $this->onQueue('communications');
    }

    public function handle(ContributionWhatsAppService $service): void
    {
        $service->process($this->sendId);
    }
}
