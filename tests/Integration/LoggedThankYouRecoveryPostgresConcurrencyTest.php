<?php

namespace Tests\Integration;

use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\LoggedThankYouRecovery;
use App\Services\SmsService;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LoggedThankYouRecoveryPostgresConcurrencyTest extends TestCase
{
    public function test_competing_sessions_cannot_reserve_same_recovery(): void
    {
        if (getenv('RUN_LOGGED_THANK_YOU_PG_CONCURRENCY') !== '1') {
            $this->markTestSkipped('Explicit local PostgreSQL concurrency opt-in required.');
        }

        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertSame('elive_card_performance_test', DB::connection()->getDatabaseName());
        $this->assertSame('elive_card_performance_test', DB::selectOne('select current_database() as name')->name);
        $this->assertSame('127.0.0.1', config('database.connections.pgsql.host'));
        $this->assertSame(55434, (int) config('database.connections.pgsql.port'));
        $this->assertSame(0, DB::transactionLevel());

        Http::preventStrayRequests();
        Http::fake();
        config([
            'app.url' => 'https://digital.elive.co.tz',
            'scheduled_sms.enabled' => true,
            'services.sms.driver' => 'http',
            'services.sms.api_url' => 'https://sms.invalid/send',
            'services.sms.api_key' => 'fake-key',
            'services.sms.api_secret' => 'fake-secret',
        ]);

        $owner = null;
        $event = null;
        $other = null;
        $default = DB::getDefaultConnection();

        try {
            $owner = User::factory()->create();
            $event = Event::query()->create([
                'user_id' => $owner->id,
                'title' => 'Synthetic recovery concurrency fixture',
                'event_type' => Event::TYPE_WEDDING,
                'event_date' => now('Africa/Dar_es_Salaam')->subDays(2)->toDateString(),
                'status' => Event::STATUS_COMPLETED,
                'thank_you_mode' => 'automatic',
                'thank_you_sms_enabled' => true,
                'auto_thank_you_scope' => 'all_active',
            ]);
            $card = CardType::query()->create([
                'event_id' => $event->id, 'name' => 'Single',
                'allowed_people' => 1, 'is_active' => true,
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
                'sms_type' => 'thank_you', 'message' => 'Synthetic original message',
                'status' => 'logged', 'provider_status' => 'logged', 'provider_message_id' => $reference,
                'provider_response' => $response, 'provider_request' => $response, 'send_source' => 'system',
            ]);
            DB::table('automatic_thank_you_sends')->insert([
                'event_id' => $event->id, 'invitee_id' => $guest->id, 'channel' => 'sms',
                'status' => 'failed', 'error' => LoggedThankYouRecovery::ORIGINAL_ERROR,
                'created_at' => now(), 'updated_at' => now(),
            ]);

            config(['database.connections.recovery_competitor' => config('database.connections.pgsql')]);
            $other = DB::connection('recovery_competitor');
            $this->assertNotSame(
                DB::selectOne('select pg_backend_pid() as pid')->pid,
                $other->selectOne('select pg_backend_pid() as pid')->pid,
            );
            $recovery = app(LoggedThankYouRecovery::class);
            $sms = app(SmsService::class);
            $this->app->instance('env', 'production');

            // Keep the first reservation uncommitted while another connection
            // calls the actual recovery service against the same row.
            DB::beginTransaction();
            $first = $recovery->reserve($event->id, $guest->id, $log->id, $sms);
            $this->assertNotNull($first);

            $other->beginTransaction();
            try {
                $other->statement("SET LOCAL lock_timeout = '350ms'");
                DB::setDefaultConnection('recovery_competitor');
                try {
                    $recovery->reserve($event->id, $guest->id, $log->id, $sms);
                    $this->fail('Competing recovery did not contend for the locked claim.');
                } catch (QueryException $exception) {
                    $this->assertSame('55P03', (string) $exception->getCode());
                }
            } finally {
                DB::setDefaultConnection($default);
                $other->rollBack(0);
            }

            DB::commit();

            DB::setDefaultConnection('recovery_competitor');
            try {
                $this->assertNull($recovery->reserve($event->id, $guest->id, $log->id, $sms));
            } finally {
                DB::setDefaultConnection($default);
            }

            $this->assertDatabaseHas('automatic_thank_you_sends', [
                'event_id' => $event->id, 'invitee_id' => $guest->id, 'status' => 'attempted',
            ]);
            $this->assertSame('logged', $log->fresh()->status);
            $this->assertSame(1, SmsLog::query()->where('event_id', $event->id)->count());
            Http::assertNothingSent();
        } finally {
            $this->app->instance('env', 'testing');
            DB::setDefaultConnection($default);
            if ($other && $other->transactionLevel()) {
                $other->rollBack(0);
            }
            if (DB::transactionLevel()) {
                DB::rollBack(0);
            }
            DB::purge('recovery_competitor');

            // Delete only synthetic test fixtures.
            if ($event) {
                DB::table('audit_logs')->where('event_id', $event->id)->delete();
                DB::table('automatic_thank_you_sends')->where('event_id', $event->id)->delete();
                DB::table('sms_logs')->where('event_id', $event->id)->delete();
                DB::table('events')->where('id', $event->id)->delete();
            }
            if ($owner) {
                $owner->delete();
            }
        }
    }
}
