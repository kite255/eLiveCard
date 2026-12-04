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
}
