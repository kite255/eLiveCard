<?php

namespace Tests\Feature;

use App\Filament\Resources\ContributionCampaignResource\Pages\EditContributionCampaign;
use App\Filament\Resources\ContributionCampaignResource\RelationManagers\RecipientsRelationManager;
use App\Jobs\SendContributionCardJob;
use App\Jobs\SendContributionSmsJob;
use App\Jobs\SendContributionWhatsAppJob;
use App\Models\ContributionCampaign;
use App\Models\ContributionRecipient;
use App\Models\User;
use App\Services\ContributionSmsService;
use App\Services\ContributionWhatsAppService;
use App\Services\WhatsAppApiCloudService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Tests\TestCase;

class ContributionImmediateDeliveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_individual_message_actions_process_immediately_without_jobs_or_live_delivery_in_log_mode(): void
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
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Church Fund',
            'mode' => ContributionCampaign::MODE_PLEDGES, 'status' => ContributionCampaign::STATUS_ACTIVE]);
        $recipient = $campaign->recipients()->create(['name' => 'Test Member', 'phone' => '255754123456']);

        foreach (['sms' => ContributionSmsService::class, 'whatsapp' => ContributionWhatsAppService::class] as $channel => $service) {
            $data = ['kind' => 'pledge_request', 'language' => 'sw', 'request_key' => (string) Str::uuid()];
            Livewire::test(RecipientsRelationManager::class, [
                'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
            ])->callTableAction('send_contribution_'.$channel, $recipient, data: $data)
                ->assertHasNoTableActionErrors();
            $send = $recipient->messageSends()->where('request_key', $data['request_key'])->sole();
            $this->assertSame('logged', $send->status);
            $this->assertSame($send->id, app($service)->sendImmediately($recipient, $owner, $data)->id);
        }
        Queue::assertNotPushed(SendContributionSmsJob::class);
        Queue::assertNotPushed(SendContributionWhatsAppJob::class);
        Http::assertNothingSent();
        $this->assertNull($recipient->fresh()->pledge_token_hash);
        $this->assertSame(2, $recipient->messageSends()->count());
    }

    public function test_individual_card_submits_directly_and_older_queued_request_does_not_resend(): void
    {
        Queue::fake();
        Storage::fake('public');
        Storage::disk('public')->put('contributions/card.jpg', 'image');
        config([
            'services.whatsapp.enabled' => true, 'services.whatsapp.driver' => 'meta_cloud_api',
            'services.whatsapp.access_token' => 'test-token', 'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.api_version' => 'v25.0', 'services.whatsapp.base_url' => 'https://graph.facebook.com',
        ]);
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.direct-card']]], 200)]);
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $this->actingAs($owner);
        Filament::setCurrentPanel(Filament::getPanel('contributions'));
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Church Fund',
            'status' => ContributionCampaign::STATUS_ACTIVE, 'template_image' => 'templates/card.jpg', 'whatsapp_template_name' => 'contribution_card_sw',
            'whatsapp_language_code' => 'sw']);
        $recipient = $campaign->recipients()->create(['name' => 'Test Member', 'phone' => '255754123456',
            'generated_card_path' => 'contributions/card.jpg', 'generation_status' => ContributionRecipient::STATUS_GENERATED]);
        $oldJob = new SendContributionCardJob($recipient->id, requestedAt: now()->subMinute()->timestamp);
        Livewire::test(RecipientsRelationManager::class, [
            'ownerRecord' => $campaign, 'pageClass' => EditContributionCampaign::class,
        ])->callTableAction('send', $recipient, data: ['request_key' => (string) Str::uuid()])->assertHasNoTableActionErrors();
        $this->assertSame('submitted', $recipient->messageSends()->where('kind', 'contribution_card')->sole()->status);
        $this->assertSame('submitted', $recipient->fresh()->whatsapp_status);
        $this->assertSame('wamid.direct-card', $recipient->fresh()->provider_message_id);
        $oldJob->handle(app(WhatsAppApiCloudService::class));
        Http::assertSentCount(1);
        Queue::assertNotPushed(SendContributionCardJob::class);
    }

    public function test_card_requests_are_idempotent_and_queued_phone_changes_are_skipped(): void
    {
        Queue::fake();
        Storage::fake('public');
        Storage::disk('public')->put('contributions/card.jpg', 'image');
        config([
            'services.whatsapp.enabled' => true, 'services.whatsapp.driver' => 'meta_cloud_api',
            'services.whatsapp.access_token' => 'test-token', 'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.api_version' => 'v25.0', 'services.whatsapp.base_url' => 'https://graph.facebook.com',
        ]);
        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.safe-card']]], 200)]);
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Church Fund',
            'status' => ContributionCampaign::STATUS_ACTIVE, 'template_image' => 'templates/card.jpg',
            'whatsapp_template_name' => 'contribution_card_sw', 'whatsapp_language_code' => 'sw']);
        $recipient = $campaign->recipients()->create(['name' => 'Test Member', 'phone' => '255754123456',
            'generated_card_path' => 'contributions/card.jpg', 'generation_status' => ContributionRecipient::STATUS_GENERATED]);
        $service = app(\App\Services\ContributionCardSendService::class);
        $key = (string) Str::uuid();
        $send = $service->request($recipient, $owner, $key, queue: true);
        $this->assertSame($send->id, $service->request($recipient, $owner, $key, queue: true)->id);
        Queue::assertPushed(SendContributionCardJob::class, 1);
        $recipient->update(['phone' => '255754123457']);
        $service->process($send->id);
        $this->assertSame('skipped', $send->fresh()->status);
        Http::assertNothingSent();

        $key = (string) Str::uuid();
        $sent = $service->request($recipient, $owner, $key);
        $this->assertSame('submitted', $sent->status);
        $this->assertSame($sent->id, $service->request($recipient, $owner, $key)->id);
        Http::assertSentCount(1);
        try {
            $service->request($recipient, $owner, (string) Str::uuid());
            $this->fail('A new initial send must not resend a submitted card.');
        } catch (\Illuminate\Validation\ValidationException) {
            Http::assertSentCount(1);
        }
    }

    public function test_uncertain_card_submission_blocks_an_explicit_resend(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('contributions/card.jpg', 'image');
        config([
            'services.whatsapp.enabled' => true, 'services.whatsapp.driver' => 'meta_cloud_api',
            'services.whatsapp.access_token' => 'test-token', 'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.api_version' => 'v25.0', 'services.whatsapp.base_url' => 'https://graph.facebook.com',
        ]);
        Http::fake(['*' => Http::response([], 200)]);
        $owner = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN, 'is_active' => true]);
        $campaign = ContributionCampaign::create(['created_by' => $owner->id, 'name' => 'Church Fund',
            'status' => ContributionCampaign::STATUS_ACTIVE, 'template_image' => 'templates/card.jpg',
            'whatsapp_template_name' => 'contribution_card_sw', 'whatsapp_language_code' => 'sw']);
        $recipient = $campaign->recipients()->create(['name' => 'Test Member', 'phone' => '255754123456',
            'generated_card_path' => 'contributions/card.jpg', 'generation_status' => ContributionRecipient::STATUS_GENERATED]);
        $service = app(\App\Services\ContributionCardSendService::class);
        $send = $service->request($recipient, $owner, (string) Str::uuid());
        $this->assertSame('review_required', $send->status);
        try {
            $service->request($recipient, $owner, (string) Str::uuid(), resend: true);
            $this->fail('Uncertain requests must block resend.');
        } catch (\Illuminate\Validation\ValidationException) {
            Http::assertSentCount(1);
        }
    }
}
