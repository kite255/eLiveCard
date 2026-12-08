<?php

namespace App\Filament\Resources\InviteeResource\Pages;

use App\Filament\Resources\InviteeResource;
use Filament\Resources\Pages\CreateRecord;

class CreateInvitee extends CreateRecord
{
    protected static string $resource = InviteeResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        \App\Support\InviteeFormAuthorization::validate(auth()->user(), $data);
        return $data;
    }


    protected function getCreatedNotificationTitle(): ?string
    {
        return 'Invitee added successfully';
    }
}
