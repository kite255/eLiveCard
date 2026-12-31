<?php

namespace Tests\Feature;

use App\Models\ContributionCampaign;
use App\Models\User;
use App\Services\ContributionWhatsAppService;
use App\Services\ContributionWhatsAppTemplateRegistry as Registry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContributionWhatsAppTemplateRegistryTest extends TestCase
{
    use RefreshDatabase;

    private function setupRegistry(): User
    {
        config(['services.whatsapp.business_account_id' => '123456', 'services.whatsapp.access_token' => 'fake-token',
            'services.whatsapp.api_version' => 'v25.0',
            'contribution_messaging.whatsapp_enabled' => true,
            'contribution_messaging.whatsapp_mode' => 'log',
            'contribution_messaging.whatsapp_test_phone' => '255754123456']);
        Queue::fake();
        Http::preventStrayRequests();
        return User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
    }

    private function approved(string $name, string $status = 'APPROVED', int $count = 2): void
    {
        $body = $count === 2 ? 'Habari {{1}}, tunaomba ushiriki katika {{2}}.' : 'Habari {{1}}';
        Http::fake(['https://graph.facebook.com/*' => Http::response(['data' => [[
            'id' => '987654', 'name' => $name, 'language' => 'sw', 'status' => $status,
            'components' => [
                ['type' => 'HEADER', 'format' => 'IMAGE'],
                ['type' => 'BODY', 'text' => $body],
                ['type' => 'BUTTONS', 'buttons' => [['type' => 'URL', 'url' => 'https://digital.elive.co.tz/p/{{1}}']]],
            ],
        ]]], 200)]);
    }

    public function test_admin_registers_approved_template_and_campaign_inherits_or_overrides_default(): void
    {
        $admin = $this->setupRegistry();
        $registry = app(Registry::class);
        $this->approved('first_request');
        $first = $registry->register($admin, 'pledge_request_sw', 'first_request', 'sw');
        $registry->setDefault($admin, $first);
        $owner = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_MANAGER, 'is_active' => true]);
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Church',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $recipient = $campaign->recipients()->create(['name' => 'Joseph', 'phone' => '255754123456']);
        $service = app(ContributionWhatsAppService::class);
        $send = $service->enqueue($recipient, $owner, ['kind' => 'pledge_request', 'language' => 'sw', 'request_key' => (string) Str::uuid()]);
        $this->assertSame('first_request', $send->template_name);
        $registry->clearDefault($admin, $first);
        $service->process($send->id);
        $this->assertSame('skipped', $send->fresh()->status);
        $campaign->update(['whatsapp_template_overrides' => ['pledge_request_sw' => $first->id]]);
        $send = $service->enqueue($recipient, $owner, ['kind' => 'pledge_request', 'language' => 'sw', 'request_key' => (string) Str::uuid()]);
        $this->assertSame('first_request', $send->template_name);
        $service->process($send->id);
        $this->assertSame('logged', $send->fresh()->status);
    }

    public function test_unapproved_template_is_rejected(): void
    {
        $admin = $this->setupRegistry();
        $this->approved('pending_request', 'PENDING');
        $this->expectException(ValidationException::class);
        app(Registry::class)->register($admin, 'pledge_request_sw', 'pending_request', 'sw');
    }

    public function test_wrong_body_layout_is_rejected(): void
    {
        $admin = $this->setupRegistry();
        $this->approved('bad_request', 'APPROVED', 1);
        $this->expectException(ValidationException::class);
        app(Registry::class)->register($admin, 'pledge_request_sw', 'bad_request', 'sw');
    }

    public function test_only_super_admin_can_register(): void
    {
        $this->setupRegistry();
        $owner = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_MANAGER, 'is_active' => true]);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(Registry::class)->register($owner, 'pledge_request_sw', 'x', 'sw');
    }

    public function test_mismatched_purpose_cannot_be_assigned(): void
    {
        $admin = $this->setupRegistry();
        $this->approved('pledge_request_test');
        $row = app(Registry::class)->register($admin, 'pledge_request_sw', 'pledge_request_test', 'sw');
        $this->expectException(ValidationException::class);
        ContributionCampaign::create(['created_by' => $admin->id, 'name' => 'Church',
            'mode' => ContributionCampaign::MODE_PLEDGES,
            'whatsapp_template_overrides' => ['thank_you_sw' => $row->id]]);
    }

    public function test_template_assignment_form_preserves_omitted_overrides_and_clears_explicit_selections(): void
    {
        $admin = $this->setupRegistry();
        $this->approved('editable_request');
        $row = app(Registry::class)->register($admin, 'pledge_request_sw', 'editable_request', 'sw');
        $campaign = ContributionCampaign::create(['created_by' => $admin->id, 'name' => 'Church',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE,
            'whatsapp_template_overrides' => ['pledge_request_sw' => $row->id]]);
        $form = \App\Support\ContributionWhatsAppAssignmentForm::class;
        $this->assertSame('custom', $form::selection($campaign));
        $campaign->update($form::prepare(['whatsapp_assignment_mode' => 'custom', 'whatsapp_template_overrides' => []], $campaign));
        $this->assertEquals(['pledge_request_sw' => $row->id], $campaign->fresh()->whatsapp_template_overrides);
        $campaign->update($form::prepare(['whatsapp_assignment_mode' => 'custom', 'whatsapp_template_overrides' => ['pledge_request_sw' => null]], $campaign));
        $this->assertNull($campaign->fresh()->whatsapp_template_overrides);
        $campaign->update($form::prepare(['whatsapp_assignment_mode' => 'custom', 'whatsapp_template_overrides' => ['pledge_request_sw' => $row->id]], $campaign));
        $campaign->update($form::prepare(['whatsapp_assignment_mode' => 'default'], $campaign));
        $this->assertNull($campaign->fresh()->whatsapp_template_overrides);
        $this->assertSame('default', $form::selection($campaign->fresh()));
    }

    public function test_edit_campaign_form_can_restore_system_defaults(): void
    {
        $admin = $this->setupRegistry();
        $this->approved('edit_request');
        $row = app(Registry::class)->register($admin, 'pledge_request_sw', 'edit_request', 'sw');
        $campaign = ContributionCampaign::create(['created_by' => $admin->id, 'name' => 'Church',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE,
            'whatsapp_template_overrides' => ['pledge_request_sw' => $row->id]]);
        $this->actingAs($admin);
        \Filament\Facades\Filament::setCurrentPanel(\Filament\Facades\Filament::getPanel('contributions'));
        \Livewire\Livewire::test(\App\Filament\Resources\ContributionCampaignResource\Pages\EditContributionCampaign::class,
            ['record' => $campaign->getRouteKey()])
            ->assertFormSet(['whatsapp_assignment_mode' => 'custom'])
            ->assertSee('WhatsApp Templates')
            ->fillForm(['whatsapp_assignment_mode' => 'default'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertNull($campaign->fresh()->whatsapp_template_overrides);
    }
}
