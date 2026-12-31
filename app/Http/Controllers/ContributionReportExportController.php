<?php

namespace App\Http\Controllers;

use App\Models\ContributionCampaign;
use App\Services\AuditLogService;
use App\Services\ContributionReportService;
use App\Support\ContributionAccess;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContributionReportExportController extends Controller
{
    public function __invoke(Request $request, ContributionCampaign $campaign, ContributionReportService $reports): StreamedResponse
    {
        $actor = $request->user();
        abort_unless($actor && $campaign->supportsPledges()
            && ContributionAccess::allows($campaign, $actor, ContributionAccess::FINANCE_VIEW), 403);

        AuditLogService::record(
            action: 'contribution.report_exported',
            subject: $campaign,
            eventId: $campaign->event_id,
            description: 'Contributor balances CSV requested.',
            userId: $actor->id,
        );

        return response()->streamDownload(function () use ($actor, $campaign, $reports): void {
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, ['Contributor', 'Pledged (TZS)', 'Verified collected (TZS)', 'Outstanding (TZS)', 'Pending verification (TZS)', 'Status'], ',', '"', '');
            foreach ($reports->recipients($actor, $campaign->id)->orderBy('contribution_recipients.id')->toBase()->cursor() as $row) {
                fputcsv($stream, [
                    self::safeCell($row->name),
                    $row->report_pledged, $row->report_paid, $row->report_outstanding, $row->report_pending,
                    ContributionReportService::statuses()[$row->report_status],
                ], ',', '"', '');
            }
            fclose($stream);
        }, 'contribution-balances-'.$campaign->id.'.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // Spreadsheet formula injection protection, including leading whitespace/control characters.
    private static function safeCell(string $value): string
    {
        return preg_match('/^(?:[\x00-\x20]*[=+@-]|[\t\r\n])/u', $value) ? "'".$value : $value;
    }
}
