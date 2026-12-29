<?php

namespace App\Jobs;

use App\Models\ContributionRecipient;
use App\Services\WhatsAppApiCloudService;
use App\Services\ContributionWhatsAppTemplateRegistry;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Illuminate\Support\Str;
use Throwable;

class SendContributionCardJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const QUEUE = 'communications';

    public int $tries = 3;
    public int $timeout = 90;

    public int $uniqueFor = 300;

    public function uniqueId(): string
    {
        return (string) $this->recipientId;
    }

    public function __construct(public int $recipientId, public ?int $assignedTemplateId = null, public bool $snapshotCaptured = false)
    {
        $this->onQueue(self::QUEUE);
    }

    public static function dispatchFor(ContributionRecipient $recipient): void
    {
        $assigned = ContributionWhatsAppTemplateRegistry::assignment($recipient->campaign, 'card');
        self::dispatch($recipient->id, $assigned?->id, true);
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('send-contribution-card-'.$this->recipientId))->expireAfter(120)];
    }

    public function handle(WhatsAppApiCloudService $service): void
    {
        $recipient = ContributionRecipient::with('campaign.event')->find($this->recipientId);

        if ($recipient && $recipient->campaign?->supportsCards()) {
            if (($this->snapshotCaptured ?? false) && ContributionWhatsAppTemplateRegistry::assignment($recipient->campaign, 'card')?->id !== ($this->assignedTemplateId ?? null)) {
                $this->failed(new \RuntimeException('Card template assignment changed after queueing. Review and resend.'));
                return;
            }
            $service->sendContributionRecipient($recipient);
        }
    }

    public function failed(Throwable $exception): void
    {
        ContributionRecipient::query()->whereKey($this->recipientId)->update([
            'send_status' => ContributionRecipient::STATUS_FAILED,
            'whatsapp_status' => ContributionRecipient::STATUS_FAILED,
            'failed_at' => now(),
            'last_error' => Str::limit($exception->getMessage(), 1000),
        ]);
    }
}
