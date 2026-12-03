<?php

namespace Tests\Feature;

use App\Filament\Resources\EventResource\Pages\ViewEvent;
use App\Models\CardType;
use App\Models\CheckIn;
use App\Models\Event;
use App\Models\Invitee;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Livewire\Livewire;
use Tests\TestCase;

class GateScannerSharingAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_failed_scan_logs_only_safe_lookup_metadata(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        $event = Event::query()->create(['user_id' => $owner->id, 'title' => 'Diagnostics',
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE]);
        $event->enableGateShare();
        $raw = url('/i/ABC123');
        \Illuminate\Support\Facades\Log::spy();

        $this->postJson($event->gateShareUrl().'/verify', [
            'source' => 'scanner', 'scanned_value' => $raw, 'search' => $raw,
        ])->assertNotFound()->assertJsonPath('title', 'Invitee Not Found');

        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->with(
            'gate.scanner_lookup_miss', [
                'event_id' => (int) $event->id,
                'officer_link_id' => null,
                'source' => 'scanner',
                'raw_length' => strlen($raw),
                'identifier_length' => 6,
                'url_valid' => true,
                'invitation_url_accepted' => true,
                'identifier_is_six_alphanumeric' => true,
                'token_hash_match' => false,
                'short_code_match' => false,
                'reason' => 'no_event_scoped_match',
            ]
        )->once();
        $this->assertDatabaseCount('check_ins', 0);
    }

    public function test_scanner_renders_visible_feedback_and_safe_retry_controls(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        $event = Event::query()->create([
            'user_id' => $owner->id, 'title' => 'Scanner feedback',
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE,
        ]);
        $event->enableGateShare();
        $this->get($event->gateShareUrl())->assertOk()
            ->assertSee('id="gateFeedbackDialog"', false)
            ->assertSee('id="popupCountdown"', false)
            ->assertSee('id="popupCardTypeLabel"', false)
            ->assertSee('data-feedback-icon="warning"', false)
            ->assertSee('startPopupCountdown()', false)
            ->assertSee('Retry Verification')
            ->assertSee('showGateTerminalError', false)
            ->assertSee('setTimeout(abort, 12000)', false)
            ->assertSee('qrbox:(width,height)', false)
            ->assertSee("value = source === 'scanner' ? String(value || '').trim() : normalizeSearchValue(value);", false)
            ->assertSee('scanned_value:value, search:value, source', false)
            ->assertSee("verifyValue(decodedText, 'scanner')", false);
    }

    public function test_scanner_renders_supported_camera_selector_and_device_fallback(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        $event = Event::query()->create([
            'user_id' => $owner->id, 'title' => 'Camera compatibility',
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE,
        ]);
        $event->enableGateShare();
        $this->get($event->gateShareUrl())->assertOk()
            ->assertSee('{facingMode:preferredCameraFacing()}', false)
            ->assertSee('await fallbackCameraId()', false)
            ->assertSee('Html5Qrcode.getCameras()', false)
            ->assertSee('cameraTechnicalDetails')
            ->assertDontSee('facingMode:{ideal:', false);
    }

    public function test_short_link_admits_selected_guests_without_login_and_stays_scoped_to_its_event(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        $event = Event::query()->create([
            'user_id' => $owner->id,
            'title' => 'Group invitation',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ]);
        $otherEvent = Event::query()->create([
            'user_id' => $owner->id,
            'title' => 'Another event',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ]);
        $cardType = CardType::query()->create([
            'event_id' => $event->id,
            'name' => 'Group',
            'allowed_people' => 4,
            'is_active' => true,
        ]);
        $invitee = Invitee::query()->create([
            'event_id' => $event->id,
            'card_type_id' => $cardType->id,
            'name' => 'Group Guest',
            'phone' => '255700000001',
            'allowed_guests' => 4,
            'rsvp_status' => 'attending',
            'card_status' => Invitee::CARD_STATUS_ACTIVE,
        ]);
        $otherCardType = CardType::query()->create([
            'event_id' => $otherEvent->id,
            'name' => 'Single',
            'allowed_people' => 1,
            'is_active' => true,
        ]);
        $otherInvitee = Invitee::query()->create([
            'event_id' => $otherEvent->id,
            'card_type_id' => $otherCardType->id,
            'name' => 'Other Guest',
            'phone' => '255700000002',
        ]);

        $event->enableGateShare();
        $url = $event->gateShareUrl();
        $event->enableGateShare();
        $this->assertSame($url, $event->fresh()->gateShareUrl());
        $this->assertMatchesRegularExpression('~/g/[A-Za-z0-9_-]{22}$~', $url);
        $this->assertNull($otherEvent->gateShareUrl());

        $this->get($url)->assertOk()->assertSee('Expected')->assertSee('Checked in')->assertSee('Remaining')->assertSee('gateAttendanceProgress');
        $this->getJson($url.'/statistics')->assertOk()
            ->assertExactJson(['guest_totals' => ['expected' => 4, 'checked_in' => 0, 'remaining' => 4]]);
        $this->get($url.'/attendees')->assertOk()->assertJsonPath('total', 1)
            ->assertJsonPath('guest_totals.expected', 4)
            ->assertJsonPath('guest_totals.checked_in', 0)
            ->assertJsonPath('guest_totals.remaining', 4);
        $this->postJson($url.'/verify', ['search' => 'Other Guest'])->assertNotFound();
        $this->postJson($url.'/verify', ['search' => 'Group Guest'])
            ->assertOk()
            ->assertJsonPath('invitee.remaining_guests', 4)
            ->assertJsonMissingPath('invitee.short_code')
            ->assertJsonMissingPath('invitee.phone');
        $this->postJson($url.'/confirm', ['invitee_id' => $otherInvitee->id, 'guest_count' => 1])
            ->assertNotFound();
        $this->postJson($url.'/confirm', ['invitee_id' => $invitee->id, 'guest_count' => 3])
            ->assertOk()
            ->assertJsonPath('invitee.remaining_guests', 1)
            ->assertJsonPath('guest_totals.expected', 4)
            ->assertJsonPath('guest_totals.checked_in', 3)
            ->assertJsonPath('guest_totals.remaining', 1)
            ->assertJsonMissingPath('invitee.short_code')
            ->assertJsonMissingPath('invitee.phone');
        $this->postJson($url.'/confirm', ['invitee_id' => $invitee->id, 'guest_count' => 2])
            ->assertUnprocessable();
        $this->actingAs($owner)->postJson($url.'/confirm', ['invitee_id' => $invitee->id, 'guest_count' => 1])
            ->assertOk()->assertJsonPath('invitee.remaining_guests', 0);
        $this->assertSame(4, (int) $invitee->fresh()->checked_in_count);
        $this->postJson(route('gate.check-in.confirm', $otherEvent), [
            'invitee_id' => $otherInvitee->id,
            'guest_count' => 1,
        ])->assertOk();

        $this->getJson(route('gate.check-in.attendees', $event))
            ->assertOk()->assertJsonCount(1, 'recent')->assertJsonPath('recent.0.guests', 1);
        $this->getJson($url.'/attendees')
            ->assertOk()->assertJsonCount(2, 'recent');
        Auth::forgetGuards();
        $this->getJson($url.'/attendees')
            ->assertOk()
            ->assertJsonCount(2, 'recent')
            ->assertJsonPath('recent.0.guests', 1)
            ->assertJsonPath('recent.1.guests', 3)
            ->assertJsonMissing(['name' => 'Other Guest']);
        $this->get($url)->assertOk();

        for ($index = 0; $index < 25; $index++) {
            CheckIn::query()->create(['event_id' => $event->id, 'invitee_id' => $invitee->id]);
        }
        CheckIn::query()->create([
            'event_id' => $event->id,
            'invitee_id' => $invitee->id,
            'status' => CheckIn::STATUS_FAILED,
        ]);

        $this->getJson($url.'/scans')
            ->assertOk()
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('total', 27)
            ->assertJsonPath('last_page', 2)
            ->assertJsonMissing(['name' => 'Other Guest']);
        $this->getJson($url.'/scans?page=2&search=group+guest')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.1.guests', 3);
        $this->getJson($url.'/scans?'.http_build_query(['search' => $invitee->serial_number]))
            ->assertOk()->assertJsonPath('total', 27);
        $this->getJson($url.'/scans?search=%25')->assertOk()->assertJsonPath('total', 0);
        $this->get($url)->assertOk()->assertSee('All Scans')->assertSee('Search scans by name or card serial');

        $event->disableGateShare();
        $this->getJson($url.'/scans')->assertNotFound();
        $this->get($url)->assertNotFound();
        $this->postJson($url.'/confirm', ['invitee_id' => $invitee->id, 'guest_count' => 1])
            ->assertNotFound();
    }

    public function test_event_owner_can_create_and_disable_the_short_link_from_the_event_workspace(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        $event = Event::query()->create([
            'user_id' => $owner->id,
            'title' => 'Wedding gate',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ]);

        $this->actingAs($owner);
        $workspace = Livewire::test(ViewEvent::class, ['record' => $event->getRouteKey()])
            ->assertSee('Gate Scanner Links')
            ->assertSee('Create General Scanner Link')
            ->call('enableGateShare')
            ->assertSee('Copy Scanner Link');

        $this->assertNotNull($event->fresh()->gateShareUrl());

        $workspace->call('disableGateShare')->assertSee('Create General Scanner Link');
        $this->assertNull($event->fresh()->gateShareUrl());

        $workspace->set('gateOfficerName', 'Entrance Officer')
            ->set('gateOfficerEntrance', 'Main Entrance')
            ->call('createGateOfficerLink')->assertHasNoErrors()->assertSee('Entrance Officer');
        $link = \App\Models\GateOfficerLink::query()->where('event_id', $event->id)->sole();
        $this->assertSame('Main Entrance', $link->gate_name);
        $this->assertMatchesRegularExpression('~/go/[A-Za-z0-9_-]{22}$~', $link->scannerUrl());
        $this->assertSame(hash('sha256', $link->token), $link->token_hash);
        $this->assertNotSame($link->token, $link->getRawOriginal('token'));
        $workspace->call('revokeGateOfficerLink', $link->id)->assertSee('Revoked');
        $this->assertNotNull($link->fresh()->revoked_at);
    }

    public function test_short_and_legacy_scanner_links_remain_compatible_and_revocable(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        $event = Event::query()->create(['user_id' => $owner->id, 'title' => 'Scanner credentials',
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE]);
        $legacy = bin2hex(random_bytes(12));
        $event->forceFill(['gate_share_token' => $legacy])->save();
        $legacyUrl = $event->gateShareUrl();
        $event->enableGateShare();
        $this->assertSame($legacyUrl, $event->gateShareUrl());
        $this->get($legacyUrl)->assertOk();
        $this->getJson($legacyUrl.'/statistics')->assertOk();
        $event->disableGateShare();
        $this->get($legacyUrl)->assertNotFound();
        $event->enableGateShare();
        $token = $event->gateShareToken();
        $url = $event->gateShareUrl();
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_-]{22}$/', $token);
        $this->assertSame(16, strlen(base64_decode(strtr($token, '-_', '+/').'==', true)));
        $this->assertNull($event->gate_share_token);
        $this->assertSame(hash('sha256', $token), $event->gate_share_token_hash);
        $this->assertNotSame($token, $event->gate_share_token_encrypted);
        $event->enableGateShare();
        $this->assertSame($url, $event->gateShareUrl());
        $this->get($url)->assertOk();
        $this->getJson($url.'/statistics')->assertOk();
        $links = [];
        foreach ([bin2hex(random_bytes(32)), Event::newScannerToken()] as $officerToken) {
            $link = \App\Models\GateOfficerLink::create(['event_id' => $event->id, 'name' => 'Officer',
                'token' => $officerToken, 'token_hash' => hash('sha256', $officerToken)]);
            $links[] = [$link, $link->scannerUrl()];
            $this->get($link->scannerUrl())->assertOk();
            $this->getJson($link->scannerUrl().'/statistics')->assertOk();
        }
        $event->disableGateShare();
        $this->get($url)->assertNotFound();
        foreach ($links as [$link, $officerUrl]) {
            $this->get($officerUrl)->assertOk();
            $link->update(['revoked_at' => now()]);
            $this->get($officerUrl)->assertNotFound();
        }
    }

    public function test_authenticated_scanner_links_require_login_and_event_assignment(): void
    {
        $this->withoutVite();
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        $officer = User::factory()->create(['role' => User::ROLE_CHECK_IN_OFFICER]);
        $stranger = User::factory()->create(['role' => User::ROLE_CHECK_IN_OFFICER]);

        $event = Event::query()->create([
            'user_id' => $owner->id,
            'title' => 'Wedding gate',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ]);

        $otherEvent = Event::query()->create([
            'user_id' => $owner->id,
            'title' => 'Different wedding',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ]);

        $event->assignedUsers()->attach($officer->id, [
            'role' => User::ROLE_CHECK_IN_OFFICER,
            'is_active' => true,
        ]);

        $scanner = route('gate.check-in.show', $event);
        $namedScanner = route('gate.check-in.named', [
            'event' => $event->id,
            'slug' => 'wedding-gate',
        ]);
        $verify = route('gate.check-in.verify', $event);
        $confirm = route('gate.check-in.confirm', $event);

        $this->get($scanner)->assertRedirect();
        $this->get($namedScanner)->assertRedirect('/admin/login');
        $this->actingAs($stranger)->get($scanner)->assertForbidden();
        $this->actingAs($stranger)->get($namedScanner)->assertForbidden();
        $this->actingAs($stranger)->postJson($verify, ['search' => 'EXAMPLE'])->assertForbidden();
        $this->actingAs($stranger)->postJson($confirm, ['invitee_id' => 123, 'guest_count' => 1])->assertForbidden();

        $this->actingAs($officer)->get($scanner)->assertOk();
        $this->actingAs($officer)->get($namedScanner)->assertOk();
        $this->actingAs($officer)->get(route('gate.check-in.named', [
            'event' => $event->id,
            'slug' => 'older-wedding-title',
        ]))->assertRedirect($namedScanner);
        $this->actingAs($officer)->get(route('gate.check-in.show', $otherEvent))->assertForbidden();

        $event->assignedUsers()->updateExistingPivot($officer->id, ['is_active' => false]);
        $this->actingAs($officer)->get($scanner)->assertForbidden();
        $this->actingAs($officer)->get($namedScanner)->assertForbidden();
    }
    public function test_camera_requires_exact_qr_and_single_card_is_admitted_once(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        $event = Event::query()->create(['user_id' => $owner->id, 'title' => 'Single gate',
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE]);
        $type = CardType::query()->create(['event_id' => $event->id, 'name' => 'Single',
            'allowed_people' => 1, 'is_active' => true]);
        $invitee = Invitee::query()->create(['event_id' => $event->id, 'card_type_id' => $type->id,
            'name' => 'Single Guest', 'phone' => '255700000003', 'allowed_guests' => 1,
            'card_status' => Invitee::CARD_STATUS_ACTIVE]);
        $event->enableGateShare();
        $url = $event->gateShareUrl();
        $this->postJson($url.'/verify', ['source' => 'scanner', 'scanned_value' => 'Single Guest'])->assertNotFound();
        $this->postJson($url.'/verify', ['source' => 'manual', 'search' => 'Single Guest'])->assertOk();
        $this->assertSame(0, (int) $invitee->fresh()->checked_in_count);
        $this->postJson($url.'/verify', ['source' => 'scanner', 'scanned_value' => $invitee->qr_token])
            ->assertOk()->assertJsonPath('auto_checked_in', true)
            ->assertJsonPath('guest_totals.checked_in', 1)
            ->assertJsonPath('guest_totals.remaining', 0);
        $this->getJson($url.'/statistics')->assertOk()->assertJsonPath('guest_totals.checked_in', 1);
        $this->assertSame(1, (int) $invitee->fresh()->checked_in_count);
        $this->postJson($url.'/verify', ['source' => 'scanner', 'scanned_value' => $invitee->qr_token])
            ->assertOk()->assertJsonPath('status', 'warning');
        $this->assertSame(1, (int) $invitee->fresh()->checked_in_count);
    }
    public function test_generated_invitation_qr_urls_work_without_weakening_gate_validation(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        $event = Event::query()->create(['user_id' => $owner->id, 'title' => 'Existing cards',
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE]);
        $other = Event::query()->create(['user_id' => $owner->id, 'title' => 'Other event',
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE]);
        $single = CardType::query()->create(['event_id' => $event->id, 'name' => 'Single',
            'allowed_people' => 1, 'is_active' => true]);
        $double = CardType::query()->create(['event_id' => $event->id, 'name' => 'Double',
            'allowed_people' => 2, 'is_active' => true]);
        $otherType = CardType::query()->create(['event_id' => $other->id, 'name' => 'Single',
            'allowed_people' => 1, 'is_active' => true]);
        $make = fn ($ev, $type, $phone, $name, $count) => Invitee::query()->create([
            'event_id' => $ev->id, 'card_type_id' => $type->id, 'name' => $name,
            'phone' => $phone, 'allowed_guests' => $count, 'card_status' => Invitee::CARD_STATUS_ACTIVE,
        ]);
        $guest = $make($event, $single, '255700000021', 'Existing Single', 1);
        $pair = $make($event, $double, '255700000022', 'Existing Double', 2);
        $foreign = $make($other, $otherType, '255700000023', 'Other Guest', 1);
        $event->enableGateShare();
        $url = $event->gateShareUrl().'/verify';
        foreach ([$guest->name, $guest->serial_number, $guest->short_code,
            url('/unrelated/'.$guest->short_code), $foreign->getQrTargetUrl()] as $invalid) {
            $this->postJson($url, ['source' => 'scanner', 'scanned_value' => $invalid])->assertNotFound();
        }
        $this->assertSame(0, (int) $guest->fresh()->checked_in_count);
        $this->assertSame(0, (int) $foreign->fresh()->checked_in_count);

        $this->postJson($url, ['source' => 'scanner', 'scanned_value' => $pair->getQrTargetUrl()])
            ->assertOk()->assertJsonPath('title', 'Valid Card');
        $this->assertSame(0, (int) $pair->fresh()->checked_in_count);

        $result = app(\App\Services\CheckInService::class)->checkIn(
            invitee: $guest, guestsCount: 1, expectedEventId: $event->id,
            expectedCheckedInCount: 0, singleOnly: true, expectedShortCode: 'WRONG1',
        );
        $this->assertFalse($result['success']);
        $this->assertSame(0, (int) $guest->fresh()->checked_in_count);

        $payload = ['source' => 'scanner', 'scanned_value' => $guest->getQrTargetUrl()];
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('auto_checked_in', true);
        $this->postJson($url, $payload)->assertOk()->assertJsonPath('status', 'warning');
        $this->assertSame(1, (int) $guest->fresh()->checked_in_count);
    }

    public function test_gate_correction_reduces_admission_and_preserves_original_record(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        $event = Event::query()->create(['user_id' => $owner->id, 'title' => 'Correction gate',
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE]);
        $type = CardType::query()->create(['event_id' => $event->id, 'name' => 'Family',
            'allowed_people' => 5, 'is_active' => true]);
        $invitee = Invitee::query()->create(['event_id' => $event->id, 'card_type_id' => $type->id,
            'name' => 'Family Guest', 'phone' => '255700000004', 'allowed_guests' => 5,
            'card_status' => Invitee::CARD_STATUS_ACTIVE]);
        $event->enableGateShare();
        $url = $event->gateShareUrl();
        $this->withSession(['_token' => 'gate-correction-test-session']);
        $admission = $this->postJson($url.'/confirm', [
            'invitee_id' => $invitee->id, 'guest_count' => 5, 'expected_checked_in_count' => 0,
        ])->assertOk();
        $token = $admission->json('correction_token');
        $original = $admission->json('check_in_id');
        $this->assertNotEmpty($token);
        $this->postJson($url.'/correct', ['correction_token' => 'invalid', 'guest_count' => 3])->assertForbidden();
        $this->postJson($url.'/correct', ['correction_token' => $token, 'guest_count' => 3])
            ->assertOk()->assertJsonPath('guest_totals.checked_in', 3)->assertJsonPath('guest_totals.remaining', 2);
        $this->assertSame(3, (int) $invitee->fresh()->checked_in_count);
        $this->assertDatabaseHas('check_ins', ['id' => $original, 'status' => CheckIn::STATUS_CANCELLED, 'guests_checked_in' => 5]);
        $this->assertDatabaseHas('check_ins', ['invitee_id' => $invitee->id, 'status' => CheckIn::STATUS_SUCCESS, 'guests_checked_in' => 3]);
        $this->postJson($url.'/correct', ['correction_token' => $token, 'guest_count' => 2])->assertConflict();
        $next = $this->postJson($url.'/confirm', ['invitee_id' => $invitee->id, 'guest_count' => 1, 'expected_checked_in_count' => 3])->assertOk();
        $this->travel(31)->seconds();
        $this->postJson($url.'/correct', ['correction_token' => $next->json('correction_token'), 'guest_count' => 0])->assertForbidden();
        $this->assertSame(4, (int) $invitee->fresh()->checked_in_count);
    }
    public function test_admin_can_uncheck_after_expiry_without_deleting_scan_history(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN, 'is_active' => true]);
        $stranger = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN, 'is_active' => true]);
        $officer = User::factory()->create(['role' => User::ROLE_CHECK_IN_OFFICER, 'is_active' => true]);
        $event = Event::query()->create(['user_id' => $owner->id, 'title' => 'Admin reversal',
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE]);
        $type = CardType::query()->create(['event_id' => $event->id, 'name' => 'Family',
            'allowed_people' => 5, 'is_active' => true]);
        $invitee = Invitee::query()->create(['event_id' => $event->id, 'card_type_id' => $type->id,
            'name' => 'Reset Guest', 'phone' => '255700000009', 'allowed_guests' => 5,
            'rsvp_status' => 'attending', 'card_status' => Invitee::CARD_STATUS_ACTIVE]);
        $event->enableGateShare();
        $url = $event->gateShareUrl();
        $payload = ['invitee_id' => $invitee->id, 'guest_count' => 2, 'expected_checked_in_count' => 0,
            'request_id' => (string) \Illuminate\Support\Str::uuid()];
        $first = $this->postJson($url.'/confirm', $payload)->assertOk();
        $second = $this->postJson($url.'/confirm', ['invitee_id' => $invitee->id, 'guest_count' => 3,
            'expected_checked_in_count' => 2])->assertOk();
        $this->travel(31)->seconds();
        $service = app(\App\Services\CheckInService::class);
        $latest = (int) $second->json('check_in_id');
        foreach ([$stranger, $officer] as $unauthorized) {
            try {
                $service->uncheckInvitee($event->id, $invitee->id, $unauthorized, 5, $latest, 'Test');
                $this->fail('Unauthorized reversal succeeded.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                $this->assertSame(403, $exception->getStatusCode());
            }
        }
        $this->assertFalse($service->uncheckInvitee($event->id, $invitee->id, $owner, 2, (int) $first->json('check_in_id'), 'Stale')['success']);
        $result = $service->uncheckInvitee($event->id, $invitee->id, $owner, 5, $latest, 'Accidental admission');
        $this->assertTrue($result['success']);
        $this->assertDatabaseHas('invitees', ['id' => $invitee->id, 'checked_in_count' => 0,
            'check_in_status' => 'not_checked_in', 'checked_in_at' => null, 'rsvp_status' => 'attending']);
        $this->assertDatabaseHas('check_ins', ['id' => $first->json('check_in_id'), 'status' => CheckIn::STATUS_CANCELLED, 'guests_checked_in' => 2]);
        $this->assertDatabaseHas('check_ins', ['id' => $latest, 'status' => CheckIn::STATUS_CANCELLED, 'guests_checked_in' => 3]);
        $this->assertFalse($service->uncheckInvitee($event->id, $invitee->id, $owner, 5, $latest, 'Repeat')['success']);
        $this->getJson($url.'/statistics')->assertOk()->assertJsonPath('guest_totals.checked_in', 0);
        $this->postJson($url.'/confirm', $payload)->assertConflict();
        $this->postJson($url.'/confirm', array_replace($payload, ['request_id' => (string) \Illuminate\Support\Str::uuid()]))->assertOk();
        $this->assertSame(2, (int) $invitee->fresh()->checked_in_count);
    }

    public function test_admission_request_replay_does_not_admit_again_and_correction_prevents_reuse(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        $event = Event::query()->create(['user_id' => $owner->id, 'title' => 'Retry gate',
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE]);
        $type = CardType::query()->create(['event_id' => $event->id, 'name' => 'Family',
            'allowed_people' => 5, 'is_active' => true]);
        $invitee = Invitee::query()->create(['event_id' => $event->id, 'card_type_id' => $type->id,
            'name' => 'Retry Guest', 'phone' => '255700000005', 'allowed_guests' => 5,
            'card_status' => Invitee::CARD_STATUS_ACTIVE]);
        $event->enableGateShare();
        $url = $event->gateShareUrl();
        $this->withSession(['_token' => 'gate-retry-test-session']);
        $payload = ['invitee_id' => $invitee->id, 'guest_count' => 2,
            'expected_checked_in_count' => 0, 'request_id' => (string) \Illuminate\Support\Str::uuid()];
        $first = $this->postJson($url.'/confirm', $payload)->assertOk();
        $this->postJson($url.'/confirm', $payload)->assertOk()
            ->assertJsonPath('replayed', true)->assertJsonPath('check_in_id', $first->json('check_in_id'))
            ->assertJsonPath('guest_totals.checked_in', 2);
        $this->assertSame(2, (int) $invitee->fresh()->checked_in_count);
        $this->postJson($url.'/confirm', array_replace($payload, ['guest_count' => 3]))->assertConflict();
        $this->postJson($url.'/correct', ['correction_token' => $first->json('correction_token'), 'guest_count' => 1])->assertOk();
        $this->postJson($url.'/confirm', $payload)->assertConflict();
        $this->assertSame(1, (int) $invitee->fresh()->checked_in_count);
        $this->postJson($url.'/confirm', array_replace($payload, [
            'request_id' => (string) \Illuminate\Support\Str::uuid(), 'expected_checked_in_count' => 1,
        ]))->assertOk();
        $this->assertSame(3, (int) $invitee->fresh()->checked_in_count);
    }

    public function test_individual_gate_links_are_revocable_and_have_separate_scan_history(): void
    {
        $owner = User::factory()->create(['role' => User::ROLE_EVENT_ADMIN]);
        $event = Event::query()->create(['user_id' => $owner->id, 'title' => 'Officer gate',
            'event_type' => Event::TYPE_WEDDING, 'status' => Event::STATUS_ACTIVE]);
        $type = CardType::query()->create(['event_id' => $event->id, 'name' => 'Double',
            'allowed_people' => 2, 'is_active' => true]);
        $invitee = Invitee::query()->create(['event_id' => $event->id, 'card_type_id' => $type->id,
            'name' => 'Officer Guest', 'phone' => '255700000006', 'allowed_guests' => 2,
            'card_status' => Invitee::CARD_STATUS_ACTIVE]);
        $links = collect(['Officer One', 'Officer Two'])->map(function ($name) use ($event) {
            $token = bin2hex(random_bytes(32));
            return \App\Models\GateOfficerLink::create(['event_id' => $event->id, 'name' => $name,
                'gate_name' => 'Main Entrance', 'token' => $token, 'token_hash' => hash('sha256', $token)]);
        });
        [$first, $second] = $links->all();
        $url = $first->scannerUrl();
        $this->get($url)->assertOk()->assertSee('Officer One')->assertSee('Main Entrance');
        $this->getJson($url.'/statistics')->assertOk()->assertJsonPath('guest_totals.expected', 2);
        $this->withSession(['_token' => 'officer-link-test']);
        $admission = $this->postJson($url.'/confirm', ['invitee_id' => $invitee->id,
            'guest_count' => 1, 'expected_checked_in_count' => 0,
            'request_id' => (string) \Illuminate\Support\Str::uuid()])->assertOk();
        $this->assertDatabaseHas('check_ins', ['id' => $admission->json('check_in_id'), 'gate_officer_link_id' => $first->id]);
        $this->getJson($url.'/scans')->assertOk()->assertJsonPath('total', 1);
        $this->getJson($second->scannerUrl().'/scans')->assertOk()->assertJsonPath('total', 0);
        $this->postJson($second->scannerUrl().'/correct', ['correction_token' => $admission->json('correction_token'),
            'guest_count' => 0])->assertForbidden();
        // A second officer who verified the old count cannot accidentally admit
        // another guest with that stale selection. A fresh selection is allowed.
        $this->postJson($second->scannerUrl().'/confirm', [
            'invitee_id' => $invitee->id, 'guest_count' => 1, 'expected_checked_in_count' => 0,
            'request_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertStatus(409);
        $this->assertSame(1, (int) $invitee->fresh()->checked_in_count);
        $this->postJson($second->scannerUrl().'/confirm', [
            'invitee_id' => $invitee->id, 'guest_count' => 1, 'expected_checked_in_count' => 1,
            'request_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertOk()->assertJsonPath('guest_totals.remaining', 0);
        $this->getJson($second->scannerUrl().'/scans')->assertOk()->assertJsonPath('total', 1);
        $activity = app(\App\Services\GateOfficerActivityService::class)->forEvent($event->id)->keyBy('id');
        $this->assertSame(1, $activity[$first->id]['cards']);
        $this->assertSame(1, $activity[$first->id]['guests']);
        $this->assertSame(1, $activity[$second->id]['guests']);
        $record = CheckIn::query()->findOrFail($admission->json('check_in_id'));
        $this->assertSame('Officer One', $record->scannerAttribution());
        $export = new \App\Exports\EventCheckInsExport($event->id);
        $mapped = array_combine($export->headings(), $export->map($record));
        $this->assertSame('Officer One', $mapped['Scanned By']);
        $this->assertSame('Main Entrance', $mapped['Entrance']);

        $first->update(['revoked_at' => now()]);
        $this->get($url)->assertNotFound();
        $this->postJson($url.'/confirm', ['invitee_id' => $invitee->id, 'guest_count' => 1])->assertNotFound();
        $this->get($second->scannerUrl())->assertOk();
        $activity = app(\App\Services\GateOfficerActivityService::class)->forEvent($event->id)->keyBy('id');
        $this->assertTrue($activity[$first->id]['revoked']);
        $this->assertSame(1, $activity[$first->id]['guests']);
        $record->update(['status' => CheckIn::STATUS_CANCELLED]);
        $activity = app(\App\Services\GateOfficerActivityService::class)->forEvent($event->id)->keyBy('id');
        $this->assertSame(0, $activity[$first->id]['guests']);
        $this->assertSame(0, $activity[$first->id]['cards']);
        $this->assertSame(1, $activity[$second->id]['guests']);

    }

}
