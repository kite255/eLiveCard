<?php

namespace Tests\Feature;

use Tests\TestCase;

class InviteeActionsMenuStructureTest extends TestCase
{
    public function test_invitee_actions_are_grouped_with_dividers_and_mobile_scrolling(): void
    {
        $source = file_get_contents(app_path('Filament/Resources/EventResource/RelationManagers/InviteesRelationManager.php'));
        $start = strpos($source, '->actions([');
        $end = strpos($source, '->bulkActions([', $start);
        $menu = substr($source, $start, $end - $start);

        $this->assertSame(0, substr_count($menu, '->dropdown(false)'));
        $this->assertSame(2, substr_count($menu, 'Tables\\Actions\\DeferredInviteeActionGroup::make(['));
        $this->assertStringContainsString("->label('Manage invitee')", $menu);
        $this->assertStringContainsString("->label('More invitee actions')", $menu);
        $this->assertStringContainsString('MaxWidth::Medium', $menu);
        $this->assertStringContainsString("->dropdownMaxHeight('min(70dvh, 32rem)')", $menu);
        $this->assertStringContainsString("->label('Delivery Status')", $source);
        // Shared-number export now lives inside the review modal rather than the crowded toolbar.
        $this->assertStringContainsString("Action::make('shared_phone_numbers')", $source);
        $this->assertStringContainsString("Action::make('download_shared_phone_csv')", $source);
        $this->assertStringContainsString("->label('Download CSV')", $source);
        $this->assertStringNotContainsString("Action::make('export_shared_phone_numbers')", $source);
        $this->assertStringContainsString("shared_phone_minimum", $source);
        $this->assertStringContainsString("shared_phone_sort", $source);
        $this->assertStringContainsString("Action::make('audit_missing_invitation_sms_logs')", $source);

        $mainStart = strpos($menu, "Tables\\Actions\\DeferredInviteeActionGroup::make([");
        $advancedStart = strpos($menu, "Tables\\Actions\\DeferredInviteeActionGroup::make([", $mainStart + 1);
        $this->assertNotFalse($advancedStart);
        $primary = substr($menu, $mainStart, $advancedStart - $mainStart);
        $advanced = substr($menu, $advancedStart);

        // The everyday menu contains seven clearly named actions.
        foreach ([
            'edit_invitee',
            'open_invitee_page',
            'send_whatsapp_invitation',
            'send_sms_invitation',
            'refresh_sms_delivery',
            'update_rsvp',
            'cancel_invitee',
        ] as $name) {
            $this->assertStringContainsString("Action::make('{$name}')", $primary);
            $this->assertStringNotContainsString("Action::make('{$name}')", $advanced);
        }

        foreach ([
            'generate_card',
            'view_generated_card',
            'retry_failed_card',
            'show_private_link',
            'mark_attending',
            'mark_not_attending',
            'reset_rsvp',
            'delete_invitee',
        ] as $name) {
            $this->assertStringContainsString("Action::make('{$name}')", $advanced);
            $this->assertStringNotContainsString("Action::make('{$name}')", $primary);
        }

        foreach (['CARDS & DETAILS', 'ADVANCED RSVP', 'DELETE'] as $heading) {
            $this->assertStringContainsString("->label('{$heading}')", $advanced);
        }
        $this->assertStringContainsString("resendInvitationAction('sms')", $primary);
        $this->assertStringContainsString("resendInvitationAction('whatsapp')", $primary);
        $this->assertStringNotContainsString("resendInvitationAction('sms')", $advanced);
        $this->assertStringNotContainsString("resendInvitationAction('whatsapp')", $advanced);
        $this->assertSame(1, substr_count($primary, "Action::make('update_rsvp')"));
        $this->assertStringContainsString("hasCurrentInvitationSubmission", $source);
        $this->assertStringContainsString("->label('Update RSVP')", $primary);
        $this->assertStringContainsString("'rsvp_confirmed_at' => ", $primary);

        $this->assertStringContainsString('ViewAction::make()', $menu);
        $this->assertStringNotContainsString("Action::make('send_card_link')", $menu);
        $this->assertStringContainsString("->canDeleteInviteesForOwner()", $menu);
        $this->assertStringContainsString("->requiresConfirmation()", $menu);
    }
}
