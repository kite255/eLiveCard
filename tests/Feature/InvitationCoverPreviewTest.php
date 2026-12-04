<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Support\InvitationCoverPreview;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvitationCoverPreviewTest extends TestCase
{
    public function test_preview_uses_original_gradient_by_default(): void
    {
        $preview = InvitationCoverPreview::appearance([]);
        $this->assertTrue($preview['showCover']);
        $this->assertTrue($preview['showGradient']);
        $this->assertSame('linear-gradient(180deg, rgba(15, 23, 42, 0.1) 0%, rgba(15, 23, 42, 0.56) 40%, rgba(12, 23, 44, 0.94) 100%)', $preview['gradient']);
    }

    public function test_unsaved_colour_and_opacity_match_public_page_normalization(): void
    {
        $preview = InvitationCoverPreview::appearance([
            'cover_gradient_color' => '#FF0000',
            'cover_gradient_opacity' => 40,
            'show_cover_gradient' => false,
        ]);
        $this->assertFalse($preview['showGradient']);
        $this->assertTrue($preview['lowOpacity']);
        $this->assertStringContainsString('rgba(112, 0, 0, 0.4) 100%', $preview['gradient']);
        $this->assertFalse(InvitationCoverPreview::appearance(['show_cover_image' => false])['showCover']);
    }

    public function test_preview_resolves_only_current_event_stored_cover(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('events/cover-images/own.jpg', 'test');
        Storage::disk('public')->put('events/cover-images/other.jpg', 'test');
        $event = new Event(['cover_image' => 'events/cover-images/own.jpg']);

        $this->assertSame($event->cover_image_url, InvitationCoverPreview::imageUrl(['upload' => $event->cover_image], $event));
        $this->assertNull(InvitationCoverPreview::imageUrl('events/cover-images/other.jpg', $event));
        $this->assertNull(InvitationCoverPreview::imageUrl([], $event));
        $this->assertNull(InvitationCoverPreview::imageUrl($event->cover_image, null));
    }

    public function test_completed_event_preview_excludes_time(): void
    {
        $this->assertSame('04 December 2026', InvitationCoverPreview::dateLabel('2026-12-04', '16:00', true));
        $this->assertSame('04 December 2026 · 04:00 PM', InvitationCoverPreview::dateLabel('2026-12-04', '16:00', false));
    }
}
