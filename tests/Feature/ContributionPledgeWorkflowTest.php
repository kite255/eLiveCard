<?php

namespace Tests\Feature;

use App\Models\ContributionCampaign;
use App\Models\ContributionRecipient;
use App\Models\User;
use App\Services\ContributionPledgeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContributionPledgeWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_pledge_only_campaign_needs_no_card_and_legacy_mode_defaults_to_cards(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $this->assertNull($campaign->template_image);
        $this->assertTrue($campaign->supportsPledges());
        $this->assertFalse($campaign->supportsCards());
        $legacy = ContributionCampaign::create([
            'created_by' => $owner->id, 'name' => 'Cards', 'template_image' => 'template.jpg',
        ]);
        $this->assertTrue($legacy->supportsCards());
        $this->assertFalse($legacy->supportsPledges());
    }

    public function test_public_link_shows_official_logo_and_saves_pledge_revisions(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $service = app(ContributionPledgeService::class);
        $link = $service->issueLink($recipient, $owner);
        $token = basename(parse_url($link, PHP_URL_PATH));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{16}$/D', $token);
        $this->assertSame(hash('sha256', $token), $recipient->fresh()->pledge_token_hash);
        $this->assertArrayNotHasKey('pledge_token_hash', $recipient->fresh()->toArray());
        $this->get($link)->assertOk()->assertSee('elive-cardw-logo.png')->assertSee('Wasilisha Ahadi')->assertDontSee('data-amount=');
        $this->get($link.'?lang=en')->assertOk()->assertSee('Submit Pledge');
        $this->post($link, ['amount' => 25000, 'revision' => 0])->assertRedirect();
        $first = $recipient->latestPledge()->firstOrFail();
        $this->post($link, ['amount' => 25000, 'revision' => 0])->assertRedirect();
        $this->assertSame(1, $recipient->pledges()->count());
        $this->post($link, ['amount' => 30000, 'revision' => $first->id])->assertRedirect();
        $this->assertSame(2, $recipient->pledges()->count());
        $this->assertSame(30000, $recipient->latestPledge()->first()->amount);
        $this->from($link)->post($link, ['amount' => 40000, 'revision' => $first->id])->assertSessionHasErrors('amount');
        $this->assertSame(2, $recipient->pledges()->count());
    }

    public function test_private_page_shows_only_this_contributors_verified_balance(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $service = app(ContributionPledgeService::class);
        $service->recordAdmin($recipient, $owner, 70000, 0);
        $payment = app(\App\Services\ContributionPaymentService::class);
        $payment->record($recipient, $owner, [
            'amount' => 20000, 'method' => 'cash', 'payment_date' => today()->toDateString(),
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ]);
        $other = $campaign->recipients()->create(['name' => 'Private Other Person', 'phone' => '255754123999']);
        $service->recordAdmin($other, $owner, 987654, 0);
        $campaign->update(['payment_verification_mode' => ContributionCampaign::PAYMENT_APPROVAL]);
        $payment->record($recipient, $owner, [
            'amount' => 12345, 'method' => 'cash', 'payment_date' => today()->toDateString(),
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ]);
        $link = $service->issueLink($recipient, $owner);
        $this->get($link.'?lang=en')->assertOk()->assertSee('Verified contributions')
            ->assertSee('TZS 20,000')->assertSee('TZS 50,000')->assertDontSee('12,345')
            ->assertDontSee('Private Other Person')->assertDontSee('987,654');
        $service->revokeLink($recipient, $owner);
        $this->get($link)->assertNotFound();
    }

    public function test_old_64_character_links_remain_valid_and_can_be_reused(): void
    {
        [$owner, , $recipient] = $this->fixture();
        $token = bin2hex(random_bytes(32));
        $recipient->forceFill(['pledge_token_hash' => hash('sha256', $token), 'pledge_token_secret' => $token])->save();
        $link = route('contribution.pledge.show', ['token' => $token]);
        $this->get($link)->assertOk();
        $this->assertSame($link, app(ContributionPledgeService::class)->messagingLink($recipient, $owner));
        $this->post($link, ['amount' => 10000, 'revision' => 0])->assertRedirect();
        $this->get('/p/123456')->assertNotFound();
    }

    public function test_minimum_presets_and_link_revocation(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture([
            'minimum_pledge_enabled' => true, 'minimum_pledge_amount' => 10000,
            'quick_pledge_amounts_enabled' => true, 'quick_pledge_amounts' => [50000, 100000],
        ]);
        $service = app(ContributionPledgeService::class);
        $link = $service->issueLink($recipient, $owner);
        $this->get($link)->assertOk()->assertSee('50,000');
        $this->from($link)->post($link, ['amount' => 9999, 'revision' => 0])->assertSessionHasErrors('amount');
        $this->post($link, ['amount' => 12000, 'revision' => 0])->assertRedirect();
        $new = $service->issueLink($recipient, $owner);
        $this->get($link)->assertNotFound();
        $this->get($new)->assertOk();
        $service->revokeLink($recipient, $owner);
        $this->get($new)->assertNotFound();
    }

    public function test_paused_campaign_and_phone_change_block_link_access(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $service = app(ContributionPledgeService::class);
        $link = $service->issueLink($recipient, $owner);
        $campaign->update(['status' => ContributionCampaign::STATUS_PAUSED]);
        $this->get($link)->assertNotFound();
        $campaign->update(['status' => ContributionCampaign::STATUS_ACTIVE]);
        $recipient->update(['phone' => '255754123999']);
        $this->get($link)->assertNotFound();
    }

    public function test_unrelated_manager_cannot_issue_a_link(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $other = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN, 'is_active' => true]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(ContributionPledgeService::class)->issueLink($recipient, $other);
    }

    public function test_admin_pledge_records_actor_and_protects_history(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $pledge = app(ContributionPledgeService::class)->recordAdmin($recipient, $owner, 50000, 0);
        $this->assertSame($owner->id, $pledge->recorded_by);
        $this->assertSame('admin', $pledge->source);
        $this->expectException(ValidationException::class);
        $campaign->update(['mode' => ContributionCampaign::MODE_CARDS]);
    }

    public function test_administrative_adjustment_retains_reason_and_previous_revision(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $service = app(ContributionPledgeService::class);
        $first = $service->recordAdmin($recipient, $owner, 50000, 0);
        $updated = $service->recordAdmin($recipient, $owner, 90000, $first->id, 'Contributor increased their pledge.');
        $this->assertSame('Contributor increased their pledge.', $updated->fresh()->reason);
        $this->assertSame(50000, $first->fresh()->amount);
        $this->assertSame(2, $recipient->pledges()->count());
        $this->assertSame($owner->id, $updated->recorded_by);
    }

    private function fixture(array $settings = []): array
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN, 'is_active' => true]);
        $campaign = ContributionCampaign::create($settings + [
            'created_by' => $owner->id, 'name' => 'Church Fund', 'campaign_type' => 'church',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE,
        ]);
        $recipient = $campaign->recipients()->create(['name' => 'Joseph', 'phone' => '255754123456']);

        return [$owner, $campaign, $recipient];
    }
}
