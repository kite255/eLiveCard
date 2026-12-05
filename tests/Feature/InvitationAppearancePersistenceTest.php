<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Support\InvitationCoverPreview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvitationAppearancePersistenceTest extends TestCase
{
    use RefreshDatabase;

    private function makeEvent(array $settings = []): Event
    {
        return Event::query()->create(array_merge([
            'user_id' => User::factory()->create()->id,
            'title' => 'Appearance persistence test',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ], $settings))->fresh();
    }

    public function test_hero_layout_and_alignment_persist_with_safe_defaults(): void
    {
        $event = $this->makeEvent();
        $this->assertSame('modern', $event->effectiveHeroLayout());
        $this->assertSame('center', $event->effectiveHeroTextAlignment());
        $event->update(['hero_layout' => 'classic', 'hero_text_alignment' => 'auto']);
        $this->assertSame('left', $event->fresh()->effectiveHeroTextAlignment());
        $event->update(['hero_text_alignment' => 'right']);
        $event->update(['title' => 'Changed title']);
        $this->assertSame('classic', $event->fresh()->effectiveHeroLayout());
        $this->assertSame('right', $event->fresh()->effectiveHeroTextAlignment());
        $event->update(['hero_layout' => null, 'hero_text_alignment' => 'invalid']);
        $this->assertSame('modern', $event->fresh()->hero_layout);
        $this->assertSame('auto', $event->fresh()->hero_text_alignment);
    }

    public function test_optional_invitation_titles_preserve_original_event_name(): void
    {
        $event = $this->makeEvent(['title' => 'Original name']);
        $this->assertSame('Original name', $event->invitationTitle('en'));
        $event->update(['invitation_title_en' => 'English title', 'invitation_title_sw' => 'Jina la tukio']);
        $event->refresh();
        $this->assertSame('English title', $event->invitationTitle('en'));
        $this->assertSame('Jina la tukio', $event->invitationTitle('sw'));
        $this->assertSame('Original name', $event->title);
        $event->update(['invitation_title_sw' => ' ']);
        $this->assertSame('Original name', $event->fresh()->invitationTitle('sw'));
    }

    public function test_cleared_toggles_save_false_without_violating_database_constraints(): void
    {
        $event = $this->makeEvent();

        $event->update([
            'show_hero_message' => null,
            'show_cover_gradient' => null,
            'cover_image_position' => 'bottom',
        ]);

        $event->refresh();
        $this->assertFalse($event->show_hero_message);
        $this->assertFalse($event->show_cover_gradient);
        $this->assertSame('bottom', $event->cover_image_position);

        $event->update(['show_hero_message' => true, 'show_cover_gradient' => true]);
        $this->assertTrue($event->fresh()->show_hero_message);
        $this->assertTrue($event->fresh()->show_cover_gradient);
    }

    public function test_missing_settings_preserve_database_defaults_and_partial_updates(): void
    {
        $event = $this->makeEvent();
        $this->assertTrue($event->show_hero_message);
        $this->assertTrue($event->show_cover_gradient);
        $this->assertSame('center', $event->cover_image_position);
        $event->update(['show_hero_message' => false, 'cover_image_position' => 'top', 'cover_gradient_opacity' => 77]);
        $event->update(['title' => 'Updated title']);
        $event->refresh();
        $this->assertFalse($event->show_hero_message);
        $this->assertSame('top', $event->cover_image_position);
        $this->assertSame(77, $event->cover_gradient_opacity);
    }

    public function test_null_position_and_opacity_fall_back_to_valid_defaults(): void
    {
        $event = $this->makeEvent(['cover_image_position' => null, 'cover_gradient_opacity' => null]);
        $this->assertSame('center', $event->cover_image_position);
        $this->assertSame(94, $event->cover_gradient_opacity);
    }

    public function test_preview_matches_explicitly_cleared_toggles(): void
    {
        $preview = InvitationCoverPreview::appearance(['show_hero_message' => null, 'show_cover_gradient' => null]);
        $this->assertFalse($preview['showHeroMessage']);
        $this->assertFalse($preview['showGradient']);
        $this->assertTrue(InvitationCoverPreview::appearance([])['showHeroMessage']);
    }

    public function test_original_aspect_ratio_persists_without_resetting_alignment(): void
    {
        $event = $this->makeEvent(['cover_image_horizontal_position' => 'right', 'cover_image_position' => 'top']);
        $event->update(['cover_image_fit' => 'original']);
        $event->update(['title' => 'Updated title']);
        $this->assertSame('original', $event->fresh()->effectiveCoverImageFit());
        $this->assertSame('right top', $event->fresh()->effectiveCoverImageObjectPosition());
        $event->update(['cover_image_fit' => 'cover']);
        $this->assertSame('right top', $event->fresh()->effectiveCoverImageObjectPosition());
    }

    public function test_cover_framing_persists_and_preserves_existing_vertical_position(): void
    {
        $event = $this->makeEvent(['cover_image_position' => 'top']);
        $this->assertSame('center top', $event->effectiveCoverImageObjectPosition());
        $this->assertSame('cover', $event->effectiveCoverImageFit());

        $event->update(['cover_image_horizontal_position' => 'right', 'cover_image_fit' => 'contain']);
        $event->update(['title' => 'New title']);
        $event->refresh();
        $this->assertSame('right top', $event->effectiveCoverImageObjectPosition());
        $this->assertSame('contain', $event->cover_image_fit);

        $event->update(['cover_image_horizontal_position' => null, 'cover_image_fit' => null]);
        $this->assertSame('center', $event->fresh()->cover_image_horizontal_position);
        $this->assertSame('cover', $event->fresh()->cover_image_fit);
    }
}
