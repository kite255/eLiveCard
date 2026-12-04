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
}
