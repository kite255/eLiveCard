<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\Invitee;
use App\Models\InviteeUpload;
use App\Support\PrivateInvitationAccess;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PrivateInvitationAccessRegressionTest extends TestCase
{
    public function test_active_used_and_legacy_cards_remain_accessible(): void
    {
        foreach ([Invitee::CARD_STATUS_ACTIVE, Invitee::CARD_STATUS_USED, null, '', 'sent', 'generated'] as $status) {
            $invitee = new Invitee();
            $invitee->forceFill(['card_status' => $status]);
            $invitee->setRelation('event', (new Event())->forceFill(['status' => 'active']));

            $this->assertTrue(PrivateInvitationAccess::allows($invitee));
        }
    }

    public function test_inactive_cards_and_cancelled_or_missing_events_are_denied(): void
    {
        foreach (['pending', 'revoked', 'blocked', 'disabled'] as $status) {
            $invitee = (new Invitee())->forceFill(['card_status' => $status]);
            $invitee->setRelation('event', (new Event())->forceFill(['status' => 'active']));
            $this->assertFalse(PrivateInvitationAccess::allows($invitee));
        }

        $invitee = (new Invitee())->forceFill(['card_status' => Invitee::CARD_STATUS_ACTIVE]);
        $invitee->setRelation('event', (new Event())->forceFill(['status' => 'cancelled']));
        $this->assertFalse(PrivateInvitationAccess::allows($invitee));
        $invitee->setRelation('event', null);
        $this->assertFalse(PrivateInvitationAccess::allows($invitee));
    }

    public function test_private_and_legacy_media_use_the_correct_storage_disk(): void
    {
        Storage::fake('local');
        Storage::fake('public');

        $private = new InviteeUpload(['file_path' => 'invitee-media/events/1/photo.jpg']);
        $legacy = new InviteeUpload(['file_path' => 'events/1/invitee-uploads/photo.jpg']);
        Storage::disk('local')->put($private->file_path, 'private');
        Storage::disk('public')->put($legacy->file_path, 'legacy');

        $this->assertSame('local', $private->storageDisk());
        $this->assertSame('public', $legacy->storageDisk());
        $this->assertTrue($private->hasStoredFile());
        $this->assertTrue($legacy->hasStoredFile());
        $this->assertNull($private->file_url);
        $this->assertTrue($private->deleteStoredFile());
        Storage::disk('local')->assertMissing($private->file_path);
        Storage::disk('public')->assertExists($legacy->file_path);
    }
}
