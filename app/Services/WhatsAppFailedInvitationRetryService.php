<?php

namespace App\Services;

use App\Jobs\ResendInvitationWhatsAppJob;
use App\Models\Event;
use App\Models\Invitee;
use App\Support\WhatsAppPhone;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

class WhatsAppFailedInvitationRetryService
{
    public function queue(Event $event, Invitee $invitee): string
    {
        try {
            return Cache::lock('direct-invitation-whatsapp-'.$event->id.'-'.$invitee->id, 90)
                ->block(1, function () use ($event, $invitee): string {
                    return DB::transaction(function () use ($event, $invitee): string {
                        $current = Invitee::query()->whereKey($invitee->id)->where('event_id', $event->id)->lockForUpdate()->first();
                        if (! $current || $current->card_status !== Invitee::CARD_STATUS_ACTIVE
                            || blank($current->short_code) || blank(WhatsAppPhone::normalize((string) $current->phone))
                            || (int) $current->invitation_phone_generation !== (int) $invitee->invitation_phone_generation) {
                            return 'skipped';
                        }
                        $template = app(InviteeInvitationService::class)->template($event, 'whatsapp');
                        if (! $template) {
                            return 'failed';
                        }
                        $status = app(InvitationWhatsAppDeliveryStatusService::class);
                        if (! Invitee::query()->whereKey($current->id)
                            ->whereRaw('('.$status->expression().") = 'failed'")
                            ->whereRaw('NOT ('.$status->inFlightExpression().')')
                            ->whereRaw('NOT ('.$status->submittedExpression().')')->exists()) {
                            return 'skipped';
                        }
                        $key = ['event_id' => $event->id, 'invitee_id' => $current->id,
                            'message_template_id' => $template->id, 'phone_generation' => (int) $current->invitation_phone_generation];
                        $inserted = DB::table('whatsapp_template_sends')->insertOrIgnore($key + [
                            'status' => 'pending', 'attempts' => 1, 'last_attempt_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                        ]);
                        if (! $inserted && DB::table('whatsapp_template_sends')->where($key)->where('status', 'failed')
                            ->update(['status' => 'pending', 'attempts' => DB::raw('attempts + 1'), 'last_attempt_at' => now(), 'updated_at' => now()]) !== 1) {
                            return 'skipped';
                        }
                        $claim = DB::table('whatsapp_template_sends')->where($key)->first();
                        AuditLogService::record(action: 'invitation_whatsapp.failed_retry_requested', subject: $current,
                            eventId: $event->id, description: 'Confirmed failed WhatsApp invitation retry authorized.',
                            metadata: ['recipient_id' => $current->id, 'attempt' => $claim->attempts]);
                        $job = new ResendInvitationWhatsAppJob((int) $event->id, (int) $current->id, (int) $template->id,
                            (int) $current->invitation_phone_generation, (int) $claim->id, (int) $claim->attempts);
                        if (config('queue.default') === 'database') {
                            dispatch($job->onConnection('database')->beforeCommit());
                        } else {
                            dispatch($job->afterCommit());
                        }
                        return 'queued';
                    });
                });
        } catch (LockTimeoutException $exception) {
            return 'skipped';
        } catch (Throwable $error) {
            report($error);
            return 'failed';
        }
    }
}
