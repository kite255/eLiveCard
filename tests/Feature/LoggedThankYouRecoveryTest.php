<?php

namespace Tests\Feature;

use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\LoggedThankYouRecovery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LoggedThankYouRecoveryTest extends TestCase
{
    use RefreshDatabase;

    private function productionConfig(bool $fail = false): void
    {
        $this->app->instance('env', 'production');
        config([
            'app.url' => 'https://digital.elive.co.tz',
            'scheduled_sms.enabled' => true,
            'services.sms.driver' => 'http',
            'services.sms.api_url' => 'https://sms.invalid/send',
            'services.sms.api_key' => 'fake-key',
            'services.sms.api_secret' => 'fake-secret',
            'services.sms.sender_id' => 'TEST',
        ]);
        Http::preventStrayRequests();
        Http::fake(['https://sms.invalid/send' => $fail
            ? Http::response(['success' => false], 500)
            : Http::response(['success' => true, 'data' => ['shootId' => 'fake-provider-id']], 200)]);
    }

    private function loggedFixture(): array
    {
        $event = Event::query()->create([
            'user_id' => User::factory()->create()->id,
            'title' => 'Recovery fixture',
            'event_type' => Event::TYPE_WEDDING,
            'event_date' => now('Africa/Dar_es_Salaam')->subDays(2)->toDateString(),
            'status' => Event::STATUS_COMPLETED,
            'thank_you_mode' => 'automatic',
            'thank_you_sms_enabled' => true,
            'auto_thank_you_scope' => 'all_active',
        ]);
        $card = CardType::query()->create([
            'event_id' => $event->id, 'name' => 'Single', 'allowed_people' => 1, 'is_active' => true,
        ]);
        $guest = Invitee::query()->create([
            'event_id' => $event->id, 'card_type_id' => $card->id,
            'name' => 'Synthetic guest', 'phone' => '255754123456',
            'card_status' => Invitee::CARD_STATUS_ACTIVE,
        ]);
        $reference = "elive_thank_you_{$guest->id}_TEST1234";
        $response = ['success' => true, 'driver' => 'log', 'message_id' => $reference, 'response' => null];
        $log = SmsLog::query()->create([
            'event_id' => $event->id, 'invitee_id' => $guest->id, 'phone' => $guest->phone,
            'sms_type' => 'thank_you', 'message' => 'Original thank-you message',
            'status' => 'logged', 'provider_status' => 'logged', 'provider_message_id' => $reference,
            'provider_response' => $response, 'provider_request' => $response, 'send_source' => 'system',
        ]);
        DB::table('automatic_thank_you_sends')->insert([
            'event_id' => $event->id, 'invitee_id' => $guest->id, 'channel' => 'sms',
            'status' => 'failed', 'error' => LoggedThankYouRecovery::ORIGINAL_ERROR,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$event, $guest, $log];
    }

    private function recoveryOptions(Event $event): array
    {
        return ['--event' => $event->id, '--execute' => true, '--confirm-event' => (string) $event->id, '--limit' => 1];
    }

    public function test_preview_does_not_write_or_contact_gateway(): void
    {
        [$event, $guest, $log] = $this->loggedFixture();
        $this->productionConfig();
        $claim = DB::table('automatic_thank_you_sends')->first();
        $this->artisan('sms:recover-logged-thank-you', ['--event' => $event->id, '--dry-run' => true])
            ->expectsOutputToContain('eligible=1')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertDatabaseCount('sms_logs', 1);
        $this->assertEquals($claim, DB::table('automatic_thank_you_sends')->first());
    }

    public function test_recovery_sends_once_and_preserves_original_log(): void
    {
        [$event, $guest, $log] = $this->loggedFixture();
        $this->productionConfig();
        $this->artisan('sms:recover-logged-thank-you', $this->recoveryOptions($event))->assertSuccessful();
        $this->artisan('sms:recover-logged-thank-you', $this->recoveryOptions($event))->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('sms_logs', 2);
        $this->assertSame('logged', $log->fresh()->status);
        $this->assertDatabaseHas('automatic_thank_you_sends', ['invitee_id' => $guest->id, 'status' => 'sent']);
        $this->assertDatabaseHas('sms_logs', [
            'invitee_id' => $guest->id, 'status' => 'sent', 'provider_message_id' => 'fake-provider-id',
        ]);
    }

    public function test_changed_phone_or_ambiguous_evidence_is_excluded(): void
    {
        [$event, $guest, $log] = $this->loggedFixture();
        $this->productionConfig();
        $guest->update(['phone' => '255754123457']);
        $this->artisan('sms:recover-logged-thank-you', ['--event' => $event->id])
            ->expectsOutputToContain('eligible=0')->assertSuccessful();
        $guest->update(['phone' => '255754123456']);
        $log->update(['provider_response' => ['driver' => 'http']]);
        $this->artisan('sms:recover-logged-thank-you', $this->recoveryOptions($event))->assertSuccessful();
        Http::assertNothingSent();
        $this->assertDatabaseCount('sms_logs', 1);
    }

    public function test_execute_requires_confirmation_and_production_http_configuration(): void
    {
        [$event] = $this->loggedFixture();
        $this->productionConfig();
        $options = $this->recoveryOptions($event);
        unset($options['--confirm-event']);
        $this->artisan('sms:recover-logged-thank-you', $options)->assertFailed();
        config(['services.sms.driver' => 'log']);
        $this->artisan('sms:recover-logged-thank-you', $this->recoveryOptions($event))->assertFailed();
        Http::assertNothingSent();
        $this->assertDatabaseCount('sms_logs', 1);
    }

    public function test_gateway_failure_is_held_for_review_without_retry(): void
    {
        [$event, $guest] = $this->loggedFixture();
        $this->productionConfig(fail: true);
        $this->artisan('sms:recover-logged-thank-you', $this->recoveryOptions($event))->assertFailed();
        $this->artisan('sms:recover-logged-thank-you', $this->recoveryOptions($event))->assertSuccessful();
        Http::assertSentCount(1);
        $this->assertDatabaseHas('automatic_thank_you_sends', [
            'invitee_id' => $guest->id, 'status' => 'failed', 'error' => LoggedThankYouRecovery::REVIEW_ERROR,
        ]);
    }

    public function test_automatic_production_command_refuses_log_driver_before_claiming(): void
    {
        [$event, $guest] = $this->loggedFixture();
        DB::table('automatic_thank_you_sends')->delete();
        SmsLog::query()->delete();
        $this->productionConfig();
        config(['services.sms.driver' => 'log']);
        $this->artisan('sms:send-automatic-thank-you')->assertFailed();
        Http::assertNothingSent();
        $this->assertDatabaseCount('automatic_thank_you_sends', 0);
        $this->assertDatabaseCount('sms_logs', 0);
    }
}
