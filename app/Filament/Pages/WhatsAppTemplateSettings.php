<?php

namespace App\Filament\Pages;

use App\Services\WhatsAppPurposeRouter;
use Filament\Pages\Page;

class WhatsAppTemplateSettings extends Page
{
    protected static ?string $navigationIcon = 'heroicon-o-chat-bubble-left-right';
    protected static ?string $navigationLabel = 'WhatsApp Templates';
    protected static ?string $navigationGroup = 'Settings';
    protected static string $view = 'filament.pages.whatsapp-template-settings';

    public static function canAccess(): bool
    {
        return auth()->user()?->isSuperAdmin() === true;
    }

    public function getMappings(): array
    {
        abort_unless(static::canAccess(), 403);

        return collect(config('whatsapp_templates'))->map(function (array $definition, string $purpose): array {
            return [
                'purpose' => $purpose,
                'name' => $definition['name'],
                'language' => $definition['language'],
                'status' => $purpose === 'registration_confirmation'
                    ? 'Workflow not connected'
                    : (WhatsAppPurposeRouter::template($purpose) ? 'Registered and active' : 'Unavailable'),
            ];
        })->values()->all();
    }

    public function automaticRoutingEnabled(): bool
    {
        return WhatsAppPurposeRouter::enabled();
    }
}
