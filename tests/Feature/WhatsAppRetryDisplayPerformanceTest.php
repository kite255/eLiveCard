<?php

namespace Tests\Feature;

use App\Filament\Resources\EventResource\RelationManagers\InviteesRelationManager;
use App\Models\CardType;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Services\InviteeInvitationService;
use App\Services\WhatsAppFailedRetryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

class WhatsAppRetryDisplayPerformanceTest extends TestCase
{
    use RefreshDatabase;

    private function invokeMethod(
        object $component,
        string $method,
        array $arguments = []
    ): mixed {
        return (new ReflectionMethod($component, $method))
            ->invokeArgs($component, $arguments);
    }

    private function createEvent(string $title): Event
    {
        return Event::query()->create([
            'user_id' => User::factory()->create()->id,
            'title' => $title,
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ]);
    }

    public function test_retry_display_uses_shared_query_results(): void
    {
        $event = $this->createEvent('Retry performance');
        $otherEvent = $this->createEvent('Excluded event');

        $type = CardType::query()->create([
            'event_id' => $event->id,
            'name' => 'Single',
            'allowed_people' => 1,
        ]);

        $otherType = CardType::query()->create([
            'event_id' => $otherEvent->id,
            'name' => 'Single',
            'allowed_people' => 1,
        ]);

        for ($i = 1; $i <= 100; $i++) {
            Invitee::query()->create([
                'event_id' => $event->id,
                'card_type_id' => $type->id,
                'name' => 'Synthetic Guest '.$i,
                'phone' => sprintf('255754%06d', $i),
                'card_status' => Invitee::CARD_STATUS_ACTIVE,
            ]);
        }

        $foreign = Invitee::query()->create([
            'event_id' => $otherEvent->id,
            'card_type_id' => $otherType->id,
            'name' => 'Excluded invitee',
            'phone' => '255754999999',
            'card_status' => Invitee::CARD_STATUS_ACTIVE,
        ]);

        $records = Invitee::query()
            ->where('event_id', $event->id)
            ->orderBy('id')
            ->get();

        $missingCardId = $records->last()->id;

        $template = Mockery::mock(
            InviteeInvitationService::class
        );

        $template->shouldReceive('template')
            ->twice()
            ->with($event, 'whatsapp')
            ->andReturn(new MessageTemplate());

        $this->app->instance(
            InviteeInvitationService::class,
            $template
        );

        // Isolate display batching from the separately tested
        // transactional WhatsApp retry service.
        $retry = Mockery::mock(
            WhatsAppFailedRetryService::class
        );

        $retry->shouldReceive('eligibleQuery')
            ->times(3)
            ->with($event)
            ->andReturnUsing(
                fn (Event $owner) => Invitee::query()
                    ->where('event_id', $owner->id)
                    ->where(
                        'card_status',
                        Invitee::CARD_STATUS_ACTIVE
                    )
            );

        $this->app->instance(
            WhatsAppFailedRetryService::class,
            $retry
        );

        $component = Mockery::mock(
            InviteesRelationManager::class
        )->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $component->shouldReceive('getOwnerRecord')
            ->andReturn($event);

        $component->shouldReceive('getTableRecords')
            ->andReturn($records);

        $component->shouldReceive('generatedCardFileExists')
            ->andReturnUsing(
                fn (Invitee $invitee): bool =>
                    $invitee->id !== $missingCardId
            );

        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $this->assertSame(
                100,
                $this->invokeMethod(
                    $component,
                    'failedWhatsAppRetryCount'
                )
            );

            $headerQueries = count(DB::getQueryLog());

            $this->assertSame(
                100,
                $this->invokeMethod(
                    $component,
                    'failedWhatsAppRetryCount'
                )
            );

            $this->assertSame(
                $headerQueries,
                count(DB::getQueryLog()),
                'Repeated header count executed extra queries.'
            );

            DB::flushQueryLog();

            $this->assertTrue(
                $this->invokeMethod(
                    $component,
                    'failedWhatsAppRowEligible',
                    [$records->first()]
                )
            );

            $batchQueries = count(DB::getQueryLog());

            foreach ($records as $record) {
                $this->assertSame(
                    $record->id !== $missingCardId,
                    $this->invokeMethod(
                        $component,
                        'failedWhatsAppRowEligible',
                        [$record]
                    )
                );
            }

            $this->assertSame(
                $batchQueries,
                count(DB::getQueryLog()),
                'Row eligibility produced per-record queries.'
            );

            $this->assertLessThanOrEqual(
                5,
                $batchQueries,
                'Batched eligibility exceeded query budget.'
            );

            $this->assertFalse(
                $this->invokeMethod(
                    $component,
                    'failedWhatsAppRowEligible',
                    [$foreign]
                )
            );

            $this->assertSame(
                0,
                $this->invokeMethod(
                    $component,
                    'failedWhatsAppRetryCount',
                    [[]]
                )
            );

            $this->assertSame(
                $batchQueries,
                count(DB::getQueryLog()),
                'Excluded record or empty selection queried DB.'
            );

            fwrite(STDERR, sprintf(
                "\nWhatsApp retry display: "
                ."100 rows; header=%d queries; "
                ."batch=%d queries; repeated rows=0 queries\n",
                $headerQueries,
                $batchQueries
            ));

            // Confirm the header cache is invalidated.
            Invitee::query()
                ->whereKey($records->first()->id)
                ->update([
                    'card_status' =>
                        Invitee::CARD_STATUS_BLOCKED,
                ]);

            $component->flushCachedTableRecords();

            $this->assertSame(
                99,
                $this->invokeMethod(
                    $component,
                    'failedWhatsAppRetryCount'
                )
            );
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
    }

    public function test_missing_template_skips_eligibility_query(): void
    {
        $event = $this->createEvent('Missing template');

        $template = Mockery::mock(
            InviteeInvitationService::class
        );

        $template->shouldReceive('template')
            ->once()
            ->with($event, 'whatsapp')
            ->andReturn(null);

        $this->app->instance(
            InviteeInvitationService::class,
            $template
        );

        $retry = Mockery::mock(
            WhatsAppFailedRetryService::class
        );

        $retry->shouldNotReceive('eligibleQuery');

        $this->app->instance(
            WhatsAppFailedRetryService::class,
            $retry
        );

        $component = Mockery::mock(
            InviteesRelationManager::class
        )->makePartial()
            ->shouldAllowMockingProtectedMethods();

        $component->shouldReceive('getOwnerRecord')
            ->andReturn($event);

        for ($i = 0; $i < 3; $i++) {
            $this->assertSame(
                0,
                $this->invokeMethod(
                    $component,
                    'failedWhatsAppRetryCount'
                )
            );
        }
    }
}
