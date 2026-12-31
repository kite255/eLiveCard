<?php

namespace App\Http\Controllers;

use App\Exports\ContributionCampaignBackupExport;
use App\Models\ContributionCampaign;
use App\Models\ContributionPayment;
use App\Services\AuditLogService;
use App\Services\ContributionReportService;
use App\Support\ContributionAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ContributionFinancialExcelController extends Controller
{
    public function __invoke(Request $request, ContributionCampaign $campaign, ContributionReportService $reports): BinaryFileResponse
    {
        $actor = $request->user();
        abort_unless($campaign->supportsPledges() && ContributionAccess::allows($campaign, $actor, ContributionAccess::FINANCE_VIEW), 403);
        $connection = DB::connection();
        $outermost = $connection->transactionLevel() === 0;
        $driver = $connection->getDriverName();
        if ($outermost && in_array($driver, ['mysql', 'mariadb'], true)) {
            $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }
        $data = $connection->transaction(function () use ($campaign, $actor, $reports, $connection, $outermost, $driver): array {
            if ($outermost && $driver === 'pgsql') {
                $connection->statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY');
            }
            $campaign = $campaign->fresh();
            $actor = $actor->fresh();
            abort_unless($campaign && $campaign->supportsPledges() && ContributionAccess::allows($campaign, $actor, ContributionAccess::FINANCE_VIEW), 403);
            $id = $campaign->id;
            $totals = $reports->totals($actor, $id);
            $data = ['Campaign Summary' => ['headings' => ['Metric', 'Value'], 'rows' => [
                ['Campaign', $campaign->name], ['Generated at', now()->toDateTimeString()], ['Target (TZS)', $campaign->target_amount === null ? null : (int) $campaign->target_amount],
                ['Contributors', (int) $totals->contributors], ['Total pledged (TZS)', (int) $totals->pledged],
                ['Verified collected (TZS)', (int) $totals->paid], ['Outstanding (TZS)', (int) $totals->outstanding],
                ['Pending verification (TZS)', (int) $totals->pending],
            ]]];
            $definitions = [
                'Contributor Balances' => [
                    ['Contributor ID', 'Contributor', 'Pledged (TZS)', 'Verified collected (TZS)', 'Outstanding (TZS)', 'Pending verification (TZS)', 'Status'],
                    $reports->recipients($actor, $id)->orderBy('contribution_recipients.id')->toBase(),
                    fn ($r) => [(string) $r->id, $r->name, (int) $r->report_pledged, (int) $r->report_paid, (int) $r->report_outstanding, (int) $r->report_pending, ContributionReportService::statuses()[$r->report_status]],
                ],
                'Pledge History' => [
                    ['Revision ID', 'Contributor ID', 'Amount (TZS)', 'Source', 'Recorded at'],
                    DB::table('contribution_pledges as p')->join('contribution_recipients as r', 'r.id', '=', 'p.contribution_recipient_id')
                        ->where('r.contribution_campaign_id', $id)->select('p.id', 'p.contribution_recipient_id', 'p.amount', 'p.source', 'p.created_at')->orderBy('p.id'),
                    fn ($r) => [(string) $r->id, (string) $r->contribution_recipient_id, (int) $r->amount, $r->source, $r->created_at],
                ],
                'Payment History' => [
                    ['Payment ID', 'Contributor ID', 'Amount (TZS)', 'Method', 'Payment date', 'Status', 'Verified at', 'Reversed at'],
                    DB::table('contribution_payments')->where('contribution_campaign_id', $id)
                        ->select('id', 'contribution_recipient_id', 'amount', 'method', 'payment_date', 'status', 'verified_at', 'reversed_at')->orderBy('id'),
                    fn ($r) => [(string) $r->id, (string) $r->contribution_recipient_id, (int) $r->amount, ContributionPayment::methods()[$r->method] ?? $r->method, $r->payment_date, $r->status, $r->verified_at, $r->reversed_at],
                ],
            ];
            $limit = min(250000, max(1, (int) config('contribution_backup.max_cells', 250000)));
            $cells = 18;
            foreach ($definitions as $title => [$headings, $query, $mapper]) {
                $rows = [];
                $cells += count($headings);
                abort_if($cells > $limit, 413, 'The financial report is too large to export.');
                foreach ($query->cursor() as $row) {
                    $cells += count($headings);
                    abort_if($cells > $limit, 413, 'The financial report is too large to export.');
                    $rows[] = $mapper($row);
                }
                $data[$title] = ['headings' => $headings, 'rows' => $rows];
            }
            return $data;
        });
        $freshCampaign = $campaign->fresh();
        abort_unless($freshCampaign && $freshCampaign->supportsPledges() && ContributionAccess::allows($freshCampaign, $actor->fresh(), ContributionAccess::FINANCE_VIEW), 403);
        $response = Excel::download(new ContributionCampaignBackupExport($data), 'contribution-financial-'.$campaign->id.'.xlsx', ExcelFormat::XLSX, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->deleteFileAfterSend(true);
        AuditLogService::record(action: 'contribution.financial_excel_exported', subject: $campaign, eventId: $campaign->event_id,
            description: 'Campaign financial report generated.', userId: $actor->id);
        return $response;
    }
}
