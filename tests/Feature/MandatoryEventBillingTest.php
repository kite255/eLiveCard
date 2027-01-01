<?php

namespace Tests\Feature;

use App\Filament\Resources\EventResource;
use App\Filament\Resources\EventResource\Pages\CreateEvent;
use App\Models\Event;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class MandatoryEventBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_super_admin_sees_required_order_fields_and_event_manager_cannot_create(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $this->assertTrue(EventResource::canCreate());
        $this->get('/admin/events/create')->assertOk()->assertSee('Cards ordered')->assertDontSee('Record a card order');

        $manager = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN, 'is_active' => true]);
        $this->actingAs($manager);
        $this->assertFalse(EventResource::canCreate());
        $this->get('/admin/events/create')->assertForbidden();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        $this->createThroughHandler($this->data($manager) + ['billing_quantity' => 1, 'billing_pricing_mode' => 'per_card', 'billing_unit_price' => 0]);
    }

    public function test_missing_order_is_rejected_even_with_old_disabled_flag(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        try {
            $this->createThroughHandler($this->data($admin) + ['billing_enabled' => false]);
            $this->fail('Missing billing must be rejected');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('data.billing_quantity', $exception->errors());
        }
        $this->assertDatabaseCount('events', 0);
        $this->assertDatabaseCount('event_card_orders', 0);
    }

    public function test_event_and_order_and_optional_payment_are_created_together(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        $event = $this->createThroughHandler($this->data($admin) + [
            'billing_enabled' => false, 'billing_quantity' => 300, 'billing_pricing_mode' => 'per_card',
            'billing_unit_price' => 500, 'billing_discount' => 10000,
            'billing_initial_amount' => 100000, 'billing_initial_method' => 'cash',
            'billing_initial_date' => today()->toDateString(),
        ]);
        $this->assertDatabaseHas('event_card_orders', ['event_id' => $event->id, 'quantity' => 300, 'agreed_amount' => 140000]);
        $this->assertDatabaseHas('event_card_payments', ['amount' => 100000, 'recorded_by' => $admin->id]);

        $free = $this->createThroughHandler(array_replace($this->data($admin), ['title' => 'Complimentary order']) + [
            'billing_quantity' => 100, 'billing_pricing_mode' => 'package', 'billing_package_price' => 0,
        ]);
        $this->assertDatabaseHas('event_card_orders', ['event_id' => $free->id, 'agreed_amount' => 0]);
        $this->assertDatabaseCount('event_card_payments', 1);
    }

    public function test_invalid_initial_payment_rolls_back_event_and_order(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin);
        try {
            $this->createThroughHandler($this->data($admin) + [
                'billing_quantity' => 100, 'billing_pricing_mode' => 'per_card', 'billing_unit_price' => 500,
                'billing_initial_amount' => 10000, 'billing_initial_method' => 'invalid',
                'billing_initial_date' => today()->toDateString(),
            ]);
            $this->fail('Invalid payment must be rejected');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('method', $exception->errors());
        }
        $this->assertDatabaseCount('events', 0);
        $this->assertDatabaseCount('event_card_orders', 0);
        $this->assertDatabaseCount('event_card_payments', 0);
    }

    private function admin(): User
    {
        return User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
    }

    private function data(User $owner): array
    {
        return ['user_id' => $owner->id, 'title' => 'Mandatory billing wedding', 'status' => Event::STATUS_DRAFT, 'event_type' => Event::TYPE_WEDDING];
    }

    private function createThroughHandler(array $data): Event
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = new class extends CreateEvent {
            public function persist(array $data): Event
            {
                return $this->handleRecordCreation($data);
            }
        };

        return $page->persist($data);
    }
}
