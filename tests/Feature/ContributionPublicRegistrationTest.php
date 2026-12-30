<?php

namespace Tests\Feature;

use App\Filament\Resources\ContributionCampaignResource\Pages\ViewContributionCampaign;
use App\Models\ContributionCampaign;
use App\Models\ContributionPayment;
use App\Models\User;
use App\Services\ContributionPublicRegistrationService;
use App\Services\ContributionPublicRateLimiter;
use App\Services\SmsService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Mockery;
use Tests\TestCase;

class ContributionPublicRegistrationTest extends TestCase
{
    use RefreshDatabase;

    private function campaign(array $attributes = []): ContributionCampaign
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        return ContributionCampaign::create(array_replace([
            'created_by' => $owner->id, 'name' => 'Community Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE,
            'registration_mode' => ContributionCampaign::REGISTRATION_HYBRID,
            'require_public_otp' => true,
        ], $attributes));
    }

    private function enableOtp(string &$code, bool $ack = false): void
    {
        config(['contribution_messaging.public_otp_enabled' => true, 'services.sms.driver' => 'log',
            'contribution_messaging.public_sms_driver' => 'http',
            'contribution_messaging.public_otp_test_phone' => '255754123456']);
        $this->mock(SmsService::class, function ($mock) use (&$code, $ack): void {
            $mock->shouldReceive('sendContributionRegistrationOtp')->with('255754123456', Mockery::on(function ($value) use (&$code) {
                $code = $value;
                return preg_match('/^[0-9]{6}$/D', $value) === 1;
            }))->once();
            if ($ack) {
                $mock->shouldReceive('sendContributionRegistrationAcknowledgement')
                    ->with('255754123456', Mockery::on(fn ($url) => str_contains($url, '/p/')))->once();
            }
        });
    }

    private function payload(array $overrides = []): array
    {
        return array_replace(['name' => 'New Contributor', 'phone' => '0754123456', 'kind' => 'pledge', 'amount' => 50000], $overrides);
    }

    public function test_public_pledge_amount_supports_grouped_whole_tzs_and_localized_form(): void
    {
        $campaign = $this->campaign(['require_public_otp' => false, 'deadline' => '2026-12-31',
            'quick_pledge_amounts_enabled' => true, 'quick_pledge_amounts' => [5000, 100000]]);
        $show = route('contribution.public.show', ['token' => $campaign->public_registration_token]);
        $this->get($show)->assertOk()->assertSee('Mwisho uliopangwa wa kuwasilisha ahadi')
            ->assertSee('31 Desemba 2026')->assertSee('Wasilisha ahadi yangu')
            ->assertSee('aria-pressed="false"', false)->assertSee('name="amount"', false)
            ->assertSee('Hakuna malipo yanayohitajika kwa sasa.')->assertDontSee('Unaweza kuwasilisha bila uthibitisho wa SMS.');
        $this->get($show.'?lang=en')->assertOk()->assertSee('31 December 2026')->assertSee('Submit my pledge');
        $this->post(route('contribution.public.start', ['token' => $campaign->public_registration_token]), $this->payload(['amount' => '100,000']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(100000, (int) $campaign->recipients()->sole()->latestPledge->amount);
        $this->get($show)->assertOk()->assertSee('TZS 100,000');
    }

    public function test_grouped_amount_does_not_accept_malformed_amount_or_bypass_minimum(): void
    {
        $campaign = $this->campaign(['require_public_otp' => false,
            'minimum_pledge_enabled' => true, 'minimum_pledge_amount' => 10000]);
        $url = route('contribution.public.start', ['token' => $campaign->public_registration_token]);
        foreach (['10,00', '100.50', '1,00,000', '5,000', '1,000,000,000,000', '-10,000'] as $amount) {
            $this->post($url, $this->payload(['amount' => $amount]))->assertSessionHasErrors('amount');
        }
        $this->assertSame(0, $campaign->recipients()->count());
    }

    public function test_public_pledge_phone_numbers_are_normalized_to_tanzanian_country_code(): void
    {
        $campaign = $this->campaign(['require_public_otp' => false]);
        $service = app(ContributionPublicRegistrationService::class);
        foreach (['0712345678', '712345678', '255712345678', '+255 712 345 678', '00255 712345678'] as $input) {
            $this->assertSame('255712345678', $service->validateRegistration($campaign, $this->payload(['phone' => $input]))['phone']);
        }
        $show = route('contribution.public.show', ['token' => $campaign->public_registration_token]);
        $this->get($show)->assertOk()->assertSee('Mfano: 0712345678 au 0612345678.')
            ->assertSee('autocomplete="tel-national"', false)->assertDontSee('+255');
        $this->post(route('contribution.public.start', ['token' => $campaign->public_registration_token]), $this->payload(['phone' => '0612 345 678']))
            ->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('255612345678', $campaign->recipients()->sole()->phone);
        $this->assertNull($campaign->recipients()->sole()->phone_verified_at);
        $this->post(route('contribution.public.start', ['token' => $campaign->public_registration_token]), $this->payload(['phone' => '+255612345678']))
            ->assertRedirect()->assertSessionHasErrors('registration');
        $this->assertSame(1, $campaign->recipients()->count());
    }

    public function test_invalid_public_phone_cannot_create_pledge_and_gets_localized_feedback(): void
    {
        $campaign = $this->campaign(['require_public_otp' => false]);
        $url = route('contribution.public.start', ['token' => $campaign->public_registration_token]);
        foreach (['', '07123', '07123456789', '0512345678', '2550712345678', '+254712345678', '07123456ab', ['0712345678']] as $phone) {
            $this->post($url, $this->payload(['phone' => $phone, 'lang' => 'sw']))
                ->assertRedirect()->assertSessionHasErrors(['phone' => 'Weka namba sahihi ya simu ya Tanzania, mfano 0712345678 au 0612345678.']);
        }
        $this->post($url, $this->payload(['phone' => '12345', 'lang' => 'en']))
            ->assertRedirect(route('contribution.public.show', ['token' => $campaign->public_registration_token, 'lang' => 'en']))
            ->assertSessionHasErrors(['phone' => 'Enter a valid Tanzanian mobile number, e.g. 0712345678 or 0612345678.']);
        $this->assertSame(0, $campaign->recipients()->count());
    }

    public function test_invalid_phone_is_rejected_before_required_otp_is_sent(): void
    {
        $campaign = $this->campaign();
        $this->mock(SmsService::class, fn ($mock) => $mock->shouldNotReceive('sendContributionRegistrationOtp'));
        $this->post(route('contribution.public.start', ['token' => $campaign->public_registration_token]), $this->payload(['phone' => '0712345']))
            ->assertSessionHasErrors('phone')->assertSessionMissing('contribution_registration_challenge');
        $this->assertSame(0, $campaign->recipients()->count());
    }

    public function test_public_page_is_pledge_only_even_with_legacy_payment_parameters(): void
    {
        $campaign = $this->campaign(['require_public_otp' => false, 'public_payment_instructions' => 'Legacy payment instructions']);
        $token = $campaign->public_registration_token;
        foreach (['pledge', 'pay', 'payment'] as $intent) {
            $this->get(route('contribution.public.show', ['token' => $token, 'intent' => $intent]))
                ->assertOk()->assertSee('Weka ahadi ya mchango')->assertSee('Wasilisha ahadi')
                ->assertSee('name="kind" value="pledge"', false)
                ->assertDontSee('Toa mchango sasa')->assertDontSee('Tayari nimetoa mchango')
                ->assertDontSee('Legacy payment instructions')->assertDontSee('name="method"', false);
        }
        $this->get(route('contribution.public.show', ['token' => $token, 'lang' => 'en']))
            ->assertOk()->assertSee('Submit my pledge')->assertDontSee('Contribute now');
        $this->mock(SmsService::class, fn ($mock) => $mock->shouldNotReceive('sendContributionRegistrationOtp'));
        foreach (['pay', 'payment'] as $kind) {
            $this->post(route('contribution.public.start', ['token' => $token]), $this->payload(['kind' => $kind]))
                ->assertSessionHasErrors('kind');
        }
        $this->assertSame(0, $campaign->recipients()->count());
        $this->assertSame(0, $campaign->publicPaymentClaims()->count());
        $this->assertSame(0, $campaign->payments()->count());
    }

    public function test_private_and_inactive_campaigns_do_not_offer_public_registration(): void
    {
        $private = $this->campaign(['registration_mode' => ContributionCampaign::REGISTRATION_PRIVATE]);
        $this->assertNull($private->public_registration_token);
        $this->get(route('contribution.public.show', ['token' => str_repeat('a', 48)]))->assertNotFound();
        $public = $this->campaign();
        $token = $public->public_registration_token;
        $this->get(route('contribution.public.show', ['token' => $token]))->assertOk()->assertDontSee('Verified collected');
        $public->update(['status' => ContributionCampaign::STATUS_PAUSED]);
        $this->get(route('contribution.public.show', ['token' => $token]))->assertNotFound();
        $public->update(['registration_mode' => ContributionCampaign::REGISTRATION_PRIVATE]);
        $this->assertNull($public->fresh()->public_registration_token);
        $public->update(['registration_mode' => ContributionCampaign::REGISTRATION_PUBLIC, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $this->assertNotSame($token, $public->fresh()->public_registration_token);
    }

    public function test_campaign_target_is_hidden_by_default_and_only_displayed_after_opt_in(): void
    {
        $campaign = $this->campaign(['target_amount' => 5432100]);
        $other = $this->campaign(['target_amount' => 9876500, 'show_public_target' => true]);
        $this->assertFalse($campaign->fresh()->show_public_target);
        $show = route('contribution.public.show', ['token' => $campaign->public_registration_token]);
        $english = route('contribution.public.show', ['token' => $campaign->public_registration_token, 'lang' => 'en']);

        $this->get($show)->assertOk()->assertSee('images/elive-cardw-logo.png')
            ->assertDontSee('images/elive-card-logo.png')->assertDontSee('Lengo la mchango')->assertDontSee('5,432,100');
        $this->get($english)->assertOk()->assertDontSee('Campaign target')->assertDontSee('5,432,100');
        $this->get(route('contribution.public.show', ['token' => $other->public_registration_token]))
            ->assertOk()->assertSee('9,876,500')->assertDontSee('5,432,100');

        $campaign->update(['show_public_target' => true]);
        $this->get($show)->assertOk()->assertSee('Lengo la mchango')->assertSee('5,432,100');
        $this->get($english)->assertOk()->assertSee('Campaign target')->assertSee('5,432,100');
        $campaign->update(['show_public_target' => false]);
        $this->get($show)->assertOk()->assertDontSee('5,432,100');
        $this->assertSame(5432100, $campaign->fresh()->target_amount);

        $owner = User::findOrFail($campaign->created_by);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        Livewire::test(ViewContributionCampaign::class, ['record' => $campaign->id])
            ->assertSee('Campaign target')->assertSee('TZS 5,432,100');
    }

    public function test_private_mode_clears_previous_public_target_opt_in(): void
    {
        $campaign = $this->campaign(['target_amount' => 500000, 'show_public_target' => true]);
        $campaign->update(['registration_mode' => ContributionCampaign::REGISTRATION_PRIVATE]);
        $this->assertFalse($campaign->fresh()->show_public_target);
        $campaign->update(['registration_mode' => ContributionCampaign::REGISTRATION_HYBRID]);
        $this->get(route('contribution.public.show', ['token' => $campaign->public_registration_token]))
            ->assertOk()->assertDontSee('500,000');
    }

    public function test_optional_mode_submits_immediately_without_sms_or_private_link(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Default optional campaign',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE,
            'registration_mode' => ContributionCampaign::REGISTRATION_HYBRID]);
        $this->assertFalse($campaign->fresh()->require_public_otp);
        $token = $campaign->public_registration_token;
        $this->mock(SmsService::class, function ($mock): void {
            $mock->shouldNotReceive('sendContributionRegistrationOtp');
            $mock->shouldNotReceive('sendContributionRegistrationAcknowledgement');
        });
        $show = route('contribution.public.show', ['token' => $token]);
        $this->get($show)->assertOk()->assertSee('Wasilisha ahadi')->assertDontSee('Pata msimbo wa uthibitisho');
        $this->post(route('contribution.public.start', ['token' => $token]), $this->payload(['verified' => true]))
            ->assertRedirect()->assertSessionMissing('contribution_registration_challenge');
        $recipient = $campaign->recipients()->sole();
        $this->assertNull($recipient->phone_verified_at);
        $this->assertSame(50000, $recipient->latestPledge->amount);
        $this->assertSame(0, $recipient->verified_payment_total);
        $private = route('contribution.pledge.show', ['token' => $recipient->pledge_token_secret]);
        $this->get($show)->assertOk()->assertSee('Ahadi yako ya mchango imepokelewa kwa mafanikio.')->assertSee('Nimemaliza')->assertDontSee('Thibitisha simu (hiari)')
            ->assertDontSee($private);

        // A duplicate or guessed identity must not release the existing bearer link.
        $this->post(route('contribution.public.start', ['token' => $token]), $this->payload(['amount' => 100000]))
            ->assertRedirect()->assertSessionHasErrors(['registration' => 'Taarifa hizi haziwezi kutumika kuwasilisha ahadi nyingine. Wasiliana na msimamizi wa kampeni kwa msaada.'])
            ->assertSessionMissing('contribution_registration_receipt');
        $this->get($show)->assertOk()->assertSee('role="alert" class="form-alert"', false)->assertSee('Ahadi haijawasilishwa')->assertSee('Taarifa hizi haziwezi kutumika')->assertSee('class="form-alert-message"', false)->assertDontSee($private);
        $this->post(route('contribution.public.start', ['token' => $token]), $this->payload(['lang' => 'en']))
            ->assertRedirect()->assertSessionHasErrors(['registration' => 'These details cannot be used to submit another pledge. Contact the campaign organizer for assistance.'])
            ->assertSessionMissing('contribution_registration_receipt');
        $this->assertSame(1, $campaign->recipients()->count());
        $this->assertSame(50000, (int) $recipient->fresh()->latestPledge->amount);
        $this->get($show.'?lang=en')->assertOk()->assertSee('Pledge not submitted')->assertSee('These details cannot be used')->assertDontSee($private);
    }

    public function test_thank_you_receipt_shows_saved_name_and_amount_only_in_submitters_session(): void
    {
        $campaign = $this->campaign(['require_public_otp' => false]);
        $other = $this->campaign(['require_public_otp' => false]);
        $token = $campaign->public_registration_token;
        $show = route('contribution.public.show', ['token' => $token]);
        $this->post(route('contribution.public.start', ['token' => $token]), $this->payload([
            'name' => 'Example Contributor', 'amount' => 123456,
        ]))->assertRedirect();
        $recipient = $campaign->recipients()->sole();
        $this->get($show.'?name=Other&amount=999999999')->assertOk()
            ->assertSee('Asante sana!')->assertSee('Example Contributor')->assertSee('TZS 123,456')
            ->assertSee('Nimemaliza')->assertDontSee('Thibitisha simu (hiari)')->assertDontSee('Ni kwa ajili ya kufungua taarifa zako binafsi')->assertDontSee('999,999,999')
            ->assertDontSee($recipient->pledge_token_secret)->assertDontSee('255754123456');
        $this->get(route('contribution.public.show', ['token' => $other->public_registration_token]))
            ->assertOk()->assertDontSee('Example Contributor')->assertDontSee('TZS 123,456');
        $this->get($show.'?lang=en')->assertOk()->assertSee('Thank you!')->assertSee('Your pledged amount')->assertSee('TZS 123,456')->assertDontSee('Verify phone (optional)')->assertDontSee('/verify-phone', false);
        $this->post(route('contribution.public.restart', ['token' => $token]), ['new_submission' => 1])
            ->assertRedirect()->assertSessionMissing('contribution_registration_receipt');
        $this->get($show)->assertOk()->assertDontSee('Example Contributor')->assertDontSee('TZS 123,456');
        $this->assertSame(123456, (int) $recipient->latestPledge->amount);
    }

    public function test_optional_phone_verification_releases_only_the_new_receipts_private_link(): void
    {
        $campaign = $this->campaign(['require_public_otp' => false]);
        $token = $campaign->public_registration_token;
        $code = '';
        $this->enableOtp($code);
        $this->post(route('contribution.public.start', ['token' => $token]), $this->payload())->assertRedirect();
        $recipient = $campaign->recipients()->sole();
        $this->assertNull($recipient->phone_verified_at);
        $this->post(route('contribution.public.verify-phone', ['token' => $token]), ['phone' => '255754123457', 'recipient_id' => 9999])
            ->assertRedirect()->assertSessionHas('contribution_registration_challenge.purpose', 'receipt');
        $this->get(route('contribution.public.show', ['token' => $token]))->assertOk()->assertSee('Thibitisha simu yako')
            ->assertDontSee($recipient->pledge_token_secret);
        $this->post(route('contribution.public.verify', ['token' => $token]), ['code' => $code, 'recipient_id' => 9999])
            ->assertRedirect()->assertSessionHas('contribution_registration_success.url', route('contribution.pledge.show', ['token' => $recipient->pledge_token_secret]))
            ->assertSessionHas('contribution_registration_success.name', 'New Contributor')
            ->assertSessionHas('contribution_registration_success.amount', 50000)
            ->assertSessionMissing('contribution_registration_receipt');
        $this->assertNotNull($recipient->fresh()->phone_verified_at);
        $this->assertSame(1, $campaign->recipients()->count());
        $this->assertSame(1, $recipient->pledges()->count());
        $this->post(route('contribution.public.verify-phone', ['token' => $token]), ['recipient_id' => $recipient->id])
            ->assertRedirect()->assertSessionHasErrors('registration');
    }

    public function test_otp_required_mode_also_rejects_public_payment_submission(): void
    {
        $campaign = $this->campaign();
        $this->mock(SmsService::class, fn ($mock) => $mock->shouldNotReceive('sendContributionRegistrationOtp'));
        $this->post(route('contribution.public.start', ['token' => $campaign->public_registration_token]), $this->payload([
            'kind' => 'payment', 'method' => 'mpesa', 'payment_date' => today()->toDateString(), 'reference' => 'PAY123',
        ]))->assertSessionHasErrors('kind')->assertSessionMissing('contribution_registration_challenge');
        $this->assertSame(0, $campaign->recipients()->count());
        $this->assertSame(0, $campaign->publicPaymentClaims()->count());
    }

    public function test_legacy_unfinished_payment_challenge_cannot_create_a_claim(): void
    {
        $campaign = $this->campaign();
        $token = $campaign->public_registration_token;
        $this->withSession(['contribution_registration_challenge' => [
            'token' => $token, 'data' => $this->payload(['kind' => 'payment']),
            'hash' => \Illuminate\Support\Facades\Hash::make('123456'),
            'expires' => now()->addMinutes(5)->timestamp, 'attempts' => 0,
        ]])->post(route('contribution.public.verify', ['token' => $token]), ['code' => '123456'])
            ->assertRedirect()->assertSessionHasErrors('kind')->assertSessionMissing('contribution_registration_challenge');
        $this->assertSame(0, $campaign->recipients()->count());
        $this->assertSame(0, $campaign->publicPaymentClaims()->count());
    }

    public function test_optional_submission_limits_fail_closed(): void
    {
        $campaign = $this->campaign(['require_public_otp' => false]);
        $this->mock(ContributionPublicRateLimiter::class, function ($mock): void {
            $mock->shouldReceive('consume')->once()->with(Mockery::on(fn ($limits) => str_starts_with($limits[0][0], 'public-contribution-http:')))->andReturn(true);
            $mock->shouldReceive('consume')->once()->with(Mockery::on(fn ($limits) => str_starts_with($limits[0][0], 'public-contribution-submit-phone:')))->andReturn(false);
        });
        $this->post(route('contribution.public.start', ['token' => $campaign->public_registration_token]), $this->payload())
            ->assertRedirect()->assertSessionHasErrors('registration');
        $this->assertSame(0, $campaign->recipients()->count());
    }

    public function test_optional_receipt_cannot_verify_a_revoked_link(): void
    {
        $campaign = $this->campaign(['require_public_otp' => false]);
        $token = $campaign->public_registration_token;
        $this->post(route('contribution.public.start', ['token' => $token]), $this->payload())->assertRedirect();
        $recipient = $campaign->recipients()->sole();
        $recipient->forceFill(['pledge_token_hash' => null, 'pledge_token_secret' => null, 'pledge_link_revoked_at' => now()])->save();
        $this->mock(SmsService::class, fn ($mock) => $mock->shouldNotReceive('sendContributionRegistrationOtp'));
        $this->post(route('contribution.public.verify-phone', ['token' => $token]))->assertRedirect()->assertSessionHasErrors('registration');
        $this->assertNull($recipient->fresh()->phone_verified_at);
    }

    public function test_otp_required_and_only_verified_session_data_creates_pledge(): void
    {
        $campaign = $this->campaign();
        $token = $campaign->public_registration_token;
        $code = '';
        config(['contribution_messaging.public_ack_enabled' => true]);
        $this->enableOtp($code, ack: true);
        $show = route('contribution.public.show', ['token' => $token]);
        $this->from($show)->post(route('contribution.public.start', ['token' => $token]), $this->payload())->assertRedirect();
        $this->assertSame(0, $campaign->recipients()->count());
        $this->get($show)->assertOk()->assertDontSee($code);
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post(route('contribution.public.verify', ['token' => $token]), ['code' => $wrong])->assertSessionHasErrors('code');
        $this->assertSame(0, $campaign->recipients()->count());
        $this->post(route('contribution.public.verify', ['token' => $token]), ['code' => $code, 'amount' => 999999, 'phone' => '255754123457'])
            ->assertRedirect()->assertSessionHas('contribution_registration_success.acknowledged', true)
            ->assertSessionHas('contribution_registration_success.amount', 50000)
            ->assertSessionHas('contribution_registration_success.name', 'New Contributor');
        $recipient = $campaign->recipients()->sole();
        $this->assertSame('255754123456', $recipient->phone);
        $this->assertNotNull($recipient->phone_verified_at);
        $this->assertSame(50000, $recipient->latestPledge->amount);
        $this->assertSame(0, $recipient->verified_payment_total);
        $this->post(route('contribution.public.verify', ['token' => $token]), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertSame(1, $campaign->recipients()->count());
    }

    public function test_reported_payment_never_counts_until_authorized_review(): void
    {
        $campaign = $this->campaign(['payment_verification_mode' => ContributionCampaign::PAYMENT_APPROVAL]);
        $token = $campaign->public_registration_token;
        // A reported payment submitted before the public page became pledge-only.
        $recipient = $campaign->recipients()->create(['name' => 'Legacy Contributor', 'phone' => '255754123456']);
        $claim = $campaign->publicPaymentClaims()->create([
            'contribution_recipient_id' => $recipient->id, 'request_key' => (string) \Illuminate\Support\Str::uuid(),
            'amount' => 50000, 'method' => 'mpesa', 'payment_date' => today()->toDateString(), 'reference' => 'TEST123',
        ]);
        $claim->refresh();
        $this->assertSame('pending', $claim->status);
        $this->assertSame(0, $campaign->payments()->count());
        $owner = User::findOrFail($campaign->created_by);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        Livewire::withQueryParams(['section' => 'payment-claims'])->test(ViewContributionCampaign::class, ['record' => $campaign->id])->assertStatus(200);
        app(ContributionPublicRegistrationService::class)->review($claim, $owner, true);
        $payment = $campaign->payments()->sole();
        $this->assertSame('accepted', $claim->fresh()->status);
        $this->assertSame(ContributionPayment::STATUS_PENDING, $payment->status);
        $this->assertSame(0, $claim->recipient->verified_payment_total);
        $backup = app(\App\Services\ContributionCampaignBackupService::class)->snapshot($campaign, $owner);
        $this->assertCount(1, $backup['Reported Payments']['rows']);
        $this->assertStringNotContainsString($token, json_encode($backup));
        $this->get(route('contribution.public.qr', ['campaign' => $campaign->id]))->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml');
        $reviewer = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        app(\App\Services\ContributionPaymentService::class)->verify($payment, $reviewer);
        $this->assertSame(50000, $claim->recipient->fresh()->verified_payment_total);
    }

    public function test_sms_log_driver_and_unapproved_staging_phone_fail_closed(): void
    {
        $campaign = $this->campaign();
        $token = $campaign->public_registration_token;
        config(['contribution_messaging.public_otp_enabled' => true, 'services.sms.driver' => 'log',
            'contribution_messaging.public_otp_test_phone' => '255754123456']);
        $this->mock(SmsService::class, fn ($mock) => $mock->shouldNotReceive('sendContributionRegistrationOtp'));
        $this->post(route('contribution.public.start', ['token' => $token]), $this->payload())->assertSessionHasErrors('phone');
        config(['services.sms.driver' => 'http']);
        $this->post(route('contribution.public.start', ['token' => $token]), $this->payload(['phone' => '0754123457']))->assertSessionHasErrors('phone');
        $this->assertSame(0, $campaign->recipients()->count());
    }

    public function test_otp_cache_failure_stops_sms_and_returns_localized_form_error(): void
    {
        $campaign = $this->campaign();
        $token = $campaign->public_registration_token;
        config(['contribution_messaging.public_otp_enabled' => true,
            'contribution_messaging.public_sms_driver' => 'http',
            'contribution_messaging.public_otp_test_phone' => '255754123456']);
        $this->mock(SmsService::class, fn ($mock) => $mock->shouldNotReceive('sendContributionRegistrationOtp'));
        $this->mock(ContributionPublicRateLimiter::class, function ($mock): void {
            $mock->shouldReceive('consume')->once()->with(Mockery::on(fn ($limits) => str_starts_with($limits[0][0], 'public-contribution-http:')))->andReturn(true);
            $mock->shouldReceive('consume')->once()->with(Mockery::on(fn ($limits) => str_starts_with($limits[0][0], 'public-contribution-otp-phone:')))->andThrow(new \RuntimeException('Sensitive storage path details'));
        });

        $this->post(route('contribution.public.start', ['token' => $token]), $this->payload(['lang' => 'sw']))
            ->assertRedirect(route('contribution.public.show', ['token' => $token, 'lang' => 'sw']))
            ->assertSessionHasErrors(['phone' => 'Samahani, huduma ya uthibitisho haipatikani kwa sasa. Tafadhali jaribu tena baada ya muda mfupi.'])
            ->assertSessionMissing('contribution_registration_challenge')
            ->assertSessionHasInput('name', 'New Contributor');
        $this->assertSame(0, $campaign->recipients()->count());
    }

    public function test_public_route_cache_failure_returns_safe_service_unavailable_page(): void
    {
        $campaign = $this->campaign();
        $this->mock(ContributionPublicRateLimiter::class, fn ($mock) => $mock->shouldReceive('consume')
            ->once()->andThrow(new \RuntimeException('Sensitive storage path details')));
        $this->mock(SmsService::class, fn ($mock) => $mock->shouldNotReceive('sendContributionRegistrationOtp'));

        $this->post(route('contribution.public.start', ['token' => $campaign->public_registration_token]), $this->payload(['lang' => 'en']))
            ->assertStatus(503)->assertHeader('Retry-After', '60')
            ->assertSee('Verification is temporarily unavailable')->assertDontSee('Sensitive storage path details')
            ->assertSessionMissing('contribution_registration_challenge');
        $this->assertSame(0, $campaign->recipients()->count());
    }

    public function test_shared_database_limits_prevent_a_fourth_otp_even_with_local_default_cache(): void
    {
        $campaign = $this->campaign();
        config(['cache.default' => 'array', 'contribution_messaging.public_rate_limiter_store' => 'database',
            'contribution_messaging.public_otp_enabled' => true, 'contribution_messaging.public_sms_driver' => 'http',
            'contribution_messaging.public_otp_test_phone' => '255754123456']);
        $this->mock(SmsService::class, fn ($mock) => $mock->shouldReceive('sendContributionRegistrationOtp')->with('255754123456', Mockery::type('string'))->times(3));
        $url = route('contribution.public.start', ['token' => $campaign->public_registration_token]);
        for ($i = 0; $i < 3; $i++) {
            $this->post($url, $this->payload(['lang' => 'en']))->assertRedirect()->assertSessionHasNoErrors();
        }
        $this->post($url, $this->payload(['lang' => 'en']))->assertRedirect()
            ->assertSessionHasErrors(['phone' => 'Too many verification requests. Please try again later.'])
            ->assertSessionMissing('contribution_registration_challenge');
        $this->assertSame(0, $campaign->recipients()->count());
        $this->assertTrue(\Illuminate\Support\Facades\Cache::store('database')->has('public-contribution-otp-phone:'.hash('sha256', '255754123456')));
    }

    public function test_public_route_rejects_non_shared_rate_limiter_store(): void
    {
        $campaign = $this->campaign();
        config(['contribution_messaging.public_rate_limiter_store' => 'file']);
        $this->get(route('contribution.public.show', ['token' => $campaign->public_registration_token]))
            ->assertStatus(503)->assertDontSee('Unsupported public contribution rate limiter store');
    }

    public function test_duplicate_registration_does_not_expose_or_replace_private_link(): void
    {
        $campaign = $this->campaign();
        $service = app(ContributionPublicRegistrationService::class);
        $service->registerVerified($campaign->public_registration_token, $this->payload());
        $recipient = $campaign->recipients()->sole();
        $hash = $recipient->pledge_token_hash;
        try {
            $service->registerVerified($campaign->public_registration_token, $this->payload(['name' => ' new   contributor ']));
            $this->fail('Duplicate contributor should be blocked.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertSame($hash, $recipient->fresh()->pledge_token_hash);
        }
        $this->assertSame(1, $campaign->recipients()->count());
        $service->registerVerified($campaign->public_registration_token, $this->payload(['name' => 'Shared Phone Member']));
        $this->assertSame(2, $campaign->recipients()->count());
    }
}
