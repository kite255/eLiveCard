<?php

namespace App\Http\Controllers;

use App\Exports\ContributionCampaignBackupExport;
use App\Models\ContributionCampaign;
use App\Services\AuditLogService;
use App\Services\ContributionCampaignBackupService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ContributionCampaignBackupController extends Controller
{
    public function __invoke(Request $request, ContributionCampaign $campaign, ContributionCampaignBackupService $backups): BinaryFileResponse
    {
        $actor = $request->user();
        abort_unless($actor && $backups::canExport($campaign, $actor), 403);
        $data = $backups->snapshot($campaign, $actor);

        // Recheck outside the read snapshot before building the downloadable file.
        $freshCampaign = $campaign->fresh();
        abort_unless($freshCampaign && $backups::canExport($freshCampaign, $actor->fresh()), 403);
        $file = 'contribution-backup-'.$campaign->id.'-'.now()->format('Ymd-His').'.xlsx';
        $response = Excel::download(new ContributionCampaignBackupExport($data), $file, ExcelFormat::XLSX, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->deleteFileAfterSend(true);
        AuditLogService::record(
            action: 'contribution.campaign_backup_exported',
            subject: $campaign,
            eventId: $campaign->event_id,
            description: 'Campaign backup workbook generated.',
            metadata: ['sheet_count' => count($data)],
            userId: $actor->id,
        );
        return $response;
    }
}
