<?php

namespace Tests\Feature;

use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\User;
use App\Services\InviteeTableSearch;
use App\Services\InviteeWorkspaceStatistics;
use App\Services\SharedInviteePhoneService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InviteeWorkspacePerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_large_event_counts_search_and_pagination_use_bounded_queries(): void
    {
        $owner = User::factory()->create();
        $event = Event::query()->create(['user_id' => $owner->id, 'title' => 'Synthetic scale test', 'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE]);
        $type = CardType::query()->create(['event_id' => $event->id, 'name' => 'Single', 'allowed_people' => 1]);
        $phones = app(SharedInviteePhoneService::class);
        $search = app(InviteeTableSearch::class);
        $statistics = app(InviteeWorkspaceStatistics::class);
        $inserted = 0;

        foreach ([1000, 3000, 6000] as $size) {
            $rows = [];
            for ($i = $inserted + 1; $i <= $size; $i++) {
                $rows[] = [
                    'event_id' => $event->id, 'card_type_id' => $type->id,
                    'name' => sprintf('Synthetic Guest %05d', $i),
                    'phone' => $i === 2 ? '0710000001' : sprintf('25571%07d', $i),
                    'serial_number' => sprintf('ELV-P%06d', $i),
                    'allowed_guests' => 1, 'confirmed_guests' => 0,
                    'card_status' => 'active', 'rsvp_status' => 'pending',
                    'checked_in_count' => 0, 'created_at' => now(), 'updated_at' => now(),
                ];
            }
            foreach (array_chunk($rows, 50) as $batch) {
                DB::table('invitees')->insert($batch);
            }
            $inserted = $size;
            unset($rows);
            $phones->clear($event);

            DB::flushQueryLog();
            DB::enableQueryLog();
            try {
                $query = Invitee::query()->where('event_id', $event->id);
                $stats = $statistics->summarize(clone $query);
                $page = (clone $query)->orderByDesc('created_at')->orderByDesc('id')->paginate(25);
                $matches = $search->apply(clone $query, '0710000001')->count();
                $this->assertSame($size, $stats['invitees']);
                $this->assertSame($size, $page->total());
                $this->assertCount(25, $page->items());
                $this->assertSame(2, $matches);
                foreach ($page as $invitee) {
                    $this->assertGreaterThanOrEqual(1, $phones->countFor($event, $invitee->phone));
                }
                $this->assertSame(2, $phones->countFor($event, '+255710000001'));
                $queries = DB::getQueryLog();
                $this->assertLessThanOrEqual(6, count($queries), 'Query budget exceeded for '.$size.' invitees.');
                fwrite(STDERR, sprintf("\nSynthetic invitees=%d; queries=%d; database-reported time=%.2f ms\n", $size, count($queries), array_sum(array_column($queries, 'time'))));
            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }
    }

    public function test_delivery_and_pagination_indexes_exist(): void
    {
        $this->assertTrue(Schema::hasIndex('invitees', 'invitees_event_created_id_idx'));
        $this->assertTrue(Schema::hasIndex('sms_logs', 'sms_logs_invite_delivery_idx'));
        $this->assertTrue(Schema::hasIndex('message_logs', 'message_logs_invite_delivery_idx'));
        $this->assertTrue(Schema::hasIndex('whatsapp_template_sends', 'wa_claim_invite_generation_idx'));
    }
}
