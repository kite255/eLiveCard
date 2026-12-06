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
}
