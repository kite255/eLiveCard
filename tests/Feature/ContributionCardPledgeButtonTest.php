<?php

namespace Tests\Feature;

use App\Models\ContributionCampaign;
use App\Models\ContributionRecipient;
use App\Models\User;
use App\Services\ContributionCardSendService;
use App\Services\ContributionPledgeService;
use App\Services\ContributionWhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContributionCardPledgeButtonTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(string $mode = 'live'): array
    {
        Storage::fake('public');
        Storage::disk('public')->put('contributions/personal-card.jpg', 'image');
        URL::forceRootUrl('https://staging-digital.elive.co.tz');
        URL::forceScheme('https');
        config([
            'app.url' => 'https://staging-digital.elive.co.tz',
            'services.whatsapp.enabled' => true, 'services.whatsapp.driver' => 'meta_cloud_api',
            'services.whatsapp.access_token' => 'test-token', 'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.api_version' => 'v25.0', 'services.whatsapp.base_url' => 'https://graph.facebook.com',
            'services.whatsapp.verify_webhook_signature' => true, 'services.whatsapp.app_secret' => 'test-secret',
            'contribution_messaging.whatsapp_enabled' => true,
            'contribution_messaging.whatsapp_mode' => $mode,
            'contribution_messaging.whatsapp_test_phone' => '255754123456',
            'contribution_messaging.whatsapp_templates.pledge_request.sw' => 'contribution_request_test_sw',
            'contribution_messaging.whatsapp_pledge_button_base' => 'https://staging-digital.elive.co.tz/p/',
        ]);
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.combined-card']]], 200)]);
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $campaign = ContributionCampaign::create([
            'created_by' => $owner->id, 'name' => 'Church Fund', 'mode' => ContributionCampaign::MODE_FULL,
            'status' => ContributionCampaign::STATUS_ACTIVE, 'template_image' => 'templates/card.jpg',
            'whatsapp_template_name' => 'contribution_card_sw', 'whatsapp_language_code' => 'sw',
        ]);
        $recipient = $campaign->recipients()->create([
            'name' => 'Test Member', 'phone' => '255754123456', 'generated_card_path' => 'contributions/personal-card.jpg',
            'generation_status' => ContributionRecipient::STATUS_GENERATED,
        ]);
        return [$owner, $campaign, $recipient];
    }

    public function test_full_card_has_personalized_image_two_body_parameters_and_private_url_button(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $send = app(ContributionCardSendService::class)->request($recipient, $owner, (string) Str::uuid());
        $this->assertSame('submitted', $send->status, $send->error ?? '');
        $this->assertSame('image_button', $send->template_layout);
        $this->assertSame('submitted', $recipient->fresh()->whatsapp_status);
        $token = $recipient->fresh()->pledge_token_secret;
        $this->assertNotEmpty($token);
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($token): bool {
            $data = $request->data();
            return data_get($data, 'template.name') === 'contribution_request_test_sw'
                && str_ends_with(data_get($data, 'template.components.0.parameters.0.image.link'), '/contributions/personal-card.jpg')
                && data_get($data, 'template.components.1.parameters.0.text') === 'Test Member'
                && data_get($data, 'template.components.1.parameters.1.text') === 'Church Fund'
                && data_get($data, 'template.components.2.sub_type') === 'url'
                && data_get($data, 'template.components.2.index') === '0'
                && data_get($data, 'template.components.2.parameters.0.text') === $token;
        });
        $this->assertDatabaseMissing('message_logs', ['provider_message_id' => 'wamid.combined-card']);
        $this->assertTrue(app(ContributionWhatsAppService::class)->applyDeliveryStatus([
            'id' => 'wamid.combined-card', 'recipient_id' => '255754123456', 'status' => 'delivered',
        ], ['phone_number_id' => '123456']));
        $this->assertSame('delivered', $send->fresh()->status);
        $this->assertSame('delivered', $recipient->fresh()->whatsapp_status);
    }

    public function test_full_card_log_mode_creates_no_token_or_live_delivery(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture('log');
        $send = app(ContributionCardSendService::class)->request($recipient, $owner, (string) Str::uuid());
        $this->assertSame('logged', $send->status, $send->error ?? '');
        $this->assertNull($recipient->fresh()->pledge_token_hash);
        $this->assertNull($recipient->fresh()->sent_at);
        Http::assertNothingSent();
    }

    public function test_revoking_link_cancels_queued_combined_cards_and_blocks_automatic_link_creation(): void
    {
        Queue::fake();
        [$owner, $campaign, $recipient] = $this->fixture('log');
        $pledges = app(ContributionPledgeService::class);
        $pledges->issueLink($recipient, $owner);
        $service = app(ContributionCardSendService::class);
        $send = $service->request($recipient, $owner, (string) Str::uuid(), queue: true);
        $pledges->revokeLink($recipient, $owner);
        $service->process($send->id);
        $this->assertSame('skipped', $send->fresh()->status);
        try {
            $service->request($recipient, $owner, (string) Str::uuid(), resend: true);
            $this->fail('Revocation must block a new combined card.');
        } catch (ValidationException) {
            $this->assertNull($recipient->fresh()->pledge_token_hash);
        }
        Http::assertNothingSent();
    }
}
