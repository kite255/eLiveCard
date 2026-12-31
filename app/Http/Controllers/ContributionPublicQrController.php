<?php

namespace App\Http\Controllers;

use App\Models\ContributionCampaign;
use App\Support\ContributionAccess;
use Illuminate\Http\Response;

class ContributionPublicQrController extends Controller
{
    public function __invoke(ContributionCampaign $campaign): Response
    {
        abort_unless(ContributionAccess::allows($campaign, auth()->user(), ContributionAccess::LINKS)
            && $campaign->acceptsPublicRegistrations(), 404);

        $svg = \SimpleSoftwareIO\QrCode\Facades\QrCode::format('svg')->size(320)->margin(2)
            ->generate(route('contribution.public.show', ['token' => $campaign->public_registration_token]));

        return response((string) $svg, 200, ['Content-Type' => 'image/svg+xml',
            'Content-Disposition' => 'attachment; filename="contribution-campaign-'.$campaign->id.'.svg"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }
}
