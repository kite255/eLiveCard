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

        return response()->view('contributions.public-registration', compact('campaign', 'token', 'pending', 'success') + [
            'language' => $request->query('lang') === 'en' ? 'en' : 'sw',
        ])->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer')
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function start(Request $request, string $token, ContributionPublicRegistrationService $service): RedirectResponse
    {
        $campaign = $service->campaign($token);
        $data = $service->validateRegistration($campaign, $request->all());
        $request->session()->forget(self::SESSION_KEY);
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
        $result = $service->registerVerified($token, $challenge['data']);
        $result['acknowledged'] = $service->acknowledgeRegistration($challenge['data']['phone'], $result['url']);

        return $this->backToCampaign($request, $token)->with('contribution_registration_success', $result + ['token' => $token]);
    }

    public function restart(Request $request, string $token, ContributionPublicRegistrationService $service): RedirectResponse
    {
        $service->campaign($token);
        $request->session()->forget(self::SESSION_KEY);

        return $this->backToCampaign($request, $token);
    }

    private function backToCampaign(Request $request, string $token): RedirectResponse
    {
        return redirect()->route('contribution.public.show', ['token' => $token,
            'lang' => $request->input('lang') === 'en' ? 'en' : 'sw'])
            ->header('Cache-Control', 'private, no-store')->header('Referrer-Policy', 'no-referrer');
    }
}
