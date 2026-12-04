<div class="space-y-4">
    <x-filament::section heading="Automatic schedules" description="Configured in Event Settings. These are separate from manually scheduled campaigns." collapsible>
        <div class="grid gap-4 md:grid-cols-2">
            <div class="space-y-2">
                <h3 class="font-semibold">Automatic reminders</h3>
                @include('filament.components.automatic-message-status', ['mode' => 'reminder', 'event' => $this->record->fresh()])
            </div>
            <div class="space-y-2">
                <h3 class="font-semibold">Automatic Thank You</h3>
                @include('filament.components.automatic-message-status', ['mode' => 'thank_you', 'event' => $this->record->fresh()])
            </div>
        </div>
    </x-filament::section>

    <x-filament::section heading="Manual campaigns" description="All times are East Africa Time. Submission does not confirm delivery.">
        <x-slot name="headerEnd">
            <div class="flex flex-wrap gap-2">
                <x-filament::button size="sm" wire:click="mountAction('composeScheduledReminder')">Reminder SMS</x-filament::button>
                <x-filament::button size="sm" color="gray" wire:click="mountAction('composeScheduledThankYou')">Thank You SMS</x-filament::button>
            </div>
        </x-slot>

        @php
            $schedules = $this->scheduledMessages;
            $purposeLabels = [
                'custom_reminder' => 'Customized Reminder',
                'rsvp_pending_reminder' => 'RSVP Pending Reminder',
                'attending_reminder' => 'One Day Before Reminder',
                'event_day_reminder' => 'Event Day Reminder',
                'thank_you' => 'Thank You SMS',
            ];
        @endphp

        <div class="overflow-x-auto">
            <table class="w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                <thead>
                    <tr class="text-left text-gray-600 dark:text-gray-300">
                        <th scope="col" class="p-3">Message</th>
                        <th scope="col" class="p-3">Scheduled for</th>
                        <th scope="col" class="p-3">Recipients</th>
                        <th scope="col" class="p-3">Status</th>
                        <th scope="col" class="p-3">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 dark:divide-gray-700">
                    @forelse ($schedules as $schedule)
                        <tr wire:key="scheduled-sms-{{ $schedule->id }}" class="align-top">
                            <td class="p-3">
                                <div class="font-medium">{{ $purposeLabels[$schedule->purpose] ?? str($schedule->purpose)->headline() }}</div>
                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ $schedule->send_mode === 'resend' ? 'Resend' : 'New message' }}</div>
                                <details class="mt-1 max-w-sm text-gray-500 dark:text-gray-400">
                                    <summary class="cursor-pointer">View message</summary>
                                    <p class="mt-1 whitespace-pre-wrap break-words">{{ $schedule->message }}</p>
                                </details>
                            </td>
                            <td class="p-3 whitespace-nowrap">{{ $schedule->scheduled_at->setTimezone('Africa/Dar_es_Salaam')->format('d M Y, H:i') }}</td>
                            <td class="p-3">
                                <div>{{ number_format($schedule->recipients_count) }} recipients</div>
                                <div class="text-xs text-gray-500 dark:text-gray-400">{{ str($schedule->audience)->headline() }}</div>
                                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400">
                                    {{ $schedule->submitted_count }} submitted · {{ $schedule->logged_count }} logged · {{ $schedule->skipped_count }} skipped · {{ $schedule->review_count }} review
                                </div>
                            </td>
                            <td class="p-3">
                                <x-filament::badge :color="match ($schedule->status) {
                                    'completed' => 'success',
                                    'review_required' => 'warning',
                                    'processing' => 'info',
                                    default => 'gray',
                                }">
                                    {{ str($schedule->status)->headline() }}
                                </x-filament::badge>
                            </td>
                            <td class="p-3">
                                @if ($schedule->status === 'scheduled')
                                    <div class="flex flex-wrap items-center gap-2">
                                        <x-filament::button size="xs" color="gray" wire:click="mountAction('editScheduledSms', { schedule: {{ $schedule->id }} })">Edit</x-filament::button>
                                        <x-filament::button size="xs" wire:click="mountAction('sendScheduledSmsNow', { schedule: {{ $schedule->id }} })">Send Now</x-filament::button>
                                        <x-filament::button size="xs" color="danger" wire:click="mountAction('cancelScheduledSms', { schedule: {{ $schedule->id }} })">Cancel</x-filament::button>
                                    </div>
                                @else
                                    <span class="text-xs text-gray-500">History only</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-6 text-center text-gray-500 dark:text-gray-400">No scheduled campaigns on this page.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-sm">
            <span>Page {{ $schedules->currentPage() }} · {{ $schedules->total() }} campaigns</span>
            <div class="flex gap-2">
                <x-filament::button size="sm" color="gray" :disabled="$schedules->onFirstPage()" wire:click="changeSchedulePage({{ max(1, $schedules->currentPage() - 1) }})">Previous</x-filament::button>
                <x-filament::button size="sm" color="gray" :disabled="! $schedules->hasMorePages()" wire:click="changeSchedulePage({{ $schedules->currentPage() + 1 }})">Next</x-filament::button>
                <x-filament::button size="sm" color="gray" wire:click="$refresh">Refresh</x-filament::button>
            </div>
        </div>
    </x-filament::section>
</div>
