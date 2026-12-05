<?php

namespace App\Filament\Resources\MessageTemplateResource\Pages;

use App\Filament\Resources\MessageTemplateResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditMessageTemplate extends EditRecord
{
    protected static string $resource = MessageTemplateResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        abort_unless(array_key_exists((int) ($data['event_id'] ?? 0), MessageTemplateResource::visibleEventOptions()), 403);

        MessageTemplateResource::validateActiveSmsTemplate($data, (int) $this->record->getKey());

        return $data;
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make(),
        ];
    }
}
