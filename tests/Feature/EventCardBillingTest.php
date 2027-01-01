<?php

namespace Tests\Feature;

use App\Filament\Resources\EventCardOrderResource;
use App\Models\Event;
use App\Models\User;
use App\Services\EventCardBilling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EventCardBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_order_and_payments_are_independent_of_card_delivery(): void
    {
        $admin = $this->admin();
        $event = $this->event($admin);
        $billing = app(EventCardBilling::class);
        $order = $billing->saveOrder($admin, $event, [
            'quantity' => 300, 'pricing_mode' => 'per_card', 'unit_price' => 500, 'discount' => 10000,
        ], true);

        $this->assertSame(140000, $order->agreed_amount);
        $this->assertSame('Unpaid', $order->paymentStatus());
        $data = ['amount' => 100000, 'method' => 'cash', 'payment_date' => today()->toDateString(), 'request_key' => (string) Str::uuid()];
        $first = $billing->recordPayment($admin, $order, $data);
        $this->assertSame($first->id, $billing->recordPayment($admin, $order, $data)->id);
        $this->assertSame(100000, $order->received());
        $this->assertSame(40000, $order->balance());
        $this->assertSame('Partially paid', $order->paymentStatus());

        $billing->recordPayment($admin, $order, array_merge($data, ['amount' => 50000, 'request_key' => (string) Str::uuid()]));
        $this->assertSame(150000, $order->received());
        $this->assertSame(0, $order->balance());
        $this->assertSame('Overpaid', $order->paymentStatus());
        $this->assertDatabaseCount('event_card_payments', 2);
        $this->assertNotNull($event->scheduledSmsDeletionBlockReason());
    }

    public function test_package_order_and_revision_are_audited(): void
    {
        $admin = $this->admin();
        $event = $this->event($admin);
        $billing = app(EventCardBilling::class);
        $order = $billing->saveOrder($admin, $event, ['quantity' => 300, 'pricing_mode' => 'package', 'package_price' => 100000]);
        $order = $billing->saveOrder($admin, $event, ['quantity' => 350, 'pricing_mode' => 'package', 'package_price' => 120000]);
        $this->assertSame(350, $order->quantity);
        $this->assertSame(120000, $order->agreed_amount);
        $this->assertDatabaseCount('event_card_orders', 1);
        $this->assertDatabaseCount('event_card_order_changes', 2);
    }

    public function test_invalid_discount_is_rejected(): void
    {
        $this->expectException(ValidationException::class);
        EventCardBilling::amounts(['quantity' => 10, 'pricing_mode' => 'per_card', 'unit_price' => 100, 'discount' => 1001]);
    }

    public function test_event_manager_cannot_view_or_create_billing_even_for_owned_event(): void
    {
        $manager = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN, 'is_active' => true]);
        $event = $this->event($manager);
        $this->actingAs($manager);
        $this->assertFalse(EventCardOrderResource::canViewAny());
        $this->assertFalse(EventCardOrderResource::getEloquentQuery()->exists());
        $this->get('/admin/event-card-orders')->assertForbidden();

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(EventCardBilling::class)->saveOrder($manager, $event, ['quantity' => 10, 'pricing_mode' => 'per_card', 'unit_price' => 100]);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
    }

    private function event(User $owner): Event
    {
        return Event::create(['user_id' => $owner->id, 'title' => 'Wedding Order', 'status' => 'draft']);
    }
}
