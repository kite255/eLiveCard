<?php

namespace App\Services;

use App\Models\ContributionCampaign;
use App\Models\ContributionPayment;
use App\Models\ContributionPublicPaymentClaim;
use App\Models\ContributionRecipient;
use App\Models\User;
use App\Support\ContributionAccess;
use App\Support\ContributionPledgeSettings;
use App\Support\WhatsAppPhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContributionPublicRegistrationService
{
    public function campaign(string $token, bool $lock = false): ContributionCampaign
    {
        abort_unless(preg_match('/^[a-f0-9]{48}$/D', $token), 404);
        $query = ContributionCampaign::query()->where('public_registration_token', $token);
        $campaign = ($lock ? $query->lockForUpdate() : $query)->firstOrFail();
        abort_unless($campaign->acceptsPublicRegistrations(), 404);

        return $campaign;
    }

    public function validateRegistration(ContributionCampaign $campaign, array $input, string $language = 'sw'): array
    {
        $phoneMessage = $language === 'en'
            ? 'Enter a valid Tanzanian mobile number, e.g. 0712345678 or 0612345678.'
            : 'Weka namba sahihi ya simu ya Tanzania, mfano 0712345678 au 0612345678.';
        // Accept correctly grouped whole TZS only; do not silently reinterpret decimals or malformed commas.
        if (is_string($input['amount'] ?? null) && preg_match('/^[1-9][0-9]{0,2}(?:,[0-9]{3})+$/D', $input['amount'])) {
            $input['amount'] = str_replace(',', '', $input['amount']);
        }
        $data = Validator::make($input, [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:32'],
            'kind' => ['required', Rule::in(['pledge'])],
            'amount' => ['required', 'integer', 'min:1', 'max:'.ContributionCampaign::MAX_PLEDGE_AMOUNT],
        ], ['phone.required' => $phoneMessage, 'phone.string' => $phoneMessage, 'phone.max' => $phoneMessage])->validate();
        $data['name'] = preg_replace('/\s+/u', ' ', trim($data['name']));
        $data['phone'] = WhatsAppPhone::normalize($data['phone']);

        if (blank($data['name'])) {
            throw ValidationException::withMessages(['name' => $language === 'en' ? 'Enter your full name.' : 'Weka jina lako kamili.']);
        }
        if (! preg_match('/^255[67][0-9]{8}$/D', (string) $data['phone'])) {
            throw ValidationException::withMessages(['phone' => $phoneMessage]);
        }
        $data['amount'] = ContributionPledgeSettings::validateAmount($campaign, $data['amount']);

        return $data;
    }

    private function smsAllowed(string $phone): bool
    {
        $live = app()->environment('production') && config('contribution_messaging.public_otp_allow_live')
            && parse_url((string) config('app.url'), PHP_URL_HOST) === 'digital.elive.co.tz';

        return (bool) config('contribution_messaging.public_otp_enabled') && (config('contribution_messaging.public_sms_driver') ?: config('services.sms.driver')) === 'http'
            && ($live || WhatsAppPhone::normalize(config('contribution_messaging.public_otp_test_phone')) === $phone);
    }

    public function deliverCode(ContributionCampaign $campaign, string $phone, string $ip, string $code, string $language = 'en'): void
    {
        if (! $this->smsAllowed($phone)) {
            throw ValidationException::withMessages(['phone' => $language === 'sw' ? 'Huduma ya uthibitisho haipatikani kwa namba hii. Tafadhali wasiliana na msimamizi.' : 'Phone verification is unavailable for this number. Please contact the organizer.']);
        }

        $limits = [
            ['public-contribution-otp-phone:'.hash('sha256', $phone), 3, 900],
            ['public-contribution-otp-ip:'.hash('sha256', $ip), 10, 600],
            ['public-contribution-otp-campaign:'.$campaign->id, 120, 3600],
        ];
        try {
            $allowed = app(ContributionPublicRateLimiter::class)->consume($limits);
        } catch (\Throwable $error) {
            ContributionPublicRateLimiter::logUnavailable('otp', $error);
            throw ValidationException::withMessages(['phone' => $language === 'sw'
                ? 'Samahani, huduma ya uthibitisho haipatikani kwa sasa. Tafadhali jaribu tena baada ya muda mfupi.'
                : 'Verification is temporarily unavailable. Please try again shortly.']);
        }
        if (! $allowed) {
            throw ValidationException::withMessages(['phone' => $language === 'sw'
                ? 'Maombi ya uthibitisho ni mengi. Tafadhali jaribu tena baadaye.'
                : 'Too many verification requests. Please try again later.']);
        }
        try {
            app(SmsService::class)->sendContributionRegistrationOtp($phone, $code);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['phone' => $language === 'sw' ? 'SMS ya uthibitisho haikuweza kutumwa. Tafadhali jaribu tena baadaye.' : 'Verification SMS could not be sent. Please try again later.']);
        }
    }

    public function acknowledgeRegistration(string $phone, string $url): bool
    {
        if (! config('contribution_messaging.public_ack_enabled') || ! $this->smsAllowed($phone)) {
            return false;
        }
        try {
            app(SmsService::class)->sendContributionRegistrationAcknowledgement($phone, $url);

            return true;
        } catch (\Throwable) {
            // Registration is already recorded. Delivery failure must never undo it.
            return false;
        }
    }

    public function registerVerified(string $token, array $input, string $language = 'sw'): array
    {
        return $this->register($token, $input, true, $language);
    }

    public function registerUnverified(string $token, array $input, string $ip, string $language): array
    {
        $campaign = $this->campaign($token);
        $data = $this->validateRegistration($campaign, $input, $language);
        $limits = [
            ['public-contribution-submit-phone:'.$campaign->id.':'.hash('sha256', $data['phone']), 3, 900],
            ['public-contribution-submit-ip:'.hash('sha256', $ip), 15, 600],
            ['public-contribution-submit-campaign:'.$campaign->id, 120, 3600],
        ];
        try {
            $allowed = app(ContributionPublicRateLimiter::class)->consume($limits);
        } catch (\Throwable $error) {
            ContributionPublicRateLimiter::logUnavailable('submission', $error);
            throw ValidationException::withMessages(['registration' => $language === 'sw'
                ? 'Samahani, huduma haipatikani kwa sasa. Tafadhali jaribu tena baadaye.'
                : 'Submission is temporarily unavailable. Please try again shortly.']);
        }
        if (! $allowed) {
            throw ValidationException::withMessages(['registration' => $language === 'sw'
                ? 'Maombi ni mengi. Tafadhali jaribu tena baadaye.' : 'Too many submissions. Please try again later.']);
        }

        return $this->register($token, $data, false, $language);
    }

    private function register(string $token, array $input, bool $verified, string $language): array
    {
        return DB::transaction(function () use ($token, $input, $verified, $language): array {
            $campaign = $this->campaign($token, lock: true);
            if (! $verified && $campaign->require_public_otp) {
                throw ValidationException::withMessages(['registration' => $language === 'sw' ? 'Uthibitisho wa simu unahitajika. Fungua ukurasa upya na ujaribu tena.' : 'Phone verification is required. Reload the page and try again.']);
            }
            $data = $this->validateRegistration($campaign, $input, $language);

            $duplicate = $campaign->recipients()->where('phone', $data['phone'])->get(['name'])
                ->contains(fn (ContributionRecipient $recipient): bool =>
                    Str::lower(preg_replace('/\s+/u', ' ', trim($recipient->name))) === Str::lower($data['name']));

            if ($duplicate) {
                // Never return or regenerate an existing contributor's private link.
                throw ValidationException::withMessages(['registration' => $language === 'sw'
                    ? 'Ahadi haiwezi kuwasilishwa tena kwa taarifa hizi. Ikiwa tayari uliwasilisha ahadi, tafadhali wasiliana na msimamizi wa kampeni kwa msaada.'
                    : 'A pledge cannot be submitted again with these details. If you already submitted a pledge, please contact the campaign organizer for assistance.']);
            }

            $privateToken = rtrim(strtr(base64_encode(random_bytes(12)), '+/', '-_'), '=');
            $recipient = $campaign->recipients()->make([
                'event_id' => $campaign->event_id, 'name' => $data['name'], 'phone' => $data['phone'],
                'generation_status' => ContributionRecipient::STATUS_PENDING,
                'send_status' => ContributionRecipient::STATUS_PENDING,
                'whatsapp_status' => ContributionRecipient::STATUS_NOT_SENT,
            ]);
            $recipient->forceFill([
                'public_registered_at' => now(), 'phone_verified_at' => $verified ? now() : null,
                'pledge_token_hash' => hash('sha256', $privateToken), 'pledge_token_secret' => $privateToken,
            ])->save();

            // Public submissions are pledges only. Historical payment claims remain reviewable.
            $pledge = app(ContributionPledgeService::class)->recordPublic($privateToken, $data['amount'], 0);
            $summary = ['kind' => 'pledge', 'name' => $recipient->name, 'amount' => (int) $pledge->amount];

            if ($verified) {
                return $summary + ['url' => route('contribution.pledge.show', ['token' => $privateToken])];
            }

            // The server retains this receipt for optional verification. Never send the bearer token to an unverified browser.
            return $summary + ['recipient_id' => $recipient->id, 'phone' => $data['phone'],
                'link_hash' => $recipient->pledge_token_hash];
        });
    }

    public function receiptRecipient(string $token, array $receipt, bool $lock = false): ContributionRecipient
    {
        $campaign = $this->campaign($token, lock: $lock);
        $query = $campaign->recipients()->whereKey($receipt['recipient_id'] ?? null);
        $recipient = ($lock ? $query->lockForUpdate() : $query)->first();
        if (! $recipient || ! $recipient->public_registered_at || $recipient->phone !== ($receipt['phone'] ?? null)
            || ! $recipient->pledge_token_hash || ! hash_equals($recipient->pledge_token_hash, (string) ($receipt['link_hash'] ?? ''))
            || $recipient->pledge_link_revoked_at) {
            throw ValidationException::withMessages(['registration' => 'Private access is unavailable. Please contact the organizer.']);
        }

        return $recipient;
    }

    public function verifyReceipt(string $token, array $receipt): array
    {
        return DB::transaction(function () use ($token, $receipt): array {
            $recipient = $this->receiptRecipient($token, $receipt, true);
            $secret = $recipient->pledge_token_secret;
            if (! $secret || ! hash_equals($recipient->pledge_token_hash, hash('sha256', $secret))) {
                throw ValidationException::withMessages(['registration' => 'Private access is unavailable. Please contact the organizer.']);
            }
            $recipient->forceFill(['phone_verified_at' => now()])->save();

            return [
                'kind' => $receipt['kind'], 'name' => $receipt['name'] ?? null, 'amount' => $receipt['amount'] ?? null,
                'url' => route('contribution.pledge.show', ['token' => $secret]),
            ];
        });
    }

    public function review(ContributionPublicPaymentClaim $claim, User $actor, bool $accept, ?string $reason = null): void
    {
        DB::transaction(function () use ($claim, $actor, $accept, $reason): void {
            $campaign = ContributionCampaign::query()->lockForUpdate()->findOrFail($claim->contribution_campaign_id);
            abort_unless(ContributionAccess::allows($campaign, $actor, ContributionAccess::PAYMENTS), 403);
            $locked = $campaign->publicPaymentClaims()->lockForUpdate()->findOrFail($claim->id);
            abort_unless($locked->status === 'pending', 409);

            $payment = null;
            if ($accept) {
                abort_unless($campaign->acceptsPayments(), 403);
                $recipient = $campaign->recipients()->findOrFail($locked->contribution_recipient_id);
                // The reviewing officer, not the public user or campaign owner, records the payment.
                // Existing direct/separate verification rules and duplicate reference checks still apply.
                $payment = app(ContributionPaymentService::class)->record($recipient, $actor, [
                    'amount' => $locked->amount, 'method' => $locked->method,
                    'payment_date' => $locked->payment_date->toDateString(),
                    'reference' => $locked->reference, 'request_key' => $locked->request_key,
                ]);
            } else {
                $reason = Validator::make(['reason' => $reason], ['reason' => ['required', 'string', 'max:500']])->validate()['reason'];
            }

            $locked->forceFill([
                'status' => $accept ? 'accepted' : 'rejected', 'reviewed_by' => $actor->id,
                'reviewed_at' => now(), 'review_reason' => $reason, 'contribution_payment_id' => $payment?->id,
            ])->save();
            AuditLogService::record(action: 'contribution.public_payment_claim_reviewed', subject: $locked,
                eventId: $campaign->event_id, description: 'Public payment claim reviewed.',
                newValues: ['status' => $locked->status, 'payment_id' => $payment?->id], userId: $actor->id);
        });
    }
}
