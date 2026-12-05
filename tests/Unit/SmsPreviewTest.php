<?php

namespace Tests\Unit;

use App\Support\SmsPreview;
use App\Support\EliveMessagePlaceholders;
use PHPUnit\Framework\TestCase;

class SmsPreviewTest extends TestCase
{
    public function test_gsm_and_unicode_segment_boundaries(): void
    {
        $this->assertSame(1, SmsPreview::measure(str_repeat('a', 160))['segments']);
        $this->assertSame(2, SmsPreview::measure(str_repeat('a', 161))['segments']);
        $this->assertSame(160, SmsPreview::measure(str_repeat('^', 80))['units']);
        $this->assertSame(2, SmsPreview::measure(str_repeat('^', 81))['segments']);
        $this->assertSame(1, SmsPreview::measure(str_repeat('漢', 70))['segments']);
        $this->assertSame(2, SmsPreview::measure(str_repeat('漢', 71))['segments']);
        $this->assertSame(2, SmsPreview::measure('😀')['units']);
        $this->assertSame(0, SmsPreview::measure('')['segments']);
    }

    public function test_long_and_legacy_placeholders_are_preserved(): void
    {
        $this->assertSame('#VENUE_ADDRESS# #VENUE# #NAME#', EliveMessagePlaceholders::normalizeLegacyPlaceholders('#VENUE_ADDRESS# #VENUE {{name}}'));
    }
}
