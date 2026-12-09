<?php

namespace App\Filament\Resources\InviteeResource\Pages;

use App\Filament\Resources\InviteeResource;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;

class EditInvitee extends EditRecord
{
    protected static string $resource = InviteeResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        \App\Support\InviteeFormAuthorization::validate(auth()->user(), $data, (int) $this->record->event_id);
        return $data;
    }


    protected function getHeaderActions(): array
    {
        return [
            Actions\DeleteAction::make()
                ->successNotificationTitle('Invitee deleted successfully'),
        ];
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return 'Invitee updated successfully';
    }
}
