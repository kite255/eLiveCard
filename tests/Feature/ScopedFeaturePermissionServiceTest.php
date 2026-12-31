<?php

namespace Tests\Feature;

use App\Models\ContributionCampaign;
use App\Models\User;
use App\Services\ScopedFeaturePermissionService;
use Filament\Panel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ScopedFeaturePermissionServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_grants_are_exact_and_revocable_with_audit_history(): void
    {
        $admin = $this->user(User::ROLE_SUPER_ADMIN);
        $staff = $this->user(ScopedFeaturePermissionService::ROLE);
        $campaign = $this->campaign($admin);
        $other = $this->campaign($admin);
        $service = app(ScopedFeaturePermissionService::class);

        $this->assertFalse($service->allows($staff, 'campaign', $campaign->id, 'cards.generate'));
        $service->grant($admin, $staff, 'campaign', $campaign->id, 'cards.generate');
        $this->assertTrue($service->allows($staff, 'campaign', $campaign->id, 'cards.generate'));
        $this->assertFalse($service->allows($staff, 'campaign', $other->id, 'cards.generate'));
        $this->assertFalse($service->allows($staff, 'event', $campaign->id, 'cards.generate'));
        $this->assertFalse($service->allows($staff, 'campaign', $campaign->id, 'cards.send'));
        $this->assertFalse($service->allows($staff, 'campaign', $campaign->id, '*'));
        $this->assertFalse($service->allows($staff, 'global', $campaign->id, 'cards.generate'));

        // Phase 1 does not enable either Filament panel.
        $this->assertFalse($staff->canAccessPanel(Panel::make()->id('admin')));
        $this->assertFalse($staff->canAccessPanel(Panel::make()->id('contributions')));

        $service->revoke($admin, $staff, 'campaign', $campaign->id, 'cards.generate');
        $this->assertFalse($service->allows($staff, 'campaign', $campaign->id, 'cards.generate'));
        $this->assertSame(['grant', 'revoke'], DB::table('user_permission_changes')->orderBy('id')->pluck('action')->all());
    }

    public function test_expiry_and_deactivation_are_checked_against_current_state(): void
    {
        $admin = $this->user(User::ROLE_SUPER_ADMIN);
        $staff = $this->user(ScopedFeaturePermissionService::ROLE);
        $campaign = $this->campaign($admin);
        $service = app(ScopedFeaturePermissionService::class);

        $service->grant($admin, $staff, 'campaign', $campaign->id, 'finance.view', now()->addMinute());
        $this->assertTrue($service->allows($staff, 'campaign', $campaign->id, 'finance.view'));
        $this->travel(2)->minutes();
        $this->assertFalse($service->allows($staff, 'campaign', $campaign->id, 'finance.view'));
        $service->grant($admin, $staff, 'campaign', $campaign->id, 'finance.view');
        DB::table('users')->where('id', $staff->id)->update(['is_active' => false]);
        $this->assertFalse($service->allows($staff, 'campaign', $campaign->id, 'finance.view'));
    }

    public function test_non_admin_cannot_grant_even_if_they_own_the_campaign(): void
    {
        $owner = $this->user(User::ROLE_CONTRIBUTION_MANAGER);
        $staff = $this->user(ScopedFeaturePermissionService::ROLE);
        $campaign = $this->campaign($owner);
        $this->expectException(HttpException::class);
        app(ScopedFeaturePermissionService::class)->grant($owner, $staff, 'campaign', $campaign->id, 'finance.view');
    }

    public function test_disabled_administrator_cannot_grant_using_a_stale_model(): void
    {
        $admin = $this->user(User::ROLE_SUPER_ADMIN);
        $staff = $this->user(ScopedFeaturePermissionService::ROLE);
        $campaign = $this->campaign($admin);
        DB::table('users')->where('id', $admin->id)->update(['is_active' => false]);

        $this->expectException(HttpException::class);
        app(ScopedFeaturePermissionService::class)->grant($admin, $staff, 'campaign', $campaign->id, 'finance.view');
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function campaign(User $owner): ContributionCampaign
    {
        return ContributionCampaign::create([
            'created_by' => $owner->id,
            'name' => 'Scoped permission test',
            'mode' => ContributionCampaign::MODE_PLEDGES,
            'status' => ContributionCampaign::STATUS_ACTIVE,
        ]);
    }
}
