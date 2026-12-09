<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Models\EventChecklistItem;
use App\Services\EventChecklistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class EventChecklistTest extends TestCase
{
    use RefreshDatabase;

    private function makeEvent(User $owner): Event
    {
        return Event::create([
            'user_id' => $owner->id,
            'title' => 'Checklist Test Event',
            'event_type' => 'wedding',
            'event_date' => now()->addDays(10)->toDateString(),
            'start_time' => '16:00',
            'end_time' => '23:00',
            'venue_name' => 'Test Venue',
            'status' => 'draft',
        ]);
    }

    private function owner(): User
    {
        return User::factory()->create([
            'role' => User::ROLE_EVENT_ADMIN,
            'is_active' => true,
        ]);
    }

    private function item(Event $event, string $key): EventChecklistItem
    {
        return EventChecklistItem::query()
            ->where('event_id', $event->id)
            ->where('item_key', $key)
            ->firstOrFail();
    }

    public function test_initialization_is_idempotent(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);
        $service = app(EventChecklistService::class);

        $service->initialize($event, $owner);
        $service->initialize($event, $owner);

        $items = $service->items($event, $owner);

        $this->assertCount(28, $items);
        $this->assertCount(23, $items->where('phase', 'pre_event'));
        $this->assertCount(5, $items->where('phase', 'post_event'));

        $this->assertSame(
            'completed',
            $items->firstWhere('item_key', 'event_information')->status
        );
    }

    public function test_manual_completion_is_audited(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);
        $service = app(EventChecklistService::class);

        $service->initialize($event, $owner);

        $item = $this->item($event, 'venue_confirmed');

        $service->updateManualStatus(
            $event, $owner, $item->id, 'completed'
        );

        $service->updateManualStatus(
            $event, $owner, $item->id, 'completed'
        );

        $item->refresh();

        $this->assertSame('completed', $item->status);
        $this->assertEquals($owner->id, $item->completed_by);
        $this->assertNotNull($item->completed_at);
        $this->assertSame(1, $item->logs()->count());
    }

    public function test_automatic_activity_cannot_be_manually_completed(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);
        $service = app(EventChecklistService::class);

        $service->initialize($event, $owner);

        $item = $this->item($event, 'cards_generated');

        try {
            $service->updateManualStatus(
                $event, $owner, $item->id, 'completed'
            );

            $this->fail('Automatic activity was manually completed.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSame('pending', $item->fresh()->status);
    }

    public function test_optional_activity_can_be_excluded_and_restored(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);
        $service = app(EventChecklistService::class);

        $service->initialize($event, $owner);

        $item = $this->item($event, 'table_allocation');

        $service->setApplicability($event, $owner, $item->id, false);

        $this->assertSame(
            'not_applicable',
            $service->items($event, $owner)
                ->firstWhere('id', $item->id)->status
        );

        $service->setApplicability($event, $owner, $item->id, true);

        $this->assertSame('pending', $item->fresh()->status);
    }

    public function test_required_activity_cannot_be_excluded(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);
        $service = app(EventChecklistService::class);

        $service->initialize($event, $owner);

        $item = $this->item($event, 'cards_generated');

        try {
            $service->setApplicability($event, $owner, $item->id, false);

            $this->fail('Required activity was excluded.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(422, $e->getStatusCode());
        }
    }

    public function test_custom_activity_can_be_created(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);
        $service = app(EventChecklistService::class);

        $service->initialize($event, $owner);

        $service->createCustomActivity($event, $owner, [
            'title' => 'Confirm gate team arrival',
            'category' => 'event_day',
            'due_at' => now()->addDays(5)->toDateString(),
            'notes' => 'Confirm all assigned staff.',
            'is_required' => true,
        ]);

        $item = EventChecklistItem::query()
            ->where('event_id', $event->id)
            ->where('is_custom', true)
            ->firstOrFail();

        $this->assertSame('manual', $item->verification_type);
        $this->assertTrue($item->is_required);
        $this->assertNotNull($item->due_at);
        $this->assertSame(1, $item->logs()->count());

        $this->assertCount(
            29,
            $service->items($event, $owner)
        );
    }

    public function test_unrelated_user_cannot_access_checklist(): void
    {
        $owner = $this->owner();
        $outsider = $this->owner();
        $event = $this->makeEvent($owner);

        try {
            app(EventChecklistService::class)->items($event, $outsider);

            $this->fail('Unauthorized checklist access.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_inactive_owner_cannot_access_checklist(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);

        $owner->update(['is_active' => false]);

        try {
            app(EventChecklistService::class)->items($event, $owner);

            $this->fail('Inactive owner was allowed access.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_unrelated_staff_assignment_is_rejected(): void
    {
        $owner = $this->owner();
        $outsider = $this->owner();
        $event = $this->makeEvent($owner);
        $service = app(EventChecklistService::class);

        $service->initialize($event, $owner);

        $item = $this->item($event, 'qr_test');

        $this->expectException(ValidationException::class);

        $service->updateActivityDetails(
            $event,
            $owner,
            $item->id,
            [
                'assigned_to' => $outsider->id,
                'priority' => 'high',
                'notes' => 'Test assignment',
            ]
        );
    }


    public function test_cross_event_activity_cannot_be_modified(): void
    {
        $owner = $this->owner();
        $anotherOwner = $this->owner();

        $event = $this->makeEvent($owner);
        $anotherEvent = $this->makeEvent($anotherOwner);

        $service = app(EventChecklistService::class);

        $service->initialize($event, $owner);
        $service->initialize($anotherEvent, $anotherOwner);

        $item = $this->item($anotherEvent, 'venue_confirmed');

        try {
            $service->updateManualStatus(
                $event, $owner, $item->id, 'completed'
            );

            $this->fail('Cross-event modification was allowed.');
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            $this->assertSame('pending', $item->fresh()->status);
            $this->assertSame(0, $item->logs()->count());
        }
    }

    public function test_event_owner_can_be_assigned_activity(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);
        $service = app(EventChecklistService::class);

        $service->initialize($event, $owner);

        $item = $this->item($event, 'qr_test');

        $data = [
            'assigned_to' => $owner->id,
            'due_at' => now()->addDays(5)->toDateString(),
            'priority' => 'high',
            'notes' => 'Test all QR card types.',
        ];

        $service->updateActivityDetails(
            $event, $owner, $item->id, $data
        );

        $item->refresh();

        $this->assertEquals($owner->id, $item->assigned_to);
        $this->assertSame('high', $item->priority);
        $this->assertSame($data['notes'], $item->notes);
        $this->assertNotNull($item->due_at);

        $this->assertSame(1, $item->logs()->count());

        $service->updateActivityDetails(
            $event, $owner, $item->id, $data
        );

        $this->assertSame(1, $item->logs()->count());
    }

    public function test_assigned_gate_officer_cannot_manage_checklist(): void
    {
        $owner = $this->owner();

        $officer = User::factory()->create([
            'role' => User::ROLE_CHECK_IN_OFFICER,
            'is_active' => true,
        ]);

        $event = $this->makeEvent($owner);

        $event->assignedUsers()->attach($officer->id, [
            'role' => User::ROLE_CHECK_IN_OFFICER,
            'is_active' => true,
        ]);

        $service = app(EventChecklistService::class);

        $service->initialize($event, $owner);

        $this->assertTrue(
            $service->assignableUsers($event, $owner)
                ->contains('id', $officer->id)
        );

        try {
            $service->items($event, $officer);

            $this->fail('Gate officer received management access.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(403, $e->getStatusCode());
        }
    }

    public function test_post_event_completion_does_not_inflate_readiness(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);
        $service = app(EventChecklistService::class);

        $service->initialize($event, $owner);

        $before = $service->summarize(
            $service->items($event, $owner)
                ->where('phase', 'pre_event')
        );

        $item = $this->item($event, 'final_report');

        $service->updateManualStatus(
            $event, $owner, $item->id, 'completed'
        );

        $after = $service->summarize(
            $service->items($event, $owner)
                ->where('phase', 'pre_event')
        );

        $this->assertSame(
            $before['percentage'],
            $after['percentage']
        );
    }



    public function test_populated_event_readiness(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);

        $type = \App\Models\CardType::create([
            'event_id' => $event->id,
            'name' => 'Single',
            'allowed_people' => 1,
            'is_active' => true,
        ]);

        $template = \App\Models\CardTemplate::create([
            'event_id' => $event->id,
            'name' => 'Test Template',
            'template_image' => 'templates/test.jpg',
            'width' => 1080,
            'height' => 1350,
            'status' => 'active',
        ]);

        $invitees = collect();

        for ($i = 1; $i <= 5; $i++) {
            $invitees->push(\App\Models\Invitee::create([
                'event_id' => $event->id,
                'card_type_id' => $type->id,
                'name' => 'Test Invitee '.$i,
                'phone' => '25571000000'.$i,
                'allowed_guests' => 1,
                'card_status' => 'active',
            ]));
        }

        $invitees[4]->update([
            'card_status' => 'cancelled',
        ]);

        $secondTemplate = \App\Models\CardTemplate::create([
            'event_id' => $event->id,
            'name' => 'Alternative Test Template',
            'template_image' => 'templates/alternative.jpg',
            'width' => 1080,
            'height' => 1350,
            'status' => 'active',
        ]);

        foreach ([$invitees[0], $invitees[1]] as $invitee) {
            \App\Models\GeneratedCard::create([
                'event_id' => $event->id,
                'invitee_id' => $invitee->id,
                'card_template_id' => $template->id,
                'file_path' => 'cards/test-'.\Illuminate\Support\Str::uuid().'.jpg',
                'status' => 'generated',
                'generated_at' => now(),
            ]);
        }

        \App\Models\GeneratedCard::create([
            'event_id' => $event->id,
            'invitee_id' => $invitees[0]->id,
            'card_template_id' => $secondTemplate->id,
            'file_path' => 'cards/alternative-test.jpg',
            'status' => 'generated',
            'generated_at' => now(),
        ]);

        $verification = app(
            \App\Services\EventChecklistVerification::class
        );

        $result = $verification->evaluate($event);

        $this->assertSame(
            'completed',
            $result['invitees_registered']['status']
        );

        $this->assertSame(
            'completed',
            $result['card_types']['status']
        );

        $this->assertSame(
            'completed',
            $result['card_templates']['status']
        );

        $this->assertSame(
            'in_progress',
            $result['cards_generated']['status']
        );

        $this->assertStringContainsString(
            '2 of 4',
            $result['cards_generated']['description']
        );

        foreach ([$invitees[2], $invitees[3]] as $invitee) {
            \App\Models\GeneratedCard::create([
                'event_id' => $event->id,
                'invitee_id' => $invitee->id,
                'card_template_id' => $template->id,
                'file_path' => 'cards/test-'.$invitee->id.'.jpg',
                'status' => 'generated',
                'generated_at' => now(),
            ]);
        }

        $result = $verification->evaluate($event);

        $this->assertSame(
            'completed',
            $result['cards_generated']['status']
        );

        $this->assertStringContainsString(
            '4 of 4',
            $result['cards_generated']['description']
        );

        \App\Models\Invitee::create([
            'event_id' => $event->id,
            'card_type_id' => $type->id,
            'name' => 'New Invitee',
            'phone' => '255710000006',
            'allowed_guests' => 1,
            'card_status' => 'active',
        ]);

        $result = $verification->evaluate($event);

        $this->assertSame(
            'in_progress',
            $result['cards_generated']['status']
        );

        $this->assertStringContainsString(
            '4 of 5',
            $result['cards_generated']['description']
        );
    }



    private function messagingInvitee(Event $event, string $name, string $phone)
    {
        $type = \App\Models\CardType::query()->firstOrCreate([
            'event_id' => $event->id,
            'name' => 'Single',
        ], [
            'allowed_people' => 1,
            'is_active' => true,
        ]);

        return \App\Models\Invitee::create([
            'event_id' => $event->id,
            'card_type_id' => $type->id,
            'name' => $name,
            'phone' => $phone,
            'allowed_guests' => 1,
            'card_status' => 'active',
        ]);
    }

    private function checklistSmsLog($invitee, string $status)
    {
        return \App\Models\SmsLog::create([
            'event_id' => $invitee->event_id,
            'invitee_id' => $invitee->id,
            'phone' => $invitee->phone,
            'sms_type' => 'invitation',
            'message' => 'Synthetic test invitation',
            'status' => $status,
            'provider' => 'test',
            'provider_status' => $status,
            'send_source' => 'manual',
        ]);
    }

    private function checklistWhatsAppLog($invitee, string $status)
    {
        return \App\Models\MessageLog::create([
            'event_id' => $invitee->event_id,
            'invitee_id' => $invitee->id,
            'phone' => $invitee->phone,
            'channel' => 'whatsapp',
            'type' => 'invitation',
            'message' => 'Synthetic test invitation',
            'status' => $status,
            'provider' => 'test',
        ]);
    }

    public function test_invitation_distribution_deduplicates_channels(): void
    {
        $event = $this->makeEvent($this->owner());

        $a = $this->messagingInvitee(
            $event, 'Guest A', '255710000001'
        );

        $b = $this->messagingInvitee(
            $event, 'Guest B', '255710000002'
        );

        $c = $this->messagingInvitee(
            $event, 'Guest C', '255710000003'
        );

        $this->checklistSmsLog($a, 'sent');
        $this->checklistSmsLog($a, 'delivered');
        $this->checklistWhatsAppLog($a, 'read');

        $this->checklistWhatsAppLog($b, 'sent');

        $this->checklistSmsLog($c, 'logged');

        $result = app(
            \App\Services\EventChecklistVerification::class
        )->evaluate($event);

        $this->assertStringContainsString(
            '1 of 3 submitted',
            $result['sms_invitations']['description']
        );

        $this->assertStringContainsString(
            '2 of 3 submitted',
            $result['whatsapp_invitations']['description']
        );

        $this->assertStringContainsString(
            '2 of 3 invitees',
            $result['distribution_complete']['description']
        );

        $this->assertSame(
            'in_progress',
            $result['distribution_complete']['status']
        );
    }

    public function test_failed_invitation_requires_attention(): void
    {
        $event = $this->makeEvent($this->owner());

        $invitee = $this->messagingInvitee(
            $event, 'Guest A', '255710000001'
        );

        $this->checklistSmsLog($invitee, 'failed');

        $verification = app(
            \App\Services\EventChecklistVerification::class
        );

        $result = $verification->evaluate($event);

        $this->assertSame(
            'needs_attention',
            $result['distribution_complete']['status']
        );

        $this->checklistWhatsAppLog($invitee, 'delivered');

        $result = $verification->evaluate($event);

        $this->assertSame(
            'completed',
            $result['distribution_complete']['status']
        );

        $this->assertStringContainsString(
            '0 with unresolved failures',
            $result['distribution_complete']['description']
        );
    }

    public function test_queued_messages_do_not_count_as_submitted(): void
    {
        $event = $this->makeEvent($this->owner());

        $invitee = $this->messagingInvitee(
            $event, 'Guest A', '255710000001'
        );

        $this->checklistSmsLog($invitee, 'queued');
        $this->checklistWhatsAppLog($invitee, 'pending');

        $result = app(
            \App\Services\EventChecklistVerification::class
        )->evaluate($event);

        $this->assertSame(
            'pending',
            $result['distribution_complete']['status']
        );

        $this->assertStringContainsString(
            '0 of 1 invitees',
            $result['distribution_complete']['description']
        );
    }

    public function test_previous_phone_receipts_do_not_count(): void
    {
        $event = $this->makeEvent($this->owner());

        $invitee = $this->messagingInvitee(
            $event, 'Guest A', '255710000001'
        );

        $sms = $this->checklistSmsLog($invitee, 'delivered');
        $wa = $this->checklistWhatsAppLog($invitee, 'read');

        \Illuminate\Support\Facades\DB::table('invitees')
            ->where('id', $invitee->id)
            ->update([
                'phone' => '255710000099',
                'invitation_phone_changed_at' => now(),
                'invitation_phone_generation' => 1,
                'invitation_sms_reset_log_id' => $sms->id,
                'invitation_message_reset_log_id' => $wa->id,
            ]);

        $result = app(
            \App\Services\EventChecklistVerification::class
        )->evaluate($event);

        $this->assertSame(
            'pending',
            $result['distribution_complete']['status']
        );

        $this->assertStringContainsString(
            '0 of 1 invitees',
            $result['distribution_complete']['description']
        );
    }



    public function test_thank_you_respects_attendance_scope(): void
    {
        $event = $this->makeEvent($this->owner());

        $event->update([
            'status' => 'completed',
            'event_date' => now()->subDays(2)->toDateString(),
            'thank_you_mode' => 'automatic',
            'auto_thank_you_scope' => 'checked_in',
            'sms_enabled' => true,
            'thank_you_sms_enabled' => true,
        ]);

        $a = $this->messagingInvitee(
            $event, 'Guest A', '255710000001'
        );

        $b = $this->messagingInvitee(
            $event, 'Guest B', '255710000002'
        );

        $c = $this->messagingInvitee(
            $event, 'Guest C', '255710000003'
        );

        $a->update(['checked_in_count' => 1]);
        $b->update(['checked_in_count' => 1]);

        $log = $this->checklistSmsLog($a, 'delivered');
        $log->update(['sms_type' => 'thank_you']);

        $log = $this->checklistSmsLog($b, 'logged');
        $log->update(['sms_type' => 'thank_you']);

        $verification = app(
            \App\Services\EventChecklistThankYouVerification::class
        );

        $result = $verification->evaluate($event);

        $this->assertSame(
            'needs_attention',
            $result['status']
        );

        $this->assertStringContainsString(
            '1 of 2 eligible recipients submitted',
            $result['description']
        );

        $log = $this->checklistSmsLog($b, 'sent');
        $log->update(['sms_type' => 'thank_you']);

        $result = $verification->evaluate($event);

        $this->assertSame('completed', $result['status']);

        $this->assertStringContainsString(
            '2 of 2 eligible recipients submitted',
            $result['description']
        );
    }

    public function test_disabled_thank_you_is_not_applicable(): void
    {
        $event = $this->makeEvent($this->owner());

        $event->update([
            'thank_you_sms_enabled' => false,
        ]);

        $result = app(
            \App\Services\EventChecklistThankYouVerification::class
        )->evaluate($event);

        $this->assertSame(
            'not_applicable',
            $result['status']
        );
    }

    public function test_thank_you_remains_pending_before_event_completion(): void
    {
        $event = $this->makeEvent($this->owner());

        $event->update([
            'thank_you_mode' => 'automatic',
            'sms_enabled' => true,
            'thank_you_sms_enabled' => true,
        ]);

        $result = app(
            \App\Services\EventChecklistThankYouVerification::class
        )->evaluate($event);

        $this->assertSame(
            'pending',
            $result['status']
        );
    }

    public function test_gate_readiness_requires_active_officer(): void
    {
        $event = $this->makeEvent($this->owner());

        $officer = User::factory()->create([
            'role' => User::ROLE_CHECK_IN_OFFICER,
            'is_active' => true,
        ]);

        $verification = app(
            \App\Services\EventChecklistVerification::class
        );

        $result = $verification->evaluate($event);

        $this->assertSame(
            'pending',
            $result['gate_accounts']['status']
        );

        $event->assignedUsers()->attach($officer->id, [
            'role' => User::ROLE_CHECK_IN_OFFICER,
            'is_active' => true,
        ]);

        $result = $verification->evaluate($event);

        $this->assertSame(
            'completed',
            $result['gate_accounts']['status']
        );

        $officer->update(['is_active' => false]);

        $result = $verification->evaluate($event);

        $this->assertSame(
            'pending',
            $result['gate_accounts']['status']
        );
    }

    public function test_revoked_gate_link_does_not_count(): void
    {
        $event = $this->makeEvent($this->owner());

        $token = \Illuminate\Support\Str::random(64);

        $link = \App\Models\GateOfficerLink::create([
            'event_id' => $event->id,
            'name' => 'Test Gate Officer',
            'gate_name' => 'Main Gate',
            'token' => $token,
            'token_hash' => hash('sha256', $token),
        ]);

        $verification = app(
            \App\Services\EventChecklistVerification::class
        );

        $result = $verification->evaluate($event);

        $this->assertSame(
            'completed',
            $result['gate_accounts']['status']
        );

        $link->update(['revoked_at' => now()]);

        $result = $verification->evaluate($event);

        $this->assertSame(
            'pending',
            $result['gate_accounts']['status']
        );
    }



    public function test_failed_sms_resend_preserves_delivery(): void
    {
        $event = $this->makeEvent($this->owner());

        $invitee = $this->messagingInvitee(
            $event, 'Guest A', '255710000001'
        );

        $this->checklistSmsLog($invitee, 'delivered');
        $this->checklistSmsLog($invitee, 'failed');

        $result = app(
            \App\Services\EventChecklistVerification::class
        )->evaluate($event);

        $this->assertSame(
            'completed',
            $result['distribution_complete']['status']
        );

        $this->assertStringContainsString(
            '1 delivery confirmed',
            $result['sms_invitations']['description']
        );
    }

    public function test_failed_whatsapp_resend_preserves_delivery(): void
    {
        $event = $this->makeEvent($this->owner());

        $invitee = $this->messagingInvitee(
            $event, 'Guest A', '255710000001'
        );

        $this->checklistWhatsAppLog($invitee, 'read');
        $this->checklistWhatsAppLog($invitee, 'failed');

        $result = app(
            \App\Services\EventChecklistVerification::class
        )->evaluate($event);

        $this->assertSame(
            'completed',
            $result['distribution_complete']['status']
        );

        $this->assertStringContainsString(
            '1 delivery confirmed',
            $result['whatsapp_invitations']['description']
        );
    }

    public function test_logged_provider_result_is_not_submission(): void
    {
        $event = $this->makeEvent($this->owner());

        $invitee = $this->messagingInvitee(
            $event, 'Guest A', '255710000001'
        );

        $log = $this->checklistSmsLog($invitee, 'sent');

        $log->update([
            'provider_status' => 'logged',
        ]);

        $result = app(
            \App\Services\EventChecklistVerification::class
        )->evaluate($event);

        $this->assertSame(
            'pending',
            $result['distribution_complete']['status']
        );
    }



    public function test_checklist_page_renders_for_owner(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);

        $this->actingAs($owner);

        \Filament\Facades\Filament::setCurrentPanel(
            \Filament\Facades\Filament::getPanel('admin')
        );

        $url = \App\Filament\Resources\EventResource::getUrl(
            'checklist',
            ['record' => $event]
        );

        $this->get($url)
            ->assertOk()
            ->assertSee('Event Checklist')
            ->assertSee('Venue confirmed')
            ->assertSee('Post-Event Completion')
            ->assertSee('Open Module');
    }

    public function test_checklist_page_denies_unrelated_user(): void
    {
        $event = $this->makeEvent($this->owner());
        $other = $this->owner();

        $this->actingAs($other);

        \Filament\Facades\Filament::setCurrentPanel(
            \Filament\Facades\Filament::getPanel('admin')
        );

        $url = \App\Filament\Resources\EventResource::getUrl(
            'checklist',
            ['record' => $event]
        );

        $response = $this->get($url);

        $this->assertContains(
            $response->getStatusCode(),
            [403, 404]
        );
    }

    public function test_livewire_manual_activity_update(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);

        $this->actingAs($owner);

        \Filament\Facades\Filament::setCurrentPanel(
            \Filament\Facades\Filament::getPanel('admin')
        );

        $component = \Livewire\Livewire::test(
            \App\Filament\Resources\EventResource\Pages\EventChecklist::class,
            ['record' => $event->getRouteKey()]
        );

        $item = \App\Models\EventChecklistItem::query()
            ->where('event_id', $event->id)
            ->where('item_key', 'venue_confirmed')
            ->firstOrFail();

        $component
            ->assertSee('Venue confirmed')
            ->call('updateStatus', $item->id, 'completed')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('event_checklist_items', [
            'id' => $item->id,
            'event_id' => $event->id,
            'status' => 'completed',
            'completed_by' => $owner->id,
        ]);
    }

    public function test_livewire_activity_details_can_be_opened(): void
    {
        $owner = $this->owner();
        $event = $this->makeEvent($owner);

        $this->actingAs($owner);

        \Filament\Facades\Filament::setCurrentPanel(
            \Filament\Facades\Filament::getPanel('admin')
        );

        $component = \Livewire\Livewire::test(
            \App\Filament\Resources\EventResource\Pages\EventChecklist::class,
            ['record' => $event->getRouteKey()]
        );

        $item = \App\Models\EventChecklistItem::query()
            ->where('event_id', $event->id)
            ->where('item_key', 'venue_confirmed')
            ->firstOrFail();

        $component
            ->call('openActivity', $item->id)
            ->assertSet('detailItemId', $item->id)
            ->assertHasNoErrors();
    }

}
