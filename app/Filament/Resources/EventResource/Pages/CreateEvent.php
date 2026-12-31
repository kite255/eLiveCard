<?php

namespace App\Filament\Resources\EventResource\Pages;

use App\Filament\Resources\EventResource;
use App\Models\User;
use App\Services\AuditLogService;
use Filament\Resources\Pages\CreateRecord;
use Filament\Notifications\Notification;

class CreateEvent extends CreateRecord
{
    protected static string $resource = EventResource::class;

    /**
     * Enforce event ownership before the record is created.
     *
     * Super Admin:
     * - May create an event for any eligible active owner selected in the form.
     *
     * Event Manager:
     * - May create an event only for themselves.
     *
     * Check-in Officer:
     * - May not create events.
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $user = auth()->user();

        abort_unless(
            $user?->hasAnyRole([
                User::ROLE_SUPER_ADMIN,
                User::ROLE_EVENT_ADMIN,
            ]),
            403
        );

        if ($user->isEventAdmin()) {
            $data['user_id'] = $user->getKey();
        }

        return $this->normalizeSmsOverrides($data);
    }

    protected function handleRecordCreation(array $data): \Illuminate\Database\Eloquent\Model
    {
        $enabled = (bool) ($data['billing_enabled'] ?? false);
        $order = [];
        foreach (['quantity', 'pricing_mode', 'unit_price', 'package_price', 'discount'] as $key) {
            $order[$key] = $data['billing_'.$key] ?? null;
            unset($data['billing_'.$key]);
        }
        $initial = [
            'amount' => $data['billing_initial_amount'] ?? 0,
            'method' => $data['billing_initial_method'] ?? null,
            'payment_date' => $data['billing_initial_date'] ?? null,
            'reference' => $data['billing_initial_reference'] ?? null,
            'request_key' => (string) \Illuminate\Support\Str::uuid(),
        ];
        unset($data['billing_enabled'], $data['billing_initial_amount'], $data['billing_initial_method'], $data['billing_initial_date'], $data['billing_initial_reference']);
        if ($enabled) {
            abort_unless(\App\Services\EventCardBilling::canManage(auth()->user()), 403);
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($data, $enabled, $order, $initial) {
            $event = parent::handleRecordCreation($data);
            if ($enabled) {
                $billing = app(\App\Services\EventCardBilling::class);
                $cardOrder = $billing->saveOrder(auth()->user(), $event, $order, true);
                if ((int) $initial['amount'] !== 0) {
                    $billing->recordPayment(auth()->user(), $cardOrder, $initial);
                }
            }

            return $event;
        });
    }

    /**
     * Record the event creation in the audit log.
     */
    protected function afterCreate(): void
    {
        $event = $this->record;

        AuditLogService::created(
            subject: $event,
            eventId: $event->getKey(),
            description: 'Event was created.',
            metadata: [
                'source' => 'filament_admin',
                'created_by_user_id' => auth()->id(),
                'owner_user_id' => $event->user_id,
                'event_type' => $event->event_type,
                'status' => $event->status,
                'event_date' => $event->event_date?->toDateString(),
                'start_time' => $event->start_time?->format('H:i:s'),
                'end_time' => $event->end_time?->format('H:i:s'),
                'venue_name' => $event->venue_name,
            ],
        );
    }


    protected function normalizeSmsOverrides(array $data): array
    {
        $flags = $data['sms_reset_flags'] ?? [];
        unset($data['sms_reset_flags']);

        $existing = \App\Support\DefaultSmsTemplates::inheritedOverrides();
        $overrides = $data['sms_template_overrides'] ?? [];
        foreach (\App\Support\DefaultSmsTemplates::ORIGINALS as $type => $original) {
            if (empty($flags[$type]) && filled($overrides[$type] ?? null)) {
                $existing[$type] = $overrides[$type];
            }
        }
        $data['sms_template_overrides'] = $existing;

        return $data;
    }

    protected function getCreatedNotification(): ?Notification
    {
        return Notification::make()
            ->title('eLive Card • Event created')
            ->body('The event "'.$this->record->title.'" was saved successfully. You can now add card types, invitees and templates.')
            ->success()
            ->duration(6000);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('view', [
            'record' => $this->record,
        ]);
    }
}
