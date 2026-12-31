<?php

namespace Tests\Feature;

use App\Jobs\SendContributionSmsJob;
use App\Models\ContributionCampaign;
use App\Models\ContributionMessageSend;
use App\Models\User;
use App\Services\ContributionCommitteeService;
use App\Services\ContributionPledgeService;
use App\Services\ContributionSmsService;
use App\Support\ContributionAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContributionSmsWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function setupCampaign(): array
    {
        Queue::fake();
        config(['contribution_messaging.enabled' => true, 'contribution_messaging.test_phone' => '255754123456', 'services.sms.driver' => 'log']);
        $owner = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_MANAGER, 'is_active' => true]);
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Church Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $record = $campaign->recipients()->create(['name' => 'Joseph', 'phone' => '255754123456']);
        return [$owner, $campaign, $record];
    }

    private function data(string $kind = 'pledge_request'): array
    {
        return ['kind' => $kind, 'language' => 'sw', 'request_key' => (string) Str::uuid()];
    }

    public function test_same_request_is_queued_once_and_log_mode_does_not_send_or_issue_a_link(): void
    {
        [$owner, , $record] = $this->setupCampaign();
        $service = app(ContributionSmsService::class);
        $data = $this->data();
        $send = $service->enqueue($record, $owner, $data);
        $this->assertSame($send->id, $service->enqueue($record, $owner, $data)->id);
        Queue::assertPushed(SendContributionSmsJob::class, 1);
        $service->process($send->id);
        $service->process($send->id);
        $this->assertSame('logged', $send->fresh()->status);
        $this->assertNull($record->fresh()->pledge_token_hash);
        $this->assertSame(1, ContributionMessageSend::count());
    }

    public function test_disabled_feature_and_wrong_test_phone_are_rejected(): void
    {
        [$owner, , $record] = $this->setupCampaign();
        config(['contribution_messaging.enabled' => false]);
        try {
            app(ContributionSmsService::class)->enqueue($record, $owner, $this->data());
            $this->fail('Disabled messaging was not rejected.');
        } catch (ValidationException) {}
        config(['contribution_messaging.enabled' => true, 'contribution_messaging.test_phone' => '255754123457']);
        $this->expectException(ValidationException::class);
        app(ContributionSmsService::class)->enqueue($record, $owner, $this->data());
    }

    public function test_no_outstanding_balance_cannot_be_reminded(): void
    {
        [$owner, , $record] = $this->setupCampaign();
        $this->expectException(ValidationException::class);
        app(ContributionSmsService::class)->enqueue($record, $owner, $this->data('outstanding_reminder'));
    }

    public function test_revoked_staff_cannot_send_a_previously_queued_request(): void
    {
        [$owner, $campaign, $record] = $this->setupCampaign();
        $staff = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_STAFF, 'is_active' => true]);
        $committee = app(ContributionCommitteeService::class);
        $member = $committee->assign($campaign, $owner, ['email' => $staff->email, 'role' => 'communication']);
        $service = app(ContributionSmsService::class);
        $send = $service->enqueue($record, $staff, $this->data());
        $committee->revoke($campaign, $member, $owner);
        $service->process($send->id);
        $this->assertSame('skipped', $send->fresh()->status);
    }

    public function test_phone_change_revokes_reusable_pledge_link_and_stops_send(): void
    {
        [$owner, , $record] = $this->setupCampaign();
        $pledges = app(ContributionPledgeService::class);
        $link = $pledges->issueLink($record, $owner);
        $this->assertSame($link, $pledges->messagingLink($record, $owner));
        $this->assertArrayNotHasKey('pledge_token_secret', $record->fresh()->toArray());
        $service = app(ContributionSmsService::class);
        $send = $service->enqueue($record, $owner, $this->data());
        $record->update(['phone' => '255754123457']);
        $service->process($send->id);
        $this->assertNull($record->fresh()->pledge_token_hash);
        $this->assertNull($record->fresh()->pledge_token_secret);
        $this->assertSame('skipped', $send->fresh()->status);
    }

    public function test_treasurer_cannot_send_sms(): void
    {
        [$owner, $campaign, $record] = $this->setupCampaign();
        $staff = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_STAFF, 'is_active' => true]);
        app(ContributionCommitteeService::class)->assign($campaign, $owner, ['email' => $staff->email, 'role' => 'treasurer']);
        $this->assertFalse(ContributionAccess::allows($campaign, $staff, ContributionAccess::COMMUNICATION));
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(ContributionSmsService::class)->enqueue($record, $staff, $this->data());
    }
}
