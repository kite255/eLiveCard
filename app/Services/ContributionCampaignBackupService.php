<?php

namespace App\Services;

use App\Models\ContributionCampaign;
use App\Models\ContributionMessageSend;
use App\Models\ContributionPayment;
use App\Models\User;
use App\Support\ContributionAccess;
use Illuminate\Support\Facades\DB;

class ContributionCampaignBackupService
{
    public function __construct(private ContributionReportService $reports) {}

    public static function canExport(ContributionCampaign $campaign, ?User $actor): bool
    {
        return ContributionAccess::allows($campaign, $actor, ContributionAccess::BACKUP);
    }

    /** Build a campaign-only snapshot. No gateway credentials or bearer tokens are selected. */
    public function snapshot(ContributionCampaign $campaign, User $actor): array
    {
        abort_unless(self::canExport($campaign, $actor->fresh()), 403);
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $outermost = $connection->transactionLevel() === 0;

        // MySQL sets isolation for the next transaction before it begins.
        if ($outermost && in_array($driver, ['mysql', 'mariadb'], true)) {
            $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }

        return $connection->transaction(function () use ($campaign, $actor, $connection, $driver, $outermost): array {
            if ($outermost && $driver === 'pgsql') {
                $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }

            $campaign = ContributionCampaign::query()->findOrFail($campaign->id);
            $actor = $actor->fresh();
            abort_unless(self::canExport($campaign, $actor), 403);
            $id = $campaign->id;
            $generatedAt = now()->toDateTimeString();

            $definitions = [
                'Contributors' => [
                    ['Contributor ID', 'Contributor', 'Phone', 'Card generation', 'WhatsApp status', 'Added at', 'Self-registered at', 'Phone verified at'],
                    DB::table('contribution_recipients')->where('contribution_campaign_id', $id)
                        ->select('id', 'name', 'phone', 'generation_status', 'whatsapp_status', 'created_at', 'public_registered_at', 'phone_verified_at')->orderBy('id'),
                    fn ($r): array => [(string) $r->id, $r->name, (string) $r->phone, $r->generation_status, $r->whatsapp_status, $r->created_at, $r->public_registered_at, $r->phone_verified_at],
                ],
                'Pledge History' => [
                    ['Revision ID', 'Contributor ID', 'Amount (TZS)', 'Source', 'Recorded by (user ID)', 'Recorded at'],
                    DB::table('contribution_pledges as p')->join('contribution_recipients as r', 'r.id', '=', 'p.contribution_recipient_id')
                        ->where('r.contribution_campaign_id', $id)
                        ->select('p.id', 'p.contribution_recipient_id', 'p.amount', 'p.source', 'p.recorded_by', 'p.created_at')->orderBy('p.id'),
                    fn ($r): array => [(string) $r->id, (string) $r->contribution_recipient_id, (int) $r->amount, $r->source, self::idOrNull($r->recorded_by), $r->created_at],
                ],
                'Payments' => [
                    ['Payment ID', 'Contributor ID', 'Amount (TZS)', 'Method', 'Payment date', 'Reference', 'Status',
                        'Requires approval', 'Recorded by (user ID)', 'Recorded at', 'Verified by (user ID)', 'Verified at',
                        'Reversed by (user ID)', 'Reversed at', 'Reversal reason'],
                    DB::table('contribution_payments')->where('contribution_campaign_id', $id)
                        ->select('id', 'contribution_recipient_id', 'amount', 'method', 'payment_date', 'reference', 'status',
                            'requires_separate_approval', 'recorded_by', 'created_at', 'verified_by', 'verified_at', 'reversed_by', 'reversed_at', 'reversal_reason')->orderBy('id'),
                    fn ($r): array => [(string) $r->id, (string) $r->contribution_recipient_id, (int) $r->amount,
                        ContributionPayment::methods()[$r->method] ?? $r->method, $r->payment_date, $r->reference, $r->status,
                        in_array($r->requires_separate_approval, [true, 1, '1', 't', 'true'], true) ? 'Yes' : 'No', self::idOrNull($r->recorded_by), $r->created_at,
                        self::idOrNull($r->verified_by), $r->verified_at, self::idOrNull($r->reversed_by), $r->reversed_at, $r->reversal_reason],
                ],
                'Contributor Balances' => [
                    ['Contributor ID', 'Contributor', 'Pledged (TZS)', 'Verified collected (TZS)', 'Outstanding (TZS)', 'Pending verification (TZS)', 'Status'],
                    $this->reports->recipients($actor, $id)->orderBy('contribution_recipients.id')->toBase(),
                    fn ($r): array => [(string) $r->id, $r->name, (int) $r->report_pledged, (int) $r->report_paid,
                        (int) $r->report_outstanding, (int) $r->report_pending, ContributionReportService::statuses()[$r->report_status]],
                ],
                'Message History' => [
                    ['Message ID', 'Contributor ID', 'Channel', 'Message type', 'Language', 'Status', 'Requested by (user ID)', 'Requested at', 'Submitted at', 'Last checked at', 'Schedule ID'],
                    DB::table('contribution_message_sends')->where('contribution_campaign_id', $id)
                        ->select('id', 'contribution_recipient_id', 'channel', 'kind', 'language', 'status', 'requested_by', 'created_at',
                            'submitted_at', 'checked_at', 'contribution_reminder_schedule_id')->orderBy('id'),
                    fn ($r): array => [(string) $r->id, (string) $r->contribution_recipient_id, $r->channel, ContributionMessageSend::kinds()[$r->kind] ?? $r->kind,
                        $r->language, $r->status, self::idOrNull($r->requested_by), $r->created_at, $r->submitted_at, $r->checked_at,
                        self::idOrNull($r->contribution_reminder_schedule_id)],
                ],
                'Scheduled Reminders' => [
                    ['Schedule ID', 'Language', 'Scheduled at', 'Expires at', 'Status', 'Queued', 'Skipped', 'Created by (user ID)', 'Created at'],
                    DB::table('contribution_reminder_schedules')->where('contribution_campaign_id', $id)
                        ->select('id', 'language', 'scheduled_at', 'expires_at', 'status', 'queued_count', 'skipped_count', 'created_by', 'created_at')->orderBy('id'),
                    fn ($r): array => [(string) $r->id, $r->language, $r->scheduled_at, $r->expires_at, $r->status, (int) $r->queued_count,
                        (int) $r->skipped_count, self::idOrNull($r->created_by), $r->created_at],
                ],
            ];

            if ($campaign->publicPaymentClaims()->exists()) {
                $definitions['Reported Payments'] = [
                    ['Claim ID', 'Contributor ID', 'Amount (TZS)', 'Method', 'Payment date', 'Reference', 'Status',
                        'Recorded payment ID', 'Reviewed by (user ID)', 'Reviewed at', 'Review reason', 'Reported at'],
                    DB::table('contribution_public_payment_claims')->where('contribution_campaign_id', $id)
                        ->select('id', 'contribution_recipient_id', 'amount', 'method', 'payment_date', 'reference', 'status',
                            'contribution_payment_id', 'reviewed_by', 'reviewed_at', 'review_reason', 'created_at')->orderBy('id'),
                    fn ($r): array => [(string) $r->id, (string) $r->contribution_recipient_id, (int) $r->amount,
                        ContributionPayment::methods()[$r->method] ?? $r->method, $r->payment_date, $r->reference, $r->status,
                        self::idOrNull($r->contribution_payment_id), self::idOrNull($r->reviewed_by), $r->reviewed_at, $r->review_reason, $r->created_at],
                ];
            }

            // PhpSpreadsheet retains cell objects in memory. Refuse oversized
            // requests instead of silently cutting a financial record short.
            $limit = max(1, min(500000, (int) config('contribution_backup.max_cells', 250000)));
            $cells = 100;
            foreach ($definitions as [$headings, $query]) {
                $cells += count($headings) * (1 + (clone $query)->count());
                abort_if($cells > $limit, 413, 'Campaign workbook exceeds the safe export size. Contact the eLive administrator for a complete archival export.');
            }

            $data = [];
            $totals = ['pledged' => 0, 'paid' => 0, 'outstanding' => 0, 'pending' => 0];
            foreach ($definitions as $title => [$headings, $query, $map]) {
                $rows = [];
                foreach ($query->cursor() as $row) {
                    $rows[] = $map($row);
                    if ($title === 'Contributor Balances') {
                        $totals['pledged'] += (int) $row->report_pledged;
                        $totals['paid'] += (int) $row->report_paid;
                        $totals['outstanding'] += (int) $row->report_outstanding;
                        $totals['pending'] += (int) $row->report_pending;
                    }
                }
                $data[$title] = ['headings' => $headings, 'rows' => $rows];
            }

            $summary = [
                ['Campaign ID', (string) $id], ['Campaign', $campaign->name], ['Type', $campaign->campaign_type],
                ['Mode', ContributionCampaign::modes()[$campaign->mode] ?? $campaign->mode], ['Status', $campaign->status],
                ['Description', $campaign->description], ['Associated event ID', self::idOrNull($campaign->event_id)],
                ['Owner (user ID)', self::idOrNull($campaign->created_by)], ['Deadline', $campaign->deadline?->toDateString()],
                ['Target (TZS)', $campaign->target_amount], ['Payment verification mode', $campaign->payment_verification_mode],
                ['Minimum pledge enabled', $campaign->minimum_pledge_enabled ? 'Yes' : 'No'],
                ['Minimum pledge (TZS)', $campaign->minimum_pledge_amount],
                ['Quick amounts enabled', $campaign->quick_pledge_amounts_enabled ? 'Yes' : 'No'],
                ['Quick amounts (TZS)', implode(', ', $campaign->suggestedPledgeAmounts())],
                ['Contributors', count($data['Contributors']['rows'])],
                ['Pledge revisions', count($data['Pledge History']['rows'])],
                ['Payment records', count($data['Payments']['rows'])],
                ['Registration mode', $campaign->registration_mode],
                ['Reported payment claims', count($data['Reported Payments']['rows'] ?? [])],
                ['Message records', count($data['Message History']['rows'])],
                ['Total pledged (TZS)', $campaign->supportsPledges() ? $totals['pledged'] : null],
                ['Verified collected (TZS)', $campaign->supportsPledges() ? $totals['paid'] : null],
                ['Outstanding (TZS)', $campaign->supportsPledges() ? $totals['outstanding'] : null],
                ['Pending verification (TZS)', $campaign->supportsPledges() ? $totals['pending'] : null],
                ['Generated at', $generatedAt], ['Timezone', config('app.timezone')], ['Exported by (user ID)', (string) $actor->id],
                ['Currency', 'TZS'], ['Workbook version', '1'],
                ['Important', 'Offline campaign record only. Not a database backup or a restore file. Keep private.'],
            ];

            return ['Campaign Summary' => ['headings' => ['Field', 'Value'], 'rows' => $summary]] + $data;
        });
    }

    private static function idOrNull($id): ?string
    {
        return $id === null ? null : (string) $id;
    }
}
