<?php

namespace App\Services;

use App\Models\Event;
use App\Models\Invitee;
use App\Models\MessageTemplate;
use App\Support\WhatsAppPhone;
use Illuminate\Support\Facades\DB;
use Throwable;

class WhatsAppFailedRetryService
{
    public function eligibleQuery(Event $event): \Illuminate\Database\Eloquent\Builder
    {
        $status = app(InvitationWhatsAppDeliveryStatusService::class);
        return Invitee::query()->where('event_id', $event->id)
            ->where('card_status', Invitee::CARD_STATUS_ACTIVE)
            ->whereNotNull('short_code')->where('short_code', '!=', '')
            ->whereNotNull('phone')->where('phone', '!=', '')
            ->whereRaw('('.$status->expression().") = 'failed'")
            ->whereRaw('NOT ('.$status->inFlightExpression().')')
            ->whereRaw('NOT ('.$status->submittedExpression().')')
            ->whereNotExists(function ($query): void {
                $query->selectRaw('1')->from('whatsapp_template_sends as s')
                    ->join('message_templates as t', 't.id', '=', 's.message_template_id')
                    ->whereColumn('s.event_id', 'invitees.event_id')
                    ->whereColumn('s.invitee_id', 'invitees.id')
                    ->whereColumn('s.phone_generation', 'invitees.invitation_phone_generation')
                    ->where('t.channel', MessageTemplate::CHANNEL_WHATSAPP)
                    ->where('t.type', MessageTemplate::TYPE_INVITATION)
                    ->where('s.status', '!=', 'failed');
            });
    }

    public function retry(Event $event, ?int $inviteeId = null): array
    {
        $counts = ['queued' => 0, 'skipped' => 0, 'failed' => 0];
        $template = app(InviteeInvitationService::class)->template($event, 'whatsapp');

        if (! $template) {
            return $counts + ['error' => 'Configure an active WhatsApp invitation template first.'];
        }

        $status = app(InvitationWhatsAppDeliveryStatusService::class);
        $this->eligibleQuery($event)
            ->when($inviteeId !== null, fn ($query) => $query->whereKey($inviteeId))
            ->chunkById(100, function ($invitees) use ($event, $template, $status, &$counts): void {
                foreach ($invitees as $invitee) {
                    try {
                        $outcome = DB::transaction(function () use ($event, $template, $status, $invitee): string {
                            $current = Invitee::query()->whereKey($invitee->id)
                                ->where('event_id', $event->id)
                                ->where('card_status', Invitee::CARD_STATUS_ACTIVE)
                                ->lockForUpdate()->first();

                            if (! $current || blank($current->short_code)
                                || blank(WhatsAppPhone::normalize((string) $current->phone))
                                || (int) $current->invitation_phone_generation !== (int) $invitee->invitation_phone_generation
                                || ! Invitee::query()->whereKey($current->id)
                                    ->whereRaw('('.$status->expression().") = 'failed'")
                                    ->whereRaw('NOT ('.$status->inFlightExpression().')')
                                    ->whereRaw('NOT ('.$status->submittedExpression().')')->exists()) {
                                return 'skipped';
                            }

                            // Protect accepted claims even if a message receipt is missing.
                            $history = DB::table('whatsapp_template_sends as s')
                                ->join('message_templates as t', 't.id', '=', 's.message_template_id')
                                ->where('s.event_id', $event->id)
                                ->where('s.invitee_id', $current->id)
                                ->where('s.phone_generation', (int) $current->invitation_phone_generation)
                                ->where('t.channel', MessageTemplate::CHANNEL_WHATSAPP)
                                ->where('t.type', MessageTemplate::TYPE_INVITATION);

                            if ((clone $history)->whereNotIn('s.status', ['failed'])->exists()) {
                                return 'skipped';
                            }

                            $claim = DB::table('whatsapp_template_sends')
                                ->where('event_id', $event->id)
                                ->where('invitee_id', $current->id)
                                ->where('phone_generation', (int) $current->invitation_phone_generation)
                                ->where('message_template_id', $template->id);

                            $existing = (clone $claim)->first();
                            if ($existing && (clone $claim)->where('status', 'failed')->update([
                                'status' => 'pending',
                                'attempts' => DB::raw('attempts + 1'),
                                'last_attempt_at' => now(),
                                'updated_at' => now(),
                            ]) !== 1) {
                                return 'skipped';
                            }

                            $result = app(WhatsAppInvitationQueueService::class)->queue($current, $template, $existing !== null);
                            if ($result['status'] !== 'queued') {
                                throw new \RuntimeException('WhatsApp retry was not queued.');
                            }

                            AuditLogService::record(action: 'invitation_whatsapp.failed_retry_requested',
                                subject: $current, eventId: $event->id,
                                description: 'Failed WhatsApp invitation retry requested across event templates.',
                                metadata: ['message_template_id' => $template->id]);

                            return 'queued';
                        });
                        $counts[$outcome]++;
                    } catch (Throwable $error) {
                        report($error);
                        $counts['failed']++;
                    }
                }
            });

        return $counts;
    }
}
