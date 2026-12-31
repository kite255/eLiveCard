<?php

namespace Tests\Feature;

use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\User;
use App\Services\RestrictedEventOperations;
use App\Services\ScopedFeaturePermissionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RestrictedEventOperationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_event_edit_is_independent_scoped_audited_and_cannot_change_protected_fields(): void
    {
        config(['restricted_staff.enabled' => true]);
        [$admin, $staff, $event, $other] = $this->fixtures();
        $grants = app(ScopedFeaturePermissionService::class);
        $this->actingAs($staff);
        $this->get(route('staff.event.edit', $event->id))->assertNotFound();
        $grants->grant($admin, $staff, 'event', $event->id, 'events.edit');
        $this->get(route('staff.home'))->assertOk()->assertSee('Edit event details')
            ->assertDontSee('href="'.route('staff.event', $event->id).'"', false)->assertDontSee($other->title);
        $this->get(route('staff.event.edit', $event->id))->assertOk()->assertDontSee('Order amount');
        $this->post(route('staff.event.update', $other->id), ['title' => 'Unauthorized'])->assertNotFound();
        $this->post(route('staff.event.update', $event->id), [
            'title' => 'Revised wedding', 'venue_name' => 'New venue', 'user_id' => $staff->id,
            'status' => 'cancelled', 'event_date' => '2030-01-01',
        ])->assertRedirect(route('staff.home'));
        $event->refresh();
        $this->assertSame('Revised wedding', $event->title);
        $this->assertSame($admin->id, $event->user_id);
        $this->assertSame('draft', $event->status);
        $this->assertNull($event->event_date);
        $this->assertDatabaseHas('audit_logs', ['event_id' => $event->id, 'user_id' => $staff->id, 'action' => 'event.updated']);
        $grants->revoke($admin, $staff, 'event', $event->id, 'events.edit');
        $this->post(route('staff.event.update', $event->id), ['title' => 'Revoked edit'])->assertNotFound();
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(RestrictedEventOperations::class)->updateEvent($staff, $event->id, ['title' => 'Bypass']);
    }

    public function test_add_and_edit_invitees_are_separate_and_cannot_cross_events_or_change_guest_limit(): void
    {
        config(['restricted_staff.enabled' => true]);
        Storage::fake('public');
        [$admin, $staff, $event, $other] = $this->fixtures();
        $card = CardType::create(['event_id' => $event->id, 'name' => 'Double', 'allowed_people' => 2, 'is_active' => true]);
        $otherCard = CardType::create(['event_id' => $other->id, 'name' => 'Other type', 'allowed_people' => 10, 'is_active' => true]);
        $otherInvitee = Invitee::create(['event_id' => $other->id, 'card_type_id' => $otherCard->id, 'name' => 'Private invitee', 'phone' => '255754123456']);
        $grants = app(ScopedFeaturePermissionService::class);
        $grants->grant($admin, $staff, 'event', $event->id, 'invitees.create');

        $this->actingAs($staff)->get(route('staff.invitees.create', $event->id))->assertOk()
            ->assertSee('Double')->assertDontSee('Other type');
        $this->get(route('staff.invitees.edit-list', $event->id))->assertNotFound();
        $this->get(route('staff.invitees', $event->id))->assertNotFound();

        $payload = ['name' => 'Test guest', 'phone' => '0712345678', 'card_type_id' => $card->id];
        $this->post(route('staff.invitees.store', $event->id), array_replace($payload, ['card_type_id' => $otherCard->id]))->assertSessionHasErrors('card_type_id');
        $this->post(route('staff.invitees.store', $other->id), $payload)->assertNotFound();
        $this->post(route('staff.invitees.store', $event->id), $payload + ['event_id' => $other->id, 'allowed_guests' => 99])->assertRedirect(route('staff.home'));
        $invitee = Invitee::query()->where('event_id', $event->id)->where('name', 'Test guest')->firstOrFail();
        $this->assertSame('255712345678', $invitee->phone);
        $this->assertSame(2, $invitee->final_allowed_guests);
        $this->assertNotNull($invitee->qr_token_hash);
        $token = $invitee->qr_token_hash;
        $this->post(route('staff.invitees.store', $event->id), $payload)->assertSessionHasErrors('name');

        $grants->grant($admin, $staff, 'event', $event->id, 'invitees.edit');
        $this->get(route('staff.invitees.edit-list', $event->id))->assertOk()
            ->assertSee('Test guest')->assertDontSee('Private invitee');
        $this->get(route('staff.invitees.edit', [$event->id, $otherInvitee->id]))->assertNotFound();
        $this->post(route('staff.invitees.update', [$event->id, $invitee->id]), [
            'name' => 'Updated guest', 'phone' => '0754123456', 'card_type_id' => $otherCard->id,
            'event_id' => $other->id, 'allowed_guests' => 99, 'rsvp_status' => 'attending',
        ])->assertRedirect(route('staff.invitees.edit-list', $event->id));
        $invitee->refresh();
        $this->assertSame('Updated guest', $invitee->name);
        $this->assertSame('255754123456', $invitee->phone);
        $this->assertSame($event->id, $invitee->event_id);
        $this->assertSame($card->id, $invitee->card_type_id);
        $this->assertSame(2, $invitee->final_allowed_guests);
        $this->assertSame('pending', $invitee->rsvp_status);
        $this->assertSame($token, $invitee->qr_token_hash);
        $this->assertDatabaseHas('audit_logs', ['event_id' => $event->id, 'user_id' => $staff->id, 'action' => 'invitee.updated']);
        $grants->revoke($admin, $staff, 'event', $event->id, 'invitees.edit');
        $this->get(route('staff.invitees.edit', [$event->id, $invitee->id]))->assertNotFound();
    }

    private function fixtures(): array
    {
        $admin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $staff = User::factory()->create(['role' => ScopedFeaturePermissionService::ROLE, 'is_active' => true]);
        $event = Event::create(['user_id' => $admin->id, 'title' => 'Assigned wedding', 'status' => 'draft']);
        $other = Event::create(['user_id' => $admin->id, 'title' => 'Other wedding', 'status' => 'draft']);

        return [$admin, $staff, $event, $other];
    }
}
