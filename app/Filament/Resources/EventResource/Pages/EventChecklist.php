<?php

namespace App\Filament\Resources\EventResource\Pages;

use App\Filament\Resources\EventResource;
use App\Services\EventChecklistService;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Enums\MaxWidth;
use Livewire\Attributes\Computed;

class EventChecklist extends ViewRecord
{
    protected static string $resource = EventResource::class;

    protected static string $view =
        'filament.resources.event-resource.pages.event-checklist';

    protected static ?string $title = 'Event Checklist';

    public string $statusFilter = 'all';

    #[\Livewire\Attributes\Locked]
    public ?int $detailItemId = null;

    public string $detailAssignee = '';
    public string $detailDueDate = '';
    public string $detailPriority = 'normal';
    public string $detailNotes = '';

    public function openActivity(int $itemId): void
    {
        $item = app(EventChecklistService::class)->activityDetails(
            $this->record,
            auth()->user(),
            $itemId
        );

        $this->resetValidation();

        $this->detailItemId = $item->id;
        $this->detailAssignee = (string) ($item->assigned_to ?? '');
        $this->detailDueDate = $item->due_at?->toDateString() ?? '';
        $this->detailPriority = $item->priority;
        $this->detailNotes = $item->notes ?? '';

        unset($this->selectedActivity);
    }

    #[Computed]
    public function selectedActivity(): ?array
    {
        if (! $this->detailItemId) {
            return null;
        }

        $service = app(EventChecklistService::class);

        return [
            'item' => $service->activityDetails(
                $this->record,
                auth()->user(),
                $this->detailItemId
            ),
            'users' => $service->assignableUsers(
                $this->record,
                auth()->user()
            ),
        ];
    }

    public function closeActivity(): void
    {
        $this->reset(
            'detailItemId',
            'detailAssignee',
            'detailDueDate',
            'detailPriority',
            'detailNotes'
        );

        $this->resetValidation();

        unset($this->selectedActivity);
    }

    public function saveActivityDetails(): void
    {
        abort_unless($this->detailItemId, 404);

        $this->validate([
            'detailAssignee' => ['nullable', 'integer'],
            'detailDueDate' => ['nullable', 'date_format:Y-m-d'],
            'detailPriority' => ['required', 'in:low,normal,high'],
            'detailNotes' => ['nullable', 'string', 'max:2000'],
        ]);

        app(EventChecklistService::class)->updateActivityDetails(
            $this->record,
            auth()->user(),
            $this->detailItemId,
            [
                'assigned_to' => $this->detailAssignee !== ''
                    ? (int) $this->detailAssignee : null,
                'due_at' => $this->detailDueDate ?: null,
                'priority' => $this->detailPriority,
                'notes' => $this->detailNotes ?: null,
            ]
        );

        unset($this->checklistData, $this->selectedActivity);

        \Filament\Notifications\Notification::make()
            ->title('Activity details updated')
            ->success()
            ->send();
    }


    public string $customTitle = '';
    public string $customCategory = 'event_setup';
    public string $customDueDate = '';
    public string $customNotes = '';
    public bool $customRequired = false;

    public function changeApplicability(int $itemId, bool $applicable): void
    {
        app(EventChecklistService::class)->setApplicability(
            $this->record,
            auth()->user(),
            $itemId,
            $applicable
        );

        unset($this->checklistData);
    }

    public function addCustomActivity(): void
    {
        app(EventChecklistService::class)->authorize(
            $this->record,
            auth()->user()
        );

        $this->validate([
            'customTitle' => ['required', 'string', 'max:150'],
            'customCategory' => [
                'required',
                \Illuminate\Validation\Rule::in(
                    array_keys(config('event-checklist.categories', []))
                ),
            ],
            'customDueDate' => ['nullable', 'date_format:Y-m-d'],
            'customNotes' => ['nullable', 'string', 'max:2000'],
            'customRequired' => ['boolean'],
        ]);

        app(EventChecklistService::class)->createCustomActivity(
            $this->record,
            auth()->user(),
            [
                'title' => $this->customTitle,
                'category' => $this->customCategory,
                'due_at' => $this->customDueDate ?: null,
                'notes' => $this->customNotes ?: null,
                'is_required' => $this->customRequired,
            ]
        );

        $this->reset(
            'customTitle',
            'customCategory',
            'customDueDate',
            'customNotes',
            'customRequired'
        );

        unset($this->checklistData);

        \Filament\Notifications\Notification::make()
            ->title('Checklist activity added')
            ->success()
            ->send();
    }


    public function mount(int|string $record): void
    {
        parent::mount($record);

        $service = app(EventChecklistService::class);

        $service->authorize($this->record, auth()->user());
        $service->initialize($this->record, auth()->user());
    }

    public function getMaxContentWidth(): MaxWidth
    {
        return MaxWidth::Full;
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getHeaderWidgets(): array
    {
        return [];
    }

    public function getSubheading(): ?string
    {
        return $this->record->title
            ?? $this->record->name
            ?? 'Event preparation and activity monitoring';
    }

    #[Computed]
    public function checklistData(): array
    {
        $service = app(EventChecklistService::class);

        $items = $service->items($this->record, auth()->user());

        return [
            'items' => $items,
            'categories' => config('event-checklist.categories', []),
            'readiness' => $service->summarize(
                $items->where('phase', 'pre_event')
            ),
            'post_event' => $service->summarize(
                $items->where('phase', 'post_event')
            ),
            'overall' => $service->summarize($items),
        ];
    }

    public function updateStatus(int $itemId, string $status): void
    {
        app(EventChecklistService::class)->updateManualStatus(
            $this->record,
            auth()->user(),
            $itemId,
            $status
        );

        unset($this->checklistData);
    }

    public function getActivityUrl(string $key): ?string
    {
        $record = $this->record;

        $relation = match ($key) {
            'card_types' => EventResource::RELATION_CARD_TYPES,

            'card_templates',
            'design_approved' => EventResource::RELATION_CARD_TEMPLATES,

            'invitees_registered',
            'duplicates_reviewed',
            'invitee_list_approved',
            'private_page_reviewed',
            'table_allocation',
            'guest_limits' => EventResource::RELATION_INVITEES,

            'cards_generated' => EventResource::RELATION_GENERATED_CARDS,

            'failed_messages',
            'post_event_failures' => EventResource::RELATION_MESSAGE_LOGS,

            default => null,
        };

        if ($relation !== null) {
            return EventResource::relationManagerUrl($record, $relation);
        }

        $page = match ($key) {
            'event_information',
            'venue_confirmed',
            'event_program',
            'event_closed' => 'edit',

            'whatsapp_invitations',
            'sms_invitations',
            'distribution_complete',
            'reminders_sent',
            'thank_you' => 'send-message',

            'rsvp_responses',
            'attendance_approved' => 'invitee-responses',

            'attendance_report' => 'check-in-dashboard',

            'gate_accounts',
            'qr_test',
            'gate_briefing' => 'view',

            default => null,
        };

        if ($page !== null) {
            return EventResource::getUrl($page, [
                'record' => $record,
            ]);
        }

        if ($key === 'final_report') {
            return EventResource::getUrl('check-in-dashboard', [
                'record' => $record,
            ]);
        }

        return null;
    }

    public function getWorkspaceUrl(): string
    {
        return EventResource::getUrl('view', [
            'record' => $this->record,
        ]);
    }
}
