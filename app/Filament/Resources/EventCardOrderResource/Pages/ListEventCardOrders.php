<?php

namespace App\Filament\Resources\EventCardOrderResource\Pages;

use App\Filament\Resources\EventCardOrderResource;
use App\Models\EventCardOrder;
use App\Models\EventCardPayment;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListEventCardOrders extends ListRecords
{
    protected static string $resource = EventCardOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }

    public function getSubheading(): ?string
    {
        abort_unless(EventCardOrderResource::canViewAny(), 403);

        return 'Total orders: TZS '.number_format(EventCardOrder::sum('agreed_amount'))
            .' · Received: TZS '.number_format(EventCardPayment::sum('amount'));
    }
}
