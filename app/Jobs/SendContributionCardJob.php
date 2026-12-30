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
use Illuminate\Support\Facades\Cache;
use Throwable;

class SendContributionCardJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public const QUEUE = 'communications';

    public int $tries = 1;
    public int $timeout = 90;

    public int $uniqueFor = 300;

    public function uniqueId(): string
    {
        return (string) $this->recipientId;
    }

    public function __construct(public int $recipientId, public ?int $assignedTemplateId = null, public bool $snapshotCaptured = false, public ?int $requestedAt = null)
    {
        $this->onQueue(self::QUEUE);
    }

    public static function dispatchFor(ContributionRecipient $recipient): void
    {
        $assigned = ContributionWhatsAppTemplateRegistry::assignment($recipient->campaign, 'card');
        self::dispatch($recipient->id, $assigned?->id, true, now()->timestamp);
    }

    public static function sendImmediatelyFor(ContributionRecipient $recipient): array
    {
        $job = new self($recipient->id);
        $lock = Cache::lock($job->middleware()[0]->getLockKey($job), 120);
        return $lock->get(function () use ($recipient): array {
            try {
                $recipient->refresh()->load('campaign.event');
                $response = app(WhatsAppApiCloudService::class)->sendContributionRecipient($recipient);
                if (blank(data_get($response, 'messages.0.id'))) {
                    return ['status' => 'review_required', 'message' => 'WhatsApp did not confirm submission. Check message history before resending.'];
                }
                return ['status' => 'submitted', 'message' => 'WhatsApp accepted the card. Delivery is not yet confirmed.'];
            } catch (Throwable $exception) {
                report($exception);
                return ['status' => 'review_required', 'message' => 'WhatsApp submission was not confirmed. Check the Last Error column or message history before resending.'];
            }
        }) ?: ['status' => 'skipped', 'message' => 'Card delivery is already processing. Check its status before retrying.'];
    }

    public function middleware(): array
    {
        return [(new WithoutOverlapping('send-contribution-card-'.$this->recipientId))->expireAfter(120)->dontRelease()];
    }

    public function handle(WhatsAppApiCloudService $service): void
    {
        $recipient = ContributionRecipient::with('campaign.event')->find($this->recipientId);

        if ($recipient && $recipient->campaign?->supportsCards()) {
            if ($recipient->sent_at && (($this->requestedAt ?? null) === null
                || $recipient->sent_at->timestamp >= $this->requestedAt)) {
                return;
            }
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
