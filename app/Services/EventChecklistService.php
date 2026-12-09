<?php

namespace App\Services;

use App\Models\Event;
use App\Models\User;
use App\Models\EventChecklistItem;
use Illuminate\Support\Facades\DB;

final class EventChecklistService
{
    public function authorize(Event $event, ?User $user): void
    {
        abort_unless(
            $user && $user->is_active && $event->canBeManagedBy($user),
            403
        );
    }

    public function initialize(Event $event, User $user): void
    {
        $this->authorize($event, $user);

        $now = now();
        $rows = [];

        foreach (config('event-checklist.items', []) as $index => $item) {
            [$key, $category, $title, $verification, $required] = $item;

            $rows[] = [
                'event_id' => $event->getKey(),
                'item_key' => $key,
                'category' => $category,
                'phase' => $category === 'post_event'
                    ? 'post_event'
                    : 'pre_event',
                'title' => $title,
                'verification_type' => $verification,
                'status' => 'pending',
                'priority' => $required ? 'high' : 'normal',
                'is_required' => $required,
                'is_custom' => false,
                'sort_order' => ($index + 1) * 10,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        EventChecklistItem::query()->insertOrIgnore($rows);
    }

    public function items(Event $event, User $user)
    {
        $this->authorize($event, $user);

        $items = EventChecklistItem::query()
            ->where('event_id', $event->getKey())
            ->with('assignee:id,name')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $verification = app(EventChecklistVerification::class)
            ->evaluate($event);

        foreach ($items as $item) {
            if ($item->verification_type !== 'automatic') {
                continue;
            }

            if (! $item->is_required && $item->status === 'not_applicable') {
                $item->setAttribute(
                    'description',
                    'Excluded from this event checklist'
                );

                continue;
            }

            $result = $verification[$item->item_key] ?? [
                'status' => 'pending',
                'description' => 'Automatic verification not yet configured',
            ];

            $item->setAttribute('status', $result['status']);
            $item->setAttribute('description', $result['description']);
        }

        return $items;
    }

    public function summarize($items): array
    {
        $applicable = $items->filter(
            fn ($item) => $item->status !== 'not_applicable'
        );

        $required = $applicable->where('is_required', true);
        $completed = $required->where('status', 'completed')->count();
        $total = $required->count();

        return [
            'total' => $applicable->count(),
            'completed' => $applicable->where('status', 'completed')->count(),
            'required' => $total,
            'required_completed' => $completed,
            'pending' => $applicable->where('status', 'pending')->count(),
            'in_progress' => $applicable->where('status', 'in_progress')->count(),
            'attention' => $applicable->where('status', 'needs_attention')->count(),
            'not_applicable' => $items->where('status', 'not_applicable')->count(),
            'percentage' => $total > 0
                ? (int) floor($completed * 100 / $total)
                : 0,
        ];
    }

    public function setApplicability(
        Event $event,
        User $user,
        int $itemId,
        bool $applicable
    ): void {
        $this->authorize($event, $user);

        DB::transaction(function () use ($event, $user, $itemId, $applicable) {
            $item = EventChecklistItem::query()
                ->where('event_id', $event->getKey())
                ->whereKey($itemId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_if($item->is_required, 422, 'Required activity.');

            $previous = $item->status;

            if ($applicable && $previous !== 'not_applicable') {
                return;
            }

            if (! $applicable && $previous === 'not_applicable') {
                return;
            }

            $status = $applicable ? 'pending' : 'not_applicable';

            $item->update([
                'status' => $status,
                'completed_at' => null,
                'completed_by' => null,
            ]);

            $item->logs()->create([
                'user_id' => $user->getKey(),
                'action' => 'applicability_updated',
                'previous_status' => $previous,
                'new_status' => $status,
            ]);
        });
    }

    public function createCustomActivity(
        Event $event,
        User $user,
        array $data
    ): void {
        $this->authorize($event, $user);

        $data = validator($data, [
            'title' => ['required', 'string', 'max:150'],
            'category' => [
                'required',
                \Illuminate\Validation\Rule::in(
                    array_keys(config('event-checklist.categories', []))
                ),
            ],
            'due_at' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'is_required' => ['required', 'boolean'],
        ])->validate();

        DB::transaction(function () use ($event, $user, $data) {
            $item = EventChecklistItem::create([
                'event_id' => $event->getKey(),
                'item_key' => 'custom_'.\Illuminate\Support\Str::uuid(),
                'category' => $data['category'],
                'phase' => $data['category'] === 'post_event'
                    ? 'post_event' : 'pre_event',
                'title' => $data['title'],
                'verification_type' => 'manual',
                'status' => 'pending',
                'priority' => $data['is_required'] ? 'high' : 'normal',
                'is_required' => $data['is_required'],
                'is_custom' => true,
                'due_at' => filled($data['due_at'] ?? null)
                    ? \Illuminate\Support\Carbon::parse($data['due_at'])->endOfDay()
                    : null,
                'notes' => $data['notes'] ?? null,
                'sort_order' => 1000,
            ]);

            $item->logs()->create([
                'user_id' => $user->getKey(),
                'action' => 'activity_created',
                'new_status' => 'pending',
            ]);
        });
    }

    public function assignableUsers(Event $event, User $user)
    {
        $this->authorize($event, $user);

        return User::query()
            ->where('is_active', true)
            ->where(function ($query) use ($event) {
                $query->where('users.id', $event->user_id)
                    ->orWhereIn('users.id', function ($assigned) use ($event) {
                        $assigned->select('user_id')
                            ->from('event_user')
                            ->where('event_id', $event->getKey())
                            ->where('is_active', true);
                    });
            })
            ->orderBy('name')
            ->get(['id', 'name']);
    }

    public function activityDetails(
        Event $event,
        User $user,
        int $itemId
    ): EventChecklistItem {
        $this->authorize($event, $user);

        return EventChecklistItem::query()
            ->where('event_id', $event->getKey())
            ->whereKey($itemId)
            ->with([
                'logs' => fn ($query) => $query
                    ->latest('id')
                    ->limit(30)
                    ->with('user:id,name'),
            ])
            ->firstOrFail();
    }

    public function updateActivityDetails(
        Event $event,
        User $user,
        int $itemId,
        array $data
    ): void {
        $this->authorize($event, $user);

        $data = validator($data, [
            'assigned_to' => ['nullable', 'integer'],
            'due_at' => ['nullable', 'date_format:Y-m-d'],
            'priority' => ['required', 'in:low,normal,high'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ])->validate();

        DB::transaction(function () use ($event, $user, $itemId, $data) {
            $item = EventChecklistItem::query()
                ->where('event_id', $event->getKey())
                ->whereKey($itemId)
                ->lockForUpdate()
                ->firstOrFail();

            $assignee = $data['assigned_to'] ?? null;

            if ($assignee !== null) {
                $allowed = $this->assignableUsers($event, $user)
                    ->contains('id', (int) $assignee);

                if (! $allowed) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'detailAssignee' => 'Select an active user assigned to this event.',
                    ]);
                }
            }

            $before = [
                'assigned_to' => $item->assigned_to,
                'due_at' => $item->due_at?->toDateString(),
                'priority' => $item->priority,
                'notes' => $item->notes,
            ];

            $item->fill([
                'assigned_to' => $assignee,
                'due_at' => filled($data['due_at'] ?? null)
                    ? \Illuminate\Support\Carbon::parse($data['due_at'])->endOfDay()
                    : null,
                'priority' => $data['priority'],
                'notes' => $data['notes'] ?? null,
            ]);

            if (! $item->isDirty()) {
                return;
            }

            $item->save();

            $item->logs()->create([
                'user_id' => $user->getKey(),
                'action' => 'details_updated',
                'previous_status' => $item->status,
                'new_status' => $item->status,
                'notes' => json_encode([
                    'before' => $before,
                    'after' => [
                        'assigned_to' => $item->assigned_to,
                        'due_at' => $item->due_at?->toDateString(),
                        'priority' => $item->priority,
                        'notes' => $item->notes,
                    ],
                ], JSON_THROW_ON_ERROR),
            ]);
        });
    }

    public function updateManualStatus(
        Event $event,
        User $user,
        int $itemId,
        string $status
    ): void {
        $this->authorize($event, $user);

        abort_unless(in_array($status, [
            'pending',
            'in_progress',
            'completed',
            'needs_attention',
            'not_applicable',
        ], true), 422);

        DB::transaction(function () use ($event, $user, $itemId, $status) {
            $item = EventChecklistItem::query()
                ->where('event_id', $event->getKey())
                ->whereKey($itemId)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless($item->verification_type === 'manual', 403);

            abort_if(
                $item->is_required && $status === 'not_applicable',
                422,
                'Required activities cannot be skipped.'
            );

            $previous = $item->status;

            if ($previous === $status) {
                return;
            }

            $item->update([
                'status' => $status,
                'completed_by' => $status === 'completed'
                    ? $user->getKey()
                    : null,
                'completed_at' => $status === 'completed'
                    ? now()
                    : null,
            ]);

            $item->logs()->create([
                'user_id' => $user->getKey(),
                'action' => 'status_updated',
                'previous_status' => $previous,
                'new_status' => $status,
            ]);
        });
    }
}
