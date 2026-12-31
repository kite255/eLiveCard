<?php

namespace Tests\Feature;

use App\Filament\Resources\ContributionContributorReportResource;
use App\Filament\Resources\ContributionReportResource;
use App\Models\ContributionCampaign;
use App\Models\ContributionRecipient;
use App\Models\User;
use App\Services\ContributionCommitteeService;
use App\Services\ContributionPaymentService;
use App\Services\ContributionPledgeService;
use App\Services\ContributionReportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ContributionReportTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role = User::ROLE_CONTRIBUTION_MANAGER): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function campaign(User $owner, string $name = 'Church Fund'): ContributionCampaign
    {
        return ContributionCampaign::create(['created_by' => $owner->id, 'name' => $name,
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
    }

    private function recipient(ContributionCampaign $campaign, string $name): ContributionRecipient
    {
        return $campaign->recipients()->create(['name' => $name, 'phone' => '2557'.fake()->unique()->numerify('########')]);
    }

    private function pay(ContributionRecipient $recipient, User $actor, int $amount)
    {
        return app(ContributionPaymentService::class)->record($recipient, $actor, [
            'amount' => $amount, 'method' => 'cash', 'payment_date' => today()->toDateString(),
            'request_key' => (string) Str::uuid(),
        ]);
    }

    public function test_campaign_administrators_can_open_report_navigation_without_campaigns(): void
    {
        foreach ([User::ROLE_SUPER_ADMIN, User::ROLE_EVENT_ADMIN, User::ROLE_CONTRIBUTION_MANAGER] as $role) {
            $user = $this->user($role);
            $this->actingAs($user);
            $this->assertTrue(ContributionReportResource::canViewAny());
            $this->assertTrue(ContributionContributorReportResource::canViewAny());
            $this->assertTrue(\App\Filament\Resources\ContributionPaymentResource::canViewAny());
            $this->assertTrue(\App\Filament\Resources\ContributionMessageSendResource::canViewAny());
            $this->assertTrue(\App\Filament\Resources\ContributionReminderScheduleResource::canViewAny());
            $this->assertFalse(ContributionReportResource::getEloquentQuery()->exists());
            $this->assertFalse(ContributionContributorReportResource::getEloquentQuery()->exists());
            $panel = $role === User::ROLE_CONTRIBUTION_MANAGER ? '/contributions' : '/admin';
            $this->get($panel.'/contribution-reports')->assertOk()
                ->assertSeeText('No pledge-enabled campaigns available')
                ->assertSeeText('Go to Campaigns');
            $this->get($panel.'/contribution-contributor-reports')->assertOk()
                ->assertSeeText('No contributor balances available');
        }
    }

    public function test_report_navigation_stays_available_for_card_only_owner_without_exposing_other_campaigns(): void
    {
        $owner = $this->user();
        $cards = ContributionCampaign::create(['name' => 'Cards', 'created_by' => $owner->id,
            'mode' => ContributionCampaign::MODE_CARDS, 'template_image' => 'cards/template.png',
            'status' => ContributionCampaign::STATUS_ACTIVE]);
        $private = $this->campaign($this->user(), 'Private Fund');
        $this->recipient($private, 'Private contributor');

        $this->actingAs($owner);
        $this->assertTrue(ContributionReportResource::canViewAny());
        $this->assertTrue(ContributionContributorReportResource::canViewAny());
        $this->assertFalse(ContributionReportResource::getEloquentQuery()->exists());
        $this->assertFalse(ContributionContributorReportResource::getEloquentQuery()->exists());
        $this->get('/contributions/contribution-reports')->assertOk()
            ->assertSeeText('No pledge-enabled campaigns available')->assertDontSeeText('Private Fund');
        $this->get('/contributions/contribution-reports?campaign='.$cards->id)->assertNotFound();
        $this->get('/contributions/contribution-reports?campaign='.$private->id)->assertNotFound();
    }

    public function test_report_navigation_does_not_grant_unassigned_or_inactive_users_financial_access(): void
    {
        foreach ([User::ROLE_CONTRIBUTION_STAFF, User::ROLE_CHECK_IN_OFFICER] as $role) {
            $this->actingAs($this->user($role));
            $this->assertFalse(ContributionReportResource::canViewAny());
            $this->assertFalse(ContributionContributorReportResource::canViewAny());
        }
        $inactive = $this->user(User::ROLE_SUPER_ADMIN);
        $inactive->update(['is_active' => false]);
        $this->actingAs($inactive);
        $this->assertFalse(ContributionReportResource::canViewAny());
        $this->assertFalse(ContributionContributorReportResource::canViewAny());
    }

    public function test_current_pledges_and_verified_payments_are_aggregated_without_cross_contributor_netting(): void
    {
        $owner = $this->user();
        $campaign = $this->campaign($owner);
        $a = $this->recipient($campaign, 'Partial');
        $b = $this->recipient($campaign, 'Exceeded');
        $c = $this->recipient($campaign, 'Direct');
        $this->recipient($campaign, 'No pledge');

        $pledges = app(ContributionPledgeService::class);
        $old = $pledges->recordAdmin($a, $owner, 100000, 0);
        $pledges->recordAdmin($a, $owner, 150000, $old->id);
        $pledges->recordAdmin($b, $owner, 100000, 0);

        $this->pay($a, $owner, 30000);
        $this->pay($a, $owner, 20000);
        $reversed = $this->pay($a, $owner, 10000);
        app(ContributionPaymentService::class)->reverse($reversed, $owner, 'Incorrect receipt');
        $this->pay($b, $owner, 160000);
        $this->pay($c, $owner, 25000);
        $campaign->update(['payment_verification_mode' => ContributionCampaign::PAYMENT_APPROVAL]);
        $this->pay($a, $owner, 45000);

        $service = app(ContributionReportService::class);
        $row = $service->campaignReports($owner)->whereKey($campaign->id)->sole();
        $this->assertSame(250000, (int) $row->report_pledged);
        $this->assertSame(235000, (int) $row->report_paid);
        $this->assertSame(100000, (int) $row->report_outstanding);
        $this->assertSame(45000, (int) $row->report_pending);
        $this->assertSame(4, (int) $row->report_contributors);
        $this->assertSame(2, (int) $row->report_pledges);
        $this->assertSame(1, (int) $row->report_settled);

        $totals = $service->totals($owner);
        $this->assertSame(100000, (int) $totals->outstanding);
        $this->assertSame(235000, (int) $totals->paid);
        $partial = $service->filterStatus($service->recipients($owner), 'partial')->sole();
        $this->assertSame($a->id, $partial->id);
        $this->assertSame(150000, (int) $partial->report_pledged);
        $this->assertSame(50000, (int) $partial->report_paid);
    }

    public function test_cancelled_pledge_preserves_verified_payments_and_can_be_repledged(): void
    {
        $owner = $this->user();
        $campaign = $this->campaign($owner);
        $recipient = $this->recipient($campaign, 'Cancelled pledge');
        $pledges = app(ContributionPledgeService::class);
        $first = $pledges->recordAdmin($recipient, $owner, 100000, 0);
        $this->pay($recipient, $owner, 30000);
        $cancelled = $pledges->cancelAdmin($recipient, $owner, $first->id);
        $this->assertSame(2, $recipient->pledges()->count());
        $this->assertSame('Cancelled', $recipient->fresh()->contribution_status);
        $reports = app(ContributionReportService::class);
        $row = $reports->filterStatus($reports->recipients($owner), 'cancelled')->sole();
        $this->assertSame(0, (int) $row->report_pledged);
        $this->assertSame(30000, (int) $row->report_paid);
        $this->assertSame(0, (int) $row->report_outstanding);
        $this->assertSame(1, (int) $reports->totals($owner)->cancelled);
        $pledges->recordAdmin($recipient, $owner, 50000, $cancelled->id);
        $this->assertSame('Partially paid', $recipient->fresh()->contribution_status);
        $this->assertSame(1, (int) $reports->totals($owner)->partial);
    }

    public function test_cancel_pledge_rejects_unauthorized_actor_and_stale_revision(): void
    {
        $owner = $this->user();
        $campaign = $this->campaign($owner);
        $recipient = $this->recipient($campaign, 'Contributor');
        $service = app(ContributionPledgeService::class);
        $first = $service->recordAdmin($recipient, $owner, 100000, 0);
        try {
            $service->cancelAdmin($recipient, $this->user(), $first->id);
            $this->fail('Unrelated manager was allowed to cancel.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
        $second = $service->recordAdmin($recipient, $owner, 120000, $first->id);
        try {
            $service->cancelAdmin($recipient, $owner, $first->id);
            $this->fail('Stale revision was allowed to cancel.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('revision', $e->errors());
        }
        $this->assertSame($second->id, $recipient->latestPledge()->first()->id);
        $this->assertSame(2, $recipient->pledges()->count());
    }

    public function test_campaign_dashboard_requires_selection_and_totals_never_mix_campaigns(): void
    {
        $owner = $this->user();
        $first = $this->campaign($owner, 'Wedding Fund');
        $second = $this->campaign($owner, 'Church Fund');
        $first->update(['target_amount' => 2000000]);
        $second->update(['target_amount' => 5000000]);
        $a = $this->recipient($first, 'First contributor');
        $b = $this->recipient($second, 'Second contributor');
        $pledges = app(ContributionPledgeService::class);
        $pledges->recordAdmin($a, $owner, 123456, 0);
        $pledges->recordAdmin($b, $owner, 765432, 0);
        $this->pay($a, $owner, 20000);

        $service = app(ContributionReportService::class);
        $this->assertSame(123456, (int) $service->totals($owner, $first->id)->pledged);
        $this->assertSame(20000, (int) $service->totals($owner, $first->id)->paid);
        $this->assertSame(103456, (int) $service->totals($owner, $first->id)->outstanding);
        $this->assertSame(765432, (int) $service->totals($owner, $second->id)->pledged);
        $this->assertSame(0, (int) $service->totals($owner, $second->id)->paid);
        $this->assertSame([$first->id], $service->campaignReports($owner, $first->id)->pluck('contribution_campaigns.id')->all());

        $this->actingAs($owner);
        $url = '/contributions/contribution-reports';
        $this->get($url)->assertOk()->assertSeeText('Select a campaign to view its financial statistics and reports.')
            ->assertDontSeeText('TZS 123,456')->assertDontSeeText('TZS 765,432');
        $this->get($url.'?campaign='.$first->id)->assertOk()->assertSeeText('TZS 123,456')
            ->assertSeeText('TZS 20,000')->assertSeeText('TZS 103,456')->assertSeeText('TZS 2,000,000')
            ->assertDontSeeText('TZS 765,432')->assertDontSeeText('TZS 5,000,000');
        $this->get($url.'?campaign='.$second->id)->assertOk()->assertSeeText('TZS 765,432')
            ->assertSeeText('TZS 5,000,000')->assertDontSeeText('TZS 123,456');
    }

    public function test_single_campaign_is_selected_and_unauthorized_campaign_is_rejected(): void
    {
        $owner = $this->user();
        $campaign = $this->campaign($owner, 'My Fund');
        $private = $this->campaign($this->user(), 'Private Fund');
        $recipient = $this->recipient($campaign, 'Mine');
        app(ContributionPledgeService::class)->recordAdmin($recipient, $owner, 246810, 0);

        $this->actingAs($owner);
        $url = '/contributions/contribution-reports';
        $this->get($url)->assertOk()->assertSeeText('TZS 246,810')->assertDontSeeText('Private Fund');
        $this->get($url.'?campaign='.$private->id)->assertNotFound();
        $this->get($url.'?campaign=invalid')->assertNotFound();
        $this->assertSame(0, (int) app(ContributionReportService::class)->totals($owner, $private->id)->pledged);
    }

    public function test_empty_campaign_has_zero_totals_and_card_only_is_excluded(): void
    {
        $owner = $this->user();
        $campaign = $this->campaign($owner);
        ContributionCampaign::create(['name' => 'Cards', 'created_by' => $owner->id,
            'mode' => ContributionCampaign::MODE_CARDS, 'template_image' => 'cards/template.png',
            'status' => ContributionCampaign::STATUS_ACTIVE]);
        $service = app(ContributionReportService::class);
        $row = $service->campaignReports($owner)->sole();
        $this->assertSame($campaign->id, $row->id);
        $this->assertSame(0, (int) $row->report_pledged);
        $this->assertSame(0, (int) $row->report_outstanding);
    }

    public function test_report_viewer_only_sees_assigned_financial_campaigns_and_can_export(): void
    {
        $owner = $this->user();
        $viewer = $this->user(User::ROLE_CONTRIBUTION_STAFF);
        $campaign = $this->campaign($owner);
        $other = $this->campaign($this->user(), 'Private campaign');
        $recipient = $this->recipient($campaign, '=1+1');
        $this->recipient($other, 'Other contributor');
        app(ContributionCommitteeService::class)->assign($campaign, $owner, ['email' => $viewer->email, 'role' => 'viewer']);
        $service = app(ContributionReportService::class);

        $this->actingAs($viewer);
        $this->assertTrue(ContributionReportResource::canViewAny());
        $this->assertFalse(ContributionReportResource::canEdit($campaign));
        $this->assertSame([$campaign->id], $service->campaignReports($viewer)->pluck('contribution_campaigns.id')->all());
        $this->assertSame([$recipient->id], ContributionContributorReportResource::getEloquentQuery()->pluck('contribution_recipients.id')->all());

        $response = $this->get(route('contribution.reports.csv', ['campaign' => $campaign->id]));
        $response->assertOk()->assertDownload('contribution-balances-'.$campaign->id.'.csv');
        $content = $response->streamedContent();
        $this->assertStringContainsString("'=1+1", $content);
        $this->assertStringNotContainsString('Other contributor', $content);
        $this->assertStringNotContainsString($recipient->phone, $content);
        $this->get(route('contribution.reports.csv', ['campaign' => $other->id]))->assertForbidden();
        $xlsx = $this->get(route('contribution.reports.xlsx', ['campaign' => $campaign->id]));
        $xlsx->assertOk()->assertDownload('contribution-financial-'.$campaign->id.'.xlsx');
        $book = (new \PhpOffice\PhpSpreadsheet\Reader\Xlsx())->load($xlsx->baseResponse->getFile()->getPathname());
        try {
            $this->assertCount(4, $book->getSheetNames());
            $cell = $book->getSheetByName('Contributor Balances')->getCell('B2');
            $this->assertSame('=1+1', $cell->getValue());
            $this->assertSame(\PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING, $cell->getDataType());
            $this->assertSame(2, $book->getSheetByName('Contributor Balances')->getHighestRow());
        } finally {
            $book->disconnectWorksheets();
            @unlink($xlsx->baseResponse->getFile()->getPathname());
        }
        $this->get(route('contribution.reports.xlsx', ['campaign' => $other->id]))->assertForbidden();
    }

    public function test_communication_officer_cannot_access_financial_reports_or_csv(): void
    {
        $owner = $this->user();
        $staff = $this->user(User::ROLE_CONTRIBUTION_STAFF);
        $campaign = $this->campaign($owner);
        $this->recipient($campaign, 'Joseph');
        app(ContributionCommitteeService::class)->assign($campaign, $owner, ['email' => $staff->email, 'role' => 'communication']);
        $this->actingAs($staff);
        $this->assertFalse(ContributionReportResource::canViewAny());
        $this->assertFalse(ContributionContributorReportResource::getEloquentQuery()->exists());
        $this->get(route('contribution.reports.csv', ['campaign' => $campaign->id]))->assertForbidden();
        $this->get(route('contribution.reports.xlsx', ['campaign' => $campaign->id]))->assertForbidden();
    }
}
