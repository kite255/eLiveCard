<?php

namespace Tests\Integration;

use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\ScheduledEventSmsService;
use App\Services\ScheduledSmsDeliveryEvidence;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Opt-in only. Uses committed fixtures and independent sessions against the
 * migrated, dedicated local test database. Never contacts a provider.
 */
class ScheduledSmsPostgresConcurrencyTest extends TestCase
{
    public function test_competing_transactions_cannot_duplicate_claims_or_dispatch_cancelled_campaigns(): void
    {
        if (getenv('RUN_SMS_PG_CONCURRENCY') !== '1') {
            $this->markTestSkipped('Explicit PostgreSQL concurrency opt-in required.');
        }

        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->assertSame('elive_card_test', DB::connection()->getDatabaseName());
        $this->assertSame('elive_card_test', DB::selectOne('select current_database() as name')->name);
        $this->assertContains(config('database.connections.pgsql.host'), ['127.0.0.1', 'localhost']);
        $this->assertSame(0, DB::transactionLevel());
        config(['scheduled_sms.enabled' => true, 'services.sms.driver' => 'log']);
        Queue::fake();
        Http::preventStrayRequests();

        $owner = null;
        $event = null;
        $other = null;

        try {
            $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
            $event = Event::query()->create([
                'user_id' => $owner->id, 'title' => 'Concurrency fixture '.Str::uuid(),
                'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE,
            ]);
            $type = CardType::query()->firstOrCreate(
                ['event_id' => $event->id, 'name' => 'Single'], ['allowed_guests' => 1],
            );
            $guest = Invitee::query()->create([
                'event_id' => $event->id, 'card_type_id' => $type->id,
                'name' => 'Concurrency fixture', 'phone' => '0712345678',
                'card_status' => Invitee::CARD_STATUS_ACTIVE, 'rsvp_status' => Invitee::RSVP_PENDING,
            ]);

            config(['database.connections.sms_competitor' => config('database.connections.pgsql')]);
            $other = DB::connection('sms_competitor');
            $this->assertNotSame(
                DB::selectOne('select pg_backend_pid() as pid')->pid,
                $other->selectOne('select pg_backend_pid() as pid')->pid,
            );

            // Automatic and manual first-send paths share this durable claim.
            $claims = app(ScheduledSmsDeliveryEvidence::class);
            $claim = [
                'event_id' => $event->id, 'invitee_id' => $guest->id,
                'purpose' => 'rsvp_pending_reminder', 'created_at' => now(), 'updated_at' => now(),
            ];
            DB::beginTransaction();
            $this->assertTrue($claims->claim($guest, 'rsvp_pending_reminder'));
            $this->assertContended($other, fn () => $other->table('event_reminder_sms_claims')->insertOrIgnore($claim));
            DB::commit();
            $this->assertSame(0, $other->table('event_reminder_sms_claims')->insertOrIgnore($claim));

            $service = app(ScheduledEventSmsService::class);
            $key = (string) Str::uuid();
            DB::beginTransaction();
            $schedule = $service->create($owner, $event, $key, 'custom_reminder', 'all_active', 'Test only', now()->addHour());
            $this->assertContended($other, fn () => $other->table('scheduled_event_sms')
                ->insertOrIgnore(collect($schedule->getAttributes())->except('id')->all()));
            DB::commit();
            $this->assertSame(0, $other->table('scheduled_event_sms')
                ->insertOrIgnore(collect($schedule->getAttributes())->except('id')->all()));
            $this->assertSame($schedule->id, $service->create($owner, $event, $key, 'custom_reminder', 'all_active', 'Test only', now()->addHour())->id);

            // Cancellation wins the race with a dispatcher trying to claim it.
            $service->makeDueNow($owner, $event, $schedule->id);
            DB::beginTransaction();
            $service->cancel($owner, $event, $schedule->id);
            $dispatch = fn () => $other->table('scheduled_event_sms')->where('id', $schedule->id)
                ->where('status', 'scheduled')->update(['status' => 'processing']);
            $this->assertContended($other, $dispatch);
            DB::commit();
            $this->assertSame(0, $dispatch());

            // Two workers cannot both acquire a pending recipient.
            $workerSchedule = $service->create($owner, $event, (string) Str::uuid(), 'custom_reminder', 'all_active', 'Test only', now()->addHour());
            $workerSchedule->update(['status' => 'processing']);
            $recipient = $workerSchedule->recipients()->firstOrFail();
            DB::beginTransaction();
            $this->assertSame(1, DB::table('scheduled_event_sms_recipients')->where('id', $recipient->id)
                ->where('status', 'pending')->update(['status' => 'sending']));
            $workerClaim = fn () => $other->table('scheduled_event_sms_recipients')->where('id', $recipient->id)
                ->where('status', 'pending')->update(['status' => 'sending']);
            $this->assertContended($other, $workerClaim);
            DB::commit();
            $this->assertSame(0, $workerClaim());

            // Partial uniqueness applies across different campaign recipients.
            $prior = SmsLog::query()->create([
                'event_id' => $event->id, 'invitee_id' => $guest->id, 'phone' => $guest->phone,
                'sms_type' => 'rsvp_pending_reminder', 'message' => 'Fixture', 'status' => 'sent',
                'provider_status' => 'sent', 'provider_message_id' => (string) Str::uuid(), 'send_source' => 'manual',
            ]);
            $secondRecipient = $schedule->recipients()->firstOrFail();
            $authorization = [
                'prior_sms_log_id' => $prior->id, 'authorized_by' => $owner->id, 'reason' => 'Concurrency fixture',
                'status' => 'authorized', 'created_at' => now(), 'updated_at' => now(),
            ];
            DB::beginTransaction();
            $this->assertSame(1, DB::table('scheduled_sms_resend_authorizations')
                ->insertOrIgnore($authorization + ['recipient_id' => $recipient->id]));
            $reserve = fn () => $other->table('scheduled_sms_resend_authorizations')
                ->insertOrIgnore($authorization + ['recipient_id' => $secondRecipient->id]);
            $this->assertContended($other, $reserve);
            DB::commit();
            $this->assertSame(0, $reserve());
            DB::table('scheduled_sms_resend_authorizations')->where('recipient_id', $recipient->id)
                ->update(['status' => 'consumed', 'consumed_at' => now()]);
            $this->assertSame(0, $reserve());
        } finally {
            if ($other && $other->transactionLevel()) {
                $other->rollBack(0);
            }
            if (DB::transactionLevel()) {
                DB::rollBack(0);
            }
            DB::purge('sms_competitor');

            // Remove only fixtures created by this opt-in test. No truncation,
            // migration reset, or changes to unrelated event records.
            if ($event) {
                $schedules = DB::table('scheduled_event_sms')->where('event_id', $event->id)->pluck('id');
                $recipients = DB::table('scheduled_event_sms_recipients')->whereIn('schedule_id', $schedules)->pluck('id');
                DB::table('scheduled_sms_resend_authorizations')->whereIn('recipient_id', $recipients)->delete();
                DB::table('scheduled_event_sms')->whereIn('id', $schedules)->delete();
                DB::table('events')->where('id', $event->id)->delete();
            }
            if ($owner) {
                $owner->delete();
            }
        }
    }

    private function assertContended($connection, callable $attempt): void
    {
        $connection->beginTransaction();
        try {
            $connection->statement("SET LOCAL lock_timeout = '350ms'");
            $attempt();
            $this->fail('Competing transaction was not blocked by the uncommitted change.');
        } catch (QueryException $exception) {
            $this->assertSame('55P03', (string) $exception->getCode(), $exception->getMessage());
        } finally {
            $connection->rollBack();
        }
    }
}
