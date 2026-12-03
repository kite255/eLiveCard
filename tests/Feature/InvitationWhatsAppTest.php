<?php

namespace Tests\Feature;

use App\Models\CardTemplate;
use App\Models\CardType;
use App\Models\Event;
use App\Models\GeneratedCard;
use App\Models\Invitee;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Services\WhatsAppApiCloudService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvitationWhatsAppTest extends TestCase
{
    use RefreshDatabase;

    public function test_ramani_reply_uses_event_name_venue_and_map_without_changing_rsvp(): void
    {
        config()->set([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.driver' => 'meta_cloud_api',
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.api_version' => 'v25.0',
            'services.whatsapp.base_url' => 'https://graph.facebook.com',
            'services.whatsapp.verify_webhook_signature' => false,
        ]);

        Http::fake(['*' => Http::response(['messages' => [['id' => 'wamid.location.test']]], 200)]);

        $event = Event::query()->create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Harusi ya John & Maria',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
            'venue_name' => 'Test Hall',
            'google_maps_link' => 'https://maps.app.goo.gl/BhYJDwZGfkGPLkqy8',
        ]);
        $cardType = CardType::query()->create([
            'event_id' => $event->id,
            'name' => 'Single',
            'allowed_people' => 1,
            'is_active' => true,
        ]);
        $invitee = Invitee::query()->create([
            'event_id' => $event->id,
            'card_type_id' => $cardType->id,
            'name' => 'Test Invitee',
            'phone' => '255754123456',
            'short_code' => 'MAP123',
        ]);
        $before = $invitee->fresh()->rsvp_status;

        $this->postJson('/api/whatsapp/webhook', [
            'object' => 'whatsapp_business_account',
            'entry' => [['changes' => [[
                'field' => 'messages',
                'value' => [
                    'metadata' => ['phone_number_id' => '123456'],
                    'messages' => [[
                        'from' => '255754123456',
                        'id' => 'wamid.location.reply',
                        'timestamp' => (string) now()->timestamp,
                        'type' => 'button',
                        'button' => ['payload' => 'location:'.$invitee->short_code, 'text' => 'RAMANI'],
                    ]],
                ],
            ]]]],
        ])->assertOk();

        $expected = "📍 *RAMANI YA UKUMBI*\n\nSherehe: Harusi ya John & Maria\n\nUkumbi: Test Hall\n\nBonyeza kiungo hapa chini kupata maelekezo ya kufika ukumbini.\n\nhttps://maps.app.goo.gl/BhYJDwZGfkGPLkqy8\n\nPowered by eLive Card";
        Http::assertSent(fn (Request $request): bool =>
            data_get($request->data(), 'to') === '255754123456'
            && data_get($request->data(), 'text.body') === $expected
        );
        $this->assertSame($before, $invitee->fresh()->rsvp_status);
    }

    public function test_swahili_invitation_sends_invitee_short_code_as_location_button_suffix(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('cards/swahili.jpg', 'image');

        config()->set([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.driver' => 'meta_cloud_api',
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.api_version' => 'v25.0',
            'services.whatsapp.base_url' => 'https://graph.facebook.com',
        ]);

        Http::fake([
            '*' => Http::response(['messages' => [['id' => 'wamid.swa.test']]], 200),
        ]);

        $event = Event::query()->create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Harusi ya John & Maria',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
            'google_maps_link' => 'https://maps.app.goo.gl/BhYJDwZGfkGPLkqy8',
        ]);
        $cardType = CardType::query()->create([
            'event_id' => $event->id,
            'name' => 'Family',
            'allowed_people' => 4,
            'is_active' => true,
        ]);
        $cardTemplate = CardTemplate::query()->create([
            'event_id' => $event->id,
            'name' => 'Main Invitation',
            'template_image' => 'templates/invitation.jpg',
            'status' => CardTemplate::STATUS_ACTIVE,
        ]);
        MessageTemplate::query()->create([
            'event_id' => $event->id,
            'channel' => MessageTemplate::CHANNEL_WHATSAPP,
            'type' => MessageTemplate::TYPE_INVITATION,
            'name' => 'Swahili Invitation',
            'content' => 'Habari {{1}}, unaalikwa kwenye {{2}}.',
            'whatsapp_template_name' => 'event_invitation',
            'whatsapp_language_code' => MessageTemplate::LANGUAGE_SWAHILI,
            'status' => MessageTemplate::STATUS_ACTIVE,
        ]);
        $invitee = Invitee::query()->create([
            'event_id' => $event->id,
            'card_type_id' => $cardType->id,
            'name' => 'Test Invitee',
            'phone' => '255754123456',
            'short_code' => 'N2WRUB',
        ]);
        GeneratedCard::query()->create([
            'event_id' => $event->id,
            'invitee_id' => $invitee->id,
            'card_template_id' => $cardTemplate->id,
            'file_path' => 'cards/swahili.jpg',
            'status' => GeneratedCard::STATUS_GENERATED,
            'generated_at' => now(),
        ]);

        app(WhatsAppApiCloudService::class)->sendSwahiliInvitation($invitee);

        Http::assertSent(fn (Request $request): bool =>
            data_get($request->data(), 'template.name') === 'event_invitation'
            && data_get($request->data(), 'template.language.code') === 'sw'
            && data_get($request->data(), 'template.components.0.type') === 'header'
            && count(data_get($request->data(), 'template.components.1.parameters', [])) === 5
            && data_get($request->data(), 'template.components.2.type') === 'button'
            && data_get($request->data(), 'template.components.2.sub_type') === 'url'
            && data_get($request->data(), 'template.components.2.index') === '2'
            && data_get($request->data(), 'template.components.2.parameters.0.text') === 'N2WRUB'
        );
    }

    public function test_it_sends_an_international_invitation_and_tracks_delivery_and_reply(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('cards/lucas.jpg', 'image');

        config()->set([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.driver' => 'meta_cloud_api',
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.api_version' => 'v25.0',
            'services.whatsapp.base_url' => 'https://graph.facebook.com',
            'services.whatsapp.verify_webhook_signature' => false,
        ]);

        Http::fake([
            '*' => Http::sequence()
                ->push(['messages' => [['id' => 'wamid.invitation.test']]], 200)
                ->push(['messages' => [['id' => 'wamid.invitation.resend']]], 200),
        ]);

        $event = Event::query()->create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Wedding Event',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ]);
        $cardType = CardType::query()->create([
            'event_id' => $event->id,
            'name' => 'Family',
            'allowed_people' => 4,
            'is_active' => true,
        ]);
        $cardTemplate = CardTemplate::query()->create([
            'event_id' => $event->id,
            'name' => 'Main Invitation',
            'template_image' => 'templates/invitation.jpg',
            'status' => CardTemplate::STATUS_ACTIVE,
        ]);
        MessageTemplate::query()->create([
            'event_id' => $event->id,
            'channel' => MessageTemplate::CHANNEL_WHATSAPP,
            'type' => MessageTemplate::TYPE_INVITATION,
            'name' => 'English Invitation',
            'content' => 'Invitation',
            'whatsapp_template_name' => 'event_invitation_en',
            'whatsapp_language_code' => MessageTemplate::LANGUAGE_ENGLISH,
            'status' => MessageTemplate::STATUS_ACTIVE,
        ]);
        $invitee = Invitee::query()->create([
            'event_id' => $event->id,
            'card_type_id' => $cardType->id,
            'name' => 'Kitenken Lucas',
            'phone' => '+676771234',
            'short_code' => 'ABC123',
        ]);
        GeneratedCard::query()->create([
            'event_id' => $event->id,
            'invitee_id' => $invitee->id,
            'card_template_id' => $cardTemplate->id,
            'file_path' => 'cards/lucas.jpg',
            'status' => GeneratedCard::STATUS_GENERATED,
            'generated_at' => now(),
        ]);

        app(WhatsAppApiCloudService::class)->sendInvitation($invitee);

        Http::assertSent(fn (Request $request): bool =>
            data_get($request->data(), 'to') === '676771234'
            && data_get($request->data(), 'template.name') === 'event_invitation_en'
            && data_get($request->data(), 'template.components.0.type') === 'header'
            && data_get($request->data(), 'template.components.1.parameters.0.text') === 'Kitenken Lucas'
            && data_get($request->data(), 'template.components.2.parameters.0.text') === 'ABC123'
        );

        $this->postJson('/api/whatsapp/webhook', [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => '123456'],
                        'statuses' => [[
                            'id' => 'wamid.invitation.test',
                            'recipient_id' => '676771234',
                            'status' => 'delivered',
                            'timestamp' => (string) now()->timestamp,
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();

        $this->postJson('/api/whatsapp/webhook', [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => '123456'],
                        'messages' => [[
                            'from' => '676771234',
                            'id' => 'wamid.invitation.reply',
                            'timestamp' => (string) now()->timestamp,
                            'type' => 'button',
                            'button' => [
                                'payload' => 'rsvp_attending:ABC123',
                                'text' => 'I will attend',
                            ],
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();

        $this->assertDatabaseHas('invitees', [
            'id' => $invitee->id,
            'whatsapp_status' => 'delivered',
            'rsvp_status' => Invitee::RSVP_ATTENDING,
            'last_reply_message' => 'I will attend',
        ]);

        app(WhatsAppApiCloudService::class)->sendInvitation($invitee->refresh());

        $this->postJson('/api/whatsapp/webhook', [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'metadata' => ['phone_number_id' => '123456'],
                        'statuses' => [[
                            'id' => 'wamid.invitation.test',
                            'recipient_id' => '676771234',
                            'status' => 'read',
                            'timestamp' => (string) now()->timestamp,
                        ]],
                    ],
                ]],
            ]],
        ])->assertOk();

        $this->assertDatabaseHas('message_logs', [
            'provider_message_id' => 'wamid.invitation.test',
            'status' => 'read',
        ]);
        $this->assertDatabaseHas('invitees', [
            'id' => $invitee->id,
            'whatsapp_message_id' => 'wamid.invitation.resend',
            'whatsapp_status' => 'submitted',
        ]);
    }

    public function test_verified_social_invitation_uses_exact_provider_identity_and_components(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('cards/swahili.jpg', 'image');

        config()->set([
            'services.whatsapp.enabled' => true,
            'services.whatsapp.driver' => 'meta_cloud_api',
            'services.whatsapp.access_token' => 'test-token',
            'services.whatsapp.phone_number_id' => '123456',
            'services.whatsapp.api_version' => 'v25.0',
            'services.whatsapp.base_url' => 'https://graph.facebook.com',
        ]);

        Http::fake([
            '*' => Http::response(['messages' => [['id' => 'wamid.swa.test']]], 200),
        ]);

        $event = Event::query()->create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Harusi ya John & Maria',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
            'google_maps_link' => 'https://maps.app.goo.gl/BhYJDwZGfkGPLkqy8',
        ]);
        $cardType = CardType::query()->create([
            'event_id' => $event->id,
            'name' => 'Family',
            'allowed_people' => 4,
            'is_active' => true,
        ]);
        $cardTemplate = CardTemplate::query()->create([
            'event_id' => $event->id,
            'name' => 'Main Invitation',
            'template_image' => 'templates/invitation.jpg',
            'status' => CardTemplate::STATUS_ACTIVE,
        ]);
        MessageTemplate::query()->create([
            'event_id' => $event->id,
            'channel' => MessageTemplate::CHANNEL_WHATSAPP,
            'type' => MessageTemplate::TYPE_INVITATION,
            'name' => 'Swahili Invitation',
            'content' => 'Habari {{1}}, unaalikwa kwenye {{2}}.',
            'whatsapp_template_name' => 'social_invitation_sw_v1',
            'whatsapp_language_code' => MessageTemplate::LANGUAGE_SWAHILI,
            'status' => MessageTemplate::STATUS_ACTIVE,
        ]);
        $invitee = Invitee::query()->create([
            'event_id' => $event->id,
            'card_type_id' => $cardType->id,
            'name' => 'Test Invitee',
            'phone' => '255754123456',
            'short_code' => 'N2WRUB',
        ]);
        GeneratedCard::query()->create([
            'event_id' => $event->id,
            'invitee_id' => $invitee->id,
            'card_template_id' => $cardTemplate->id,
            'file_path' => 'cards/swahili.jpg',
            'status' => GeneratedCard::STATUS_GENERATED,
            'generated_at' => now(),
        ]);

        app(WhatsAppApiCloudService::class)->sendSwahiliInvitation($invitee);

        Http::assertSent(fn (Request $request): bool =>
            data_get($request->data(), 'template.name') === 'social_invitation_sw_v1'
            && data_get($request->data(), 'template.language.code') === 'sw'
            && data_get($request->data(), 'template.components.0.type') === 'header'
            && count(data_get($request->data(), 'template.components.1.parameters', [])) === 5
            && data_get($request->data(), 'template.components.2.type') === 'button'
            && data_get($request->data(), 'template.components.2.sub_type') === 'url'
            && data_get($request->data(), 'template.components.2.index') === '2'
            && data_get($request->data(), 'template.components.2.parameters.0.text') === 'N2WRUB'
        );
    }

}
