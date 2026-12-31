<?php

namespace Tests\Feature;

use App\Models\ContributionCampaign;
use App\Models\ContributionMessageSend;
use App\Models\MessageLog;
use App\Models\User;
use App\Services\ContributionCommitteeService;
use App\Services\ContributionSmsService;
use App\Services\ContributionWhatsAppService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContributionWhatsAppWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        Queue::fake();
        Http::preventStrayRequests();
        config([
            'contribution_messaging.whatsapp_enabled' => true,
            'contribution_messaging.whatsapp_mode' => 'log',
            'contribution_messaging.whatsapp_test_phone' => '255754123456',
            'contribution_messaging.whatsapp_templates.pledge_request.sw' => 'test_contribution_request',
            'contribution_messaging.whatsapp_languages.sw' => 'sw',
        ]);
        $owner = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_MANAGER, 'is_active' => true]);
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Church Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $recipient = $campaign->recipients()->create(['name' => 'Joseph', 'phone' => '255754123456']);
        return [$owner, $campaign, $recipient];
    }

    private function data(): array
    {
        return ['kind' => 'pledge_request', 'language' => 'sw', 'request_key' => (string) Str::uuid()];
    }

    private function liveConfig(): void
    {
        URL::forceRootUrl('https://staging-digital.elive.co.tz');
        URL::forceScheme('https');
        config([
            'app.url' => 'https://staging-digital.elive.co.tz',
            'contribution_messaging.whatsapp_pledge_button_base' => 'https://staging-digital.elive.co.tz/p/',
            'contribution_messaging.whatsapp_mode' => 'live',
            'services.whatsapp.enabled' => true, 'services.whatsapp.driver' => 'meta_cloud_api',
            'services.whatsapp.access_token' => 'fake-test-token',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.app_secret' => 'fake-webhook-secret',
            'services.whatsapp.verify_webhook_signature' => true,
            'services.whatsapp.webhook_signature_header' => 'X-Hub-Signature-256',
            'services.whatsapp.base_url' => 'https://graph.facebook.com',
        ]);
    }

    public function test_log_mode_is_idempotent_and_cannot_be_claimed_by_sms_job(): void
    {
        [$owner, , $recipient] = $this->fixture();
        $service = app(ContributionWhatsAppService::class);
        $data = $this->data();
        $send = $service->enqueue($recipient, $owner, $data);
        $this->assertSame($send->id, $service->enqueue($recipient, $owner, $data)->id);
        app(ContributionSmsService::class)->process($send->id);
        $this->assertSame('queued', $send->fresh()->status);
        $service->process($send->id);
        $service->process($send->id);
        $this->assertSame('logged', $send->fresh()->status);
        $this->assertSame('whatsapp', $send->fresh()->channel);
        $this->assertNull($recipient->fresh()->pledge_token_hash);
        Http::assertNothingSent();
    }

    public function test_approved_mapping_in_fake_http_mode_submits_once_without_mutating_legacy_card_status(): void
    {
        [$owner, , $recipient] = $this->fixture();
        $this->liveConfig();
        $recipient->forceFill(['whatsapp_status' => 'delivered', 'provider_message_id' => 'legacy-card'])->save();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.contribution-test']]], 200)]);
        $service = app(ContributionWhatsAppService::class);
        $send = $service->enqueue($recipient, $owner, $this->data());
        $legacyCount = MessageLog::count();
        $service->process($send->id);
        $service->process($send->id);
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request['template']['name'] === 'test_contribution_request'
            && $request['to'] === '255754123456'
            && $request['template']['components'][0]['type'] === 'header'
            && str_contains($request['template']['components'][0]['parameters'][0]['image']['link'], '/images/elive-card-logo.png')
            && $request['template']['components'][1]['type'] === 'body'
            && count($request['template']['components'][1]['parameters']) === 2
            && $request['template']['components'][1]['parameters'][0]['text'] === 'Joseph'
            && $request['template']['components'][1]['parameters'][1]['text'] === 'Church Fund'
            && $request['template']['components'][2]['type'] === 'button'
            && $request['template']['components'][2]['sub_type'] === 'url'
            && $request['template']['components'][2]['index'] === '0'
            && preg_match('/^[A-Za-z0-9_-]{16}$/D', $request['template']['components'][2]['parameters'][0]['text'])
            && hash('sha256', $request['template']['components'][2]['parameters'][0]['text']) === $recipient->fresh()->pledge_token_hash);
        $this->assertSame('submitted', $send->fresh()->status);
        $this->assertSame('wamid.contribution-test', $send->fresh()->provider_message_id);
        $this->assertSame('legacy-card', $recipient->fresh()->provider_message_id);
        $this->assertSame('delivered', $recipient->fresh()->whatsapp_status);
        $this->assertSame($legacyCount, MessageLog::count());
    }

    public function test_staging_cannot_queue_production_button_template(): void
    {
        [$owner, , $recipient] = $this->fixture();
        $this->liveConfig();
        config(['contribution_messaging.whatsapp_templates.pledge_request.sw' => 'contribution_request_sw']);
        $this->expectException(ValidationException::class);
        app(ContributionWhatsAppService::class)->enqueue($recipient, $owner, $this->data());
    }

    public function test_campaign_upload_overrides_default_logo_for_pledge_only_campaign(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $this->liveConfig();
        Storage::fake('public', ['url' => 'https://staging-digital.elive.co.tz/storage']);
        $path = 'contribution-campaigns/'.$campaign->id.'/pledge-whatsapp/header.png';
        Storage::disk('public')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aXcwAAAAASUVORK5CYII='));
        $campaign->update(['pledge_whatsapp_image' => $path]);
        $this->assertSame('https://staging-digital.elive.co.tz/storage/'.$path,
            app(\App\Services\ContributionWhatsAppImageService::class)->imageUrl($campaign->fresh(), $recipient));
    }

    public function test_campaign_cannot_reuse_another_campaign_upload_path(): void
    {
        [$owner, $campaign] = $this->fixture();
        $this->expectException(ValidationException::class);
        $campaign->update(['pledge_whatsapp_image' => 'contribution-campaigns/'.($campaign->id + 1).'/pledge-whatsapp/header.png']);
    }

    public function test_wrong_sender_or_phone_receipt_is_ignored_and_status_never_regresses(): void
    {
        [$owner, , $recipient] = $this->fixture();
        $this->liveConfig();
        Http::fake(['https://graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.contribution-test']]], 200)]);
        $service = app(ContributionWhatsAppService::class);
        $send = $service->enqueue($recipient, $owner, $this->data());
        $service->process($send->id);
        $status = ['id' => 'wamid.contribution-test', 'recipient_id' => '255754123456', 'status' => 'delivered'];
        $this->assertTrue($service->applyDeliveryStatus($status, ['phone_number_id' => 'different']));
        $this->assertSame('submitted', $send->fresh()->status);
        $service->applyDeliveryStatus(array_merge($status, ['recipient_id' => '255754123457']), ['phone_number_id' => '123456']);
        $this->assertSame('submitted', $send->fresh()->status);
        $payload = json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [[
            'field' => 'messages', 'value' => ['metadata' => ['phone_number_id' => '123456'], 'statuses' => [$status]],
        ]]]]]);
        $this->call('POST', '/api/whatsapp/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256=invalid',
        ], $payload)->assertForbidden();
        $this->assertSame('submitted', $send->fresh()->status);
        $this->call('POST', '/api/whatsapp/webhook', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $payload, 'fake-webhook-secret'),
        ], $payload)->assertOk();
        $this->assertSame('delivered', $send->fresh()->status);
        $service->applyDeliveryStatus(array_merge($status, ['status' => 'sent']), ['phone_number_id' => '123456']);
        $this->assertSame('delivered', $send->fresh()->status);
        $service->applyDeliveryStatus(array_merge($status, ['status' => 'read']), ['phone_number_id' => '123456']);
        $this->assertSame('read', $send->fresh()->status);
    }

    public function test_unconfigured_template_and_wrong_test_phone_fail_closed(): void
    {
        [$owner, , $recipient] = $this->fixture();
        $service = app(ContributionWhatsAppService::class);
        config(['contribution_messaging.whatsapp_templates.pledge_request.sw' => null]);
        try {
            $service->enqueue($recipient, $owner, $this->data());
            $this->fail('Missing template was accepted.');
        } catch (ValidationException) {}
        config(['contribution_messaging.whatsapp_templates.pledge_request.sw' => 'test_contribution_request',
            'contribution_messaging.whatsapp_test_phone' => '255754123457']);
        $this->expectException(ValidationException::class);
        $service->enqueue($recipient, $owner, $this->data());
    }

    public function test_revoked_officer_and_changed_template_skip_queued_messages(): void
    {
        [$owner, $campaign, $recipient] = $this->fixture();
        $staff = User::factory()->create(['role' => User::ROLE_CONTRIBUTION_STAFF, 'is_active' => true]);
        $committee = app(ContributionCommitteeService::class);
        $assignment = $committee->assign($campaign, $owner, ['email' => $staff->email, 'role' => 'communication']);
        $service = app(ContributionWhatsAppService::class);
        $send = $service->enqueue($recipient, $staff, $this->data());
        $committee->revoke($campaign, $assignment, $owner);
        $service->process($send->id);
        $this->assertSame('skipped', $send->fresh()->status);
        $second = $service->enqueue($recipient, $owner, $this->data());
        config(['contribution_messaging.whatsapp_templates.pledge_request.sw' => 'new_template']);
        $service->process($second->id);
        $this->assertSame('skipped', $second->fresh()->status);
        Http::assertNothingSent();
    }
}
