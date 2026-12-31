<?php

namespace Tests\Feature;

use App\Filament\Resources\ContributionCampaignResource\Pages\CreateContributionCampaign;
use App\Filament\Resources\ContributionCampaignResource\Pages\ListContributionCampaigns;
use App\Filament\Resources\ContributionCampaignResource\Pages\ViewContributionCampaign;
use App\Filament\Resources\ContributionCampaignResource\RelationManagers\RecipientsRelationManager;
use App\Filament\Resources\ContributionPaymentResource\Pages\ListContributionPayments;
use App\Models\ContributionCampaign;
use App\Models\User;
use App\Services\ContributionCommitteeService;
use App\Services\ContributionPaymentService;
use App\Services\ContributionPledgeService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class ContributionCampaignWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    private function campaign(User $owner, string $name, string $status = ContributionCampaign::STATUS_ACTIVE): ContributionCampaign
    {
        return ContributionCampaign::create(['created_by' => $owner->id, 'name' => $name,
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => $status, 'target_amount' => 500000]);
    }

    private function payment($recipient, User $actor, int $amount)
    {
        return app(ContributionPaymentService::class)->record($recipient, $actor, [
            'amount' => $amount, 'method' => 'cash', 'payment_date' => today()->toDateString(),
            'request_key' => (string) Str::uuid(),
        ]);
    }

    public function test_campaign_list_tabs_progress_deadlines_and_permissions(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_MANAGER, 'is_active' => true]);
        $otherOwner = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_MANAGER, 'is_active' => true]);
        $staff = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_STAFF, 'is_active' => true]);
        $active = $this->campaign($owner, 'Active fund');
        $active->update(['deadline' => today()]);
        $draft = $this->campaign($owner, 'Draft fund', ContributionCampaign::STATUS_DRAFT);
        $draft->update(['deadline' => today()->subDay()]);
        $private = $this->campaign($otherOwner, 'Other owner fund');
        $recipient = $active->recipients()->create(['name' => 'Test contributor', 'phone' => '255754123456']);
        $this->payment($recipient, $owner, 54000);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));

        $list = Livewire::test(ListContributionCampaigns::class)
            ->assertCanSeeTableRecords([$active, $draft])
            ->assertCanNotSeeTableRecords([$private])
            ->assertSee('TZS 54,000')->assertSee('10.8%')->assertSee('Due today')->assertSee('Deadline passed')
            ->assertSee('Open Campaign')->assertSee('Export Excel');
        $list->set('activeTab', 'active')->assertCanSeeTableRecords([$active])->assertCanNotSeeTableRecords([$draft, $private]);
        $list->set('activeTab', 'draft')->assertCanSeeTableRecords([$draft])->assertCanNotSeeTableRecords([$active]);

        app(ContributionCommitteeService::class)->assign($active, $owner, ['email' => $staff->email, 'role' => 'communication']);
        $this->actingAs($staff);
        Livewire::test(ListContributionCampaigns::class)->assertCanSeeTableRecords([$active])
            ->assertCanNotSeeTableRecords([$draft, $private])
            ->assertDontSee('TZS 54,000')->assertDontSee('10.8%')->assertDontSee('Export Excel');
    }

    public function test_campaign_workspace_totals_and_contextual_payments_are_isolated(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = $this->campaign($owner, 'First campaign');
        $other = $this->campaign($owner, 'Other campaign');
        $recipient = $campaign->recipients()->create(['name' => 'First contributor', 'phone' => '255754123456']);
        $otherRecipient = $other->recipients()->create(['name' => 'Other contributor', 'phone' => '255754123457']);
        app(ContributionPledgeService::class)->recordAdmin($recipient, $owner, 100000, 0);
        $one = $this->payment($recipient, $owner, 25000);
        $two = $this->payment($otherRecipient, $owner, 99999);

        Livewire::test(ViewContributionCampaign::class, ['record' => $campaign->id])
            ->assertSee('First campaign')->assertSee('TZS 100,000')->assertSee('TZS 25,000')
            ->assertSee('TZS 75,000')->assertDontSee('TZS 99,999')
            ->assertSee('Contributors')->assertDontSee('Open Designer')
            ->assertSee('Manage Campaign')->assertSee('Export')->assertSee('Recorded Payments')->assertSee('Reported Payments');

        Livewire::withQueryParams(['campaign' => $campaign->id])->test(ListContributionPayments::class)
            ->assertCanSeeTableRecords([$one])->assertCanNotSeeTableRecords([$two])->assertSee('Reported Payments');
        Livewire::withQueryParams(['section' => 'contributors'])->test(ViewContributionCampaign::class, ['record' => $campaign->id])
            ->assertStatus(200)->assertDontSee('Manage Campaign')->assertSee('Add Contributor')->assertSee('Import');
        Livewire::withQueryParams(['section' => 'payment-claims'])->test(ViewContributionCampaign::class, ['record' => $campaign->id])
            ->assertStatus(200)->assertSee('Recorded Payments')->assertSee('Reported payments are not part of verified collections');
    }

    public function test_excess_contributions_do_not_reduce_other_contributors_outstanding_balances(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $campaign = $this->campaign($owner, 'Excess review');
        $a = $campaign->recipients()->create(['name' => 'Overpaid', 'phone' => '255754123456']);
        $b = $campaign->recipients()->create(['name' => 'Outstanding', 'phone' => '255754123457']);
        $c = $campaign->recipients()->create(['name' => 'Direct', 'phone' => '255754123458']);
        app(ContributionPledgeService::class)->recordAdmin($a, $owner, 20000, 0);
        app(ContributionPledgeService::class)->recordAdmin($b, $owner, 50000, 0);
        $this->payment($a, $owner, 50000);
        $this->payment($c, $owner, 10000);
        $totals = app(\App\Services\ContributionReportService::class)->totals($owner, $campaign->id);

        $this->assertSame(50000, (int) $totals->outstanding);
        $this->assertSame(30000, (int) $totals->excess);
        $this->assertSame(60000, (int) $totals->paid);
    }

    public function test_workspace_hides_financial_data_from_communication_role(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $staff = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_STAFF, 'is_active' => true]);
        $campaign = $this->campaign($owner, 'Private financial campaign');
        $other = $this->campaign($owner, 'Unassigned campaign');
        $recipient = $campaign->recipients()->create(['name' => 'First contributor', 'phone' => '255754123456']);
        $this->payment($recipient, $owner, 123456);
        app(ContributionCommitteeService::class)->assign($campaign, $owner, ['email' => $staff->email, 'role' => 'communication']);
        $this->actingAs($staff);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));

        Livewire::test(ViewContributionCampaign::class, ['record' => $campaign->id])
            ->assertSee('Private financial campaign')->assertSee('Messages')
            ->assertDontSee('Verified collected')->assertDontSee('TZS 123,456')
            ->assertDontSee('Campaign target')->assertDontSee('Manage Campaign')->assertDontSee('Export Excel')->assertDontSee('Recorded Payments');
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        Livewire::test(ViewContributionCampaign::class, ['record' => $other->id]);
    }

    public function test_create_wizard_requires_explicit_mode_and_opens_workspace(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));

        Livewire::test(CreateContributionCampaign::class)
            ->assertSee('Campaign details')->assertSee('Review and activate')
            ->fillForm([
                'mode' => ContributionCampaign::MODE_PLEDGES,
                'campaign_type' => 'church',
                'name' => 'New wizard campaign',
                'status' => ContributionCampaign::STATUS_DRAFT,
            ])->call('create')->assertHasNoFormErrors();

        $this->assertDatabaseHas('contribution_campaigns', [
            'name' => 'New wizard campaign', 'mode' => ContributionCampaign::MODE_PLEDGES,
            'status' => ContributionCampaign::STATUS_DRAFT,
        ]);
    }


    public function test_public_link_panel_explains_private_and_closed_campaigns_and_shows_share_controls(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = $this->campaign($owner, 'Registration campaign');
        Livewire::test(ViewContributionCampaign::class, ['record' => $campaign->id])
            ->assertSee('Public contribution link')->assertSee('Configure Registration')
            ->assertSee('This campaign is private')->assertDontSee('Copy Link');

        $campaign->update(['registration_mode' => ContributionCampaign::REGISTRATION_HYBRID]);
        $url = route('contribution.public.show', ['token' => $campaign->public_registration_token]);
        Livewire::test(ViewContributionCampaign::class, ['record' => $campaign->id])
            ->assertSee('Public link available')->assertSee('Copy Link')->assertSee('Download QR')->assertSee('Share via WhatsApp')->assertSee('https://wa.me/?text=', false)
            ->assertSee($url)->assertDontSee('Configure Registration');

        $campaign->update(['status' => ContributionCampaign::STATUS_PAUSED]);
        Livewire::test(ViewContributionCampaign::class, ['record' => $campaign->id])
            ->assertSee('Registration is closed')->assertDontSee($url)->assertDontSee('Copy Link');
    }

    public function test_public_link_panel_requires_link_permission(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $staff = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_STAFF, 'is_active' => true]);
        $campaign = $this->campaign($owner, 'Restricted public link');
        $campaign->update(['registration_mode' => ContributionCampaign::REGISTRATION_HYBRID]);
        app(ContributionCommitteeService::class)->assign($campaign, $owner, ['email' => $staff->email, 'role' => 'viewer']);
        $this->actingAs($staff);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        Livewire::test(ViewContributionCampaign::class, ['record' => $campaign->id])
            ->assertDontSee('Public contribution link')->assertDontSee('Copy Link')
            ->assertDontSee($campaign->public_registration_token);
    }

    public function test_campaign_quick_actions_preserve_records_and_revoke_only_public_link(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = $this->campaign($owner, 'Campaign management');
        $campaign->update(['registration_mode' => ContributionCampaign::REGISTRATION_HYBRID]);
        $recipient = $campaign->recipients()->create(['name' => 'Member', 'phone' => '255754123456']);
        $pledges = app(ContributionPledgeService::class);
        $first = $pledges->recordAdmin($recipient, $owner, 100000, 0);
        $private = $pledges->issueLink($recipient, $owner);
        $public = route('contribution.public.show', ['token' => $campaign->public_registration_token]);
        Livewire::test(ViewContributionCampaign::class, ['record' => $campaign->id])->callAction('deactivate_public_link');
        $this->assertNull($campaign->fresh()->public_registration_token);
        $this->assertTrue($campaign->fresh()->acceptsPledges());
        $this->get($public)->assertNotFound();
        $this->get($private)->assertOk();
        Livewire::test(ViewContributionCampaign::class, ['record' => $campaign->id])->callAction('pause_campaign');
        $this->assertSame(ContributionCampaign::STATUS_PAUSED, $campaign->fresh()->status);
        Livewire::test(ViewContributionCampaign::class, ['record' => $campaign->id])
            ->mountAction('complete_campaign')->assertSee('Outstanding pledges: TZS 100,000')
            ->assertSee('Pending verification: TZS 0')->callMountedAction();
        $this->assertSame(ContributionCampaign::STATUS_COMPLETED, $campaign->fresh()->status);
        $this->assertTrue($campaign->fresh()->acceptsPayments());
        $this->assertSame($first->id, $recipient->fresh()->latestPledge->id);
    }

    public function test_late_payment_reconciliation_does_not_reopen_pledges(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = $this->campaign($owner, 'Reconciliation campaign');
        $recipient = $campaign->recipients()->create(['name' => 'Member', 'phone' => '255754123456']);
        app(ContributionPledgeService::class)->recordAdmin($recipient, $owner, 100000, 0);
        foreach ([ContributionCampaign::STATUS_PAUSED, ContributionCampaign::STATUS_COMPLETED] as $status) {
            $campaign->update(['status' => $status]);
            $this->assertFalse($campaign->acceptsPledges());
            $this->assertTrue($campaign->acceptsPayments());
            $this->payment($recipient, $owner, 20000);
            Livewire::test(RecipientsRelationManager::class, [
                'ownerRecord' => $campaign, 'pageClass' => ViewContributionCampaign::class,
            ])->assertTableActionVisible('record_payment', $recipient)
                ->assertTableActionHidden('record_pledge', $recipient);
        }
        $this->assertSame(60000, (int) $recipient->fresh()->outstanding_amount);
        foreach ([ContributionCampaign::STATUS_DRAFT, ContributionCampaign::STATUS_ARCHIVED] as $status) {
            $campaign->update(['status' => $status]);
            $this->assertFalse($campaign->acceptsPayments());
            try {
                $this->payment($recipient, $owner, 1000);
                $this->fail('Inactive campaign must reject a new payment.');
            } catch (HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
    }
}
