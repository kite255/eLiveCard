<?php

namespace Tests\Feature;

use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\User;
use App\Services\InviteeTableSearch;
use App\Support\InviteeFormAuthorization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class InviteeWorkspaceHardeningTest extends TestCase
{
    use RefreshDatabase;

    private function event(User $owner, string $title): Event
    {
        return Event::query()->create(['user_id' => $owner->id, 'title' => $title,
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE]);
    }

    public function test_cross_event_card_type_and_unauthorized_event_are_rejected(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN, 'is_active' => true]);
        $other = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN, 'is_active' => true]);
        $mine = $this->event($owner, 'My event');
        $theirs = $this->event($other, 'Other event');
        $card = CardType::query()->create(['event_id' => $theirs->id, 'name' => 'Single', 'allowed_people' => 1]);
        try {
            InviteeFormAuthorization::validate($owner, ['event_id' => $theirs->id, 'card_type_id' => $card->id]);
            $this->fail('Unauthorized event was accepted.');
        } catch (HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
        $this->expectException(ValidationException::class);
        InviteeFormAuthorization::validate($owner, ['event_id' => $mine->id, 'card_type_id' => $card->id]);
    }

    public function test_search_preserves_event_scope_and_handles_literal_wildcards(): void
    {
        $owner = User::factory()->create();
        $mine = $this->event($owner, 'One');
        $other = $this->event($owner, 'Two');
        foreach ([$mine, $other] as $event) {
            $card = CardType::query()->create(['event_id' => $event->id, 'name' => 'Single', 'allowed_people' => 1]);
            Invitee::query()->create(['event_id' => $event->id, 'card_type_id' => $card->id,
                'name' => 'Guest Example', 'phone' => '255754123456', 'card_status' => Invitee::CARD_STATUS_ACTIVE]);
        }
        $search = app(InviteeTableSearch::class);
        $this->assertSame(1, $search->apply(Invitee::query()->where('event_id', $mine->id), '0754123456')->count());
        $this->assertSame(0, $search->apply(Invitee::query()->where('event_id', $mine->id), '%')->count());
    }

    public function test_statistics_keep_cardholder_counts_separate_from_guest_counts(): void
    {
        $owner = User::factory()->create();
        $event = $this->event($owner, 'Statistics event');
        $other = $this->event($owner, 'Excluded event');
        $card = CardType::query()->create(['event_id' => $event->id, 'name' => 'Family', 'allowed_people' => 4]);
        $otherCard = CardType::query()->create(['event_id' => $other->id, 'name' => 'Single', 'allowed_people' => 1]);
        foreach ([
            ['name' => 'Attending guest', 'rsvp_status' => Invitee::RSVP_ATTENDING, 'confirmed_guests' => 3, 'checked_in_count' => 2],
            ['name' => 'Pending guest', 'rsvp_status' => Invitee::RSVP_PENDING, 'confirmed_guests' => 0, 'checked_in_count' => 0],
            ['name' => 'Maybe guest', 'rsvp_status' => Invitee::RSVP_MAYBE, 'confirmed_guests' => 0, 'checked_in_count' => 0],
            ['name' => 'Declined guest', 'rsvp_status' => Invitee::RSVP_NOT_ATTENDING, 'confirmed_guests' => 0, 'checked_in_count' => 0],
        ] as $index => $fields) {
            Invitee::query()->create($fields + [
                'event_id' => $event->id, 'card_type_id' => $card->id,
                'phone' => '25575412345'.$index, 'allowed_guests' => 4,
                'card_status' => Invitee::CARD_STATUS_ACTIVE,
            ]);
        }
        Invitee::query()->create(['event_id' => $other->id, 'card_type_id' => $otherCard->id,
            'name' => 'Excluded guest', 'phone' => '255754123459', 'card_status' => Invitee::CARD_STATUS_ACTIVE]);

        $stats = app(\App\Services\InviteeWorkspaceStatistics::class)->summarize(
            Invitee::query()->where('event_id', $event->id)
        );
        $this->assertSame(4, $stats['invitees']);
        $this->assertSame(1, $stats['attending']);
        $this->assertSame(1, $stats['pending']);
        $this->assertSame(1, $stats['maybe']);
        $this->assertSame(1, $stats['declined']);
        $this->assertSame(3, $stats['confirmed_guests']);
        $this->assertSame(1, $stats['checked_in_invitees']);
        $this->assertSame(2, $stats['checked_in_guests']);
    }

    public function test_delivery_display_does_not_invent_delivery_evidence_or_share_timestamps(): void
    {
        $invitee = new Invitee();
        $invitee->forceFill(['report_whatsapp_status' => 'not_sent']);
        $channels = \App\Support\InviteeDeliveryPresentation::channels($invitee, [
            'label' => 'Unverified', 'color' => 'gray', 'status_time' => null,
        ]);
        $this->assertSame('', $channels[0]['label']);
        $this->assertSame('', $channels[1]['label']);

        $invitee->forceFill(['report_whatsapp_status' => 'read', 'report_whatsapp_status_at' => '2026-12-06T06:30:00Z']);
        $channels = \App\Support\InviteeDeliveryPresentation::channels($invitee, [
            'label' => 'Submitted', 'color' => 'info', 'status_time' => '06 Dec 2026, 09:15',
        ]);
        $this->assertSame('Submitted', $channels[0]['label']);
        $this->assertSame('06 Dec 2026, 09:15', $channels[0]['time']);
        $this->assertSame('Read', $channels[1]['label']);
        $this->assertSame('06 Dec 2026, 09:30', $channels[1]['time']);
    }

}
