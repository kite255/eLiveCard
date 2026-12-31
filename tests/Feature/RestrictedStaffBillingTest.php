<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\EventCardBilling;
use App\Services\ScopedFeaturePermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class RestrictedStaffBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_billing_summary_payment_recording_and_history_are_independent_and_scoped(): void
    {
        config(['restricted_staff.enabled' => true]);
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $staff = User::factory()->create(['role' => ScopedFeaturePermissionService::ROLE, 'is_active' => true]);
        $event = Event::create(['user_id' => $admin->id, 'title' => 'Assigned wedding', 'status' => 'draft']);
        $other = Event::create(['user_id' => $admin->id, 'title' => 'Other wedding', 'status' => 'draft']);
        $billing = app(EventCardBilling::class);
        $order = $billing->saveOrder($admin, $event, ['quantity' => 300, 'pricing_mode' => 'per_card', 'unit_price' => 500]);
        $otherOrder = $billing->saveOrder($admin, $other, ['quantity' => 100, 'pricing_mode' => 'per_card', 'unit_price' => 500]);
        $permissions = app(ScopedFeaturePermissionService::class);

        $this->actingAs($staff)->get(route('staff.home'))->assertOk()->assertDontSee('Assigned wedding');
        $this->get(route('staff.billing', $event->id))->assertNotFound();
        $this->get(route('staff.billing.payment', $event->id))->assertNotFound();
        $this->get(route('staff.billing.history', $event->id))->assertNotFound();

        $permissions->grant($admin, $staff, 'event', $event->id, 'billing.view');
        $this->get(route('staff.home'))->assertSee('Card order &amp; billing', false)
            ->assertDontSee('Record client payment')->assertDontSee('Client payment history')->assertDontSee('Other wedding');
        $this->get(route('staff.billing', $event->id))->assertOk()->assertSee('150,000');
        $this->get(route('staff.billing', $other->id))->assertNotFound();
        $this->post(route('staff.billing.record', $event->id), [])->assertNotFound();

        $permissions->revoke($admin, $staff, 'event', $event->id, 'billing.view');
        $permissions->grant($admin, $staff, 'event', $event->id, 'billing.payments.record');
        $this->get(route('staff.home'))->assertSee('Record client payment')->assertDontSee('Card order &amp; billing', false);
        $this->get(route('staff.billing.payment', $event->id))->assertOk()
            ->assertDontSee('150,000')->assertDontSee('Outstanding balance');
        $this->get(route('staff.billing', $event->id))->assertNotFound();
        $payload = ['amount' => 60000, 'method' => 'cash', 'payment_date' => today()->toDateString(), 'request_key' => (string) Str::uuid()];
        $this->post(route('staff.billing.record', $other->id), $payload)->assertNotFound();
        $this->post(route('staff.billing.record', $event->id), $payload)->assertRedirect(route('staff.home'));
        $this->post(route('staff.billing.record', $event->id), $payload)->assertRedirect(route('staff.home'));
        $this->assertSame(60000, $order->received());
        $this->assertSame(0, $otherOrder->received());
        $this->assertDatabaseHas('event_card_payments', ['event_card_order_id' => $order->id, 'recorded_by' => $staff->id]);
        $this->get(route('staff.billing.history', $event->id))->assertNotFound();

        $permissions->grant($admin, $staff, 'event', $event->id, 'billing.payments.history');
        $this->get(route('staff.billing.history', $event->id))->assertOk()->assertSee('60,000');
        $permissions->revoke($admin, $staff, 'event', $event->id, 'billing.payments.record');
        $this->post(route('staff.billing.record', $event->id), $payload)->assertNotFound();
        $this->get(route('staff.home'))->assertDontSee('Record client payment');

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $billing->recordPayment($staff, $order, $payload);
    }

    public function test_staff_cannot_create_or_change_order_prices_even_with_payment_grant(): void
    {
        config(['restricted_staff.enabled' => true]);
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $staff = User::factory()->create(['role' => ScopedFeaturePermissionService::ROLE, 'is_active' => true]);
        $event = Event::create(['user_id' => $admin->id, 'title' => 'Wedding', 'status' => 'draft']);
        $billing = app(EventCardBilling::class);
        $billing->saveOrder($admin, $event, ['quantity' => 200, 'pricing_mode' => 'per_card', 'unit_price' => 500]);
        app(ScopedFeaturePermissionService::class)->grant($admin, $staff, 'event', $event->id, 'billing.payments.record');
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $billing->saveOrder($staff, $event, ['quantity' => 1, 'pricing_mode' => 'per_card', 'unit_price' => 1]);
    }
}
