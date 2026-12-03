<?php

namespace App\Console\Commands;

use App\Models\MessageTemplate;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RegisterWhatsAppTemplates extends Command
{
    protected $signature = 'whatsapp:register-templates {--force : Explicitly authorize production template registration}';
    protected $description = 'Register verified invitation and contribution templates without changing event selections';

    public function handle(): int
    {
        if (! app()->environment('staging', 'production') || (app()->environment('production') && ! $this->option('force'))) {
            $this->error('Allowed in staging or explicitly authorized production (--force).');
            return self::FAILURE;
        }

        if ($this->call('whatsapp:verify-templates') !== self::SUCCESS) {
            $this->error('No templates registered: Meta compatibility checks failed.');
            return self::FAILURE;
        }

        $definitions = [
            'invitation' => [
                'name' => 'Social Invitation',
                'content' => 'Habari #NAME#, unaalikwa kwenye #EVENT_NAME#. Aina ya kadi: #CARD_TYPE#. Mahali: #VENUE#. Muda: #EVENT_TIME#.',
                'whatsapp_buttons' => [
                    'Nitahudhuria' => 'rsvp_attending',
                    'Sitahudhuria' => 'rsvp_not_attending',
                    'RAMANI' => config('whatsapp_templates.invitation.buttons.2') === 'QUICK_REPLY'
                        ? 'location' : '#LOCATION_LINK#',
                ],
            ],
            'contribution' => [
                'name' => 'Contribution Card',
                'content' => 'Habari #NAME#, tafadhali angalia kadi iliyoambatishwa.',
                'whatsapp_buttons' => null,
            ],
        ];

        DB::transaction(function () use ($definitions): void {
            foreach ($definitions as $type => $attributes) {
                $provider = config("whatsapp_templates.{$type}");
                $record = MessageTemplate::query()->firstOrCreate([
                    'event_id' => null,
                    'channel' => MessageTemplate::CHANNEL_WHATSAPP,
                    'type' => $type,
                    'whatsapp_template_name' => $provider['name'],
                    'whatsapp_language_code' => $provider['language'],
                ], $attributes + ['status' => MessageTemplate::STATUS_ACTIVE]);

                if ($record->status !== MessageTemplate::STATUS_ACTIVE) {
                    throw new \RuntimeException('Existing template is inactive; review it manually before activation.');
                }
                $this->line($provider['name'].' — ID '.$record->id.' — '.$record->status);
            }
        });

        $this->info('Existing templates and event defaults preserved. No messages sent.');
        $this->line('Registration confirmation is verified but not connected to an eLive Card registration workflow.');
        return self::SUCCESS;
    }
}
