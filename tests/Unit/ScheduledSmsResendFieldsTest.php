<?php

namespace Tests\Unit;

use App\Filament\Support\ScheduledSmsResendFields as Fields;
use PHPUnit\Framework\TestCase;

class ScheduledSmsResendFieldsTest extends TestCase
{
    public function test_submit_label_matches_operation_and_timing(): void
    {
        foreach ([
            ['normal', 'now', 'Send SMS'],
            ['resend', 'now', 'Resend SMS'],
            ['normal', 'later', 'Schedule SMS'],
            ['resend', 'later', 'Schedule Resend'],
        ] as [$mode, $timing, $expected]) {
            $this->assertSame($expected, Fields::submitLabel([
                'purpose' => 'thank_you', 'send_mode' => $mode, 'timing' => $timing,
            ]));
        }
    }

    public function test_optional_reason_is_auditable_without_extra_checkbox(): void
    {
        $this->assertNull(Fields::reason(['send_mode' => 'normal']));
        $this->assertSame('Manual SMS resend confirmed by administrator.', Fields::reason(['send_mode' => 'resend']));
        $this->assertSame('Update', Fields::reason(['send_mode' => 'resend', 'resend_reason' => ' Update ']));
        $this->assertTrue(Fields::confirmed(['send_mode' => 'resend']));
        $this->assertFalse(Fields::confirmed(['send_mode' => 'normal']));
    }
}
