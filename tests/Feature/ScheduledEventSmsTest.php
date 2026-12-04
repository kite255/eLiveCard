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

    private function priorSms(Invitee $guest, string $status = 'sent', string $purpose = 'rsvp_pending_reminder'): \App\Models\SmsLog
    {
        return \App\Models\SmsLog::query()->create([
            'event_id' => $guest->event_id, 'invitee_id' => $guest->id,
            'phone' => $guest->phone, 'sms_type' => $purpose, 'message' => 'Original reminder',
            'status' => $status, 'provider_status' => $status,
            'provider_message_id' => (string) Str::uuid(), 'send_source' => 'manual',
        ]);
    }

    private function resendCampaign(Event $event, ?array $ids = null, bool $confirmed = true, string $reason = ''): ScheduledEventSms
    {
        return app(ScheduledEventSmsService::class)->create(
            $this->owner($event), $event, (string) Str::uuid(),
            'rsvp_pending_reminder', 'pending_rsvp', 'Updated reminder #NAME#',
            now()->addHour(), $ids, resendReason: $reason, resendConfirmed: $confirmed,
        );
    }

    public function test_resend_preview_only_includes_eligible_prior_deliveries(): void
    {
        $event = $this->event();
        $sent = $this->guest($event, 'Sent', '0712345678');
        $failed = $this->guest($event, 'Ambiguous', '0712345679');
        $queued = $this->guest($event, 'Queued', '0712345680');
        $unsent = $this->guest($event, 'New', '0712345681');
        $rejected = $this->guest($event, 'Rejected', '0712345682');
        $this->priorSms($sent);
        $this->priorSms($failed, 'failed');
        $this->priorSms($queued, 'queued');
        $this->priorSms($rejected, 'rejected');
        $preview = app(ScheduledEventSmsService::class)->preview(
            $this->owner($event), $event, 'rsvp_pending_reminder', 'pending_rsvp', 'Hello', resend: true,
        );
        $this->assertSame(['recipients' => 2, 'segments' => 2], $preview);
        $schedule = $this->resendCampaign($event);
        $this->assertEqualsCanonicalizing([$sent->id, $rejected->id], $schedule->recipients()->pluck('invitee_id')->all());
        $this->assertDatabaseCount('scheduled_sms_resend_authorizations', 2);
        $this->assertDatabaseHas('scheduled_sms_resend_authorizations', ['reason' => 'Manual SMS resend confirmed by administrator.']);
    }

    public function test_resend_requires_explicit_authorization(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Guest', '0712345678');
        $this->priorSms($guest);
        try {
            $this->resendCampaign($event, confirmed: false);
            $this->fail('Unconfirmed resend accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('resend_reason', $exception->errors());
        }
        $this->assertDatabaseCount('scheduled_event_sms', 0);
        $this->assertDatabaseCount('scheduled_sms_resend_authorizations', 0);
    }

    public function test_duplicate_resend_campaign_is_rejected(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Guest', '0712345678');
        $prior = $this->priorSms($guest);
        $this->resendCampaign($event, reason: 'Updated venue');
        try {
            $this->resendCampaign($event);
            $this->fail('Duplicate authorization accepted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('audience', $exception->errors());
        }
        $this->assertDatabaseCount('scheduled_event_sms', 1);
        $this->assertDatabaseCount('scheduled_sms_resend_authorizations', 1);
        $this->assertDatabaseHas('scheduled_sms_resend_authorizations', ['prior_sms_log_id' => $prior->id]);
    }

    public function test_resend_worker_consumes_authorization_once_and_preserves_history(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Guest', '0712345678');
        $prior = $this->priorSms($guest);
        $schedule = $this->resendCampaign($event);
        $schedule->update(['status' => 'processing']);
        $recipient = $schedule->recipients()->firstOrFail();
        $job = new SendScheduledEventSmsRecipient($schedule->id, $recipient->id);
        $job->handle(app(ScheduledEventSmsService::class), app(SmsService::class));
        $job->handle(app(ScheduledEventSmsService::class), app(SmsService::class));
        $this->assertSame('logged', $recipient->fresh()->status);
        $this->assertSame('sent', $prior->fresh()->status);
        $this->assertDatabaseHas('scheduled_sms_resend_authorizations', ['recipient_id' => $recipient->id, 'status' => 'consumed']);
        $this->assertSame(2, \App\Models\SmsLog::query()->where('invitee_id', $guest->id)->where('sms_type', 'rsvp_pending_reminder')->count());
        $this->assertFalse(app(\App\Services\ScheduledSmsResendAuthorization::class)->consume($recipient));
    }

    public function test_resend_with_changed_phone_does_not_consume_authorization(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Guest', '0712345678');
        $this->priorSms($guest);
        $schedule = $this->resendCampaign($event);
        $schedule->update(['status' => 'processing']);
        $recipient = $schedule->recipients()->firstOrFail();
        $guest->update(['phone' => '0712345679']);
        $sms = \Mockery::mock(SmsService::class)->makePartial();
        $sms->shouldNotReceive('sendAuthorizedScheduledResend');
        $sms->shouldNotReceive('sendCustomMessage');
        (new SendScheduledEventSmsRecipient($schedule->id, $recipient->id))
            ->handle(app(ScheduledEventSmsService::class), $sms);
        $this->assertSame('skipped', $recipient->fresh()->status);
        $this->assertDatabaseHas('scheduled_sms_resend_authorizations', ['recipient_id' => $recipient->id, 'status' => 'authorized']);
    }

    public function test_cancelled_resend_cannot_be_consumed(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Guest', '0712345678');
        $this->priorSms($guest);
        $schedule = $this->resendCampaign($event);
        $recipient = $schedule->recipients()->firstOrFail();
        app(ScheduledEventSmsService::class)->cancel($this->owner($event), $event, $schedule->id);
        $this->assertFalse(app(\App\Services\ScheduledSmsResendAuthorization::class)->consume($recipient));
        $this->assertSame('cancelled', $recipient->fresh()->status);
        $this->assertDatabaseHas('scheduled_sms_resend_authorizations', [
            'recipient_id' => $recipient->id, 'status' => 'cancelled',
        ]);
        $replacement = $this->resendCampaign($event);
        $this->assertNotSame($schedule->id, $replacement->id);
        $this->assertDatabaseCount('scheduled_sms_resend_authorizations', 2);
        $this->assertDatabaseHas('scheduled_sms_resend_authorizations', [
            'recipient_id' => $replacement->recipients()->firstOrFail()->id, 'status' => 'authorized',
        ]);
    }

    public function test_event_deletion_without_sms_campaigns_is_preserved(): void
    {
        $event = $this->event();
        $this->assertNull($event->scheduledSmsDeletionBlockReason());
        $this->assertTrue($event->delete());
        $this->assertDatabaseMissing('events', ['id' => $event->id]);
    }

    public function test_event_with_sms_history_is_protected_even_when_feature_disabled(): void
    {
        $event = $this->event();
        $this->guest($event, 'Guest', '0712345678');
        $schedule = $this->campaign($event);
        $this->assertStringContainsString('pending SMS campaigns', $event->scheduledSmsDeletionBlockReason());
        $schedule->update(['status' => 'processing']);
        $this->assertStringContainsString('processing or unresolved', $event->scheduledSmsDeletionBlockReason());
        $schedule->update(['status' => 'review_required']);
        $this->assertStringContainsString('processing or unresolved', $event->scheduledSmsDeletionBlockReason());
        $schedule->update(['status' => 'completed']);
        config(['scheduled_sms.enabled' => false]);
        $this->assertStringContainsString('history', $event->scheduledSmsDeletionBlockReason());

        try {
            $event->delete();
            $this->fail('Protected event was deleted.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('event', $exception->errors());
        }

        $this->assertDatabaseHas('events', ['id' => $event->id]);
        $this->assertDatabaseHas('scheduled_event_sms', ['id' => $schedule->id]);
    }

    public function test_normal_reminders_cannot_bypass_historical_failed_or_rejected_attempts(): void
    {
        $event = $this->event();
        $failed = $this->guest($event, 'Ambiguous', '0712345678');
        $rejected = $this->guest($event, 'Rejected', '0712345679');
        $new = $this->guest($event, 'New', '0712345680');
        $this->priorSms($failed, 'failed');
        $this->priorSms($rejected, 'rejected');
        $service = app(ScheduledEventSmsService::class);
        $claims = app(ScheduledSmsDeliveryEvidence::class);

        $this->assertFalse($claims->claim($failed, 'rsvp_pending_reminder'));
        $this->assertFalse($claims->claim($rejected, 'rsvp_pending_reminder'));
        $this->assertSame(['recipients' => 1, 'segments' => 1], $service->preview(
            $this->owner($event), $event, 'rsvp_pending_reminder', 'pending_rsvp', 'Hello',
        ));
        $this->assertSame(['recipients' => 1, 'segments' => 1], $service->preview(
            $this->owner($event), $event, 'rsvp_pending_reminder', 'pending_rsvp', 'Hello', resend: true,
        ));
        $this->assertTrue($claims->claim($new, 'rsvp_pending_reminder'));
    }

    public function test_normal_thank_you_cannot_bypass_historical_delivery_failure(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Guest', '0712345678');
        $this->priorSms($guest, 'undelivered', 'thank_you_sms');
        $this->assertFalse(app(ScheduledSmsDeliveryEvidence::class)->claimThankYou($guest));
        $this->assertNotNull(app(\App\Services\ScheduledSmsResendPolicy::class)->candidate($guest, 'thank_you'));
    }

    public function test_legacy_automatic_thank_you_does_not_become_a_new_send_or_custom_resend(): void
    {
        $event = $this->event();
        $legacy = $this->guest($event, 'Legacy', '0712345678');
        $new = $this->guest($event, 'New', '0712345679');
        $unrelated = $this->priorSms($new, 'sent', 'custom');
        $legacyLog = $this->priorSms($legacy, 'sent', 'custom');
        $legacyLog->update(['send_source' => 'automatic']);
        \Illuminate\Support\Facades\DB::table('automatic_thank_you_sends')->insert([
            'event_id' => $event->id, 'invitee_id' => $legacy->id, 'channel' => 'sms',
            'status' => 'sent', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $service = app(ScheduledEventSmsService::class);
        $policy = app(\App\Services\ScheduledSmsResendPolicy::class);
        $this->assertFalse(app(ScheduledSmsDeliveryEvidence::class)->claimThankYou($legacy));
        $this->assertNull($policy->candidate($legacy, 'thank_you'));
        $this->assertNull($policy->candidate($new, 'thank_you'));
        $this->assertSame(['recipients' => 1, 'segments' => 1], $service->preview(
            $this->owner($event), $event, 'thank_you', 'all_active', 'Thanks',
        ));
        $this->assertSame(['recipients' => 0, 'segments' => 0], $service->preview(
            $this->owner($event), $event, 'thank_you', 'all_active', 'Thanks', resend: true,
        ));
        $this->assertSame('custom', $legacyLog->fresh()->sms_type);
        $this->assertSame('custom', $unrelated->fresh()->sms_type);
    }

    public function test_unresolved_automatic_thank_you_claim_blocks_typed_resend(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Guest', '0712345678');
        $this->priorSms($guest, 'sent', 'thank_you');
        \Illuminate\Support\Facades\DB::table('automatic_thank_you_sends')->insert([
            'event_id' => $event->id, 'invitee_id' => $guest->id, 'channel' => 'sms',
            'status' => 'attempted', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->assertNull(app(\App\Services\ScheduledSmsResendPolicy::class)->candidate($guest, 'thank_you'));
    }

    public function test_missing_resend_authorization_never_falls_back_to_normal_send(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Guest', '0712345678');
        $this->priorSms($guest);
        $schedule = $this->resendCampaign($event);
        $this->assertSame('resend', $schedule->fresh()->send_mode);
        $recipient = $schedule->recipients()->firstOrFail();
        \Illuminate\Support\Facades\DB::table('scheduled_sms_resend_authorizations')
            ->where('recipient_id', $recipient->id)->delete();
        $schedule->update(['status' => 'processing']);
        $sms = \Mockery::mock(SmsService::class)->makePartial();
        $sms->shouldNotReceive('sendScheduledMessage');
        $sms->shouldNotReceive('sendAuthorizedScheduledResend');
        $sms->shouldNotReceive('send');
        (new SendScheduledEventSmsRecipient($schedule->id, $recipient->id))
            ->handle(app(ScheduledEventSmsService::class), $sms);
        $this->assertSame('review_required', $recipient->fresh()->status);
    }

    public function test_scheduled_normal_sms_logs_campaign_creator_and_reference(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Guest', '0712345678');
        $schedule = $this->campaign($event);
        $this->assertSame('normal', $schedule->fresh()->send_mode);
        $schedule->update(['status' => 'processing']);
        $recipient = $schedule->recipients()->firstOrFail();
        (new SendScheduledEventSmsRecipient($schedule->id, $recipient->id))
            ->handle(app(ScheduledEventSmsService::class), app(SmsService::class));
        $this->assertSame('logged', $recipient->fresh()->status);
        $this->assertDatabaseHas('sms_logs', [
            'event_id' => $event->id, 'invitee_id' => $guest->id, 'sms_type' => 'custom_reminder',
            'sent_by_user_id' => $event->user_id, 'batch_id' => $schedule->request_key,
            'send_source' => 'manual', 'status' => 'logged',
        ]);
    }

    public function test_resend_content_cannot_change_after_authorization(): void
    {
        $event = $this->event();
        $guest = $this->guest($event, 'Guest', '0712345678');
        $this->priorSms($guest);
        $schedule = $this->resendCampaign($event);
        $service = app(ScheduledEventSmsService::class);
        $service->reschedule($this->owner($event), $event, $schedule->id, now()->addHours(2), $schedule->message);
        try {
            $service->reschedule($this->owner($event), $event, $schedule->id, now()->addHours(3), 'Different message');
            $this->fail('Authorized message was changed.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('message', $exception->errors());
        }
        $this->assertSame($schedule->message, $schedule->fresh()->message);
    }
}
