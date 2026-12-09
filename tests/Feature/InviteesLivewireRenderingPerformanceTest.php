<?php

namespace Tests\Feature;

use App\Filament\Resources\EventResource\Pages\ViewEvent;
use App\Filament\Resources\EventResource\RelationManagers\InviteesRelationManager;
use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class InviteesLivewireRenderingPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_invitee_table_rendering(): void
    {
        Queue::fake();
        Storage::fake('public');

        config([
            'services.sms.driver' => 'log',
        ]);

        $user = User::factory()->create([
            'role' => User::ROLE_SUPER_ADMIN,
            'is_active' => true,
        ]);

        $this->actingAs($user);

        $event = Event::query()->create([
            'user_id' => $user->id,
            'title' => 'Synthetic rendering benchmark',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ]);

        $type = CardType::query()->create([
            'event_id' => $event->id,
            'name' => 'Single',
            'allowed_people' => 1,
        ]);

        $rows = [];

        for ($i = 1; $i <= 1000; $i++) {
            $rows[] = [
                'event_id' => $event->id,
                'card_type_id' => $type->id,
                'name' => $i === 1
                    ? 'UniqueBenchmarkRecipient'
                    : sprintf('Synthetic Guest %05d', $i),
                'phone' => sprintf('255754%06d', $i),
                'serial_number' => sprintf('ELV-R%06d', $i),
                'short_code' => sprintf('R%07d', $i),
                'allowed_guests' => 1,
                'confirmed_guests' => 0,
                'checked_in_count' => 0,
                'card_status' => Invitee::CARD_STATUS_ACTIVE,
                'rsvp_status' => Invitee::RSVP_PENDING,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        foreach (array_chunk($rows, 50) as $batch) {
            DB::table('invitees')->insert($batch);
        }

        if (getenv('ELIVE_RENDER_ISOLATION') === '1') {
            $this->profileRenderingVariants($event);

            return;
        }

        $component = null;

        $this->profile('Initial component render', function ()
            use ($event, &$component): void {

            $component = Livewire::test(
                InviteesRelationManager::class,
                [
                    'ownerRecord' => $event,
                    'pageClass' => ViewEvent::class,
                ]
            )->assertStatus(200);
        });

        foreach ([10, 25, 50, 100] as $size) {
            $this->profile(
                "Render {$size} invitees",
                function () use ($component, $size): void {

                    $component
                        ->set('tableRecordsPerPage', $size)
                        ->assertStatus(200);
                }
            );

            $this->assertCount(
                $size,
                $component->instance()
                    ->getTableRecords()->items()
            );
        }

        $this->profile(
            'Search invitees',
            function () use ($component): void {

                $component
                    ->searchTable('UniqueBenchmarkRecipient')
                    ->assertStatus(200);
            }
        );

        $this->assertSame(
            1,
            $component->instance()
                ->getTableRecords()->total()
        );
    }

    private function profileRenderingVariants(Event $event): void
    {
        $variants = [
            'A - Complete table' =>
                InviteesRelationManager::class,

            'B - Without row actions' =>
                InviteesWithoutRowActionsBenchmark::class,

            'C - Without delivery status column' =>
                InviteesWithoutDeliveryColumnBenchmark::class,

            'D - Minimal columns with row actions' =>
                InviteesMinimalColumnsBenchmark::class,
        ];

        foreach ($variants as $label => $class) {
            $component = Livewire::test($class, [
                'ownerRecord' => $event,
                'pageClass' => ViewEvent::class,
            ])->assertStatus(200);

            foreach ([25, 100] as $size) {
                $this->profile(
                    $label . ' / ' . $size . ' rows',
                    function () use ($component, $size): void {
                        $component
                            ->set('tableRecordsPerPage', $size)
                            ->assertStatus(200);
                    }
                );

                $this->assertCount(
                    $size,
                    $component->instance()
                        ->getTableRecords()->items()
                );

                fwrite(STDERR, sprintf(
                    "Rendered HTML: %.2f KiB\\n",
                    strlen($component->html()) / 1024
                ));
            }
        }
    }

    private function profile(
        string $label,
        callable $operation
    ): void {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $start = hrtime(true);
        $memoryBefore = memory_get_usage(true);

        try {
            $operation();

            $elapsed = (hrtime(true) - $start) / 1e6;

            $queries = DB::getQueryLog();

            // Prevent schema inspection and relationship N+1
            // regressions without relying on machine-specific timings.
            $this->assertLessThanOrEqual(
                40,
                count($queries),
                $label . ' exceeded the rendering query budget.'
            );

            $databaseTime = array_sum(
                array_column($queries, 'time')
            );

            $memoryDelta = (
                memory_get_usage(true) - $memoryBefore
            ) / 1048576;

            $groups = [];

            foreach ($queries as $query) {
                $sql = preg_replace(
                    '/\s+/',
                    ' ',
                    trim($query['query'])
                );

                $groups[$sql] = ($groups[$sql] ?? 0) + 1;
            }

            arsort($groups);

            fwrite(STDERR, sprintf(
                "\n========== %s ==========\n"
                ."SQL queries: %d\n"
                ."Database time: %.2f ms\n"
                ."Component time: %.2f ms\n"
                ."Memory delta: %.2f MB\n",
                $label,
                count($queries),
                $databaseTime,
                $elapsed,
                $memoryDelta
            ));

            fwrite(STDERR, "Repeated SQL patterns:\n");

            foreach (array_slice($groups, 0, 8, true)
                as $sql => $count) {

                if ($count < 2) {
                    continue;
                }

                fwrite(STDERR, sprintf(
                    "%dx | %s\n",
                    $count,
                    substr($sql, 0, 350)
                ));
            }
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }
}


/**
 * Test-only rendering variants.
 * Never registered as production relation managers.
 */
class InviteesWithoutRowActionsBenchmark
    extends InviteesRelationManager
{
    public function table(
        \Filament\Tables\Table $table
    ): \Filament\Tables\Table {
        return parent::table($table)->actions([]);
    }
}

class InviteesWithoutDeliveryColumnBenchmark
    extends InviteesRelationManager
{
    public function table(
        \Filament\Tables\Table $table
    ): \Filament\Tables\Table {
        $table = parent::table($table);

        return $table->columns(
            array_values(array_filter(
                $table->getColumns(),
                fn ($column) =>
                    $column->getName() !==
                    'message_status_summary'
            ))
        );
    }
}

class InviteesMinimalColumnsBenchmark
    extends InviteesRelationManager
{
    public function table(
        \Filament\Tables\Table $table
    ): \Filament\Tables\Table {
        $table = parent::table($table);

        return $table->columns(
            array_values(array_filter(
                $table->getColumns(),
                fn ($column) => in_array(
                    $column->getName(),
                    ['name', 'cardType.name', 'rsvp_status'],
                    true
                )
            ))
        );
    }
}
