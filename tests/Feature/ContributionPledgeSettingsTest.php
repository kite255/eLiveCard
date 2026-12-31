<?php

namespace Tests\Feature;

use App\Models\ContributionCampaign;
use App\Models\User;
use App\Support\ContributionPledgeSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContributionPledgeSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_card_campaigns_keep_optional_settings_disabled(): void
    {
        $campaign = $this->campaign()->fresh();

        $this->assertFalse($campaign->minimum_pledge_enabled);
        $this->assertFalse($campaign->quick_pledge_amounts_enabled);
        $this->assertNull($campaign->target_amount);
        $this->assertSame(1, $campaign->effectiveMinimumPledgeAmount());
        $this->assertSame([], $campaign->suggestedPledgeAmounts());
        $this->assertSame('templates/contribution.jpg', $campaign->template_image);
        $this->assertSame(1, ContributionPledgeSettings::validateAmount($campaign, 1));
    }

    public function test_enabled_settings_validate_and_preserve_custom_amounts(): void
    {
        $campaign = $this->campaign([
            'target_amount' => 50000000,
            'minimum_pledge_enabled' => true,
            'minimum_pledge_amount' => 10000,
            'quick_pledge_amounts_enabled' => true,
            'quick_pledge_amounts' => ['50000', '100000'],
        ])->fresh();

        $this->assertSame(50000000, $campaign->target_amount);
        $this->assertSame(10000, $campaign->effectiveMinimumPledgeAmount());
        $this->assertSame([50000, 100000], $campaign->suggestedPledgeAmounts());
        $this->assertSame(17500, ContributionPledgeSettings::validateAmount($campaign, '17500'));
        $this->assertSame(10000, ContributionPledgeSettings::validateAmount($campaign, 10000));
        $this->expectException(ValidationException::class);
        ContributionPledgeSettings::validateAmount($campaign, 9999);
    }

    public function test_minimum_and_quick_selections_can_be_disabled_independently(): void
    {
        $campaign = $this->campaign([
            'minimum_pledge_enabled' => true,
            'minimum_pledge_amount' => 10000,
            'quick_pledge_amounts_enabled' => true,
            'quick_pledge_amounts' => [50000],
        ]);
        $campaign->update(['minimum_pledge_enabled' => false]);
        $campaign->refresh();

        $this->assertNull($campaign->minimum_pledge_amount);
        $this->assertSame([50000], $campaign->suggestedPledgeAmounts());
        $this->assertSame(1, ContributionPledgeSettings::validateAmount($campaign, 1));

        $campaign->update([
            'minimum_pledge_enabled' => true,
            'minimum_pledge_amount' => 10000,
            'quick_pledge_amounts_enabled' => false,
        ]);
        $campaign->refresh();

        $this->assertNull($campaign->quick_pledge_amounts);
        $this->assertSame([], $campaign->suggestedPledgeAmounts());
        $this->assertSame(10000, $campaign->effectiveMinimumPledgeAmount());
    }

    public function test_invalid_settings_are_rejected_without_saving(): void
    {
        $campaign = $this->campaign();

        foreach ([
            ['minimum_pledge_enabled' => true, 'minimum_pledge_amount' => null],
            ['minimum_pledge_enabled' => true, 'minimum_pledge_amount' => 0],
            ['quick_pledge_amounts_enabled' => true, 'quick_pledge_amounts' => []],
            ['quick_pledge_amounts_enabled' => true, 'quick_pledge_amounts' => [100, 100]],
            ['quick_pledge_amounts_enabled' => true, 'quick_pledge_amounts' => [1, 2, 3, 4, 5, 6, 7]],
            ['minimum_pledge_enabled' => true, 'minimum_pledge_amount' => 10000, 'quick_pledge_amounts_enabled' => true, 'quick_pledge_amounts' => [5000]],
            ['target_amount' => -1],
            ['target_amount' => 1.5],
        ] as $invalid) {
            try {
                $campaign->fresh()->update($invalid);
                $this->fail('Invalid settings were accepted.');
            } catch (ValidationException) {
                $this->assertFalse($campaign->fresh()->minimum_pledge_enabled);
                $this->assertFalse($campaign->fresh()->quick_pledge_amounts_enabled);
                $this->assertNull($campaign->fresh()->target_amount);
            }
        }
    }

    public function test_invalid_pledge_amounts_are_rejected_even_without_a_minimum(): void
    {
        $campaign = $this->campaign();

        foreach ([0, -1, 1.25, null, 'not an amount', [], ContributionCampaign::MAX_PLEDGE_AMOUNT + 1] as $invalid) {
            try {
                ContributionPledgeSettings::validateAmount($campaign, $invalid);
                $this->fail('Invalid pledge amount was accepted.');
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('amount', $exception->errors());
            }
        }
    }

    public function test_existing_and_new_campaign_type_keys_are_supported(): void
    {
        foreach (['wedding', 'church', 'family', 'community', 'other', 'send_off', 'kitchen_party', 'mosque', 'welfare', 'funeral'] as $type) {
            $this->assertArrayHasKey($type, ContributionCampaign::types());
        }
    }

    private function campaign(array $attributes = []): ContributionCampaign
    {
        return ContributionCampaign::query()->create($attributes + [
            'created_by' => User::factory()->create()->id,
            'event_id' => null,
            'campaign_type' => 'church',
            'name' => 'Church Building Fund',
            'template_image' => 'templates/contribution.jpg',
        ]);
    }
}
