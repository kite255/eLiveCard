<?php

namespace Tests\Feature;

use App\Filament\Resources\ContributionCampaignResource;
use App\Filament\Resources\ContributionPaymentResource;
use App\Models\ContributionCampaign;
use App\Models\User;
use App\Services\ContributionCommitteeService;
use App\Services\ContributionPaymentService;
use App\Services\ContributionPledgeService;
use App\Support\ContributionAccess;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ContributionCommitteeAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_contribution_accounts_are_not_event_or_gate_users(): void
    {
        foreach ([User::ROLE_CONTRIBUTION_MANAGER, User::ROLE_CONTRIBUTION_STAFF] as $role) {
            $user = $this->user($role);
            $this->assertTrue($user->canAccessPanel(Panel::make()->id('contributions')));
            $this->assertFalse($user->canAccessPanel(Panel::make()->id('admin')));
            $this->assertFalse($user->canManageEvents());
            $this->assertFalse($user->canScanGuests());
            $this->actingAs($user)->get('/invitees/sample-excel')->assertForbidden();
        }
    }

    public function test_contribution_owner_creates_standalone_campaign_but_staff_cannot_create(): void
    {
        $owner = $this->user(User::ROLE_CONTRIBUTION_MANAGER);
        $staff = $this->user(User::ROLE_CONTRIBUTION_STAFF);
        $campaign = $this->campaign($owner);
        $this->actingAs($owner);
        $this->assertTrue(ContributionCampaignResource::canCreate());
        $this->assertTrue(ContributionCampaignResource::canEdit($campaign));
        $this->actingAs($staff);
        $this->assertFalse(ContributionCampaignResource::canCreate());
        $this->assertFalse(ContributionCampaignResource::getEloquentQuery()->exists());
    }

    public function test_treasurer_can_record_payments_but_cannot_manage_pledges_or_settings(): void
    {
        $owner = $this->user(User::ROLE_CONTRIBUTION_MANAGER);
        $staff = $this->user(User::ROLE_CONTRIBUTION_STAFF);
        $campaign = $this->campaign($owner);
        $recipient = $campaign->recipients()->create(['name' => 'Joseph', 'phone' => '255754123456']);
        $other = $this->campaign($this->user(User::ROLE_CONTRIBUTION_MANAGER));
        $service = app(ContributionCommitteeService::class);
        $member = $service->assign($campaign, $owner, ['email' => $staff->email, 'role' => 'treasurer']);

        $this->actingAs($staff);
        $this->assertTrue(ContributionCampaignResource::canView($campaign));
        $this->assertFalse(ContributionCampaignResource::canEdit($campaign));
        $this->assertFalse(ContributionCampaignResource::canView($other));
        $this->assertFalse(ContributionAccess::allows($campaign, $staff, ContributionAccess::PLEDGES));
        $this->assertFalse(ContributionAccess::allows($campaign, $staff, ContributionAccess::COMMITTEE));
        $payment = app(ContributionPaymentService::class)->record($recipient, $staff, [
            'amount' => 5000, 'method' => 'cash', 'payment_date' => today()->toDateString(), 'request_key' => (string) Str::uuid(),
        ]);
        $this->assertSame($staff->id, $payment->recorded_by);
        $this->assertSame([$payment->id], ContributionPaymentResource::getEloquentQuery()->pluck('id')->all());

        $service->revoke($campaign, $member, $owner);
        $this->assertFalse(ContributionCampaignResource::canView($campaign));
        $this->assertFalse(ContributionPaymentResource::getEloquentQuery()->exists());
    }

    public function test_viewer_can_read_finances_without_mutation_permissions(): void
    {
        $owner = $this->user(User::ROLE_CONTRIBUTION_MANAGER);
        $viewer = $this->user(User::ROLE_CONTRIBUTION_STAFF);
        $campaign = $this->campaign($owner);
        app(ContributionCommitteeService::class)->assign($campaign, $owner, ['email' => $viewer->email, 'role' => 'viewer']);
        $this->assertTrue(ContributionAccess::allows($campaign, $viewer, ContributionAccess::FINANCE_VIEW));
        foreach ([ContributionAccess::PAYMENTS, ContributionAccess::CARDS, ContributionAccess::LINKS, ContributionAccess::RECIPIENTS, ContributionAccess::COMMITTEE, ContributionAccess::REVERSE, ContributionAccess::SETTINGS] as $capability) {
            $this->assertFalse(ContributionAccess::allows($campaign, $viewer, $capability));
        }
    }

    public function test_secretary_and_communication_roles_have_distinct_capabilities(): void
    {
        $owner = $this->user(User::ROLE_CONTRIBUTION_MANAGER);
        $staff = $this->user(User::ROLE_CONTRIBUTION_STAFF);
        $campaign = $this->campaign($owner);
        $recipient = $campaign->recipients()->create(['name' => 'Joseph', 'phone' => '255754123456']);
        $committee = app(ContributionCommitteeService::class);
        $committee->assign($campaign, $owner, ['email' => $staff->email, 'role' => 'secretary']);
        app(ContributionPledgeService::class)->recordAdmin($recipient, $staff, 20000, 0);
        $this->assertFalse(ContributionAccess::allows($campaign, $staff, ContributionAccess::CARDS));
        $committee->assign($campaign, $owner, ['email' => $staff->email, 'role' => 'communication']);
        $this->assertTrue(ContributionAccess::allows($campaign, $staff, ContributionAccess::CARDS));
        $this->assertFalse(ContributionAccess::allows($campaign, $staff, ContributionAccess::PLEDGES));
        $this->assertFalse(ContributionAccess::allows($campaign, $staff, ContributionAccess::PAYMENTS));
        $this->assertNotEmpty(app(ContributionPledgeService::class)->issueLink($recipient, $staff));
    }

    public function test_only_campaign_owner_can_grant_access(): void
    {
        $owner = $this->user(User::ROLE_CONTRIBUTION_MANAGER);
        $manager = $this->user(User::ROLE_CONTRIBUTION_STAFF);
        $other = $this->user(User::ROLE_CONTRIBUTION_STAFF);
        $campaign = $this->campaign($owner);
        $service = app(ContributionCommitteeService::class);
        $service->assign($campaign, $owner, ['email' => $manager->email, 'role' => 'manager']);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $service->assign($campaign, $manager, ['email' => $other->email, 'role' => 'treasurer']);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function campaign(User $owner): ContributionCampaign
    {
        return ContributionCampaign::create([
            'created_by' => $owner->id, 'name' => 'Church Fund', 'mode' => ContributionCampaign::MODE_PLEDGES,
            'status' => ContributionCampaign::STATUS_ACTIVE,
        ]);
    }
}
