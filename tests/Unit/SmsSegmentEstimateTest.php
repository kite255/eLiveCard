<?php

namespace Tests\Unit;

use App\Support\SmsSegmentEstimate;
use PHPUnit\Framework\TestCase;

class SmsSegmentEstimateTest extends TestCase
{
    public function test_gsm_boundaries(): void
    {
        foreach ([0 => 0, 1 => 1, 160 => 1, 161 => 2, 306 => 2, 307 => 3] as $length => $expected) {
            $this->assertSame($expected, SmsSegmentEstimate::count(str_repeat('A', $length)));
        }
    }

    public function test_extension_characters_consume_two_septets(): void
    {
        $this->assertSame(1, SmsSegmentEstimate::count(str_repeat('€', 80)));
        $this->assertSame(2, SmsSegmentEstimate::count(str_repeat('€', 81)));
        $this->assertSame(2, SmsSegmentEstimate::count(str_repeat('^', 80).'A'));
    }

    public function test_unicode_and_surrogate_pair_boundaries(): void
    {
        $this->assertSame(1, SmsSegmentEstimate::count(str_repeat('漢', 70)));
        $this->assertSame(2, SmsSegmentEstimate::count(str_repeat('漢', 71)));
        $this->assertSame(2, SmsSegmentEstimate::count(str_repeat('漢', 134)));
        $this->assertSame(3, SmsSegmentEstimate::count(str_repeat('漢', 135)));
        $this->assertSame(1, SmsSegmentEstimate::count(str_repeat('😀', 35)));
        $this->assertSame(2, SmsSegmentEstimate::count(str_repeat('😀', 36)));
    }
}
