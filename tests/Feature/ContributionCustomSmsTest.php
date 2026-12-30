<?php

namespace Tests\Feature;

use App\Filament\Resources\ContributionCampaignResource\Pages\EditContributionCampaign;
use App\Filament\Resources\ContributionCampaignResource\RelationManagers\RecipientsRelationManager;
use App\Models\ContributionCampaign;
use App\Models\ContributionMessageSend;
use App\Models\User;
use App\Services\ContributionPledgeService;
use App\Services\ContributionSmsService;
use App\Services\SmsService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class ContributionCustomSmsTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $mode = ContributionCampaign::MODE_PLEDGES): array
    {
        config([
            'contribution_messaging.enabled' => true,
            'contribution_messaging.test_phone' => '255754123456',
            'services.sms.driver' => 'log',
        ]);
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $campaign = ContributionCampaign::create([
            'created_by' => $owner->id, 'name' => 'Church Fund', 'mode' => $mode,
            'status' => ContributionCampaign::STATUS_ACTIVE,
            'template_image' => $mode === ContributionCampaign::MODE_CARDS ? 'templates/card.jpg' : null,
        ]);
        $recipient = $campaign->recipients()->create(['name' => 'Test Member', 'phone' => '255754123456']);
        return [$owner, $campaign, $recipient];
    }

    public function test_custom_text_is_saved_and_rendered_with_private_link_without_persisting_token(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        config(['services.sms.driver' => 'http']);
        URL::forceRootUrl('https://staging-digital.elive.co.tz');
        URL::forceScheme('https');
        $this->partialMock(SmsService::class, function ($mock): void {
            $mock->shouldReceive('send')->once()->withArgs(function ($phone, $body, $id): bool {
                return $phone === '255754123456'
                    && preg_match('#^Habari Test Member, shiriki Church Fund: https://staging-digital\.elive\.co\.tz/p/[A-Za-z0-9_-]{16}$#D', $body);
            })->andReturn(['success' => true, 'driver' => 'http', 'shoot_id' => 'test-sms-id']);
        });
        $template = 'Habari #NAME#, shiriki #CAMPAIGN_NAME#: #PLEDGE_LINK#';
        $data = ['kind' => 'pledge_request', 'language' => 'sw', 'request_key' => (string) Str::uuid(), 'sms_body_template' => $template];
        $service = app(ContributionSmsService::class);
        $send = $service->sendImmediately($recipient, $owner, $data);
        $this->assertSame('submitted', $send->status, $send->error ?? '');
        $this->assertSame($template, $send->sms_body_template);
        $this->assertNotNull($recipient->fresh()->pledge_token_hash);
        $this->assertStringNotContainsString($recipient->fresh()->pledge_token_secret, $send->sms_body_template);
        $this->assertSame($send->id, $service->sendImmediately($recipient, $owner, $data)->id);
        $this->expectException(ValidationException::class);
        $service->sendImmediately($recipient, $owner, array_replace($data, ['sms_body_template' => $template.' Asante.']));
    }

    public function test_sms_custom_kind_is_isolated_from_whatsapp_and_works_for_cards_only(): void
    {
        Http::fake();
        [$owner, $campaign, $recipient] = $this->fixture(ContributionCampaign::MODE_CARDS);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $this->assertArrayNotHasKey('custom', ContributionMessageSend::kinds());
        $this->assertSame(['custom' => 'Custom SMS'], app(ContributionSmsService::class)->eligibleKinds($campaign, $recipient, true));
        $data = ['kind' => 'custom', 'language' => 'sw', 'request_key' => (string) Str::uuid(), 'sms_body_template' => 'Habari #NAME#, karibu.'];
        Livewire::test(RecipientsRelationManager::class, ['ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class])
            ->callTableAction('send_contribution_sms', $recipient, data: $data)->assertHasNoTableActionErrors();
        $this->assertSame('logged', $recipient->messageSends()->sole()->status);
        Http::assertNothingSent();
    }

    public function test_revocation_cancels_queued_custom_sms_with_private_link(): void
    {
        Queue::fake();
        Http::fake();
        [$owner, $campaign, $recipient] = $this->fixture();
        $pledges = app(ContributionPledgeService::class);
        $pledges->issueLink($recipient, $owner);
        $service = app(ContributionSmsService::class);
        $send = $service->enqueue($recipient, $owner, [
            'kind' => 'custom', 'language' => 'sw', 'request_key' => (string) Str::uuid(),
            'sms_body_template' => 'Habari #NAME#. #PLEDGE_LINK#',
        ]);
        $pledges->revokeLink($recipient, $owner);
        $service->process($send->id);
        $this->assertSame('skipped', $send->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_pledge_request_requires_placeholder_and_rejects_unknown_variables(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $service = app(ContributionSmsService::class);
        foreach (['Habari #NAME#', 'Habari #UNKNOWN# #PLEDGE_LINK#'] as $invalid) {
            try {
                $service->sendImmediately($recipient, $owner, [
                    'kind' => 'pledge_request', 'language' => 'sw', 'request_key' => (string) Str::uuid(),
                    'sms_body_template' => $invalid,
                ]);
                $this->fail('Invalid template must be rejected.');
            } catch (ValidationException) {
                $this->assertSame(0, $recipient->messageSends()->count());
            }
        }
    }
}
