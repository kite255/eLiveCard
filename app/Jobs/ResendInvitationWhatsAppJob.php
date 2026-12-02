<?php

namespace App\Jobs;

use App\Models\Invitee;
use App\Services\WhatsAppApiCloudService;
use App\Services\InviteeInvitationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class ResendInvitationWhatsAppJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 120;

    public function __construct(public int $eventId, public int $inviteeId, public int $templateId, public int $phoneGeneration, public int $claimId, public int $attempt)
    {
        $this->onQueue(config('messaging.whatsapp_queue', 'communications'));
    }

    public function handle(WhatsAppApiCloudService $service): void
    {
        $claim = DB::table('whatsapp_template_sends')->where('id', $this->claimId)
            ->where('event_id', $this->eventId)->where('invitee_id', $this->inviteeId)
            ->where('message_template_id', $this->templateId)->where('phone_generation', $this->phoneGeneration)
            ->where('attempts', $this->attempt);
        if ((clone $claim)->where('status', 'pending')->update(['status' => 'sending', 'updated_at' => now()]) !== 1) {
            return;
        }
        try {
            $invitee = Invitee::with('event')->find($this->inviteeId);
            if (! $invitee || (int) $invitee->event_id !== $this->eventId
                || (int) $invitee->invitation_phone_generation !== $this->phoneGeneration
                || $invitee->card_status !== Invitee::CARD_STATUS_ACTIVE
                || ! $invitee->event) {
                throw new \RuntimeException('Recipient or phone generation changed.');
            }
            $template = app(InviteeInvitationService::class)->template($invitee->event, 'whatsapp');
            if (! $template || (int) $template->id !== $this->templateId) {
                throw new \RuntimeException('Invitation template changed.');
            }
            $service->sendInvitation($invitee, (string) $template->whatsapp_language_code, $this->templateId);
            (clone $claim)->where('status', 'sending')->update(['status' => 'submitted', 'last_error' => null, 'updated_at' => now()]);
        } catch (Throwable $error) {
            report($error);
            // A provider outcome may be ambiguous. Never automatically replay it.
            (clone $claim)->where('status', 'sending')->update(['status' => 'unverified', 'last_error' => 'Resend outcome requires review.', 'updated_at' => now()]);
        }
    }
}
