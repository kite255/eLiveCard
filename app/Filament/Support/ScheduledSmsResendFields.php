<?php

namespace App\Filament\Support;

use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Get;
use Filament\Forms\Set;

class ScheduledSmsResendFields
{
    public static function make(): array
    {
        return [
            Radio::make('send_mode')->label('Sending option')
                ->options(fn (Get $get): array => $get('purpose') === 'custom_reminder'
                    ? ['normal' => 'Send SMS']
                    : ['normal' => 'Send SMS', 'resend' => 'Resend SMS'])
                ->default('normal')->required()->live()
                ->afterStateUpdated(function ($state, Set $set): void {
                    if ($state !== 'resend') {
                        $set('resend_reason', null);
                    }
                }),
            Textarea::make('resend_reason')->label('Reason for resend (optional)')
                ->rows(2)->maxLength(500)
                ->visible(fn (Get $get): bool => self::isResend($get)),
            Placeholder::make('resend_notice')->label('')
                ->content('Resending may incur additional SMS charges. Only eligible previous recipients will receive this message.')
                ->visible(fn (Get $get): bool => self::isResend($get)),
        ];
    }

    public static function isResend(Get $get): bool
    {
        return $get('send_mode') === 'resend' && $get('purpose') !== 'custom_reminder';
    }

    public static function submitLabel(array $data): string
    {
        $resend = ($data['send_mode'] ?? 'normal') === 'resend'
            && ($data['purpose'] ?? '') !== 'custom_reminder';

        return ($data['timing'] ?? 'now') === 'later'
            ? ($resend ? 'Schedule Resend' : 'Schedule SMS')
            : ($resend ? 'Resend SMS' : 'Send SMS');
    }

    public static function reason(array $data): ?string
    {
        if (($data['send_mode'] ?? 'normal') !== 'resend') {
            return null;
        }

        $reason = trim((string) ($data['resend_reason'] ?? ''));

        return $reason !== '' ? $reason : 'Manual SMS resend confirmed by administrator.';
    }

    // Call only from the submitted composer action, after its confirmation
    // and recipient checks. The final submit replaces the extra checkbox.
    public static function confirmed(array $data): bool
    {
        return ($data['send_mode'] ?? 'normal') === 'resend';
    }
}
