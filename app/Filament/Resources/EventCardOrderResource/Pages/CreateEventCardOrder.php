<?php

namespace App\Filament\Resources\EventCardOrderResource\Pages;

use App\Filament\Resources\EventCardOrderResource;
use App\Models\Event;
use App\Services\EventCardBilling;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateEventCardOrder extends CreateRecord
{
    protected static string $resource = EventCardOrderResource::class;

    protected function handleRecordCreation(array $data): Model
    {
        abort_unless(EventCardOrderResource::canCreate(), 403);

        return app(EventCardBilling::class)->saveOrder(auth()->user(), Event::findOrFail($data['event_id']), $data, true);
    }
}
