<?php

namespace App\Http\Controllers;

use App\Services\ContributionPledgeService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;

class ContributionPledgeController extends Controller
{
    public function show(Request $request, string $token, ContributionPledgeService $service): Response
    {
        $recipient = $service->findPublicRecipient($token);

        return response()->view('contributions.pledge', [
            'recipient' => $recipient,
            'verifiedAmount' => $recipient->verified_payment_total,
            'campaign' => $recipient->campaign,
            'token' => $token,
            'language' => $request->query('lang') === 'en' ? 'en' : 'sw',
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function store(Request $request, string $token, ContributionPledgeService $service): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'integer'],
            'revision' => ['required', 'integer', 'min:0'],
        ]);

        $service->recordPublic($token, $data['amount'], $data['revision']);

        return redirect()->route('contribution.pledge.show', [
            'token' => $token,
            'lang' => $request->input('lang') === 'en' ? 'en' : 'sw',
        ])->with('pledge_saved', true)->header('Referrer-Policy', 'no-referrer');
    }
}
