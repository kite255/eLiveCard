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

        if (array_key_exists('sms_template_overrides', $data)) {
            $existing = [];
            $overrides = $data['sms_template_overrides'] ?? [];
            foreach (\App\Support\DefaultSmsTemplates::ORIGINALS as $type => $original) {
                if (! empty($flags[$type])) {
                    $existing[$type] = \App\Support\DefaultSmsTemplates::INHERIT;
                } elseif (filled($overrides[$type] ?? null)) {
                    $existing[$type] = $overrides[$type];
                }
            }
            $data['sms_template_overrides'] = array_intersect_key($existing, \App\Support\DefaultSmsTemplates::ORIGINALS);
        }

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
