<?php

namespace Tests\Feature;

use App\Models\ContributionCampaign;
use App\Models\ContributionPledge;
use App\Models\ContributionRecipient;
use Illuminate\Support\ViewErrorBag;
use Illuminate\Testing\TestView;
use Tests\TestCase;

class PublicPledgePageDesignTest extends TestCase
{
    private function pledgePage(?int $pledged = null, int $paid = 0, string $language = 'sw', string $source = 'public', ?string $deadline = null): TestView
    {
        $campaign = new ContributionCampaign([
            'name' => 'Example Wedding',
            'deadline' => $deadline,
            'mode' => ContributionCampaign::MODE_PLEDGES,
            'minimum_pledge_enabled' => true,
            'minimum_pledge_amount' => 1000,
            'quick_pledge_amounts_enabled' => true,
            'quick_pledge_amounts' => [5000, 10000],
        ]);
        $recipient = new ContributionRecipient(['name' => 'Example Contributor']);
        $pledge = $pledged === null ? null : (new ContributionPledge(['amount' => $pledged, 'source' => $source]))->forceFill(['id' => 42]);
        $recipient->setRelation('latestPledge', $pledge);

        return $this->view('contributions.pledge', [
            'campaign' => $campaign,
            'recipient' => $recipient,
            'verifiedAmount' => $paid,
            'language' => $language,
            'token' => 'examplePledge123',
            'errors' => new ViewErrorBag(),
        ]);
    }

    public function test_private_page_matches_registration_header_without_asking_for_identity_again(): void
    {
        $this->pledgePage(deadline: '2026-12-31')
            ->assertSee('images/elive-cardw-logo.png')
            ->assertSee('Mwisho uliopangwa wa kuwasilisha ahadi')
            ->assertSee('31 Desemba 2026')
            ->assertSee('Weka ahadi ya mchango')
            ->assertDontSee('name="phone"', false)
            ->assertDontSee('name="name"', false);

        $this->pledgePage(language: 'en', deadline: '2026-12-31')
            ->assertSee('Planned pledge deadline')
            ->assertSee('31 December 2026');
    }

    public function test_first_pledge_shows_submission_form_without_a_false_success_or_progress(): void
    {
        $this->pledgePage()
            ->assertSee('Wasilisha Ahadi')
            ->assertSee('Example Contributor')
            ->assertSee('min="1000"', false)
            ->assertSee('data-amount="5000"', false)
            ->assertDontSee('<progress ', false)
            ->assertDontSee('Ahadi yako imehifadhiwa. Asante.')
            ->assertSee('name="revision" value="0"', false);
    }

    public function test_existing_pledge_displays_formatted_amounts_and_progress(): void
    {
        $this->pledgePage(10000, 4000)
            ->assertSee('Badilisha Ahadi')
            ->assertSee('TZS 10,000')
            ->assertSee('TZS 4,000')
            ->assertSee('TZS 6,000')
            ->assertSee('value="40" max="100"', false)
            ->assertSee('name="revision" value="42"', false);
    }

    public function test_overpayment_does_not_produce_negative_balance_or_excess_progress(): void
    {
        $this->pledgePage(5000, 7000, 'en')
            ->assertSee('Update Pledge')
            ->assertSee('TZS 7,000')
            ->assertSee('TZS 0')
            ->assertSee('value="100" max="100"', false);
    }

    public function test_cancelled_pledge_can_be_replaced_and_retains_its_revision(): void
    {
        $this->pledgePage(0, 2000, 'en', 'cancelled')
            ->assertSee('Your previous pledge was cancelled.')
            ->assertSee('Submit Pledge')
            ->assertSee('TZS 2,000')
            ->assertSee('name="revision" value="42"', false)
            ->assertDontSee('<progress ', false)
            ->assertDontSee('Update Pledge');
    }

    public function test_success_message_is_shown_after_saving(): void
    {
        $this->withSession(['pledge_saved' => true]);
        $this->pledgePage(10000)
            ->assertSee('Ahadi yako imehifadhiwa. Asante.')
            ->assertSee('role="status"', false);
    }
}
