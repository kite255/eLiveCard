<?php

namespace App\Services;

use App\Models\MessageTemplate;

class WhatsAppPurposeRouter
{
    public static function enabled(): bool
    {
        return (bool) config('services.whatsapp.automatic_templates');
    }

    public static function template(string $purpose): ?MessageTemplate
    {
        $definition = config("whatsapp_templates.{$purpose}");
        if (! in_array($purpose, ['invitation', 'contribution'], true) || ! is_array($definition)) {
            return null;
        }

        return MessageTemplate::query()
            ->whereNull('event_id')
            ->where('channel', MessageTemplate::CHANNEL_WHATSAPP)
            ->where('type', $purpose)
            ->where('status', MessageTemplate::STATUS_ACTIVE)
            ->where('whatsapp_template_name', $definition['name'])
            ->where('whatsapp_language_code', $definition['language'])
            ->orderBy('id')
            ->first();
    }
}
