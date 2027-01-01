<?php

namespace Tests\Feature;

use App\Filament\Resources\EventResource\Pages\EditEvent;
use App\Models\Event;
use App\Models\User;
use App\Services\EventCardBilling;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InlineEventBillingTest extends TestCase
{
    use RefreshDatabase;

    public function test_billing_is_visible_inline_only_to_super_admin(): void
    {
        $super = $this->user(User::ROLE_SUPER_ADMIN);
        $manager = $this->user(User::ROLE_EVENT_ADMIN);
        $event = $this->event($manager);
        app(EventCardBilling::class)->saveOrder($super, $event, ['quantity' => 300, 'pricing_mode' => 'per_card', 'unit_price' => 500]);
        $this->actingAs($super)->get('/admin/events/'.$event->id.'/edit')->assertOk()
            ->assertSee('Cards ordered')->assertSee('Saved payment summary')->assertSee('Record payment')
            ->assertSee('150,000')->assertDontSee('Initial client payment (optional)');
        $this->actingAs($manager)->get('/admin/events/'.$event->id.'/edit')->assertOk()
            ->assertDontSee('Cards ordered')->assertDontSee('Saved payment summary')->assertDontSee('150,000')
            ->assertDontSee('Record payment');
        $this->assertArrayNotHasKey('billing_quantity', $this->page($event)->hydrateBilling());
    }

    public function test_edit_hydrates_existing_order_and_updates_it_without_replacing_payments(): void
    {
        $super = $this->user(User::ROLE_SUPER_ADMIN);
        $event = $this->event($super);
        $billing = app(EventCardBilling::class);
        $order = $billing->saveOrder($super, $event, ['quantity' => 300, 'pricing_mode' => 'per_card', 'unit_price' => 500]);
        $billing->recordPayment($super, $order, ['amount' => 100000, 'method' => 'cash', 'payment_date' => today()->toDateString(), 'request_key' => (string) Str::uuid()]);
        $this->actingAs($super);
        $page = $this->page($event);
        $this->assertSame(300, $page->hydrateBilling()['billing_quantity']);
        $this->assertSame(500, $page->hydrateBilling()['billing_unit_price']);
        $page->persist(['title' => 'Updated wedding', 'billing_quantity' => 350, 'billing_pricing_mode' => 'per_card', 'billing_unit_price' => 500]);
        $this->assertSame('Updated wedding', $event->fresh()->title);
        $this->assertSame(175000, $order->fresh()->agreed_amount);
        $this->assertSame(100000, $order->fresh()->received());
        $this->assertDatabaseCount('event_card_orders', 1);
        $this->assertDatabaseCount('event_card_payments', 1);
    }

    public function test_old_event_can_add_order_and_invalid_order_does_not_save_event(): void
    {
        $super = $this->user(User::ROLE_SUPER_ADMIN);
        $event = $this->event($super);
        $this->actingAs($super);
        try {
            $this->page($event)->persist(['title' => 'Invalid updated title']);
            $this->fail('Missing billing should fail');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('data.billing_quantity', $exception->errors());
        }
        $this->assertSame('Inline wedding', $event->fresh()->title);
        $this->assertDatabaseCount('event_card_orders', 0);
        $this->page($event)->persist(['title' => 'Updated wedding', 'billing_quantity' => 100, 'billing_pricing_mode' => 'package', 'billing_package_price' => 0]);
        $this->assertDatabaseHas('event_card_orders', ['event_id' => $event->id, 'agreed_amount' => 0]);
    }

    public function test_manager_can_edit_event_but_cannot_forge_billing_fields(): void
    {
        $super = $this->user(User::ROLE_SUPER_ADMIN);
        $manager = $this->user(User::ROLE_EVENT_ADMIN);
        $event = $this->event($manager);
        $order = app(EventCardBilling::class)->saveOrder($super, $event, ['quantity' => 300, 'pricing_mode' => 'per_card', 'unit_price' => 500]);
        $this->actingAs($manager);
        $this->page($event)->persist(['title' => 'Manager title']);
        $this->assertSame('Manager title', $event->fresh()->title);
        $this->assertSame(150000, $order->fresh()->agreed_amount);

        try {
            $this->page($event)->persist(['title' => 'Forged title', 'billing_quantity' => 1, 'billing_pricing_mode' => 'per_card', 'billing_unit_price' => 0]);
            $this->fail('Forged financial fields should fail');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->assertSame('Manager title', $event->fresh()->title);
        $this->assertSame(150000, $order->fresh()->agreed_amount);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function event(User $owner): Event
    {
        return Event::create(['user_id' => $owner->id, 'title' => 'Inline wedding', 'status' => Event::STATUS_DRAFT, 'event_type' => Event::TYPE_WEDDING]);
    }

    private function page(Event $event): EditEvent
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $page = new class extends EditEvent {
            public function hydrateBilling(): array
            {
                return $this->mutateFormDataBeforeFill([]);
            }

            public function persist(array $data): Event
            {
                return $this->handleRecordUpdate($this->record, $data);
            }
        };
        $page->record = $event;

        return $page;
    }
}
