<?php

namespace Tests\Feature;

use App\Jobs\SendInvitationSmsJob;
use App\Jobs\SendWelcomeSmsJob;
use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\User;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Mockery;
use Tests\TestCase;

class EventSmsSubmissionSafetyTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(array $attributes = []): array
    {
        $event = Event::query()->create(array_merge([
            'user_id' => User::factory()->create()->id,
            'title' => 'Submission safety test',
            'event_type' => Event::TYPE_WEDDING,
            'event_date' => '2026-12-04',
            'status' => Event::STATUS_ACTIVE,
            'sms_enabled' => true,
            'invitation_sms_enabled' => true,
            'welcome_sms_enabled' => true,
        ], $attributes));

        $card = CardType::query()->create([
            'event_id' => $event->id,
            'name' => 'Single',
            'allowed_people' => 1,
            'is_active' => true,
        ]);

        $invitee = Invitee::query()->create([
            'event_id' => $event->id,
            'card_type_id' => $card->id,
            'name' => 'Test Guest',
            'phone' => '255754123456',
            'short_code' => 'TEST01',
            'card_status' => Invitee::CARD_STATUS_ACTIVE,
        ]);

        return [$event, $invitee];
    }

    public function test_queued_welcome_stops_after_switch_is_disabled(): void
    {
        [$event, $invitee] = $this->fixture();
        $job = new SendWelcomeSmsJob($invitee->id);
        $event->update(['welcome_sms_enabled' => false]);
        $sms = Mockery::mock(SmsService::class);
        $sms->shouldNotReceive('sendCustomMessage');
        $sms->shouldNotReceive('send');
        $job->handle($sms);
        $this->assertDatabaseMissing('sms_logs', ['invitee_id' => $invitee->id]);
    }

    public function test_queued_invitation_stops_after_master_switch_is_disabled(): void
    {
        [$event, $invitee] = $this->fixture();
        $job = new SendInvitationSmsJob($event->id, $invitee->id);
        $event->update(['sms_enabled' => false]);
        $sms = Mockery::mock(SmsService::class);
        $sms->shouldNotReceive('sendInvitation');
        $sms->shouldNotReceive('send');
        $job->handle($sms);
        $this->assertDatabaseMissing('sms_logs', ['invitee_id' => $invitee->id]);
    }

    public function test_automatic_thank_you_respects_edited_time_and_disabled_switch(): void
    {
        config(['scheduled_sms.enabled' => true]);
        [$event, $invitee] = $this->fixture([
            'status' => Event::STATUS_COMPLETED,
            'thank_you_mode' => 'automatic',
            'thank_you_sms_enabled' => true,
            'auto_thank_you_scope' => 'all_active',
            'auto_thank_you_time' => '09:00',
        ]);
        $event->update(['auto_thank_you_time' => '11:30']);
        $sms = Mockery::mock(SmsService::class);
        $sms->shouldReceive('isTanzanianMobileNumber')->andReturn(true);
        $sms->shouldNotReceive('sendCustomMessage');
        $sms->shouldNotReceive('send');
        $this->app->instance(SmsService::class, $sms);
        $this->travelTo(Carbon::parse('2026-12-05 10:00:00', 'Africa/Dar_es_Salaam'));
        $this->artisan('sms:send-automatic-thank-you')->assertSuccessful();
        $event->update(['thank_you_sms_enabled' => false]);
        $this->travelTo(Carbon::parse('2026-12-05 12:00:00', 'Africa/Dar_es_Salaam'));
        $this->artisan('sms:send-automatic-thank-you')->assertSuccessful();
        $this->assertDatabaseMissing('automatic_thank_you_sends', ['invitee_id' => $invitee->id]);
    }
}
