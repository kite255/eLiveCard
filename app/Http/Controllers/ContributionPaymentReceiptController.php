<?php

namespace App\Http\Controllers;

use App\Models\ContributionPayment;
use App\Support\ContributionAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class ContributionPaymentReceiptController extends Controller
{
    public function __invoke(Request $request, ContributionPayment $payment): Response
    {
        $payment->load(['campaign', 'recipient']);
        abort_unless(ContributionAccess::allows($payment->campaign, $request->user(), ContributionAccess::FINANCE_VIEW), 403);
        abort_unless($payment->status === ContributionPayment::STATUS_VERIFIED, 404);
        return response()->view('contributions.payment-receipt', ['payment' => $payment], 200, [
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff', 'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
