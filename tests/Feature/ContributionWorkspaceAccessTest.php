<?php

namespace Tests\Feature;

use App\Filament\Resources\ContributionCampaignResource;
use App\Filament\Resources\ContributionCampaignResource\Pages\EditContributionCampaign;
use App\Filament\Resources\ContributionCampaignResource\RelationManagers\RecipientsRelationManager;
use App\Models\ContributionCampaign;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContributionWorkspaceAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_contributions_have_independent_navigation(): void
    {
        $this->assertSame('Contribution Management', ContributionCampaignResource::getNavigationGroup());
        $this->assertSame('Campaigns', ContributionCampaignResource::getNavigationLabel());
    }

    public function test_church_owner_can_manage_standalone_campaign_without_an_event(): void
    {
        $owner = $this->manager();
        $other = $this->manager();
        $campaign = $this->campaign($owner);
        $unrelated = $this->campaign($other);

        $this->actingAs($owner);

        $this->assertTrue(ContributionCampaignResource::canCreate());
        $this->assertTrue(ContributionCampaignResource::canView($campaign));
        $this->assertTrue(RecipientsRelationManager::canViewForRecord($campaign, EditContributionCampaign::class));
        $this->assertFalse(ContributionCampaignResource::canView($unrelated));
        $this->assertFalse(RecipientsRelationManager::canViewForRecord($unrelated, EditContributionCampaign::class));
        $this->assertEquals([$campaign->id], ContributionCampaignResource::getEloquentQuery()->pluck('id')->all());
        $this->assertFalse($owner->events()->exists());
    }

    public function test_event_owner_can_manage_both_campaign_modes(): void
    {
        $owner = $this->manager();
        $standalone = $this->campaign($owner);
        $event = Event::query()->create([
            'user_id' => $owner->id,
            'title' => 'Wedding',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ]);
        $linked = ContributionCampaign::query()->create([
            'event_id' => $event->id,
            'created_by' => $owner->id,
            'campaign_type' => 'wedding',
            'name' => 'Wedding Fund',
            'template_image' => 'templates/contribution.jpg',
        ]);

        $this->actingAs($owner);

        $this->assertTrue(ContributionCampaignResource::canView($linked));
        $this->assertEqualsCanonicalizing(
            [$standalone->id, $linked->id],
            ContributionCampaignResource::getEloquentQuery()->pluck('id')->all()
        );
    }

    public function test_super_admin_can_view_members_of_standalone_campaign(): void
    {
        $campaign = $this->campaign($this->manager());
        $this->actingAs(User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]));

        $this->assertTrue(ContributionCampaignResource::canView($campaign));
        $this->assertTrue(RecipientsRelationManager::canViewForRecord($campaign, EditContributionCampaign::class));
    }

    public function test_scanners_and_inactive_users_cannot_access_contributions(): void
    {
        foreach ([
            ['role' => User::ROLE_CHECK_IN_OFFICER, 'is_active' => true],
            ['role' => User::ROLE_EVENT_ADMIN, 'is_active' => false],
        ] as $attributes) {
            $user = User::factory()->create($attributes);
            $campaign = $this->campaign($user);
            $this->actingAs($user);

            $this->assertFalse(ContributionCampaignResource::canViewAny());
            $this->assertFalse(ContributionCampaignResource::canCreate());
            $this->assertFalse(ContributionCampaignResource::canView($campaign));
            $this->assertFalse(ContributionCampaignResource::getEloquentQuery()->exists());
        }
    }

    private function manager(): User
    {
        return User::factory()->create(['role' => User::ROLE_EVENT_ADMIN, 'is_active' => true]);
    }

    private function campaign(User $owner): ContributionCampaign
    {
        return ContributionCampaign::query()->create([
            'created_by' => $owner->id,
            'event_id' => null,
            'campaign_type' => 'church',
            'name' => 'Church Building Fund',
            'template_image' => 'templates/contribution.jpg',
        ]);
    }
}
