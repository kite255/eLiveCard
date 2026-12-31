<?php

namespace Tests\Feature;

use App\Imports\ContributionRecipientsImport;
use App\Models\ContributionRecipient;
use App\Models\ContributionCampaign;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ContributionRecipientsImportTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_imports_name_and_phone_for_an_event(): void
    {
        $event = $this->event();
        $import = new ContributionRecipientsImport($this->campaign($event)->id);

        $import->collection(new Collection([
            new Collection([
                'name' => '  Kitenken Lucas  ',
                'phone' => '0754 123 456',
            ]),
        ]));

        $recipient = ContributionRecipient::query()->sole();

        $this->assertSame($event->id, $recipient->event_id);
        $this->assertSame('Kitenken Lucas', $recipient->name);
        $this->assertSame('255754123456', $recipient->phone);
        $this->assertSame(ContributionRecipient::STATUS_NOT_SENT, $recipient->whatsapp_status);
        $this->assertSame(1, $import->importedCount);
    }

    public function test_name_and_phone_are_required(): void
    {
        $event = $this->event();
        $import = new ContributionRecipientsImport($this->campaign($event)->id);

        try {
            $import->collection(new Collection([
                new Collection(['name' => '', 'phone' => '']),
            ]));

            $this->fail('The invalid import should throw a validation exception.');
        } catch (ValidationException $exception) {
            $messages = $exception->errors()['import_file'] ?? [];

            $this->assertContains('Row 2: Name is required.', $messages);
            $this->assertContains('Row 2: Phone number is required.', $messages);
        }

        $this->assertDatabaseCount('contribution_recipients', 0);
    }

    public function test_duplicate_phone_numbers_are_imported_as_separate_members_with_explicit_override(): void
    {
        $event = $this->event();
        $import = new ContributionRecipientsImport($this->campaign($event)->id, true);

        $import->collection(new Collection([
            new Collection(['name' => 'First Member', 'phone' => '0754123456']),
            new Collection(['name' => 'Second Member', 'phone' => '+255754123456']),
        ]));

        $this->assertDatabaseCount('contribution_recipients', 2);
        $this->assertSame(2, $import->importedCount);
        $this->assertSame(
            ['First Member', 'Second Member'],
            ContributionRecipient::query()->orderBy('id')->pluck('name')->all()
        );
        $this->assertSame(
            ['255754123456', '255754123456'],
            ContributionRecipient::query()->orderBy('id')->pluck('phone')->all()
        );
    }

    public function test_import_skips_shared_numbers_by_default_within_campaign_and_file(): void
    {
        $event = $this->event();
        $campaign = $this->campaign($event);
        $other = $this->campaign($event);
        $campaign->recipients()->create(['name' => 'Existing', 'phone' => '255754123456']);
        $other->recipients()->create(['name' => 'Other campaign', 'phone' => '255754123457']);
        $import = new ContributionRecipientsImport($campaign->id);

        $import->collection(new Collection([
            new Collection(['name' => 'Existing phone', 'phone' => '0754123456']),
            new Collection(['name' => 'New member', 'phone' => '+255754123457']),
            new Collection(['name' => 'Repeated phone', 'phone' => '0754123457']),
        ]));

        $this->assertSame(1, $import->importedCount);
        $this->assertSame(2, $import->skippedDuplicateCount);
        $this->assertSame(2, $campaign->recipients()->count());
        $this->assertSame(1, $other->recipients()->count());
    }

    private function event(): Event
    {
        $user = User::factory()->create();

        return Event::query()->create([
            'user_id' => $user->id,
            'title' => 'Contribution Event',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ]);
    }

    private function campaign(Event $event): ContributionCampaign
    {
        return ContributionCampaign::query()->create([
            'event_id' => $event->id,
            'name' => 'Committee Contributions',
            'template_image' => 'templates/contribution.jpg',
        ]);
    }
}
