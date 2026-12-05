<?php

namespace App\Filament\Resources\MessageTemplateResource\Pages;

use App\Filament\Resources\MessageTemplateResource;
use Filament\Actions;
use Filament\Resources\Pages\CreateRecord;

class CreateMessageTemplate extends CreateRecord
{
    protected static string $resource = MessageTemplateResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        abort_unless(array_key_exists((int) ($data['event_id'] ?? 0), MessageTemplateResource::visibleEventOptions()), 403);

        MessageTemplateResource::validateActiveSmsTemplate($data);

        return $data;
    }
}
