<?php

namespace Tests\Feature;

use App\Models\Event;
use Tests\TestCase;

class InvitationGradientSettingsTest extends TestCase
{
    public function test_existing_events_retain_original_gradient(): void
    {
        $event = new Event();

        $this->assertTrue($event->shouldShowCoverGradient());
        $this->assertSame('#0C172C', $event->effectiveCoverGradientColor());
    }

    public function test_gradient_can_be_disabled_independently_of_cover(): void
    {
        $event = new Event([
            'show_cover_image' => true,
            'show_cover_gradient' => false,
            'cover_gradient_color' => '#59182D',
        ]);

        $this->assertTrue($event->shouldShowCoverImage());
        $this->assertFalse($event->shouldShowCoverGradient());
        $this->assertSame('#59182D', $event->effectiveCoverGradientColor());
    }

    public function test_custom_colours_are_normalized_and_bright_colours_darkened(): void
    {
        $this->assertSame('#59182D', Event::normalizeCoverGradientColor('#59182d'));
        $this->assertSame('#707070', Event::normalizeCoverGradientColor('#FFFFFF'));
        $this->assertSame('#700000', Event::normalizeCoverGradientColor('#FF0000'));
    }

    public function test_invalid_colours_fall_back_to_safe_default(): void
    {
        foreach ([null, '', '#fff', 'red', '#123456; color:red', ['#123456']] as $value) {
            $this->assertSame(Event::DEFAULT_COVER_GRADIENT_COLOR, Event::normalizeCoverGradientColor($value));
        }
    }
    public function test_default_opacity_preserves_original_gradient_stops(): void
    {
        $event = new Event();
        $this->assertSame(94, $event->effectiveCoverGradientOpacity());
        $this->assertSame([0.10, 0.56, 0.94], $event->coverGradientAlphaStops());
    }

    public function test_custom_opacity_scales_only_gradient_stops(): void
    {
        $event = new Event(['cover_gradient_opacity' => 77]);
        $this->assertSame(77, $event->effectiveCoverGradientOpacity());
        $this->assertSame([0.0819, 0.4587, 0.77], $event->coverGradientAlphaStops());
    }

    public function test_opacity_is_bounded_at_render_time(): void
    {
        $this->assertSame(40, (new Event(['cover_gradient_opacity' => 0]))->effectiveCoverGradientOpacity());
        $this->assertSame(100, (new Event(['cover_gradient_opacity' => 150]))->effectiveCoverGradientOpacity());
    }
}
