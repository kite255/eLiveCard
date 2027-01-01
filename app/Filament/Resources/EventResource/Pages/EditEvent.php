<?php

namespace App\Filament\Resources\EventResource\Pages;

use App\Filament\Resources\EventResource;
use App\Services\AuditLogService;
use Filament\Actions;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditEvent extends EditRecord
{
    protected static string $resource = EventResource::class;

    /**
     * Event values captured before saving, used to build the audit comparison.
     */
    protected array $auditOldValues = [];

    protected function getHeaderActions(): array
    {
        return [
            Actions\ViewAction::make()
                ->label('Open Event Workspace')
                ->icon('heroicon-o-folder-open'),

            Actions\DeleteAction::make()
                ->label('Delete Event')
                ->successNotificationTitle('eLive Card • Event deleted successfully')
                ->before(function (Actions\DeleteAction $action): void {
                    if ($reason = $this->record->scheduledSmsDeletionBlockReason()) {
                        Notification::make()->warning()->title('Event cannot be deleted')
                            ->body($reason)->persistent()->send();
                        $action->halt();
                    }

                    AuditLogService::deleted(
                        subject: $this->record,
                        eventId: $this->record->id,
                        description: 'Event was deleted.',
                        metadata: [
                            'event_title' => $this->record->title,
                            'event_type' => $this->record->event_type,
                            'event_date' => $this->record->event_date,
                            'status' => $this->record->status,
                            'owner_user_id' => $this->record->user_id,
                        ],
                    );
                }),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        if (\App\Services\EventCardBilling::canManage(auth()->user()?->fresh())) {
            $order = \App\Models\EventCardOrder::query()->where('event_id', $this->record->id)->first();
            if ($order) {
                foreach (['quantity', 'pricing_mode', 'unit_price', 'package_price', 'discount'] as $key) {
                    $data['billing_'.$key] = $order->{$key};
                }
            }
        }

        return $data;
    }

    protected function handleRecordUpdate(\Illuminate\Database\Eloquent\Model $record, array $data): \Illuminate\Database\Eloquent\Model
    {
        $actor = auth()->user()?->fresh();
        abort_unless($record instanceof \App\Models\Event && $actor?->is_active && $actor->canManageEvent($record), 403);
        $canManageBilling = \App\Services\EventCardBilling::canManage($actor);
        $orderData = [];
        foreach (['quantity', 'pricing_mode', 'unit_price', 'package_price', 'discount'] as $key) {
            if (array_key_exists('billing_'.$key, $data)) {
                abort_unless($canManageBilling, 403);
            }
            $orderData[$key] = $data['billing_'.$key] ?? null;
            unset($data['billing_'.$key]);
        }
        // Payment actions use their own validated form; never accept payment fields in an event update.
        foreach (array_keys($data) as $key) {
            if (str_starts_with($key, 'billing_')) {
                unset($data[$key]);
            }
        }
        if ($canManageBilling) {
            try {
                \App\Services\EventCardBilling::amounts($orderData);
            } catch (\Illuminate\Validation\ValidationException $exception) {
                $errors = [];
                foreach ($exception->errors() as $key => $messages) {
                    $errors['data.billing_'.$key] = $messages;
                }
                throw \Illuminate\Validation\ValidationException::withMessages($errors);
            }
        }

        return \Illuminate\Support\Facades\DB::transaction(function () use ($actor, $record, $data, $canManageBilling, $orderData) {
            $event = parent::handleRecordUpdate($record, $data);
            if ($canManageBilling) {
                app(\App\Services\EventCardBilling::class)->saveOrder($actor, $event, $orderData);
            }

            return $event;
        });
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        return $this->normalizeSmsOverrides($data);
    }

    protected function normalizeSmsOverrides(array $data): array
    {
        $flags = $data['sms_reset_flags'] ?? [];
        unset($data['sms_reset_flags']);

        if (array_key_exists('sms_template_overrides', $data)) {
            $existing = $this->record->sms_template_overrides ?? [];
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

    protected function beforeSave(): void
    {
        $this->auditOldValues = $this->record->only($this->auditableFields());
    }

    protected function afterSave(): void
    {
        $this->record->refresh();

        $newValues = $this->record->only($this->auditableFields());

        $changedOldValues = [];
        $changedNewValues = [];

        foreach ($newValues as $field => $newValue) {
            $oldValue = $this->auditOldValues[$field] ?? null;

            if ($this->valuesAreEqual($oldValue, $newValue)) {
                continue;
            }

            $changedOldValues[$field] = $oldValue;
            $changedNewValues[$field] = $newValue;
        }

        if ($changedNewValues === []) {
            return;
        }

        AuditLogService::updated(
            subject: $this->record,
            eventId: $this->record->id,
            description: $this->buildAuditDescription($changedNewValues),
            oldValues: $changedOldValues,
            newValues: $changedNewValues,
            metadata: [
                'source' => 'filament_admin',
                'changed_fields' => array_keys($changedNewValues),
                'changed_fields_count' => count($changedNewValues),
            ],
        );
    }

    protected function getSavedNotification(): ?Notification
    {
        return Notification::make()
            ->title('eLive Card • Event updated')
            ->body('Changes to "'.$this->record->title.'" were saved successfully.')
            ->success()
            ->duration(6000);
    }

    public function hasCombinedRelationManagerTabsWithContent(): bool
    {
        return true;
    }

    public function getTitle(): string
    {
        return 'Edit Event: '.$this->record->title;
    }

    /**
     * Fields that are safe and useful to retain in the event activity history.
     */
    protected function auditableFields(): array
    {
        return [
            'user_id',
            'title',
            'event_type',
            'event_date',
            'start_time',
            'end_time',
            'venue_name',
            'venue_address',
            'google_maps_link',
            'dress_code',
            'program',
            'contact_person_name',
            'contact_person_phone',
            'organizer_phone',
            'status',
            'welcome_message',
            'love_story',
            'cover_image',

            'show_cover_image',
            'show_hero_message',
            'cover_image_position',
            'cover_image_horizontal_position',
            'cover_image_fit',
            'show_cover_gradient',
            'cover_gradient_color',
            'cover_gradient_opacity',
            'show_love_story',
            'show_program',
            'show_countdown',
            'show_wishes',
            'show_organizer_contact',
            'show_photo_upload',

            'sms_template_overrides',
            'sms_enabled',
            'invitation_sms_enabled',
            'thank_you_sms_enabled',
            'thank_you_mode',
            'auto_thank_you_scope',
            'auto_thank_you_time',
            'manual_thank_you_scope',
            'auto_sms_reminders_enabled',
            'auto_rsvp_pending_reminder_enabled',
            'auto_one_day_reminder_enabled',
            'auto_event_day_reminder_enabled',
            'welcome_sms_enabled',
            'welcome_sms_message',
            'rsvp_pending_reminder_time',
            'one_day_reminder_time',
            'event_day_reminder_time',
        ];
    }

    protected function valuesAreEqual(mixed $oldValue, mixed $newValue): bool
    {
        if ($oldValue instanceof \BackedEnum) {
            $oldValue = $oldValue->value;
        }

        if ($newValue instanceof \BackedEnum) {
            $newValue = $newValue->value;
        }

        if ($oldValue instanceof \DateTimeInterface) {
            $oldValue = $oldValue->format('Y-m-d H:i:s');
        }

        if ($newValue instanceof \DateTimeInterface) {
            $newValue = $newValue->format('Y-m-d H:i:s');
        }

        if (is_array($oldValue) || is_array($newValue)) {
            return ($oldValue ?? []) == ($newValue ?? []);
        }

        if (is_bool($oldValue) || is_bool($newValue)) {
            return (bool) $oldValue === (bool) $newValue;
        }

        return (string) ($oldValue ?? '') === (string) ($newValue ?? '');
    }

    protected function buildAuditDescription(array $changedValues): string
    {
        $changedFields = array_keys($changedValues);

        if (in_array('user_id', $changedFields, true)) {
            return 'Event details and ownership were updated.';
        }

        if (in_array('status', $changedFields, true)) {
            return 'Event details and status were updated.';
        }

        $reminderFields = [
            'sms_template_overrides',
            'sms_enabled',
            'invitation_sms_enabled',
            'thank_you_sms_enabled',
            'thank_you_mode',
            'auto_thank_you_scope',
            'auto_thank_you_time',
            'manual_thank_you_scope',
            'auto_sms_reminders_enabled',
            'auto_rsvp_pending_reminder_enabled',
            'auto_one_day_reminder_enabled',
            'auto_event_day_reminder_enabled',
            'welcome_sms_enabled',
            'welcome_sms_message',
            'rsvp_pending_reminder_time',
            'one_day_reminder_time',
            'event_day_reminder_time',
        ];

        if (array_intersect($changedFields, $reminderFields) !== []) {
            return 'Event reminder and messaging settings were updated.';
        }

        $publicPageFields = [
            'welcome_message',
            'love_story',
            'cover_image',
            'show_cover_image',
            'show_hero_message',
            'cover_image_position',
            'cover_image_horizontal_position',
            'cover_image_fit',
            'show_cover_gradient',
            'cover_gradient_color',
            'cover_gradient_opacity',
            'show_love_story',
            'show_program',
            'show_countdown',
            'show_wishes',
            'show_organizer_contact',
            'show_photo_upload',
        ];

        if (array_intersect($changedFields, $publicPageFields) !== []) {
            return 'Invitee page content and visibility settings were updated.';
        }

        return 'Event details were updated.';
    }
}
