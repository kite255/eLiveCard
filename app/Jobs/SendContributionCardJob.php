<?php

namespace App\Jobs;

use App\Models\ContributionMessageSend;
use App\Services\ContributionCardSendService;
use App\Services\WhatsAppApiCloudService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class SendContributionCardJob implements ShouldQueue
{
    use Queueable;

    public const QUEUE = 'communications';
    public int $tries = 1;
    public int $timeout = 90;

    public function __construct(public int $recipientId, public ?int $assignedTemplateId = null,
        public bool $snapshotCaptured = false, public ?int $requestedAt = null, public ?int $sendId = null)
    {
        $this->onQueue(self::QUEUE);
    }

    public function handle(WhatsAppApiCloudService $service): void
    {
        // Legacy queued jobs lack the original actor and phone. Never replay them.
        if (isset($this->sendId)) {
            app(ContributionCardSendService::class)->process($this->sendId);
        }
    }

    public function failed(Throwable $exception): void
    {
        if (! isset($this->sendId)) {
            return;
        }
        ContributionMessageSend::query()->whereKey($this->sendId)->where('kind', ContributionCardSendService::KIND)
            ->where('status', 'processing')->update(['status' => 'review_required',
                'error' => 'Worker interrupted. Verify with the provider before retrying.', 'updated_at' => now()]);
        ContributionMessageSend::query()->whereKey($this->sendId)->where('kind', ContributionCardSendService::KIND)
            ->where('status', 'queued')->update(['status' => 'failed',
                'error' => 'Worker stopped before submitting the card.', 'updated_at' => now()]);
    }
}
