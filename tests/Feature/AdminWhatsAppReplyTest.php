<?php

namespace Tests\Feature;

use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\MessageLog;
use App\Models\User;
use App\Services\InviteeWhatsAppReplyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class AdminWhatsAppReplyTest extends TestCase
{
    use RefreshDatabase;

    private function invitee(): Invitee
    {
        $event = Event::query()->create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Reply Test Event',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ]);
        $type = CardType::query()->create([
            'event_id' => $event->id,
            'name' => 'Single',
            'allowed_people' => 1,
            'is_active' => true,
        ]);

        $invitee = Invitee::query()->create([
            'event_id' => $event->id,
            'card_type_id' => $type->id,
            'name' => 'WhatsApp Guest',
            'phone' => '255700000001',
            'last_reply_message' => 'Nitahudhuria',
            'last_reply_at' => now()->subMinutes(10),
            'rsvp_status' => 'attending',
            'whatsapp_status' => 'read',
        ]);
        MessageLog::query()->create([
            'event_id' => $event->id, 'invitee_id' => $invitee->id,
            'channel' => 'whatsapp', 'type' => 'rsvp_reply', 'phone' => $invitee->phone,
            'message' => 'Nitahudhuria', 'status' => 'replied',
        ]);
        return $invitee;
    }

    public function test_personal_message_is_not_replaced_by_rsvp_or_location_activity(): void
    {
        $invitee = $this->invitee();
        $this->assertNull($invitee->latestPersonalMessage);
        $this->assertFalse(Invitee::query()->whereKey($invitee->id)->whereHas('latestPersonalMessage')->exists());

        foreach (['message_reply' => 'Asante kwa mwaliko', 'location_request' => 'RAMANI', 'rsvp_reply' => 'Nitahudhuria'] as $type => $message) {
            MessageLog::query()->create([
                'event_id' => $invitee->event_id, 'invitee_id' => $invitee->id,
                'channel' => 'whatsapp', 'type' => $type, 'phone' => $invitee->phone,
                'message' => $message, 'status' => 'replied',
            ]);
        }

        $record = Invitee::query()->with('latestPersonalMessage')->findOrFail($invitee->id);
        $this->assertSame('Asante kwa mwaliko', $record->latestPersonalMessage?->message);
        $this->assertTrue(Invitee::query()->whereKey($invitee->id)->whereHas('latestPersonalMessage')->exists());
    }

    public function test_meaningful_reply_recovers_rsvp_and_personal_messages_after_location_request(): void
    {
        $invitee = $this->invitee();
        $invitee->forceFill(['last_reply_message' => 'RAMANI', 'last_reply_at' => now()])->save();
        $record = Invitee::query()->with('latestMeaningfulReply')->findOrFail($invitee->id);
        $this->assertSame('Nitahudhuria', $record->meaningful_reply);
        $this->assertTrue(Invitee::query()->whereKey($invitee->id)->hasMeaningfulReply()->exists());

        foreach (['message_reply' => 'Asante kwa mwaliko', 'location_request' => 'RAMANI'] as $type => $message) {
            MessageLog::query()->create([
                'event_id' => $invitee->event_id, 'invitee_id' => $invitee->id,
                'channel' => 'whatsapp', 'type' => $type, 'phone' => $invitee->phone,
                'message' => $message, 'status' => 'replied',
            ]);
        }
        $personal = MessageLog::query()->where('invitee_id', $invitee->id)->where('type', 'message_reply')->firstOrFail();
        $record = Invitee::query()->with('latestMeaningfulReply')->findOrFail($invitee->id);
        $this->assertSame('Asante kwa mwaliko', $record->meaningful_reply);
        $this->assertTrue($record->meaningful_reply_at->eq($personal->created_at));

        MessageLog::query()->where('invitee_id', $invitee->id)->delete();
        $record = $invitee->fresh();
        $this->assertNull($record->meaningful_reply);
        $this->assertNull($record->meaningful_reply_at);
        $this->assertFalse(Invitee::query()->whereKey($invitee->id)->hasMeaningfulReply()->exists());

        $record->forceFill(['last_reply_message' => 'Legacy reply'])->save();
        $this->assertSame('Legacy reply', $record->meaningful_reply);
        $this->assertTrue(Invitee::query()->whereKey($invitee->id)->hasMeaningfulReply()->exists());
    }

    public function test_reply_is_sent_and_logged_without_changing_invitation_state(): void
    {
        $invitee = $this->invitee();
        $admin = User::factory()->create();
        config([
            'services.whatsapp.access_token' => 'test-whatsapp-token',
            'services.whatsapp.phone_number_id' => '111111',
            'services.whatsapp.base_url' => 'https://graph.facebook.com',
            'services.whatsapp.api_version' => 'v25.0',
        ]);
        Http::fake(['graph.facebook.com/*' => Http::response([
            'messages' => [['id' => 'wamid.TEST.REPLY']],
        ], 200)]);

        $log = app(InviteeWhatsAppReplyService::class)->send(
            $invitee,
            'Asante, tunakutarajia!',
            $admin->id,
        );

        $this->assertSame('sent', $log->status);
        $this->assertSame('custom', $log->type);
        $this->assertSame('wamid.TEST.REPLY', $log->provider_message_id);
        $this->assertSame('admin_reply', $log->meta['purpose']);
        $this->assertSame($admin->id, $log->meta['admin_id']);
        $this->assertSame('read', $invitee->fresh()->whatsapp_status);
        $this->assertSame('Nitahudhuria', $invitee->fresh()->last_reply_message);
        Http::assertSent(fn ($request) =>
            $request->hasHeader('Authorization', 'Bearer test-whatsapp-token')
            && $request['to'] === '255700000001'
            && $request['type'] === 'text'
            && $request['text']['body'] === 'Asante, tunakutarajia!'
        );
    }

    public function test_expired_customer_service_window_prevents_sending(): void
    {
        $invitee = $this->invitee();
        $invitee->forceFill(['last_reply_at' => now()->subHours(25)])->save();
        MessageLog::query()->where('invitee_id', $invitee->id)->update(['created_at' => now()->subHours(25)]);
        config(['services.whatsapp.access_token' => 'test', 'services.whatsapp.phone_number_id' => '1234']);
        Http::fake();

        try {
            app(InviteeWhatsAppReplyService::class)->send($invitee, 'Hello', 1);
            $this->fail('Expected closed WhatsApp window validation error.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reply', $e->errors());
        }

        Http::assertNothingSent();
        $this->assertSame(0, MessageLog::query()->where('type', 'custom')->count());
    }

    public function test_provider_rejection_records_failure_without_changing_invitation_status(): void
    {
        $invitee = $this->invitee();
        config(['services.whatsapp.access_token' => 'test', 'services.whatsapp.phone_number_id' => '1234']);
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => ['message' => 'Outside message window']], 400)]);

        try {
            app(InviteeWhatsAppReplyService::class)->send($invitee, 'Hello', 1);
            $this->fail('Expected a rejected WhatsApp reply.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('reply', $e->errors());
        }

        $this->assertSame('failed', MessageLog::query()->where('type', 'custom')->firstOrFail()->status);
        $this->assertSame('read', $invitee->fresh()->whatsapp_status);
    }
}
