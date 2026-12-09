<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Models\CardType;
use App\Services\EventChecklistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class EventChecklistPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_checklist_query_budget_at_scale(): void
    {
        $owner = User::factory()->create([
            'role' => User::ROLE_EVENT_ADMIN,
            'is_active' => true,
        ]);

        $service = app(EventChecklistService::class);

        $results = [];

        foreach ([1000, 3000, 6000] as $size) {
            $event = Event::create([
                'user_id' => $owner->id,
                'title' => "Performance Event {$size}",
                'event_type' => 'wedding',
                'event_date' => now()->addDays(10)->toDateString(),
                'start_time' => '16:00',
                'end_time' => '23:00',
                'venue_name' => 'Performance Test Venue',
                'status' => 'active',
            ]);

            $type = CardType::create([
                'event_id' => $event->id,
                'name' => 'Single',
                'allowed_people' => 1,
                'is_active' => true,
            ]);

            $now = now();

            foreach (array_chunk(range(1, $size), 100) as $batch) {
                $rows = [];

                foreach ($batch as $i) {
                    $token = Str::random(64);

                    $rows[] = [
                        'event_id' => $event->id,
                        'card_type_id' => $type->id,
                        'name' => "Benchmark Invitee {$i}",
                        'phone' => '25571'.str_pad(
                            (string) $i,
                            7,
                            '0',
                            STR_PAD_LEFT
                        ),
                        'serial_number' => Str::random(12),
                        'short_code' => Str::random(10),
                        'qr_token' => $token,
                        'qr_token_hash' => hash('sha256', $token),
                        'rsvp_token' => Str::random(64),
                        'card_status' => 'active',
                        'rsvp_status' => $i % 2 === 0
                            ? 'attending' : 'pending',
                        'allowed_guests' => 1,
                        'confirmed_guests' => $i % 2,
                        'checked_in_count' => 0,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                DB::table('invitees')->insert($rows);
            }

            $template = \App\Models\CardTemplate::create([
                'event_id' => $event->id,
                'name' => 'Benchmark Template',
                'template_image' => 'templates/benchmark.jpg',
                'width' => 1080,
                'height' => 1350,
                'status' => 'active',
            ]);

            DB::table('invitees')
                ->where('event_id', $event->id)
                ->select(['id', 'phone'])
                ->chunkById(100, function ($invitees) use (
                    $event, $template, $now
                ) {
                    $cards = [];
                    $sms = [];
                    $whatsapp = [];

                    foreach ($invitees as $invitee) {
                        $cards[] = [
                            'event_id' => $event->id,
                            'invitee_id' => $invitee->id,
                            'card_template_id' => $template->id,
                            'file_path' => 'benchmark/card-'.$invitee->id.'.jpg',
                            'status' => 'generated',
                            'generated_at' => $now,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];

                        foreach (['failed', 'sent', 'delivered'] as $status) {
                            $sms[] = [
                                'event_id' => $event->id,
                                'invitee_id' => $invitee->id,
                                'phone' => $invitee->phone,
                                'sms_type' => 'invitation',
                                'message' => 'Synthetic benchmark SMS',
                                'status' => $status,
                                'provider' => 'test',
                                'provider_status' => $status,
                                'send_source' => 'manual',
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }

                        foreach (['failed', 'sent', 'read'] as $status) {
                            $whatsapp[] = [
                                'event_id' => $event->id,
                                'invitee_id' => $invitee->id,
                                'phone' => $invitee->phone,
                                'channel' => 'whatsapp',
                                'type' => 'invitation',
                                'message' => 'Synthetic benchmark WhatsApp',
                                'status' => $status,
                                'provider' => 'test',
                                'created_at' => $now,
                                'updated_at' => $now,
                            ];
                        }
                    }

                    foreach (array_chunk($cards, 50) as $rows) {
                        DB::table('generated_cards')->insert($rows);
                    }

                    foreach (array_chunk($sms, 50) as $rows) {
                        DB::table('sms_logs')->insert($rows);
                    }

                    foreach (array_chunk($whatsapp, 50) as $rows) {
                        DB::table('message_logs')->insert($rows);
                    }
                });

            $service->initialize($event, $owner);

            if (DB::getDriverName() === 'pgsql') {
                DB::statement("SET LOCAL statement_timeout = '15000ms'");

                foreach ([
                    'events',
                    'invitees',
                    'card_types',
                    'card_templates',
                    'generated_cards',
                    'sms_logs',
                    'message_logs',
                    'message_templates',
                    'whatsapp_template_sends',
                    'event_checklist_items',
                ] as $table) {
                    DB::statement('ANALYZE '.$table);
                }

                fwrite(
                    STDOUT,
                    "\nPostgreSQL statistics refreshed for {$size} invitees.\n"
                );
            }

            // Warm-up execution.
            $service->items($event, $owner);

            DB::flushQueryLog();
            DB::enableQueryLog();

            $memoryBefore = memory_get_usage();
            $started = hrtime(true);

            try {
                $items = $service->items($event, $owner);

                $elapsed = (hrtime(true) - $started) / 1e6;

                $queries = DB::getQueryLog();

                $slowest = collect($queries)
                    ->sortByDesc('time')
                    ->take(5)
                    ->values()
                    ->map(fn ($query) => [
                        'time_ms' => $query['time'],
                        'sql' => $query['query'],
                        'bindings' => $query['bindings'],
                    ]);

                fwrite(
                    STDOUT,
                    "\nSLOWEST QUERIES AT {$size} INVITEES\n".
                    json_encode(
                        $slowest,
                        JSON_PRETTY_PRINT | JSON_INVALID_UTF8_SUBSTITUTE
                    )."\n"
                );



                $memory = max(
                    0,
                    memory_get_usage() - $memoryBefore
                );

                $results[] = [
                    'invitees' => $size,
                    'queries' => count($queries),
                    'execution_ms' => round($elapsed, 2),
                    'sql_ms' => round(
                        array_sum(array_column($queries, 'time')),
                        2
                    ),
                    'memory_delta_mb' => round(
                        $memory / 1048576,
                        3
                    ),
                ];

                $this->assertCount(28, $items);

                $this->assertSame(
                    'completed',
                    $items->firstWhere(
                        'item_key', 'cards_generated'
                    )->status
                );

                $this->assertSame(
                    'completed',
                    $items->firstWhere(
                        'item_key', 'distribution_complete'
                    )->status
                );


                $this->assertLessThanOrEqual(
                    35,
                    count($queries),
                    "Query budget exceeded at {$size} invitees."
                );

                $this->assertStringContainsString(
                    number_format($size).' eligible invitees',
                    $items->firstWhere(
                        'item_key',
                        'invitees_registered'
                    )->description
                );

            } finally {
                DB::disableQueryLog();
                DB::flushQueryLog();
            }
        }

        fwrite(
            STDOUT,
            "\nCHECKLIST PERFORMANCE RESULTS\n".
            json_encode($results, JSON_PRETTY_PRINT).
            "\n"
        );

        $counts = array_column($results, 'queries');

        $this->assertLessThanOrEqual(
            2,
            max($counts) - min($counts),
            'Query count should remain approximately constant.'
        );
    }
}
