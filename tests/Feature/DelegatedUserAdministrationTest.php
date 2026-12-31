<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\DelegatedUserAdministration;
use App\Services\ScopedFeaturePermissionService;
use App\Support\StaffPermissionProfiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DelegatedUserAdministrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_delegated_admin_creates_staff_and_grants_only_authorized_features_for_authorized_event(): void
    {
        config(['restricted_staff.enabled' => true]);
        $super = $this->user(User::ROLE_SUPER_ADMIN);
        $admin = $this->user(DelegatedUserAdministration::ROLE);
        $event = $this->event($super, 'Delegated Wedding');
        $other = $this->event($super, 'Unrelated Wedding');
        $unmanaged = $this->user(ScopedFeaturePermissionService::ROLE);
        $delegation = app(DelegatedUserAdministration::class);
        $delegation->setCeiling($super, $admin, 'event', $event->id, 'events.view', true);

        $this->actingAs($admin)->get(route('staff.admin.index'))->assertOk();
        $this->get(route('staff.delegation.index'))->assertForbidden();
        $this->get('/invitees/sample-excel')->assertForbidden();
        $this->post('/livewire/update', [])->assertForbidden();

        $this->post(route('staff.admin.create'), [
            'name' => 'Managed staff', 'email' => 'managed@example.test', 'password' => 'A-strong-test-password',
            'password_confirmation' => 'A-strong-test-password', 'role' => User::ROLE_SUPER_ADMIN,
        ])->assertRedirect();
        $staff = User::whereEmail('managed@example.test')->firstOrFail();
        $this->assertSame(ScopedFeaturePermissionService::ROLE, $staff->role);
        $this->get(route('staff.admin.edit', $staff->id))->assertOk()->assertSee('Delegated Wedding')->assertDontSee('Unrelated Wedding');
        $this->get(route('staff.admin.edit', $unmanaged->id))->assertNotFound();

        $grant = ['scope' => 'event', 'scope_id' => $event->id, 'permission' => 'events.view'];
        $this->post(route('staff.admin.grant', $staff->id), $grant)->assertRedirect();
        $this->post(route('staff.admin.grant', $staff->id), array_replace($grant, ['permission' => 'billing.view']))->assertForbidden();
        $this->post(route('staff.admin.grant', $staff->id), array_replace($grant, ['scope_id' => $other->id]))->assertForbidden();
        $this->post(route('staff.admin.grant', $super->id), $grant)->assertNotFound();
        $this->assertTrue(app(ScopedFeaturePermissionService::class)->allows($staff, 'event', $event->id, 'events.view'));

        $delegation->setCeiling($super, $admin, 'event', $event->id, 'events.view', false);
        $this->assertFalse(app(ScopedFeaturePermissionService::class)->allows($staff, 'event', $event->id, 'events.view'));
        $this->post(route('staff.admin.grant', $staff->id), $grant)->assertForbidden();
    }

    public function test_super_admin_deactivation_cannot_be_overridden_by_delegate(): void
    {
        config(['restricted_staff.enabled' => true]);
        $super = $this->user(User::ROLE_SUPER_ADMIN);
        $admin = $this->user(DelegatedUserAdministration::ROLE);
        $service = app(DelegatedUserAdministration::class);
        $staff = $service->createStaff($admin, ['name' => 'Staff', 'email' => 'staff2@example.test', 'password' => 'test-password']);
        $service->status($super, $staff, false);
        $service->status($admin, $staff, false);
        $this->actingAs($admin)->post(route('staff.admin.status', $staff->id), ['is_active' => true])->assertForbidden();
        $this->assertFalse($staff->fresh()->is_active);
    }

    public function test_event_manager_profile_is_additive_scoped_and_excludes_finance(): void
    {
        config(['restricted_staff.enabled' => true]);
        $super = $this->user(User::ROLE_SUPER_ADMIN);
        $staff = $this->user(ScopedFeaturePermissionService::ROLE);
        $event = $this->event($super, 'Managed Wedding');
        $other = $this->event($super, 'Other Wedding');
        $permissions = app(ScopedFeaturePermissionService::class);
        app(StaffPermissionProfiles::class)->apply($super, $staff, 'event_manager', $event->id);
        foreach (['events.view', 'invitees.view', 'rsvp.view', 'reports.view'] as $key) {
            $this->assertTrue($permissions->allows($staff, 'event', $event->id, $key));
            $this->assertFalse($permissions->allows($staff, 'event', $other->id, $key));
        }
        $this->assertFalse($permissions->allows($staff, 'event', $event->id, 'billing.view'));
        $permissions->revoke($super, $staff, 'event', $event->id, 'reports.view');
        $this->actingAs($staff)->get(route('staff.home'))->assertOk()->assertSee('RSVP responses')->assertDontSee('Event report');
        $this->get(route('staff.rsvp', $event->id))->assertOk();
        $this->get(route('staff.report', $event->id))->assertNotFound();
        $this->get(route('staff.rsvp', $other->id))->assertNotFound();
    }

    public function test_user_administrator_cannot_change_super_admin_issued_grants(): void
    {
        config(['restricted_staff.enabled' => true]);
        $super = $this->user(User::ROLE_SUPER_ADMIN);
        $admin = $this->user(DelegatedUserAdministration::ROLE);
        $event = $this->event($super, 'Wedding');
        $delegation = app(DelegatedUserAdministration::class);
        $staff = $delegation->createStaff($admin, ['name' => 'Staff', 'email' => 'staff3@example.test', 'password' => 'test-password']);
        $delegation->setCeiling($super, $admin, 'event', $event->id, 'events.view', true);
        $permissions = app(ScopedFeaturePermissionService::class);
        $permissions->grant($super, $staff, 'event', $event->id, 'events.view');

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $permissions->revoke($admin, $staff, 'event', $event->id, 'events.view');
    }

    public function test_user_administrator_can_sign_in_only_to_delegated_workspace(): void
    {
        config(['restricted_staff.enabled' => true]);
        $admin = User::factory()->create(['role' => DelegatedUserAdministration::ROLE, 'is_active' => true, 'password' => 'test-password-123']);
        $this->post(route('staff.authenticate'), ['email' => $admin->email, 'password' => 'test-password-123'])
            ->assertRedirect(route('staff.admin.index'));
        $this->get(route('staff.admin.index'))->assertOk();
        $this->get(route('staff.home'))->assertForbidden();
        $this->post(route('staff.logout'))->assertRedirect(route('staff.login'));
        $this->assertGuest();
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function event(User $owner, string $title): Event
    {
        return Event::create(['user_id' => $owner->id, 'title' => $title, 'status' => 'draft']);
    }
}
