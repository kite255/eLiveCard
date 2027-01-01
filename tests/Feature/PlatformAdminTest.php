<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\DelegatedUserAdministration;
use App\Services\EventCardBilling;
use App\Services\ScopedFeaturePermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlatformAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_has_no_default_permissions_and_only_sees_assigned_order_information(): void
    {
        config(['restricted_staff.enabled' => true]);
        $super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($super)->post(route('staff.delegation.create'), [
            'name' => 'Normal Admin', 'email' => 'normal@example.test', 'password' => 'test-password-123',
            'password_confirmation' => 'test-password-123', 'role' => DelegatedUserAdministration::ADMIN_ROLE,
        ])->assertRedirect();
        $admin = User::whereEmail('normal@example.test')->firstOrFail();
        $this->assertSame(DelegatedUserAdministration::ADMIN_ROLE, $admin->role);
        $event = Event::create(['user_id' => $super->id, 'title' => 'Assigned wedding', 'status' => 'draft']);
        $other = Event::create(['user_id' => $super->id, 'title' => 'Private wedding', 'status' => 'draft']);
        app(EventCardBilling::class)->saveOrder($super, $event, ['quantity' => 300, 'pricing_mode' => 'per_card', 'unit_price' => 500]);
        $permissions = app(ScopedFeaturePermissionService::class);

        auth()->logout();
        $this->post(route('staff.authenticate'), ['email' => $admin->email, 'password' => 'test-password-123'])->assertRedirect(route('staff.home'));
        $this->get(route('staff.home'))->assertOk()->assertDontSee('Assigned wedding')->assertDontSee('Manage staff');
        $this->get(route('staff.admin.index'))->assertForbidden();
        $this->get(route('staff.delegation.index'))->assertForbidden();
        $this->get('/invitees/sample-excel')->assertForbidden();
        $this->post('/livewire/update', [])->assertForbidden();

        $permissions->grant($super, $admin, 'event', $event->id, 'billing.quantity.view');
        $this->get(route('staff.home'))->assertSee('Card order quantity')->assertDontSee('Card order pricing')->assertDontSee('Private wedding');
        $this->get(route('staff.billing.quantity', $event->id))->assertOk()->assertSee('300')->assertDontSee('150,000')->assertDontSee('Unit price');
        $this->get(route('staff.billing.quantity', $other->id))->assertNotFound();
        $this->get(route('staff.billing.pricing', $event->id))->assertNotFound();
        $this->get(route('staff.billing', $event->id))->assertNotFound();
        $this->get(route('staff.billing.history', $event->id))->assertNotFound();
        $this->post(route('staff.billing.record', $event->id), [])->assertNotFound();

        $permissions->grant($super, $admin, 'event', $event->id, 'billing.pricing.view');
        $this->get(route('staff.billing.pricing', $event->id))->assertOk()->assertSee('Unit price')->assertSee('500')->assertDontSee('Received')->assertDontSee('150,000');
        $this->get(route('staff.billing', $event->id))->assertNotFound();
        $permissions->revoke($super, $admin, 'event', $event->id, 'billing.pricing.view');
        $this->get(route('staff.billing.pricing', $event->id))->assertNotFound();
    }

    public function test_staff_management_and_delegation_are_independent_and_revocable(): void
    {
        config(['restricted_staff.enabled' => true]);
        $super = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $admin = User::factory()->create(['role' => DelegatedUserAdministration::ADMIN_ROLE, 'is_active' => true]);
        $peer = User::factory()->create(['role' => DelegatedUserAdministration::ADMIN_ROLE, 'is_active' => true]);
        $event = Event::create(['user_id' => $super->id, 'title' => 'Wedding', 'status' => 'draft']);
        $other = Event::create(['user_id' => $super->id, 'title' => 'Other wedding', 'status' => 'draft']);
        $service = app(DelegatedUserAdministration::class);
        $permissions = app(ScopedFeaturePermissionService::class);
        $service->setCeiling($super, $admin, 'event', $event->id, 'events.view', true);
        $this->actingAs($admin)->get(route('staff.admin.index'))->assertForbidden();

        $this->actingAs($super)->post(route('staff.delegation.management', $admin->id), ['enabled' => true])->assertRedirect();
        $this->actingAs($admin)->get(route('staff.home'))->assertSee('Manage staff')->assertDontSee('Wedding');
        $this->get(route('staff.event', $event->id))->assertNotFound();
        $this->get(route('staff.admin.index'))->assertOk();
        $this->post(route('staff.admin.create'), [
            'name' => 'Staff', 'email' => 'managed-normal@example.test', 'password' => 'test-password-123',
            'password_confirmation' => 'test-password-123', 'role' => DelegatedUserAdministration::ADMIN_ROLE,
        ])->assertRedirect();
        $staff = User::whereEmail('managed-normal@example.test')->firstOrFail();
        $this->assertSame(ScopedFeaturePermissionService::ROLE, $staff->role);
        $grant = ['scope' => 'event', 'scope_id' => $event->id, 'permission' => 'events.view'];
        $this->post(route('staff.admin.grant', $staff->id), $grant)->assertRedirect();
        $this->post(route('staff.admin.grant', $staff->id), array_replace($grant, ['scope_id' => $other->id]))->assertForbidden();
        $this->post(route('staff.admin.grant', $staff->id), array_replace($grant, ['permission' => 'billing.view']))->assertForbidden();
        $this->get(route('staff.admin.edit', $peer->id))->assertNotFound();
        $this->post(route('staff.delegation.management', $peer->id), ['enabled' => true])->assertForbidden();
        $this->assertTrue($permissions->allows($staff, 'event', $event->id, 'events.view'));
        $permissions->grant($super, $admin, 'event', $event->id, 'events.view');
        $service->setManagement($super, $admin, false);
        $this->get(route('staff.admin.index'))->assertForbidden();
        $this->get(route('staff.home'))->assertDontSee('Manage staff')->assertSee('Wedding');
        $this->get(route('staff.event', $event->id))->assertOk();
        $service->setCeiling($super, $admin, 'event', $event->id, 'events.view', false);
        $this->assertFalse($permissions->allows($staff, 'event', $event->id, 'events.view'));
    }
}
