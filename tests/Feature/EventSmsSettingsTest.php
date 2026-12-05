<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Support\DefaultSmsTemplates;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventSmsSettingsTest extends TestCase
{
    use RefreshDatabase;

    private function event(array $attributes = []): Event
    {
        return Event::query()->create(array_merge([
            'user_id' => User::factory()->create()->id,
            'title' => 'SMS Settings Test',
            'event_type' => Event::TYPE_WEDDING,
            'status' => Event::STATUS_ACTIVE,
        ], $attributes));
    }

    public function test_six_defaults_and_custom_override_follow_current_global_on_reset(): void
    {
        $event = $this->event();
        foreach (DefaultSmsTemplates::ORIGINALS as $type => $body) {
            $this->assertNotEmpty(DefaultSmsTemplates::resolve($type, $event->id));
        }

        $global = MessageTemplate::query()->create([
            'channel' => 'sms', 'type' => 'welcome_checkin', 'name' => 'Global welcome',
            'status' => 'active', 'content' => 'Global #NAME#',
        ]);
        $event->update(['sms_template_overrides' => ['welcome_checkin' => 'Custom #NAME#']]);
        $this->assertSame('Custom #NAME#', DefaultSmsTemplates::resolve('welcome_checkin', $event->id));
        $event->update(['sms_template_overrides' => ['welcome_checkin' => DefaultSmsTemplates::INHERIT]]);
        $this->assertSame('Global #NAME#', DefaultSmsTemplates::resolve('welcome_checkin', $event->id));
        $global->update(['content' => 'Updated #NAME#']);
        $this->assertSame('Updated #NAME#', DefaultSmsTemplates::resolve('welcome_checkin', $event->id));
    }

    public function test_master_switch_and_type_switches_are_independent(): void
    {
        $event = $this->event([
            'sms_enabled' => true, 'invitation_sms_enabled' => true,
            'welcome_sms_enabled' => true, 'thank_you_sms_enabled' => true,
            'auto_sms_reminders_enabled' => true, 'auto_one_day_reminder_enabled' => true,
        ]);
        $this->assertTrue($event->hasWelcomeSmsEnabled());
        $this->assertTrue($event->canAutoSendOneDayReminder());
        $event->update(['welcome_sms_enabled' => false]);
        $this->assertFalse($event->hasWelcomeSmsEnabled());
        $this->assertTrue($event->allowsSms('invitation_card'));
        $event->update(['sms_enabled' => false]);
        $this->assertFalse($event->allowsSms('invitation_card'));
        $this->assertFalse($event->allowsSms('thank_you'));
        $this->assertFalse($event->canAutoSendOneDayReminder());
    }

    public function test_reminder_time_change_is_reflected_in_due_check(): void
    {
        $event = $this->event([
            'sms_enabled' => true, 'auto_sms_reminders_enabled' => true,
            'auto_one_day_reminder_enabled' => true, 'one_day_reminder_time' => '10:00',
        ]);
        $this->assertTrue($event->isOneDayReminderDue('10:00'));
        $event->update(['one_day_reminder_time' => '11:30']);
        $this->assertFalse($event->isOneDayReminderDue('10:00'));
        $this->assertTrue($event->isOneDayReminderDue('11:30'));
    }

    public function test_inherit_all_overrides_preserve_legacy_records_and_use_current_defaults(): void
    {
        $event = $this->event(['welcome_sms_message' => 'Old welcome']);
        $legacy = MessageTemplate::query()->create([
            'event_id' => $event->id, 'channel' => 'sms', 'type' => 'rsvp_pending_reminder',
            'name' => 'Legacy RSVP', 'status' => 'active', 'content' => 'Old RSVP',
        ]);
        $this->assertSame('System default', DefaultSmsTemplates::source($event, 'rsvp_pending_reminder'));
        $this->assertSame(DefaultSmsTemplates::global('rsvp_pending_reminder'), DefaultSmsTemplates::resolve('rsvp_pending_reminder', $event->id));
        $this->assertSame(DefaultSmsTemplates::global('welcome_checkin'), $event->effective_welcome_sms_message);
        $event->update(['sms_template_overrides' => DefaultSmsTemplates::inheritedOverrides()]);
        foreach (DefaultSmsTemplates::ORIGINALS as $type => $original) {
            $this->assertSame(DefaultSmsTemplates::global($type), DefaultSmsTemplates::resolve($type, $event->id));
            $this->assertSame('System default', DefaultSmsTemplates::source($event, $type));
        }
        $this->assertSame('Old RSVP', $legacy->fresh()->content);
        $this->assertSame('Old welcome', $event->fresh()->welcome_sms_message);
    }

    public function test_legacy_reminder_records_do_not_override_system_defaults(): void
    {
        $event = $this->event();
        $legacy = \App\Models\SmsTemplate::query()->create([
            'event_id' => $event->id, 'name' => 'Old reminder',
            'sms_type' => 'rsvp_pending_reminder', 'message' => 'Old wording',
            'is_active' => true, 'is_default' => true,
        ]);
        $this->assertSame(DefaultSmsTemplates::global('rsvp_pending_reminder'),
            DefaultSmsTemplates::resolve('rsvp_pending_reminder', $event->id));
        $event->update(['sms_template_overrides' => ['rsvp_pending_reminder' => 'Explicit custom #NAME#']]);
        $this->assertSame('Explicit custom #NAME#', DefaultSmsTemplates::resolve('rsvp_pending_reminder', $event->id));
        $this->assertSame('Old wording', $legacy->fresh()->message);
    }

    public function test_release_reset_restores_approved_defaults_without_enabling_legacy_sends(): void
    {
        $event = $this->event([
            'sms_enabled' => false,
            'thank_you_sms_enabled' => null,
            'sms_template_overrides' => ['invitation' => 'Old invitation', 'welcome_checkin' => 'Old welcome'],
        ]);
        $global = MessageTemplate::query()->create([
            'channel' => 'sms', 'type' => 'invitation', 'name' => 'Old global',
            'status' => 'active', 'content' => 'Old global invitation',
        ]);
        $legacy = MessageTemplate::query()->create([
            'event_id' => $event->id, 'channel' => 'sms', 'type' => 'invitation',
            'name' => 'Legacy invitation', 'status' => 'active', 'content' => 'Keep legacy',
        ]);
        $migration = require database_path('migrations/2026_12_05_170000_restore_approved_standard_sms_defaults.php');
        $migration->up();

        $event->refresh();
        $this->assertSame(DefaultSmsTemplates::INHERIT, $event->sms_template_overrides['invitation']);
        $this->assertArrayNotHasKey('thank_you', $event->sms_template_overrides);
        $this->assertFalse($event->sms_enabled);
        $this->assertNull($event->thank_you_sms_enabled);
        $this->assertSame(DefaultSmsTemplates::original('invitation'), $global->fresh()->content);
        $this->assertSame('Keep legacy', $legacy->fresh()->content);
        $this->assertSame(DefaultSmsTemplates::original('welcome_checkin'), DefaultSmsTemplates::resolve('welcome_checkin', $event->id));
        $this->assertDatabaseHas('audit_logs', ['action' => 'sms.event_defaults_restored', 'event_id' => $event->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sms.approved_global_default_restored']);
        $count = \App\Models\AuditLog::query()->count();
        $migration->up();
        $this->assertSame($count, \App\Models\AuditLog::query()->count());
    }

    public function test_invitation_service_ignores_legacy_template_and_resolves_current_default(): void
    {
        $event = $this->event();
        MessageTemplate::query()->create([
            'event_id' => $event->id, 'channel' => 'sms', 'type' => 'invitation',
            'name' => 'Legacy invitation', 'status' => 'active', 'content' => 'Old wording',
        ]);
        $service = app(\App\Services\InviteeInvitationService::class);
        $this->assertSame(DefaultSmsTemplates::global('invitation'), $service->template($event, 'sms')->content);
        $event->update(['sms_template_overrides' => ['invitation' => 'Custom invitation #NAME#']]);
        $this->assertSame('Custom invitation #NAME#', $service->template($event, 'sms')->content);
        $event->update(['sms_template_overrides' => DefaultSmsTemplates::inheritedOverrides()]);
        $this->assertSame(DefaultSmsTemplates::global('invitation'), $service->template($event, 'sms')->content);
        $other = $this->event();
        $this->assertSame(DefaultSmsTemplates::global('invitation'), $service->template($other, 'sms')->content);
    }

    public function test_standard_sms_model_lookup_ignores_legacy_rows_but_honors_customization(): void
    {
        $event = $this->event();
        foreach (DefaultSmsTemplates::ORIGINALS as $type => $approved) {
            MessageTemplate::query()->create([
                'event_id' => $event->id, 'channel' => 'sms', 'type' => $type,
                'name' => 'Legacy '.$type, 'status' => 'active', 'content' => 'Old '.$type,
            ]);
            $this->assertSame(DefaultSmsTemplates::global($type), MessageTemplate::activeSmsTemplate($event->id, $type)->content);
        }
        $event->update(['sms_template_overrides' => ['thank_you' => 'Custom thank you #NAME#']]);
        $this->assertSame('Custom thank you #NAME#', MessageTemplate::activeSmsTemplate($event->id, 'thank_you')->content);
    }
}
