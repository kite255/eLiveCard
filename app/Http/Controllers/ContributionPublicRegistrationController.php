<?php

namespace App\Http\Controllers;

use App\Services\ContributionPublicRegistrationService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;

class ContributionPublicRegistrationController extends Controller
{
    private const SESSION_KEY = 'contribution_registration_challenge';
    private const RECEIPT_KEY = 'contribution_registration_receipt';

    public function show(Request $request, string $token, ContributionPublicRegistrationService $service): Response
    {
        $campaign = $service->campaign($token);
        $challenge = $request->session()->get(self::SESSION_KEY);
        $pending = is_array($challenge) && ($challenge['token'] ?? '') === $token
            && ($challenge['expires'] ?? 0) > now()->timestamp;
        $success = $request->session()->get('contribution_registration_success');
        if (($success['token'] ?? '') !== $token) {
            $success = null;
        }

        $receipt = $this->receipt($request, $token);
        if (! $pending && ! $success && $receipt) {
            // Only the session-bound, saved submission summary is displayed; never expose the receipt's phone, hash or ID.
            $success = ['kind' => $receipt['kind'], 'name' => $receipt['name'] ?? null, 'amount' => $receipt['amount'] ?? null];
        }

        return response()->view('contributions.public-registration', compact('campaign', 'token', 'pending', 'success') + [
            'optionalVerification' => $receipt !== null,
            'language' => $request->query('lang') === 'en' ? 'en' : 'sw',
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function start(Request $request, string $token, ContributionPublicRegistrationService $service): RedirectResponse
    {
        $campaign = $service->campaign($token);
        try {
            $data = $service->validateRegistration($campaign, $request->all(), $request->input('lang') === 'en' ? 'en' : 'sw');
        } catch (\Illuminate\Validation\ValidationException $error) {
            return $this->backToCampaign($request, $token)->withErrors($error->errors())->withInput($request->except('_token'));
        }
        $request->session()->forget(self::SESSION_KEY);
        $request->session()->forget([self::RECEIPT_KEY, 'contribution_registration_success']);
        if (! $campaign->require_public_otp) {
            try {
                $receipt = $service->registerUnverified($token, $data, (string) $request->ip(), $request->input('lang') === 'en' ? 'en' : 'sw');
            } catch (\Illuminate\Validation\ValidationException $error) {
                return $this->backToCampaign($request, $token)->withErrors($error->errors())->withInput($request->except('_token'));
            }
            $request->session()->put(self::RECEIPT_KEY, $receipt + ['token' => $token, 'expires' => now()->addMinutes(30)->timestamp]);

            return $this->backToCampaign($request, $token);
        }
        $code = (string) random_int(100000, 999999);
        try {
            $service->deliverCode($campaign, $data['phone'], (string) $request->ip(), $code, $request->input('lang') === 'en' ? 'en' : 'sw');
        } catch (\Illuminate\Validation\ValidationException $error) {
            return $this->backToCampaign($request, $token)->withErrors($error->errors())->withInput($request->except('_token'));
        }
        $request->session()->put(self::SESSION_KEY, [
            'token' => $token, 'data' => $data, 'hash' => Hash::make($code),
            'expires' => now()->addMinutes(5)->timestamp, 'attempts' => 0,
        ]);

        return $this->backToCampaign($request, $token);
    }

    public function verify(Request $request, string $token, ContributionPublicRegistrationService $service): RedirectResponse
    {
        $service->campaign($token);
        $challenge = $request->session()->get(self::SESSION_KEY);
        if (! is_array($challenge) || ($challenge['token'] ?? '') !== $token || ($challenge['expires'] ?? 0) <= now()->timestamp
            || ($challenge['attempts'] ?? 0) >= 5) {
            $request->session()->forget(self::SESSION_KEY);

            return $this->backToCampaign($request, $token)->withErrors(['code' => 'Verification expired. Request a new code.']);
        }

        $code = $request->input('code');
        if (! is_string($code) || ! preg_match('/^[0-9]{6}$/D', $code) || ! Hash::check($code, $challenge['hash'])) {
            $challenge['attempts']++;
            if ($challenge['attempts'] >= 5) {
                $request->session()->forget(self::SESSION_KEY);
            } else {
                $request->session()->put(self::SESSION_KEY, $challenge);
            }

            return $this->backToCampaign($request, $token)->withErrors(['code' => 'Invalid or expired verification code.']);
        }

        // Consume the challenge before any response, and do not accept client-supplied registration fields here.
        $request->session()->forget(self::SESSION_KEY);
        if (($challenge['purpose'] ?? 'registration') === 'receipt') {
            $receipt = $this->receipt($request, $token);
            if (! $receipt || $receipt['recipient_id'] !== ($challenge['recipient_id'] ?? null)
                || $receipt['link_hash'] !== ($challenge['link_hash'] ?? null)) {
                return $this->backToCampaign($request, $token)->withErrors(['code' => 'Verification expired. Please contact the organizer.']);
            }
            try {
                $result = $service->verifyReceipt($token, $receipt);
            } catch (\Illuminate\Validation\ValidationException $error) {
                return $this->backToCampaign($request, $token)->withErrors($error->errors());
            }
            $request->session()->forget(self::RECEIPT_KEY);
            $phone = $receipt['phone'];
        } else {
            try {
                $result = $service->registerVerified($token, $challenge['data'], $request->input('lang') === 'en' ? 'en' : 'sw');
            } catch (\Illuminate\Validation\ValidationException $error) {
                return $this->backToCampaign($request, $token)->withErrors($error->errors());
            }
            $phone = $challenge['data']['phone'];
        }
        $result['acknowledged'] = $service->acknowledgeRegistration($phone, $result['url']);

        return $this->backToCampaign($request, $token)->with('contribution_registration_success', $result + ['token' => $token]);
    }

    public function verifyPhone(Request $request, string $token, ContributionPublicRegistrationService $service): RedirectResponse
    {
        $campaign = $service->campaign($token);
        $receipt = $this->receipt($request, $token);
        if (! $receipt) {
            return $this->backToCampaign($request, $token)->withErrors(['registration' => 'Verification expired. Please contact the organizer.']);
        }
        $request->session()->forget(self::SESSION_KEY);
        $code = (string) random_int(100000, 999999);
        try {
            $recipient = $service->receiptRecipient($token, $receipt);
            $service->deliverCode($campaign, $recipient->phone, (string) $request->ip(), $code, $request->input('lang') === 'en' ? 'en' : 'sw');
        } catch (\Illuminate\Validation\ValidationException $error) {
            return $this->backToCampaign($request, $token)->withErrors($error->errors());
        }
        $request->session()->put(self::SESSION_KEY, [
            'purpose' => 'receipt', 'token' => $token, 'recipient_id' => $receipt['recipient_id'],
            'link_hash' => $receipt['link_hash'], 'hash' => Hash::make($code),
            'expires' => min($receipt['expires'], now()->addMinutes(5)->timestamp), 'attempts' => 0,
        ]);

        return $this->backToCampaign($request, $token);
    }

    private function receipt(Request $request, string $token): ?array
    {
        $receipt = $request->session()->get(self::RECEIPT_KEY);

        return is_array($receipt) && ($receipt['token'] ?? null) === $token
            && ($receipt['expires'] ?? 0) > now()->timestamp ? $receipt : null;
    }

    public function restart(Request $request, string $token, ContributionPublicRegistrationService $service): RedirectResponse
    {
        $service->campaign($token);
        $request->session()->forget(self::SESSION_KEY);
        if ($request->boolean('new_submission')) {
            $request->session()->forget([self::RECEIPT_KEY, 'contribution_registration_success']);
        }

        return $this->backToCampaign($request, $token);
    }

    private function backToCampaign(Request $request, string $token): RedirectResponse
    {
        return redirect()->route('contribution.public.show', ['token' => $token,
            'lang' => $request->input('lang') === 'en' ? 'en' : 'sw'])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
