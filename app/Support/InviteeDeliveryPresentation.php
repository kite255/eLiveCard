<?php

namespace App\Support;

use App\Models\Invitee;

final class InviteeDeliveryPresentation
{
    public static function channels(Invitee $record, array $sms): array
    {
        $whatsapp = match ($record->report_whatsapp_status) {
            'queued' => 'Pending',
            'not_sent' => 'Not Sent',
            'unknown' => 'Needs Review',
            'logged_only' => 'Logged Only',
            default => ucfirst(str_replace('_', ' ', $record->report_whatsapp_status ?? 'not_sent')),
        };

        $at = $record->report_whatsapp_status_at
            ? \Illuminate\Support\Carbon::parse($record->report_whatsapp_status_at)->timezone('Africa/Dar_es_Salaam')
            : null;

        // Imported invitees have no delivery outcome until an invitation is attempted.
        $whatsappLabel = $whatsapp === 'Not Sent'
            ? ($record->invitation_phone_changed_at ? 'Not Sent — Phone Updated' : '')
            : $whatsapp;

        // No SMS log or sending attempt: do not label a new import as unverified.
        $smsLabel = (string) $sms['label'];
        if ($smsLabel === 'Unverified') {
            $smsLabel = $record->last_message_channel === 'sms'
                ? 'Needs Review'
                : '';
        }

        $whatsappColor = match ($whatsapp) {
            'Read' => 'info',
            'Delivered' => 'success',
            'Pending', 'Submitted' => 'warning',
            'Failed' => 'danger',
            default => 'gray',
        };

        return [
            [
                'name' => 'SMS',
                'label' => $smsLabel,
                'color' => (string) $sms['color'],
                'time' => $sms['status_time'] ? (string) $sms['status_time'] : null,
            ],
            [
                'name' => 'WhatsApp',
                'label' => $whatsappLabel,
                'color' => $whatsappColor,
                'time' => $at ? $at->format('d M Y, H:i') : null,
            ],
        ];
    }
}
