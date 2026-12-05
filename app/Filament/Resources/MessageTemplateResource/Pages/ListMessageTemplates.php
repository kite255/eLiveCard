<?php

namespace App\Filament\Resources\MessageTemplateResource\Pages;

use App\Filament\Resources\MessageTemplateResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListMessageTemplates extends ListRecords
{
    protected static string $resource = MessageTemplateResource::class;

    public function getTabs(): array
    {
        return [
            'all' => \Filament\Resources\Components\Tab::make('All'),
            'sms' => \Filament\Resources\Components\Tab::make('SMS')->modifyQueryUsing(fn ($query) => $query->where('channel', 'sms')),
            'whatsapp' => \Filament\Resources\Components\Tab::make('WhatsApp')->modifyQueryUsing(fn ($query) => $query->where('channel', 'whatsapp')),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
