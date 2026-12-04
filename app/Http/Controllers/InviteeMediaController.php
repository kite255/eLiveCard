<?php

namespace App\Http\Controllers;

use App\Models\Invitee;
use App\Models\InviteeUpload;
use App\Support\PrivateInvitationAccess;
use Illuminate\Support\Facades\Storage;

class InviteeMediaController extends Controller
{
    public function guest(string $shortCode, InviteeUpload $photo)
    {
        $invitee = Invitee::query()->with('event')->where('short_code', $shortCode)->firstOrFail();

        abort_unless(PrivateInvitationAccess::allows($invitee), 403);
        abort_unless($invitee->event->shouldShowPhotoUpload(), 403);
        abort_unless($photo->isPhoto() && (int) $photo->event_id === (int) $invitee->event_id, 404);
        abort_unless($photo->isApproved() || (int) $photo->invitee_id === (int) $invitee->id, 404);

        return $this->servePhoto($photo);
    }

    public function organizer(InviteeUpload $photo)
    {
        $user = auth()->user();
        $event = $photo->event;
        abort_unless($user && $event && (
            $user->isSuperAdmin()
            || ($user->isEventAdmin() && (int) $event->user_id === (int) $user->id)
            || ($user->canManageInvitees() && $user->canAccessEvent($event))
        ), 403);

        return $this->servePhoto($photo);
    }

    private function servePhoto(InviteeUpload $photo)
    {
        abort_unless($photo->isPhoto() && $photo->hasStoredFile(), 404);

        // Existing uploads remain readable until the storage migration is validated.
        $disk = Storage::disk('public');
        $mime = $disk->mimeType($photo->file_path);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $disk->response($photo->file_path, null, [
            'Content-Type' => $mime,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
    }
}
