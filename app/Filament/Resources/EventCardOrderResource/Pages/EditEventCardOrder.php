<?php

namespace App\Filament\Resources\EventCardOrderResource\Pages;

use App\Filament\Resources\EventCardOrderResource;
use App\Services\EventCardBilling;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditEventCardOrder extends EditRecord
{
    protected static string $resource = EventCardOrderResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        abort_unless(EventCardOrderResource::canEdit($record), 403);

        return app(EventCardBilling::class)->saveOrder(auth()->user(), $record->event, $data);
    }
}
