<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Get;

class ScheduledSmsResendFields
{
    public static function make(): array
    {
        return [
            Radio::make('send_mode')->label('Sending option')
                ->options(fn (Get $get): array => $get('purpose') === 'custom_reminder'
                    ? ['normal' => 'Send new message']
                    : ['normal' => 'Send to eligible unsent recipients', 'resend' => 'Resend to eligible previous recipients'])
                ->default('normal')->required()->live(),
            Textarea::make('resend_reason')->label('Reason for resend')
                ->rows(2)->minLength(10)->maxLength(500)
                ->visible(fn (Get $get): bool => self::isResend($get))
                ->required(fn (Get $get): bool => self::isResend($get)),
            Checkbox::make('resend_confirmed')
                ->label('I authorize another SMS attempt and understand additional SMS charges may apply.')
                ->visible(fn (Get $get): bool => self::isResend($get))
                ->required(fn (Get $get): bool => self::isResend($get))
                ->rule(fn (Get $get): string => self::isResend($get) ? 'accepted' : 'nullable'),
        ];
    }

    public static function isResend(Get $get): bool
    {
        return $get('send_mode') === 'resend' && $get('purpose') !== 'custom_reminder';
    }

    public static function reason(array $data): ?string
    {
        return ($data['send_mode'] ?? 'normal') === 'resend'
            ? (string) ($data['resend_reason'] ?? '') : null;
    }

    public static function confirmed(array $data): bool
    {
        return in_array($data['resend_confirmed'] ?? false, [true, 1, '1', 'yes', 'on'], true);
    }
}
