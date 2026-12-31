<?php

namespace App\Support;

use App\Services\EventCardBilling;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Get;

final class CardOrderFields
{
    public static function schema(string $prefix = '', bool $optional = false): array
    {
        $enabled = fn (Get $get): bool => ! $optional || (bool) $get('billing_enabled');

        return [
            TextInput::make($prefix.'quantity')->label('Cards ordered')->integer()->minValue(1)->maxValue(1000000)
                ->required($enabled)->visible($enabled)->live(onBlur: true),
            Select::make($prefix.'pricing_mode')->label('Pricing method')->options(['per_card' => 'Price per card', 'package' => 'Fixed event package'])
                ->default('per_card')->required($enabled)->visible($enabled)->live(),
            TextInput::make($prefix.'unit_price')->label('Price per card')->prefix('TZS')->integer()->minValue(0)->maxValue(1000000000)
                ->required(fn (Get $get): bool => $enabled($get) && $get($prefix.'pricing_mode') === 'per_card')
                ->visible(fn (Get $get): bool => $enabled($get) && $get($prefix.'pricing_mode') === 'per_card')->live(onBlur: true),
            TextInput::make($prefix.'package_price')->label('Package price')->prefix('TZS')->integer()->minValue(0)->maxValue(1000000000000)
                ->required(fn (Get $get): bool => $enabled($get) && $get($prefix.'pricing_mode') === 'package')
                ->visible(fn (Get $get): bool => $enabled($get) && $get($prefix.'pricing_mode') === 'package')->live(onBlur: true),
            TextInput::make($prefix.'discount')->label('Discount')->prefix('TZS')->integer()->minValue(0)->default(0)->visible($enabled)->live(onBlur: true),
            Placeholder::make($prefix.'total_preview')->label('Agreed order amount')->visible($enabled)
                ->content(function (Get $get) use ($prefix): string {
                    try {
                        $amounts = EventCardBilling::amounts([
                            'quantity' => $get($prefix.'quantity'), 'pricing_mode' => $get($prefix.'pricing_mode'),
                            'unit_price' => $get($prefix.'unit_price'), 'package_price' => $get($prefix.'package_price'),
                            'discount' => $get($prefix.'discount'),
                        ]);

                        return 'TZS '.number_format($amounts['agreed_amount']);
                    } catch (\Illuminate\Validation\ValidationException) {
                        return 'Enter valid order details';
                    }
                }),
        ];
    }
}
