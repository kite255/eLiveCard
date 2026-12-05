<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Support\InvitationCoverPreview;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class InvitationCoverPreviewTest extends TestCase
{
    public function test_preview_resolves_hero_layout_and_alignment(): void
    {
        foreach (['modern' => 'center', 'classic' => 'left', 'minimal' => 'center'] as $layout => $alignment) {
            $preview = InvitationCoverPreview::appearance(['hero_layout' => $layout]);
            $this->assertSame($layout, $preview['heroLayout']);
            $this->assertSame($alignment, $preview['heroAlignment']);
        }
        $preview = InvitationCoverPreview::appearance(['hero_layout' => 'invalid', 'hero_text_alignment' => 'right; color:red']);
        $this->assertSame('modern', $preview['heroLayout']);
        $this->assertSame('center', $preview['heroAlignment']);
    }

    public function test_classic_gradient_is_soft_and_respects_configured_opacity_and_color(): void
    {
        $default = InvitationCoverPreview::appearance(['hero_layout' => 'classic']);
        $this->assertStringContainsString('rgba(12, 23, 44, 0.827) 100%', $default['classicPhotoGradient']);
        $custom = InvitationCoverPreview::appearance(['hero_layout' => 'classic', 'cover_gradient_color' => '#FF0000', 'cover_gradient_opacity' => 40]);
        $this->assertStringContainsString('rgba(112, 0, 0, 0.352) 100%', $custom['classicPhotoGradient']);
        $this->assertNotSame($default['classicPhotoGradient'], $custom['classicPhotoGradient']);
        $this->assertFalse(InvitationCoverPreview::appearance(['show_cover_gradient' => false])['showGradient']);
    }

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
    public function test_completed_preview_excludes_rsvp_and_countdown(): void
    {
        $page = InvitationCoverPreview::pageSections([
            'status' => Event::STATUS_COMPLETED,
            'event_date' => now()->addDay()->toDateString(),
            'start_time' => '16:00',
        ]);

        $this->assertTrue($page['completed']);
        $this->assertArrayNotHasKey('rsvp', $page['sections']);
        $this->assertNull($page['countdown']);
        $this->assertArrayHasKey('gallery', $page['sections']);
    }

    public function test_preview_sections_follow_unsaved_visibility_settings(): void
    {
        $page = InvitationCoverPreview::pageSections([
            'status' => Event::STATUS_ACTIVE,
            'show_wishes' => false,
            'show_photo_upload' => false,
            'show_love_story' => true,
            'love_story_en' => 'Sample story',
            'show_program' => true,
            'program' => "Arrival\nDinner",
            'show_organizer_contact' => false,
        ]);

        $this->assertSame(['rsvp', 'story', 'program'], array_keys($page['sections']));
        $this->assertSame(['Arrival', 'Dinner'], $page['programItems']);
    }
    public function test_mobile_appearance_defaults_and_unsaved_preferences(): void
    {
        $defaults = InvitationCoverPreview::appearance([]);
        $this->assertTrue($defaults['showHeroMessage']);
        $this->assertSame('center', $defaults['coverPosition']);

        $custom = InvitationCoverPreview::appearance([
            'show_hero_message' => false,
            'cover_image_position' => 'top',
        ]);
        $this->assertFalse($custom['showHeroMessage']);
        $this->assertSame('top', $custom['coverPosition']);
        $this->assertSame('center', InvitationCoverPreview::appearance(['cover_image_position' => 'invalid'])['coverPosition']);
    }

    public function test_guest_display_name_preserves_mixed_case_and_normalizes_uppercase(): void
    {
        $this->assertSame('Sample Guest', InvitationCoverPreview::guestDisplayName('SAMPLE GUEST'));
        $this->assertSame('Mary McDonald', InvitationCoverPreview::guestDisplayName('Mary McDonald'));
        $this->assertSame('Jane', InvitationCoverPreview::guestDisplayName('jane'));
    }

    public function test_preview_supports_all_nine_cover_alignments_and_both_fit_modes(): void
    {
        foreach (['left', 'center', 'right'] as $horizontal) {
            foreach (['top', 'center', 'bottom'] as $vertical) {
                foreach (['cover', 'contain'] as $fit) {
                    $state = [
                        'cover_image_horizontal_position' => $horizontal,
                        'cover_image_position' => $vertical,
                        'cover_image_fit' => $fit,
                    ];
                    $preview = InvitationCoverPreview::appearance($state);
                    $this->assertSame($horizontal.' '.$vertical, $preview['coverObjectPosition']);
                    $this->assertSame($fit, $preview['coverFit']);
                }
            }
        }
    }

    public function test_preview_accepts_original_aspect_ratio(): void
    {
        $preview = InvitationCoverPreview::appearance(['cover_image_fit' => 'original']);
        $this->assertSame('original', $preview['coverFit']);
        $this->assertSame('cover', InvitationCoverPreview::appearance([])['coverFit']);
    }

    public function test_heading_parts_preserve_event_names_and_only_split_explicit_prefixes(): void
    {
        $this->assertSame(['The Wedding of', 'A and B'], InvitationCoverPreview::headingParts('The Wedding of A and B'));
        $this->assertSame(['Harusi ya', 'A na B'], InvitationCoverPreview::headingParts('Harusi ya A na B'));
        $this->assertSame(['', 'Graduation Celebration'], InvitationCoverPreview::headingParts('Graduation Celebration'));
    }

    public function test_invalid_framing_values_cannot_inject_css(): void
    {
        $preview = InvitationCoverPreview::appearance([
            'cover_image_horizontal_position' => 'right; color:red',
            'cover_image_position' => 'invalid',
            'cover_image_fit' => 'fill; color:red',
        ]);

        $this->assertSame('center center', $preview['coverObjectPosition']);
        $this->assertSame('cover', $preview['coverFit']);
    }
}
