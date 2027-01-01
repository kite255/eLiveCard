<?php

namespace App\Support;

/**
 * Proposed permission keys. Access is not enabled until resource policies
 * and action-specific checks are integrated and verified.
 */
final class ScopedFeaturePermissions
{
    private const KEYS = [
        'event' => [
            'events.view',
            'billing.view',
            'billing.quantity.view',
            'billing.pricing.view',
            'billing.payments.record',
            'billing.payments.history',
            'events.edit',
            'events.settings',
            'events.close',
            'events.delete',
            'invitees.view',
            'invitees.create',
            'invitees.edit',
            'invitees.delete',
            'invitees.import',
            'invitees.export',
            'invitees.assign_table',
            'invitees.regenerate_qr',
            'card_types.manage',
            'templates.view',
            'templates.upload',
            'templates.design',
            'templates.edit',
            'templates.delete',
            'cards.generate',
            'cards.generate_bulk',
            'cards.download',
            'cards.download_bulk',
            'sms.send',
            'sms.send_bulk',
            'sms.resend',
            'whatsapp.send',
            'whatsapp.send_bulk',
            'whatsapp.resend',
            'messages.retry_failed',
            'messages.remind',
            'messages.schedule',
            'messages.history',
            'messages.templates',
            'rsvp.view',
            'rsvp.update',
            'wishes.view',
            'wishes.approve',
            'photos.view',
            'photos.approve',
            'engagement.delete',
            'checkin.scan',
            'checkin.search',
            'checkin.record',
            'checkin.manual',
            'checkin.reverse',
            'reports.view',
            'reports.export',
            'dashboard.view',
        ],
        'campaign' => [
            'campaigns.view',
            'campaigns.edit',
            'campaigns.close',
            'campaigns.delete',
            'contributors.view',
            'contributors.create',
            'contributors.edit',
            'contributors.delete',
            'contributors.import',
            'contributors.export',
            'pledges.view',
            'pledges.create',
            'pledges.edit',
            'pledges.cancel',
            'links.manage',
            'cards.design',
            'cards.generate',
            'cards.generate_bulk',
            'cards.download',
            'cards.download_bulk',
            'cards.send',
            'cards.send_bulk',
            'sms.send',
            'sms.send_bulk',
            'sms.resend',
            'whatsapp.send',
            'whatsapp.send_bulk',
            'whatsapp.resend',
            'messages.retry_failed',
            'messages.remind',
            'messages.schedule',
            'messages.history',
            'messages.templates',
            'finance.view',
            'payments.record',
            'payments.verify',
            'payments.reverse',
            'payments.history',
            'payments.receipt',
            'finance.export',
            'reports.view',
            'reports.export',
            'dashboard.view',
        ],
    ];

    public static function keys(string $scope): array
    {
        return self::KEYS[$scope] ?? [];
    }

    public static function accepts(string $scope, string $permission): bool
    {
        return in_array($permission, self::keys($scope), true);
    }
}
