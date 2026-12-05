<?php

namespace Tests\Unit;

use App\Support\SmsSwahiliSpelling;
use PHPUnit\Framework\TestCase;

class SmsSwahiliSpellingTest extends TestCase
{
    public function test_corrects_standalone_word_without_changing_links_or_correct_spelling(): void
    {
        $input = 'Maalum, maalum! MAALUM. maalumu #MAALUM# https://example.com/maalum maalum@example.com';
        $expected = 'Maalumu, maalumu! MAALUMU. maalumu #MAALUM# https://example.com/maalum maalum@example.com';
        $this->assertSame($expected, SmsSwahiliSpelling::normalize($input));
        $this->assertSame($expected, SmsSwahiliSpelling::normalize($expected));
    }
}
