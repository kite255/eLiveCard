<?php

namespace Tests\Feature;

use Tests\TestCase;

class TargetedWhatsAppResendActionTest extends TestCase
{
    public function test_resend_uses_compact_confirmation_with_optional_audited_reason(): void
    {
        $source = file_get_contents(app_path('Filament/Resources/EventResource/RelationManagers/InviteesRelationManager.php'));
        $start = strpos($source, "Action::make('force_resend_whatsapp_invitation')");
        $end = strpos($source, "return Tables\\Actions\\Action::make('force_resend_'.\$channel", $start);
        $this->assertNotFalse($start);
        $this->assertNotFalse($end);
        $action = substr($source, $start, $end - $start);
        $this->assertStringContainsString("Select::make('resend_reason')", $action);
        $this->assertStringContainsString("Textarea::make('resend_other_reason')", $action);
        $this->assertStringNotContainsString("Checkbox::make('confirm_duplicate')", $action);
        $this->assertStringContainsString('->requiresConfirmation()', $action);
        $this->assertStringContainsString('->minLength(10)', $action);
        $this->assertStringContainsString('->maxLength(500)', $action);
        $this->assertStringContainsString('Manual WhatsApp resend confirmed by administrator.', $action);
        $this->assertStringContainsString("->modalSubmitActionLabel('Resend WhatsApp')", $action);
        $this->assertStringContainsString('filament.components.whatsapp-resend-summary', $action);
        $this->assertStringContainsString('displayWhatsAppStatus($record)', $action);
    }

    public function test_existing_resend_service_checks_in_flight_and_audits_reason(): void
    {
        $source = file_get_contents(app_path('Services/InviteeInvitationService.php'));
        $this->assertStringContainsString('$delivery->inFlightExpression()', $source);
        $this->assertStringContainsString('lockForUpdate()', $source);
        $delivery = file_get_contents(app_path('Services/InvitationWhatsAppDeliveryStatusService.php'));
        $this->assertStringContainsString("wt.status IN ('pending', 'queued', 'sending', 'processing', 'unverified')", $delivery);
        $this->assertStringContainsString('recordResend($invitee, $channel, $resendReason)', $source);
    }
}
