<?php

namespace Tests\Feature;

use App\Models\ContributionCampaign;
use App\Models\Event;
use App\Models\User;
use App\Services\ScopedFeaturePermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RestrictedStaffWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_workspace_only_renders_explicitly_granted_links_and_records(): void
    {
        config(['restricted_staff.enabled' => true]);
        $admin = $this->user(User::ROLE_SUPER_ADMIN);
        $staff = $this->user(ScopedFeaturePermissionService::ROLE);
        $campaign = $this->campaign($admin, 'Assigned celebration');
        $other = $this->campaign($admin, 'Private unrelated celebration');
        $campaign->recipients()->create(['name' => 'Assigned contributor', 'phone' => '255754123456']);
        $other->recipients()->create(['name' => 'Hidden contributor', 'phone' => '255754123457']);
        $event = Event::create(['user_id' => $admin->id, 'title' => 'Hidden event', 'status' => 'draft']);

        $this->actingAs($staff)->get(route('staff.home'))->assertOk()
            ->assertSee('No features have been assigned')
            ->assertDontSee('Assigned celebration')->assertDontSee('Hidden event');

        $service = app(ScopedFeaturePermissionService::class);
        $service->grant($admin, $staff, 'campaign', $campaign->id, 'contributors.view');
        $service->grant($admin, $staff, 'event', $event->id, 'cards.generate'); // Not implemented: never shown.
        $this->get(route('staff.home'))->assertOk()->assertSee('Assigned celebration')
            ->assertSee(route('staff.contributors', $campaign->id))
            ->assertDontSee('href="'.route('staff.campaign', $campaign->id).'"', false)
            ->assertDontSee('Private unrelated celebration')->assertDontSee('Hidden event')->assertDontSee('Generate cards');
        $this->get(route('staff.contributors', $campaign->id))->assertOk()
            ->assertSee('Assigned contributor')->assertDontSee('Hidden contributor')
            ->assertDontSee('Balance')->assertDontSee('Payments');
        $this->get(route('staff.campaign', $campaign->id))->assertNotFound();
        $this->get(route('staff.contributors', $other->id))->assertNotFound();
        $this->get(route('staff.event', $event->id))->assertNotFound();

        $service->revoke($admin, $staff, 'campaign', $campaign->id, 'contributors.view');
        $this->get(route('staff.home'))->assertOk()->assertDontSee('Assigned celebration');
        $this->get(route('staff.contributors', $campaign->id))->assertNotFound();
    }

    public function test_restricted_staff_cannot_use_legacy_routes_or_admin_grants(): void
    {
        config(['restricted_staff.enabled' => true]);
        $staff = $this->user(ScopedFeaturePermissionService::ROLE);
        $this->actingAs($staff)->get('/invitees/sample-excel')->assertForbidden();
        $this->get('/admin/restricted-staff')->assertForbidden();
        $this->post('/livewire/update', [])->assertForbidden();
    }

    public function test_only_super_admin_can_provision_and_grant_supported_permissions(): void
    {
        config(['restricted_staff.enabled' => true]);
        $admin = $this->user(User::ROLE_SUPER_ADMIN);
        $manager = $this->user(User::ROLE_EVENT_ADMIN);
        $campaign = $this->campaign($admin, 'Campaign test');
        $this->actingAs($manager)->get(route('staff.admin.index'))->assertForbidden();
        $this->actingAs($admin)->get(route('staff.admin.index'))->assertOk();
        $this->post(route('staff.admin.create'), [
            'name' => 'New staff', 'email' => 'restricted@example.test', 'password' => 'Strong-test-password',
            'password_confirmation' => 'Strong-test-password',
        ])->assertRedirect();
        $staff = User::query()->where('email', 'restricted@example.test')->firstOrFail();
        $this->assertSame(ScopedFeaturePermissionService::ROLE, $staff->role);
        $this->assertDatabaseMissing('user_campaign_permissions', ['user_id' => $staff->id]);
        $this->post(route('staff.admin.grant', $staff->id), [
            'scope' => 'campaign', 'scope_id' => $campaign->id, 'permission' => 'payments.record',
        ])->assertUnprocessable();
        $this->post(route('staff.admin.grant', $staff->id), [
            'scope' => 'campaign', 'scope_id' => $campaign->id, 'permission' => 'campaigns.view',
        ])->assertRedirect();
        $this->actingAs($staff)->get(route('staff.campaign', $campaign->id))->assertOk()->assertSee('Campaign test');
    }

    public function test_flag_and_inactive_accounts_fail_closed(): void
    {
        $staff = $this->user(ScopedFeaturePermissionService::ROLE);
        config(['restricted_staff.enabled' => false]);
        $this->actingAs($staff)->get(route('staff.home'))->assertForbidden();
        config(['restricted_staff.enabled' => true]);
        DB::table('users')->where('id', $staff->id)->update(['is_active' => false]);
        $this->actingAs($staff->fresh())->get(route('staff.home'))->assertForbidden();
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function campaign(User $owner, string $name): ContributionCampaign
    {
        return ContributionCampaign::create([
            'created_by' => $owner->id, 'name' => $name,
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE,
        ]);
    }
}
