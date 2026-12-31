<?php

namespace Tests\Feature;

use App\Filament\Resources\ContributionCampaignResource\Pages\EditContributionCampaign;
use App\Filament\Resources\ContributionCampaignResource\RelationManagers\RecipientsRelationManager;
use App\Models\ContributionCampaign;
use App\Models\ContributionRecipient;
use App\Models\User;
use App\Services\ContributionPledgeService;
use App\Services\ContributionSmsService;
use App\Services\ContributionWhatsAppService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ContributionMoreActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_copy_is_non_mutating_and_revocation_cancels_pending_requests(): void
    {
        Queue::fake();
        Http::fake();
        config([
            'contribution_messaging.enabled' => true,
            'contribution_messaging.test_phone' => '255754123456',
            'services.sms.driver' => 'log',
            'contribution_messaging.whatsapp_enabled' => true,
            'contribution_messaging.whatsapp_test_phone' => '255754123456',
            'contribution_messaging.whatsapp_mode' => 'log',
        ]);
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Church Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $recipient = $campaign->recipients()->create(['name' => 'Test Member', 'phone' => '255754123456']);
        $pledges = app(ContributionPledgeService::class);
        $link = $pledges->issueLink($recipient, $owner);
        $hash = $recipient->fresh()->pledge_token_hash;
        $this->assertSame($link, $pledges->copyLink($recipient, $owner));
        $this->assertSame($hash, $recipient->fresh()->pledge_token_hash);

        $data = ['kind' => 'pledge_request', 'language' => 'sw', 'request_key' => (string) Str::uuid()];
        $sms = app(ContributionSmsService::class)->enqueue($recipient, $owner, $data);
        // A separate contributor demonstrates WhatsApp cancellation without an
        // existing SMS request blocking the same message kind.
        $other = $campaign->recipients()->create(['name' => 'Other Member', 'phone' => '255754123456']);
        $pledges->issueLink($other, $owner);
        $whatsapp = app(ContributionWhatsAppService::class)->enqueue($other, $owner, array_replace($data, ['request_key' => (string) Str::uuid()]));

        $pledges->revokeLink($recipient, $owner);
        $pledges->revokeLink($other, $owner);
        $this->assertNull($recipient->fresh()->pledge_token_hash);
        $this->assertNotNull($recipient->fresh()->pledge_link_revoked_at);
        $this->assertSame('skipped', $sms->fresh()->status);
        $this->assertSame('skipped', $whatsapp->fresh()->status);

        try {
            $pledges->messagingLink($recipient, $owner);
            $this->fail('A revoked link must not be recreated by messaging.');
        } catch (ValidationException) {
            $this->assertNull($recipient->fresh()->pledge_token_hash);
        }
        $this->assertArrayNotHasKey('pledge_request', app(ContributionSmsService::class)->eligibleKinds($campaign, $recipient->fresh()));

        $replacement = $pledges->issueLink($recipient, $owner);
        $this->assertNotSame($link, $replacement);
        $this->assertSame($replacement, $pledges->copyLink($recipient, $owner));
        $this->assertSame('skipped', $sms->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_compact_action_groups_preserve_finance_card_and_messaging_permissions(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Full campaign',
            'mode' => ContributionCampaign::MODE_FULL, 'template_image' => 'cards/template.png',
            'status' => ContributionCampaign::STATUS_ACTIVE]);
        $recipient = $campaign->recipients()->create(['name' => 'Test Member', 'phone' => '255754123456']);
        $panel = Livewire::test(RecipientsRelationManager::class, [
            'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
        ]);
        $panel->assertTableActionVisible('record_payment', $recipient)
            ->assertTableActionVisible('record_pledge', $recipient)
            ->assertTableActionVisible('send_contribution_sms', $recipient)
            ->assertTableActionVisible('send_contribution_whatsapp', $recipient)
            ->assertTableActionVisible('generate', $recipient)
            ->assertTableActionHidden('preview', $recipient)
            ->assertTableActionHidden('download', $recipient)
            ->assertTableActionHidden('send', $recipient)
            ->assertTableActionHidden('resend_card', $recipient)
            ->assertSee('elive-contributor-name-header', false)
            ->assertSee('elive-contributor-name-cell', false);

        $viewer = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_STAFF, 'is_active' => true]);
        app(\App\Services\ContributionCommitteeService::class)->assign($campaign, $owner, ['email' => $viewer->email, 'role' => 'viewer']);
        $this->actingAs($viewer);
        Livewire::test(RecipientsRelationManager::class, [
            'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
        ])->assertTableActionHidden('record_payment', $recipient)
            ->assertTableActionHidden('record_pledge', $recipient)
            ->assertTableActionHidden('send_contribution_sms', $recipient)
            ->assertTableActionHidden('send_contribution_whatsapp', $recipient)
            ->assertTableActionHidden('generate', $recipient);
    }

    public function test_shared_phone_warning_is_campaign_scoped_and_allows_explicit_confirmation(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Church Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $other = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Other Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $campaign->recipients()->create(['name' => 'Existing Member', 'phone' => '255754123456']);
        $other->recipients()->create(['name' => 'Other Member', 'phone' => '255754123457']);
        $warning = 'Another contributor in this campaign uses this number.';
        Livewire::test(RecipientsRelationManager::class, [
            'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
        ])->mountTableAction('create')
            ->set('mountedTableActionsData.0.phone', '0754123457')
            ->assertDontSee($warning)
            ->set('mountedTableActionsData.0.phone', '0754123456')
            ->assertSee($warning)
            ->set('mountedTableActionsData.0.name', 'Shared Phone Member')
            ->set('mountedTableActionsData.0.confirm_shared_phone', true)
            ->callMountedTableAction()
            ->assertHasNoTableActionErrors();

        $this->assertSame(2, $campaign->recipients()->where('phone', '255754123456')->count());
    }

    public function test_shared_phone_filter_is_campaign_scoped(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Phone review',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $other = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Other',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $first = $campaign->recipients()->create(['name' => 'Alpha', 'phone' => '255754123456']);
        $second = $campaign->recipients()->create(['name' => 'Beta', 'phone' => '255754123456']);
        $unique = $campaign->recipients()->create(['name' => 'Gamma', 'phone' => '255754123457']);
        $foreign = $other->recipients()->create(['name' => 'Foreign', 'phone' => '255754123457']);

        Livewire::test(RecipientsRelationManager::class, [
            'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
        ])->assertSee('Shared phone (2)')
            ->filterTable('shared_phone')
            ->assertCanSeeTableRecords([$first, $second])
            ->assertCanNotSeeTableRecords([$unique, $foreign]);
    }

    public function test_latest_channel_status_filter_uses_latest_send_in_each_channel(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Delivery review',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $recipient = $campaign->recipients()->create(['name' => 'Alpha', 'phone' => '255754123456']);
        $other = $campaign->recipients()->create(['name' => 'Beta', 'phone' => '255754123457']);
        foreach ([['sms', 'failed'], ['sms', 'delivered'], ['whatsapp', 'submitted']] as [$channel, $status]) {
            $recipient->messageSends()->create([
                'contribution_campaign_id' => $campaign->id, 'requested_by' => $owner->id,
                'request_key' => (string) Str::uuid(), 'kind' => 'pledge_request',
                'language' => 'sw', 'phone' => $recipient->phone, 'channel' => $channel, 'status' => $status,
            ]);
        }

        $this->assertSame('delivered', $recipient->fresh()->latestSmsSend->status);
        $this->assertSame('submitted', $recipient->fresh()->latestWhatsAppSend->status);
        $panel = Livewire::test(RecipientsRelationManager::class, [
            'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
        ]);
        $panel->filterTable('latest_sms_status', 'delivered')->assertCanSeeTableRecords([$recipient])->assertCanNotSeeTableRecords([$other]);
        $panel->filterTable('latest_sms_status', 'failed')->assertCanNotSeeTableRecords([$recipient, $other]);
        $panel->filterTable('latest_sms_status', 'not_sent')->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$recipient]);
    }

    public function test_more_menu_link_and_delete_actions_follow_contributor_state(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Church Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $recipient = $campaign->recipients()->create(['name' => 'Test Member', 'phone' => '255754123456']);
        $panel = Livewire::test(RecipientsRelationManager::class, [
            'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
        ]);
        $panel->assertTableActionVisible('generate_pledge_link', $recipient)
            ->assertTableActionHidden('copy_pledge_link', $recipient)
            ->assertTableActionVisible('message_history', $recipient)
            ->assertTableActionVisible('delete', $recipient);

        app(ContributionPledgeService::class)->issueLink($recipient, $owner);
        $recipient->refresh();
        Livewire::test(RecipientsRelationManager::class, [
            'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
        ])->assertTableActionVisible('copy_pledge_link', $recipient)
            ->assertTableActionVisible('revoke_pledge_link', $recipient);
    }
    public function test_contributors_search_and_payment_preview_are_campaign_scoped(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $other = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Other Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $recipient = $campaign->recipients()->create(['name' => 'Alpha Member', 'phone' => '255754123456']);
        $second = $campaign->recipients()->create(['name' => 'Beta Member', 'phone' => '255754123457']);
        $foreign = $other->recipients()->create(['name' => 'Foreign Member', 'phone' => '255754123456']);
        $panel = Livewire::test(RecipientsRelationManager::class, [
            'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
        ]);
        $panel->assertSee('2 contributors')
            ->searchTable('0754123456')
            ->assertCanSeeTableRecords([$recipient])
            ->assertCanNotSeeTableRecords([$second, $foreign])
            ->searchTable('+255754123457')
            ->assertCanSeeTableRecords([$second])
            ->assertCanNotSeeTableRecords([$recipient, $foreign])
            ->searchTable('alpha')
            ->assertCanSeeTableRecords([$recipient])
            ->assertCanNotSeeTableRecords([$second, $foreign])
            ->mountTableAction('record_payment', $recipient)
            ->set('mountedTableActionsData.0.amount', 10000)
            ->assertSee('Projected balance after verification')
            ->assertSee('No active pledge · no outstanding balance.')
            ->assertDontSee('above remaining pledge');
        $this->assertSame(0, $recipient->payments()->count());

        app(ContributionPledgeService::class)->recordAdmin($recipient, $owner, 5000, 0);
        Livewire::test(RecipientsRelationManager::class, [
            'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
        ])->mountTableAction('record_payment', $recipient->fresh())
            ->set('mountedTableActionsData.0.amount', 10000)
            ->assertSee('Projected balance after verification')
            ->assertSee('TZS 5,000 above remaining pledge');
        $this->assertSame(0, $recipient->payments()->count());
    }

    public function test_status_counts_and_quick_filters_cover_every_contributor(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $other = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Other Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $members = collect(['Empty', 'Unpaid', 'Partial', 'Settled', 'Exceeded', 'Direct', 'Cancelled'])
            ->mapWithKeys(fn (string $name) => [$name => $campaign->recipients()->create(['name' => $name, 'phone' => '255754123456'])]);
        $foreign = $other->recipients()->create(['name' => 'Foreign', 'phone' => '255754123456']);
        $pledges = app(ContributionPledgeService::class);
        $payments = app(\App\Services\ContributionPaymentService::class);
        foreach (['Unpaid', 'Partial', 'Settled', 'Exceeded', 'Cancelled'] as $name) {
            $pledges->recordAdmin($members[$name], $owner, 10000, 0);
        }
        $pledges->cancelAdmin($members['Cancelled'], $owner, $members['Cancelled']->fresh()->latestPledge->id);
        foreach (['Partial' => 5000, 'Settled' => 10000, 'Exceeded' => 15000, 'Direct' => 5000] as $name => $amount) {
            $payments->record($members[$name], $owner, [
                'amount' => $amount, 'method' => 'cash', 'payment_date' => today()->toDateString(), 'request_key' => (string) Str::uuid(),
            ]);
        }
        $panel = Livewire::test(RecipientsRelationManager::class, [
            'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
        ]);
        $panel->assertSee('7 contributors')
            ->assertSee('No pledge · 1')
            ->assertSee('Unpaid · 1')
            ->assertSee('Partially paid · 1')
            ->assertSee('Settled · 2')
            ->assertSee('Direct · 1')
            ->assertSee('Cancelled · 1')
            ->assertSee('+255 754 123 456')
            ->call('applyContributorStatusFilter', 'settled_all')
            ->assertSet('tableFilters.financial_status.value', 'settled_all')
            ->assertCanSeeTableRecords([$members['Settled'], $members['Exceeded']])
            ->assertCanNotSeeTableRecords([$members['Unpaid'], $members['Direct'], $foreign])
            ->call('applyContributorStatusFilter', 'direct')
            ->assertCanSeeTableRecords([$members['Direct']])
            ->assertCanNotSeeTableRecords([$members['Settled'], $foreign])
            ->call('applyContributorStatusFilter', 'cancelled')
            ->assertCanSeeTableRecords([$members['Cancelled']])
            ->assertCanNotSeeTableRecords([$members['Empty'], $foreign])
            ->call('applyContributorStatusFilter', 'all')
            ->assertCanSeeTableRecords($members->values())
            ->assertCanNotSeeTableRecords([$foreign])
            ->filterTable('financial_status', 'unpaid')
            ->assertCanSeeTableRecords([$members['Unpaid']])
            ->assertCanNotSeeTableRecords([$members['Settled'], $foreign]);
        $this->assertSame('255754123456', $members['Empty']->fresh()->phone);
    }

    public function test_bulk_reminder_shared_phone_confirmation_and_personalized_preview(): void
    {
        Queue::fake();
        Http::fake();
        config(['contribution_messaging.enabled' => true, 'contribution_messaging.test_phone' => '255754123456', 'services.sms.driver' => 'log']);
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Shared Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $first = $campaign->recipients()->create(['name' => 'Alpha Member', 'phone' => '255754123456']);
        $second = $campaign->recipients()->create(['name' => 'Beta Member', 'phone' => '255754123456']);
        $pledges = app(ContributionPledgeService::class);
        $pledges->recordAdmin($first, $owner, 100000, 0);
        $pledges->recordAdmin($second, $owner, 200000, 0);
        $panel = Livewire::test(RecipientsRelationManager::class, ['ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class])
            ->mountTableBulkAction('outstanding_reminders', [$first, $second])
            ->assertSee('2 eligible contributors share 1 phone number(s)')
            ->assertSee('Habari Alpha Member')
            ->assertSee('TZS 100,000')
            ->set('mountedTableBulkActionData.preview_recipient', $second->id)
            ->assertSee('Habari Beta Member')
            ->assertSee('TZS 200,000')
            ->callMountedTableBulkAction()
            ->assertHasTableBulkActionErrors(['confirm_shared_phones']);
        $this->assertSame(0, $first->messageSends()->count());
        $this->assertSame(0, $second->messageSends()->count());
        $panel->set('mountedTableBulkActionData.confirm_shared_phones', true)
            ->callMountedTableBulkAction()
            ->assertHasNoTableBulkActionErrors();
        $this->assertSame(1, $first->messageSends()->count());
        $this->assertSame(1, $second->messageSends()->count());
        Http::assertNothingSent();
    }

}
