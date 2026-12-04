<?php

namespace Tests\Feature;

use App\Jobs\SendScheduledEventSmsRecipient;
use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\ScheduledEventSms;
use App\Models\User;
use App\Services\ScheduledEventSmsService;
use App\Services\ScheduledSmsDeliveryEvidence;
use App\Services\ScheduledSmsTestService;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ScheduledEventSmsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scheduled_sms.enabled' => true, 'services.sms.driver' => 'log']);
        Queue::fake();
    }

    private function event(): Event
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        return Event::query()->create([
            'user_id' => $owner->id, 'title' => 'Scheduled SMS regression',
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE,
        ]);
    }

    private function guest(Event $event, string $name, string $phone, string $status = Invitee::CARD_STATUS_ACTIVE): Invitee
    {
        $type = CardType::query()->firstOrCreate(
            ['event_id' => $event->id, 'name' => 'Single'], ['allowed_guests' => 1],
        );
        return Invitee::query()->create([
            'event_id' => $event->id, 'card_type_id' => $type->id,
            'name' => $name, 'phone' => $phone, 'card_status' => $status,
            'rsvp_status' => Invitee::RSVP_PENDING,
        ]);
    }

    private function owner(Event $event): User
    {
        return User::query()->findOrFail($event->user_id);
    }

    private function campaign(Event $event, ?array $ids = null, ?string $key = null): ScheduledEventSms
    {
        return app(ScheduledEventSmsService::class)->create(
            $this->owner($event), $event, $key ?? (string) Str::uuid(),
            'custom_reminder', 'all_active', 'Hello #NAME#',
            now()->addHour(), $ids,
        );
    }

    public function test_snapshot_excludes_other_events_international_and_shared_numbers(): void
    {
        $event = $this->event();
        $valid = $this->guest($event, 'Valid', '0712345678');
        $used = $this->guest($event, 'Used', '0712345679', Invitee::CARD_STATUS_USED);
        $international = $this->guest($event, 'International', '+254700000001');
        $sharedA = $this->guest($event, 'Shared A', '0712345680');
        $sharedB = $this->guest($event, 'Shared B', '+255712345680');
        $foreign = $this->guest($this->event(), 'Other event', '0712345681');
        $ids = [$valid->id, $used->id, $international->id, $sharedA->id, $sharedB->id, $foreign->id];
        $preview = app(ScheduledEventSmsService::class)->preview($this->owner($event), $event, 'custom_reminder', 'all_active', 'Hello #NAME#', $ids);
        $this->assertSame(['recipients' => 2, 'segments' => 2], $preview);
        $schedule = $this->campaign($event, $ids);
        $this->assertEqualsCanonicalizing([$valid->id, $used->id], $schedule->recipients()->pluck('invitee_id')->all());
    }

    public function test_empty_selection_cannot_create_campaign_for_everyone(): void
    {
        $event = $this->event();
        $this->guest($event, 'Valid', '0712345678');
        try {
            $this->campaign($event, []);
            $this->fail('Empty selection was accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('audience', $exception->errors());
        }
        $this->assertDatabaseCount('scheduled_event_sms', 0);
    }

    public function test_replayed_request_keeps_original_campaign(): void
    {
        $event = $this->event();
        $this->guest($event, 'Valid', '0712345678');
        $key = (string) Str::uuid();
        $first = $this->campaign($event, null, $key);
        $second = $this->campaign($event, null, $key);
        $this->assertSame($first->id, $second->id);
        $this->assertDatabaseCount('scheduled_event_sms', 1);
        $this->assertDatabaseCount('scheduled_event_sms_recipients', 1);
    }

    public function test_other_event_owner_cannot_preview_or_create(): void
    {
        $event = $this->event();
        $other = $this->owner($this->event());
        $this->expectException(HttpException::class);
        app(ScheduledEventSmsService::class)->preview($other, $event, 'custom_reminder', 'all_active', 'Hello');
    }

    public function test_cancellation_prevents_due_dispatch(): void
    {
        $event = $this->event();
        $this->guest($event, 'Valid', '0712345678');
        $schedule = $this->campaign($event);
        $service = app(ScheduledEventSmsService::class);
        $service->makeDueNow($this->owner($event), $event, $schedule->id);
        $service->cancel($this->owner($event), $event, $schedule->id);
        $this->artisan('sms:process-scheduled-events')->assertSuccessful();
        Queue::assertNotPushed(SendScheduledEventSmsRecipient::class);
        $this->assertSame('cancelled', $schedule->fresh()->status);
        $this->assertSame('cancelled', $schedule->recipients()->first()->status);
    }

    public function test_feature_flag_prevents_dispatch(): void
    {
        $event = $this->event();
        $this->guest($event, 'Valid', '0712345678');
        $schedule = $this->campaign($event);
        app(ScheduledEventSmsService::class)->makeDueNow($this->owner($event), $event, $schedule->id);
        config(['scheduled_sms.enabled' => false]);
        $this->artisan('sms:process-scheduled-events')->assertSuccessful();
        Queue::assertNotPushed(SendScheduledEventSmsRecipient::class);
        $this->assertSame('scheduled', $schedule->fresh()->status);
    }

    public function test_timezone_round_trip_preserves_instant(): void
    {
        $event = $this->event();
        $this->guest($event, 'Valid', '0712345678');
        $due = Carbon::parse('2027-01-15 09:00:00', 'Africa/Dar_es_Salaam');
        $schedule = app(ScheduledEventSmsService::class)->create(
            $this->owner($event), $event, (string) Str::uuid(),
            'custom_reminder', 'all_active', 'Hello', $due,
        );
        $this->assertSame($due->timestamp, $schedule->fresh()->scheduled_at->timestamp);
        $this->assertSame('06:00', $schedule->fresh()->scheduled_at->utc()->format('H:i'));
    }

    public function test_standard_claims_are_persistent_and_type_specific(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Valid', '0712345678');
        $claims = app(ScheduledSmsDeliveryEvidence::class);
        $this->assertTrue($claims->claim($guest, 'rsvp_pending_reminder'));
        $this->assertFalse($claims->claim($guest, 'rsvp_pending_reminder'));
        $this->assertTrue($claims->claim($guest, 'attending_reminder'));
        $this->assertTrue($claims->claimThankYou($guest));
        $this->assertFalse($claims->claimThankYou($guest));
    }

    public function test_log_only_test_sms_does_not_change_invitee_or_campaign(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Valid', '0712345678');
        $before = $guest->fresh()->getAttributes();
        $service = app(ScheduledSmsTestService::class);
        $body = $service->preview($event, '#NAME# #PRIVATE_INVITATION_URL# #RSVP_URL#', '0712345678');
        $this->assertStringContainsString('Sample Guest', $body);
        $this->assertStringContainsString('https://example.invalid/invitation', $body);
        $this->assertSame('logged', $service->send($this->owner($event), $event, 'Hello #NAME#', '0712345678', true));
        $this->assertSame($before, $guest->fresh()->getAttributes());
        $this->assertDatabaseCount('scheduled_event_sms', 0);
        $this->assertDatabaseCount('event_reminder_sms_claims', 0);
        $this->assertDatabaseMissing('sms_logs', ['invitee_id' => $guest->id]);
    }

    public function test_changed_phone_is_skipped_before_provider_call(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Valid', '0712345678');
        $schedule = $this->campaign($event);
        $schedule->update(['status' => 'processing']);
        $recipient = $schedule->recipients()->firstOrFail();
        $guest->update(['phone' => '0712345679']);
        $sms = \Mockery::mock(SmsService::class)->makePartial();
        $sms->shouldNotReceive('sendCustomMessage');
        (new SendScheduledEventSmsRecipient($schedule->id, $recipient->id))
            ->handle(app(ScheduledEventSmsService::class), $sms);
        $this->assertSame('skipped', $recipient->fresh()->status);
    }
}
