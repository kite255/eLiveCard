<?php

namespace App\Services;

use App\Models\Event;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class EventChecklistMessagingVerification
{
    public function evaluate(Event $event, Builder $eligible): array
    {
        $eventId = $event->getKey();

        $latestSms = DB::table('sms_logs as sl')
            ->join('invitees as i', function ($join) {
                $join->on('i.id', '=', 'sl.invitee_id')
                    ->on('i.event_id', '=', 'sl.event_id');
            })
            ->where('sl.event_id', $eventId)
            ->whereIn('sl.sms_type', [
                'invitation',
                'invitation_card',
            ])
            ->whereRaw(
                '(i.invitation_phone_changed_at IS NULL
                OR sl.id > COALESCE(i.invitation_sms_reset_log_id, 0))'
            )
            ->groupBy('sl.invitee_id')
            ->selectRaw("
                sl.invitee_id,
                MAX(sl.id) AS receipt_id,
                MAX(CASE
                    WHEN LOWER(TRIM(sl.status)) IN
                        ('sent', 'submitted', 'accepted', 'delivered')
                    AND LOWER(TRIM(COALESCE(sl.provider_status, ''))) <> 'logged'
                    THEN 1 ELSE 0 END) AS submitted,
                MAX(CASE
                    WHEN LOWER(TRIM(sl.status)) = 'delivered'
                    AND LOWER(TRIM(COALESCE(sl.provider_status, ''))) <> 'logged'
                    THEN 1 ELSE 0 END) AS delivered
            ");

        $latestWhatsapp = DB::table('message_logs as ml')
            ->join('invitees as i', function ($join) {
                $join->on('i.id', '=', 'ml.invitee_id')
                    ->on('i.event_id', '=', 'ml.event_id');
            })
            ->where('ml.event_id', $eventId)
            ->where('ml.channel', 'whatsapp')
            ->where('ml.type', 'invitation')
            ->whereRaw(
                '(i.invitation_phone_changed_at IS NULL
                OR ml.id > COALESCE(i.invitation_message_reset_log_id, 0))'
            )
            ->groupBy('ml.invitee_id')
            ->selectRaw("
                ml.invitee_id,
                MAX(ml.id) AS receipt_id,
                MAX(CASE
                    WHEN LOWER(TRIM(ml.status)) IN
                        ('sent', 'submitted', 'accepted', 'delivered', 'read')
                    THEN 1 ELSE 0 END) AS submitted,
                MAX(CASE
                    WHEN LOWER(TRIM(ml.status)) IN ('delivered', 'read')
                    THEN 1 ELSE 0 END) AS delivered
            ");

        $latestClaims = DB::table('whatsapp_template_sends as wt')
            ->join('invitees as i', function ($join) {
                $join->on('i.id', '=', 'wt.invitee_id')
                    ->on('i.event_id', '=', 'wt.event_id')
                    ->on(
                        'i.invitation_phone_generation',
                        '=',
                        'wt.phone_generation'
                    );
            })
            ->join(
                'message_templates as mt',
                'mt.id',
                '=',
                'wt.message_template_id'
            )
            ->where('wt.event_id', $eventId)
            ->where('mt.channel', 'whatsapp')
            ->where('mt.type', 'invitation')
            ->groupBy('wt.invitee_id')
            ->selectRaw('wt.invitee_id, MAX(wt.id) AS claim_id');

        $eligibleIds = (clone $eligible)
            ->reorder()
            ->select('invitees.id')
            ->toBase();

        $evidence = DB::table('invitees')
            ->whereIn('invitees.id', $eligibleIds)
            ->leftJoinSub(
                $latestSms,
                'latest_sms',
                'latest_sms.invitee_id',
                '=',
                'invitees.id'
            )
            ->leftJoin(
                'sms_logs as sms_receipt_row',
                'sms_receipt_row.id',
                '=',
                'latest_sms.receipt_id'
            )
            ->leftJoinSub(
                $latestWhatsapp,
                'latest_wa',
                'latest_wa.invitee_id',
                '=',
                'invitees.id'
            )
            ->leftJoin(
                'message_logs as wa_receipt_row',
                'wa_receipt_row.id',
                '=',
                'latest_wa.receipt_id'
            )
            ->leftJoinSub(
                $latestClaims,
                'latest_claim',
                'latest_claim.invitee_id',
                '=',
                'invitees.id'
            )
            ->leftJoin(
                'whatsapp_template_sends as claim_row',
                'claim_row.id',
                '=',
                'latest_claim.claim_id'
            )
            ->select('invitees.id')
            ->selectRaw('COALESCE(latest_sms.submitted, 0) AS sms_submitted_flag')
            ->selectRaw('COALESCE(latest_sms.delivered, 0) AS sms_delivered_flag')
            ->selectRaw('COALESCE(latest_wa.submitted, 0) AS wa_submitted_flag')
            ->selectRaw('COALESCE(latest_wa.delivered, 0) AS wa_delivered_flag')
            ->selectRaw(
                'LOWER(TRIM(sms_receipt_row.status)) AS sms_receipt'
            )
            ->selectRaw(
                'LOWER(TRIM(wa_receipt_row.status)) AS whatsapp_receipt'
            )
            ->selectRaw("
                CASE
                    WHEN LOWER(TRIM(COALESCE(
                        wa_receipt_row.status,
                        claim_row.status,
                        ''
                    ))) IN (
                        'failed',
                        'rejected',
                        'undelivered',
                        'expired'
                    )
                    THEN 'failed'
                    ELSE 'other'
                END AS whatsapp_status
            ");

        $smsSuccess = "sms_submitted_flag = 1";

        $waSuccess = "wa_submitted_flag = 1";

        $smsFailed = "COALESCE(sms_receipt, '') IN
            ('failed', 'rejected', 'expired', 'undelivered')";

        $waFailed = "whatsapp_status = 'failed'";

        $stats = DB::query()
            ->fromSub($evidence, 'evidence')
            ->selectRaw("
                COUNT(*) AS total,
                SUM(CASE WHEN $smsSuccess THEN 1 ELSE 0 END) AS sms_submitted,
                SUM(CASE WHEN $waSuccess THEN 1 ELSE 0 END) AS wa_submitted,
                SUM(CASE WHEN sms_delivered_flag = 1 THEN 1 ELSE 0 END) AS sms_delivered,
                SUM(CASE WHEN wa_delivered_flag = 1 THEN 1 ELSE 0 END) AS wa_delivered,
                SUM(CASE WHEN ($smsSuccess OR $waSuccess) THEN 1 ELSE 0 END) AS distributed,
                SUM(CASE WHEN ($smsFailed OR $waFailed)
                    AND NOT ($smsSuccess OR $waSuccess)
                    THEN 1 ELSE 0 END) AS unresolved
            ")
            ->first();

        $total = (int) $stats->total;
        $smsSubmitted = (int) $stats->sms_submitted;
        $waSubmitted = (int) $stats->wa_submitted;
        $distributed = (int) $stats->distributed;
        $unresolved = (int) $stats->unresolved;

        $smsResult = $this->progress(
            $smsSubmitted,
            $total,
            (int) $stats->sms_delivered
        );

        if (! $event->allowsSms('invitation')) {
            $smsResult = [
                'status' => 'not_applicable',
                'description' => 'Invitation SMS disabled for this event; '
                    .$smsSubmitted.' recorded submissions.',
            ];
        }

        return [
            'sms_invitations' => $smsResult,

            'whatsapp_invitations' => $this->progress(
                $waSubmitted,
                $total,
                (int) $stats->wa_delivered
            ),

            'distribution_complete' => [
                'status' => match (true) {
                    $unresolved > 0 => 'needs_attention',
                    $total === 0 => 'pending',
                    $distributed === $total => 'completed',
                    $distributed > 0 => 'in_progress',
                    default => 'pending',
                },

                'description' => number_format($distributed)
                    .' of '.number_format($total)
                    .' invitees have a successful invitation submission; '
                    .number_format($total - $distributed)
                    .' outstanding; '
                    .number_format($unresolved)
                    .' with unresolved failures.',
            ],
        ];
    }

    private function progress(
        int $submitted,
        int $total,
        int $delivered
    ): array {
        return [
            'status' => match (true) {
                $total === 0 => 'pending',
                $submitted === $total => 'completed',
                $submitted > 0 => 'in_progress',
                default => 'pending',
            },

            'description' => number_format($submitted)
                .' of '.number_format($total).' submitted; '
                .number_format($delivered).' delivery confirmed.',
        ];
    }
}
