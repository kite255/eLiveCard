<?php

namespace App\Services;

use App\Jobs\ResendInvitationWhatsAppJob;
use App\Models\Event;
use App\Models\Invitee;
use App\Support\WhatsAppPhone;
use Illuminate\Support\Facades\DB;
use Throwable;

class WhatsAppSelectedResendService
{
    public function queue(Event $event, Invitee $invitee, string $reason): string
    {
        if (mb_strlen($reason) < 10 || mb_strlen($reason) > 500) {
            return 'failed';
        }
        try {
            return \Illuminate\Support\Facades\Cache::lock('direct-invitation-whatsapp-'.$event->id.'-'.$invitee->id, 90)
                ->block(1, function () use ($event, $invitee, $reason): string {
                    $dispatch = DB::transaction(function () use ($event, $invitee, $reason) {
                        $current = Invitee::query()->whereKey($invitee->id)->where('event_id', $event->id)->lockForUpdate()->first();
                        if (! $current || $current->card_status !== Invitee::CARD_STATUS_ACTIVE
                            || blank($current->short_code) || blank(WhatsAppPhone::normalize((string) $current->phone))
                            || (int) $current->invitation_phone_generation !== (int) $invitee->invitation_phone_generation) {
                            return null;
                        }
                        $template = app(InviteeInvitationService::class)->template($event, 'whatsapp');
                        $status = app(InvitationWhatsAppDeliveryStatusService::class);
                        if (! $template || ! Invitee::query()->whereKey($current->id)
                            ->whereRaw('('.$status->expression().") IN ('submitted','sent','delivered','read')")
                            ->whereRaw($status->submittedExpression())
                            ->whereRaw('NOT ('.$status->inFlightExpression().')')->exists()) {
                            return null;
                        }
                        $key = ['event_id' => $event->id, 'invitee_id' => $current->id,
                            'message_template_id' => $template->id, 'phone_generation' => (int) $current->invitation_phone_generation];
                        $inserted = DB::table('whatsapp_template_sends')->insertOrIgnore($key + [
                            'status' => 'pending', 'attempts' => 1, 'last_attempt_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                        ]);
                        if (! $inserted && DB::table('whatsapp_template_sends')->where($key)
                            ->whereIn('status', ['submitted','delivered','read','sent'])
                            ->update(['status' => 'pending', 'attempts' => DB::raw('attempts + 1'), 'last_attempt_at' => now(), 'updated_at' => now()]) !== 1) {
                            return null;
                        }
                        $claim = DB::table('whatsapp_template_sends')->where($key)->first();
                        AuditLogService::record(action: 'invitation_whatsapp.force_resend_requested', subject: $current,
                            eventId: $event->id, description: 'Selected WhatsApp invitation resend authorized.',
                            metadata: ['reason' => $reason, 'recipient_id' => $current->id, 'attempt' => $claim->attempts]);
                        $job = new ResendInvitationWhatsAppJob((int) $event->id, (int) $current->id, (int) $template->id,
                            (int) $current->invitation_phone_generation, (int) $claim->id, (int) $claim->attempts);
                        if (config('queue.default') === 'database') {
                            dispatch($job->onConnection('database')->beforeCommit());
                            return true;
                        }
                        return $job;
                    });
                    if ($dispatch instanceof ResendInvitationWhatsAppJob) {
                        dispatch($dispatch);
                    }
                    return $dispatch === null ? 'skipped' : 'queued';
                });
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $exception) {
            return 'skipped';
        } catch (Throwable $error) {
            report($error);
            return 'failed';
        }
    }
}
