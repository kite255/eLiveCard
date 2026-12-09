<?php

use App\Models\AuditLog;
use App\Models\Event;
use App\Models\MessageTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const ORIGINALS = [
        'invitation' => "Ndugu #NAME#,\n\nTunayo furaha kukualika kwenye #EVENT_NAME#.\n\nTarehe: #EVENT_DATE#\nMuda: #EVENT_TIME#\nUkumbi: #VENUE#\nKadi: #CARD_TYPE#\nCode: #SERIAL_NUMBER#\n\nFungua kadi yako na uthibitishe mahudhurio:\n#PRIVATE_INVITATION_URL#",
        'rsvp_pending_reminder' => "Ndugu #NAME#,\n\nTunakukumbusha kuthibitisha mahudhurio yako kwenye #EVENT_NAME#.\n\nTafadhali thibitisha kupitia:\n#RSVP_URL#\n\nAsante.",
        'attending_reminder' => "Ndugu #NAME#,\n\nTunakukumbusha kuhusu #EVENT_NAME#.\n\nTarehe: #EVENT_DATE#\nMuda: #EVENT_TIME#\nUkumbi: #VENUE#\nKadi: #CARD_TYPE#\nCode: #SERIAL_NUMBER#\n\nKadi yako:\n#PRIVATE_INVITATION_URL#\n\nTunakusubiri kwa furaha.",
        'event_day_reminder' => "Ndugu #NAME#,\n\nLeo ni siku ya #EVENT_NAME#.\n\nMuda: #EVENT_TIME#\nUkumbi: #VENUE#\nKadi: #CARD_TYPE#\nCode: #SERIAL_NUMBER#\n\nTafadhali wasilisha kadi yako au Code unapowasili.\n\n#PRIVATE_INVITATION_URL#\n\nKaribu sana.",
        'welcome_checkin' => "Karibu #NAME# kwenye #EVENT_NAME#.\n\nTunafurahi kuwa nawe. Tunakutakia wakati mzuri na wenye furaha.",
        'thank_you' => "Ndugu #NAME#,\n\nTunapenda kukushukuru kwa upendo na ushirikiano wako katika #EVENT_NAME#.\n\nTunathamini mchango wako katika kufanikisha tukio letu. Asante sana.",
    ];

    private const INHERIT = '__system_default__';

    public function up(): void
    {
        DB::transaction(function (): void {
            // Do not create or activate any template or enable any sending switch.
            // Reset existing active global standard SMS wording to the approved release wording.
            MessageTemplate::query()->whereNull('event_id')->where('channel', 'sms')
                ->where('status', 'active')->whereIn('type', array_keys(self::ORIGINALS))
                ->lockForUpdate()->chunkById(100, function ($templates): void {
                    foreach ($templates as $template) {
                        $approved = self::ORIGINALS[$template->type];
                        if ($template->content === $approved) {
                            continue;
                        }
                        AuditLog::record(
                            action: 'sms.approved_global_default_restored',
                            subject: $template,
                            description: 'Release reset of approved standard SMS wording.',
                            oldValues: ['content' => $template->content],
                            newValues: ['content' => $approved],
                        );
                        $template->updateQuietly(['content' => $approved]);
                    }
                });

            Event::query()->whereNotNull('sms_template_overrides')
                ->lockForUpdate()->chunkById(100, function ($events): void {
                    foreach ($events as $event) {
                        $old = $event->sms_template_overrides ?? [];
                        $new = $old;
                        foreach (self::ORIGINALS as $type => $body) {
                            // Missing keys already inherit defaults. Do not add a thank-you
                            // key to a legacy event: its presence can affect send eligibility.
                            if (array_key_exists($type, $old) && filled($old[$type]) && $old[$type] !== self::INHERIT) {
                                $new[$type] = self::INHERIT;
                            }
                        }
                        if ($old === $new) {
                            continue;
                        }
                        AuditLog::record(
                            action: 'sms.event_defaults_restored',
                            subject: $event,
                            eventId: $event->id,
                            description: 'Release reset of existing standard SMS overrides.',
                            oldValues: ['sms_template_overrides' => $old],
                            newValues: ['sms_template_overrides' => $new],
                        );
                        $event->updateQuietly(['sms_template_overrides' => $new]);
                    }
                });
        });
    }

    public function down(): void
    {
        // Intentionally retain current settings and immutable audit history.
        // Restoring old values automatically could overwrite later administrator edits.
    }
};
