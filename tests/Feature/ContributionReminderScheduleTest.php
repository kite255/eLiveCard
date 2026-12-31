<?php

namespace Tests\Feature;

use App\Models\ContributionCampaign;
use App\Models\ContributionMessageSend;
use App\Models\User;
use App\Services\ContributionCommitteeService;
use App\Services\ContributionPaymentService;
use App\Services\ContributionPledgeService;
use App\Services\ContributionReminderScheduleService;
use App\Services\ContributionSmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContributionReminderScheduleTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        Queue::fake();
        config([
            'contribution_messaging.enabled' => true, 'contribution_messaging.scheduled_enabled' => true,
            'contribution_messaging.test_phone' => '255754123456', 'services.sms.driver' => 'log',
        ]);
        $owner = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_MANAGER, 'is_active' => true]);
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Church Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $recipient = $campaign->recipients()->create(['name' => 'Joseph', 'phone' => '255754123456']);
        app(ContributionPledgeService::class)->recordAdmin($recipient, $owner, 100000, 0);
        return [$owner, $campaign, $recipient];
    }

    private function schedule(ContributionCampaign $campaign, User $actor)
    {
        return app(ContributionReminderScheduleService::class)->create($campaign, $actor, [
            'scheduled_at' => now()->addMinutes(10)->toDateTimeString(), 'language' => 'sw',
        ]);
    }

    private function pay($recipient, User $actor, int $amount): void
    {
        app(ContributionPaymentService::class)->record($recipient, $actor, [
            'amount' => $amount, 'method' => 'cash', 'payment_date' => today()->toDateString(),
            'request_key' => (string) Str::uuid(),
        ]);
    }

    public function test_due_reminder_queues_partial_balance_once_and_excludes_unpledged_and_paid(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $this->pay($recipient, $owner, 40000);
        $paid = $campaign->recipients()->create(['name' => 'Paid', 'phone' => '255754123457']);
        app(ContributionPledgeService::class)->recordAdmin($paid, $owner, 100000, 0);
        $this->pay($paid, $owner, 100000);
        $campaign->recipients()->create(['name' => 'No pledge', 'phone' => '255754123458']);
        $schedule = $this->schedule($campaign, $owner);
        $service = app(ContributionReminderScheduleService::class);
        $this->assertSame(0, $service->dispatchDue());
        $this->travel(11)->minutes();
        $this->assertSame(1, $service->dispatchDue());
        $this->assertSame(0, $service->dispatchDue());
        $this->assertSame('dispatched', $schedule->fresh()->status);
        $this->assertSame(1, $schedule->fresh()->queued_count);
        $this->assertSame(2, $schedule->fresh()->skipped_count);
        $send = ContributionMessageSend::sole();
        $this->assertSame($recipient->id, $send->contribution_recipient_id);
        $this->assertSame($schedule->id, $send->contribution_reminder_schedule_id);
        app(ContributionSmsService::class)->process($send->id);
        $this->assertSame('logged', $send->fresh()->status);
    }

    public function test_full_payment_after_queueing_suppresses_sms(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $this->schedule($campaign, $owner);
        $this->travel(11)->minutes();
        app(ContributionReminderScheduleService::class)->dispatchDue();
        $send = ContributionMessageSend::sole();
        $this->pay($recipient, $owner, 100000);
        app(ContributionSmsService::class)->process($send->id);
        $this->assertSame('skipped', $send->fresh()->status);
    }

    public function test_cancelled_schedule_suppresses_queued_sms(): void
    {
        [$owner, $campaign] = $this->fixture();
        $schedule = $this->schedule($campaign, $owner);
        $this->travel(11)->minutes();
        $service = app(ContributionReminderScheduleService::class);
        $service->dispatchDue();
        $service->cancel($schedule, $owner);
        $send = ContributionMessageSend::sole();
        app(ContributionSmsService::class)->process($send->id);
        $this->assertSame('skipped', $send->fresh()->status);
    }

    public function test_revoked_communication_officer_blocks_dispatch(): void
    {
        [$owner, $campaign] = $this->fixture();
        $staff = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_STAFF, 'is_active' => true]);
        $committee = app(ContributionCommitteeService::class);
        $member = $committee->assign($campaign, $owner, ['email' => $staff->email, 'role' => 'communication']);
        $schedule = $this->schedule($campaign, $staff);
        $committee->revoke($campaign, $member, $owner);
        $this->travel(11)->minutes();
        $this->assertSame(0, app(ContributionReminderScheduleService::class)->dispatchDue());
        $this->assertSame('blocked', $schedule->fresh()->status);
        $this->assertSame(0, ContributionMessageSend::count());
    }

    public function test_disabled_schedule_does_not_create_or_dispatch(): void
    {
        [$owner, $campaign] = $this->fixture();
        $this->schedule($campaign, $owner);
        config(['contribution_messaging.scheduled_enabled' => false]);
        $this->travel(11)->minutes();
        $this->assertSame(0, app(ContributionReminderScheduleService::class)->dispatchDue());
        $this->expectException(ValidationException::class);
        $this->schedule($campaign, $owner);
    }

    public function test_duplicate_schedule_same_day_is_rejected(): void
    {
        [$owner, $campaign] = $this->fixture();
        $this->schedule($campaign, $owner);
        $this->expectException(ValidationException::class);
        $this->schedule($campaign, $owner);
    }

    public function test_outdated_schedule_expires_instead_of_sending_late(): void
    {
        [$owner, $campaign] = $this->fixture();
        $schedule = $this->schedule($campaign, $owner);
        $this->travel(25)->hours();
        $this->assertSame(0, app(ContributionReminderScheduleService::class)->dispatchDue());
        $this->assertSame('expired', $schedule->fresh()->status);
    }
}
