<x-filament-panels::page>
    @php
        $data = $this->checklistData;
        $ready = $data['readiness'];
        $post = $data['post_event'];
        $overall = $data['overall'];

        $labels = [
            'pending' => 'Pending',
            'in_progress' => 'In progress',
            'completed' => 'Completed',
            'needs_attention' => 'Needs attention',
            'not_applicable' => 'Not applicable',
        ];
    @endphp

    <style>
        .ec { --blue:#213B73; --orange:#FD9618; display:grid; gap:18px; }
        .ec-panel { background:#fff; border:1px solid #E5E7EB; border-radius:14px; padding:20px; }
        .ec-hero { background:var(--blue); color:white; }
        .ec-heading { font-size:18px; font-weight:700; }
        .ec-muted { color:#64748B; font-size:12px; }
        .ec-number { font-size:32px; font-weight:800; }
        .ec-grid { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); gap:14px; }
        .ec-bar { height:7px; background:#E2E8F0; border-radius:20px; overflow:hidden; margin-top:12px; }
        .ec-bar > div { height:100%; background:var(--blue); border-radius:20px; }
        .ec-hero .ec-bar { background:#536993; }
        .ec-hero .ec-bar > div { background:var(--orange); }
        .ec-flex { display:flex; align-items:center; justify-content:space-between; gap:12px; flex-wrap:wrap; }
        .ec-list { padding:0; overflow:hidden; }
        .ec-list summary { cursor:pointer; padding:18px 20px; font-weight:700; }
        .ec-row { display:flex; align-items:center; gap:16px; padding:15px 20px; border-top:1px solid #E5E7EB; }
        .ec-task { flex:1; min-width:0; }
        .ec-title { font-size:14px; font-weight:600; }
        .ec-status { font-size:12px; font-weight:600; }
        .ec-completed { color:#15803D; }
        .ec-needs_attention { color:#C2410C; }
        .ec-in_progress { color:#2563EB; }
        .ec-pending,.ec-not_applicable { color:#64748B; }
        .ec-select { font-size:12px; border:1px solid #CBD5E1; border-radius:8px; padding:8px; max-width:100%; }
        .ec-button { background:var(--blue); color:white; padding:10px 16px; border-radius:8px; font-size:13px; font-weight:600; }
        .dark .ec-panel:not(.ec-hero) { background:#111827; border-color:#374151; }
        .dark .ec-row { border-color:#374151; }
        .dark .ec-select { background:#111827; color:white; }
        .dark .ec-muted { color:#94A3B8; }
        @media(max-width:800px) { .ec-grid { grid-template-columns:repeat(2,minmax(0,1fr)); } }
        @media(max-width:540px) { .ec-row { align-items:flex-start; flex-direction:column; gap:8px; } }

/* Event Checklist UI refinement */

.ec {
    max-width: 1440px;
    width: 100%;
    margin-inline: auto;
    font-size: 14px;
    line-height: 1.6;
    --blue: #213B73;
    --orange: #FD9618;
}

.ec .ec-panel {
    border-radius: 14px;
    padding: 20px;
    margin-bottom: 14px;
    box-shadow: 0 1px 3px rgba(17,24,39,.04);
}

.ec .ec-heading {
    font-size: 16px;
    font-weight: 650;
    letter-spacing: -.015em;
}

.ec .ec-title {
    font-size: 14px;
    font-weight: 600;
    line-height: 1.5;
}

.ec .ec-muted {
    font-size: 12px;
    line-height: 1.65;
    overflow-wrap: anywhere;
}

.ec .ec-bar {
    height: 7px;
    border-radius: 999px;
    overflow: hidden;
    margin-top: 12px;
}

.ec .ec-bar > div {
    border-radius: 999px;
    transition: width .2s ease;
}

.ec .ec-list {
    padding: 0;
    overflow: hidden;
}

.ec .ec-list > summary {
    position: relative;
    padding: 18px 46px 18px 20px;
    cursor: pointer;
    font-size: 15px;
    font-weight: 600;
    list-style: none;
}

.ec .ec-list > summary::-webkit-details-marker {
    display: none;
}

.ec .ec-list > summary::after {
    content: '';
    position: absolute;
    right: 22px;
    top: 24px;
    width: 8px;
    height: 8px;
    border-right: 2px solid currentColor;
    border-bottom: 2px solid currentColor;
    transform: rotate(45deg);
    opacity: .6;
    transition: transform .15s ease;
}

.ec .ec-list[open] > summary::after {
    transform: rotate(225deg);
}

.ec .ec-list > summary:hover {
    background: rgba(148,163,184,.07);
}

.ec .ec-row {
    padding: 17px 20px;
    gap: 12px;
    align-items: center;
    border-top: 1px solid rgba(148,163,184,.17);
}

.ec .ec-task {
    min-width: 0;
    flex: 1;
}

.ec .ec-select {
    min-height: 36px;
    padding: 7px 12px;
    font-size: 12px;
    font-weight: 500;
    border-radius: 8px;
    transition: background .15s ease;
}

.ec button.ec-select:hover,
.ec a.ec-select:hover {
    background: rgba(148,163,184,.12);
}

.ec .ec-button {
    min-height: 38px;
    padding: 9px 16px;
    font-size: 13px;
    font-weight: 600;
    border-radius: 8px;
    background: #213B73;
    color: #fff;
}

.ec .ec-status {
    font-size: 12px;
    font-weight: 600;
    padding: 6px 12px;
    border-radius: 999px;
    white-space: nowrap;
}

.ec .ec-completed {
    color: #166534;
    background: #DCFCE7;
}

.ec .ec-pending {
    color: #475569;
    background: #F1F5F9;
}

.ec .ec-in_progress {
    color: #1D4ED8;
    background: #DBEAFE;
}

.ec .ec-needs_attention {
    color: #B91C1C;
    background: #FEE2E2;
}

.ec .ec-not_applicable {
    color: #64748B;
    background: #F1F5F9;
}

.dark .ec .ec-completed {
    color: #86EFAC;
    background: rgba(22,101,52,.35);
}

.dark .ec .ec-pending,
.dark .ec .ec-not_applicable {
    color: #CBD5E1;
    background: rgba(71,85,105,.35);
}

.dark .ec .ec-in_progress {
    color: #93C5FD;
    background: rgba(30,64,175,.35);
}

.dark .ec .ec-needs_attention {
    color: #FCA5A5;
    background: rgba(153,27,27,.35);
}

.ec button:focus-visible,
.ec a:focus-visible,
.ec select:focus-visible,
.ec summary:focus-visible {
    outline: 2px solid #FD9618;
    outline-offset: 3px;
}

@media (max-width: 768px) {
    .ec .ec-panel {
        padding: 14px;
        border-radius: 12px;
    }

    .ec .ec-list {
        padding: 0;
    }

    .ec .ec-list > summary {
        padding: 16px 38px 16px 14px;
    }

    .ec .ec-row {
        display: flex;
        flex-wrap: wrap;
        padding: 14px;
        gap: 8px;
    }

    .ec .ec-task {
        flex-basis: 100%;
        margin-bottom: 5px;
    }
}

@media (prefers-reduced-motion: reduce) {
    .ec .ec-bar > div,
    .ec .ec-list > summary::after {
        transition: none;
    }
}


/* Event Checklist UI final */

.ec {
    gap: 16px;
}

.ec .ec-panel {
    margin-bottom: 0;
}

.ec .ec-hero {
    padding: 26px;
}

.ec .ec-hero .ec-number {
    font-size: 42px;
    line-height: 1.2;
    margin: 6px 0;
}

.ec-readiness-ring {
    width: 94px;
    height: 94px;
    position: relative;
    flex-shrink: 0;
}

.ec-readiness-ring svg {
    width: 100%;
    height: 100%;
}

.ec-readiness-ring strong {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
    font-size: 20px;
    color: white;
}

.ec .ec-stat {
    display: flex;
    align-items: center;
    gap: 14px;
    min-width: 0;
}

.ec-stat .ec-number {
    font-size: 28px;
    line-height: 1.3;
}

.ec-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 44px;
    border-radius: 12px;
    flex-shrink: 0;
}

.ec-icon-blue {
    background: #EAF0FA;
    color: #213B73;
}

.ec-icon-green {
    background: #DCFCE7;
    color: #15803D;
}

.ec-icon-amber {
    background: #FEF3C7;
    color: #B45309;
}

.ec-icon-red {
    background: #FEE2E2;
    color: #B91C1C;
}

.ec-category-header {
    display: flex;
    align-items: center;
    gap: 14px;
}

.ec-category-title {
    flex: 1;
    min-width: 0;
}

.ec-category-header strong {
    font-size: 14px;
    font-weight: 650;
}

.ec-category-header .ec-icon {
    width: 38px;
    height: 38px;
    border-radius: 10px;
}

.ec .ec-list > summary::after {
    top: 34px;
}

.ec .ec-custom:not([open]) {
    background: transparent;
    border: 0;
    padding: 0;
    box-shadow: none;
}

.ec-add-trigger {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    cursor: pointer;
    list-style: none;
}

.ec-add-trigger::-webkit-details-marker {
    display: none;
}

.ec-custom[open] > summary {
    margin-bottom: 18px;
}

.dark .ec-icon-blue {
    background: rgba(59,130,246,.17);
    color: #93C5FD;
}

.dark .ec-icon-green {
    background: rgba(22,163,74,.17);
    color: #86EFAC;
}

.dark .ec-icon-amber {
    background: rgba(217,119,6,.17);
    color: #FCD34D;
}

.dark .ec-icon-red {
    background: rgba(220,38,38,.17);
    color: #FCA5A5;
}

.dark .ec a.ec-select {
    color: #93C5FD !important;
}

.dark .ec-bar {
    background: #374151;
}

.dark .ec-hero .ec-bar {
    background: rgba(255,255,255,.18);
}

@media (max-width: 540px) {
    .ec .ec-hero {
        padding: 18px;
    }

    .ec-readiness-ring {
        width: 70px;
        height: 70px;
    }

    .ec .ec-stat {
        padding: 12px;
        gap: 8px;
    }

    .ec-stat .ec-icon {
        width: 30px;
        height: 30px;
    }

    .ec-stat .ec-number {
        font-size: 23px;
    }

    .ec-category-header {
        gap: 10px;
    }

    .ec-category-header .ec-icon {
        width: 32px;
        height: 32px;
    }
}

</style>

    <div class="ec">
        <div class="ec-flex">
            <span class="ec-muted">Event Workspace / Checklist</span>
            <a class="ec-button" href="{{ $this->getWorkspaceUrl() }}">
                Back to Event Workspace
            </a>
        </div>

        <div class="ec-panel ec-hero">
            <div class="ec-flex">
                <div>
                    <div class="ec-heading">Event Readiness</div>
                    <div class="ec-number">{{ $ready['percentage'] }}%</div>
                    <div style="font-size:13px;color:#DCE5F5">
                        {{ $ready['required_completed'] }} of
                        {{ $ready['required'] }} required preparation activities completed
                    </div>
                </div>

                <div class="ec-readiness-ring">
                    <svg viewBox="0 0 100 100" aria-hidden="true">
                        <circle cx="50" cy="50" r="42"
                            fill="none"
                            stroke="rgba(255,255,255,.18)"
                            stroke-width="7"/>
                        <circle cx="50" cy="50" r="42"
                            fill="none"
                            stroke="#FD9618"
                            stroke-width="7"
                            stroke-linecap="round"
                            pathLength="100"
                            stroke-dasharray="{{ $ready['percentage'] }} 100"
                            transform="rotate(-90 50 50)"/>
                    </svg>
                    <strong>{{ $ready['percentage'] }}%</strong>
                </div>

            </div>

            <div class="ec-bar">
                <div style="width:{{ $ready['percentage'] }}%"></div>
            </div>
        </div>


        <div class="ec-grid">
            @foreach ([
                [
                    'Total activities',
                    $data['items']->count(),
                    'heroicon-o-clipboard-document-list',
                    'blue'
                ],
                [
                    'Completed',
                    $overall['completed'],
                    'heroicon-o-check-circle',
                    'green'
                ],
                [
                    'Outstanding',
                    $data['items']->whereNotIn('status', [
                        'completed', 'not_applicable'
                    ])->count(),
                    'heroicon-o-clock',
                    'amber'
                ],
                [
                    'Needs attention',
                    $overall['attention'],
                    'heroicon-o-exclamation-circle',
                    'red'
                ],
            ] as [$label, $value, $icon, $color])
                <div class="ec-panel ec-stat">
                    <div class="ec-icon ec-icon-{{ $color }}">
                        @svg($icon, 'w-6 h-6')
                    </div>
                    <div>
                        <div class="ec-muted">{{ $label }}</div>
                        <div class="ec-number">{{ $value }}</div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="ec-flex">
            <div class="ec-heading">Checklist Activities</div>

            <select class="ec-select"
                wire:model.live="statusFilter"
                aria-label="Filter checklist activities">
                <option value="all">All activities</option>
                @foreach ($labels as $value => $label)
                    <option value="{{ $value }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        @if ($selected = $this->selectedActivity)
            <section class="ec-panel" wire:key="activity-details-{{ $selected['item']->id }}">
                <div class="ec-flex">
                    <div>
                        <div class="ec-muted">Activity Details</div>
                        <div class="ec-heading">
                            {{ $selected['item']->title }}
                        </div>
                    </div>

                    <button type="button"
                        wire:click="closeActivity"
                        class="ec-select">
                        Close
                    </button>
                </div>

                <form wire:submit="saveActivityDetails"
                    style="display:grid;gap:12px;margin-top:18px">

                    <label>
                        <div class="ec-muted">Assigned to</div>

                        <select wire:model="detailAssignee"
                            class="ec-select" style="width:100%">
                            <option value="">Unassigned</option>

                            @foreach ($selected['users'] as $user)
                                <option value="{{ $user->id }}">
                                    {{ $user->name }}
                                </option>
                            @endforeach
                        </select>

                        @error('detailAssignee')
                            <span style="color:#DC2626">{{ $message }}</span>
                        @enderror
                    </label>

                    <label>
                        <div class="ec-muted">Due date</div>
                        <input type="date"
                            wire:model="detailDueDate"
                            class="ec-select">
                        @error('detailDueDate')
                            <span style="color:#DC2626">{{ $message }}</span>
                        @enderror
                    </label>

                    <label>
                        <div class="ec-muted">Priority</div>
                        <select wire:model="detailPriority" class="ec-select">
                            <option value="low">Low</option>
                            <option value="normal">Normal</option>
                            <option value="high">High</option>
                        </select>
                        @error('detailPriority')
                            <span style="color:#DC2626">{{ $message }}</span>
                        @enderror
                    </label>

                    <label>
                        <div class="ec-muted">Activity notes</div>
                        <textarea wire:model="detailNotes"
                            class="ec-select" rows="3"
                            maxlength="2000"
                            style="width:100%"></textarea>
                        @error('detailNotes')
                            <span style="color:#DC2626">{{ $message }}</span>
                        @enderror
                    </label>

                    <div>
                        <button type="submit"
                            class="ec-button"
                            wire:loading.attr="disabled">
                            Save Changes
                        </button>
                    </div>
                </form>

                <div style="margin-top:24px">
                    <div class="ec-heading">Activity History</div>

                    @forelse ($selected['item']->logs as $log)
                        <div class="ec-row" style="padding:12px 0">
                            <div class="ec-task">
                                <div class="ec-title">
                                    {{ \Illuminate\Support\Str::headline($log->action) }}
                                </div>

                                <div class="ec-muted">
                                    {{ $log->user?->name ?? 'System or deleted user' }}
                                    · {{ $log->created_at->format('d M Y H:i') }}
                                </div>

                                @if ($log->previous_status !== $log->new_status)
                                    <div class="ec-muted">
                                        {{ \Illuminate\Support\Str::headline($log->previous_status ?? 'None') }}
                                        →
                                        {{ \Illuminate\Support\Str::headline($log->new_status ?? 'None') }}
                                    </div>
                                @endif

                                @if ($log->action === 'details_updated' && filled($log->notes))
                                    <details>
                                        <summary class="ec-muted">
                                            View change details
                                        </summary>
                                        <pre style="white-space:pre-wrap;overflow-wrap:anywhere;font-size:12px">{{ $log->notes }}</pre>
                                    </details>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="ec-muted" style="padding:12px 0">
                            No activity history yet.
                        </div>
                    @endforelse
                </div>
            </section>
        @endif

        <details class="ec-custom ec-panel">
            <summary class="ec-button ec-add-trigger"><span aria-hidden="true">+</span> Add Activity</summary>

            <form wire:submit="addCustomActivity"
                style="display:grid;gap:12px;margin-top:16px">

                <label>
                    <div class="ec-muted">Activity name</div>
                    <input type="text"
                        wire:model="customTitle"
                        class="ec-select"
                        maxlength="150"
                        style="width:100%"
                        placeholder="Enter activity name"
                        required>
                    @error('customTitle')
                        <span style="color:#DC2626">{{ $message }}</span>
                    @enderror
                </label>

                <label>
                    <div class="ec-muted">Category</div>
                    <select wire:model="customCategory"
                        class="ec-select" style="width:100%">
                        @foreach ($data['categories'] as $key => $name)
                            <option value="{{ $key }}">{{ $name }}</option>
                        @endforeach
                    </select>
                </label>

                <label>
                    <div class="ec-muted">Due date (optional)</div>
                    <input type="date"
                        wire:model="customDueDate"
                        class="ec-select">
                    @error('customDueDate')
                        <span style="color:#DC2626">{{ $message }}</span>
                    @enderror
                </label>

                <label>
                    <div class="ec-muted">Notes</div>
                    <textarea wire:model="customNotes"
                        class="ec-select"
                        maxlength="2000"
                        rows="3"
                        style="width:100%"></textarea>
                    @error('customNotes')
                        <span style="color:#DC2626">{{ $message }}</span>
                    @enderror
                </label>

                <label>
                    <input type="checkbox" wire:model="customRequired">
                    Required for event readiness
                </label>

                <div>
                    <button type="submit" class="ec-button"
                        wire:loading.attr="disabled">
                        Add Activity
                    </button>
                </div>
            </form>
        </details>


        @php
            $categoryIcons = [
                'event_setup' => 'heroicon-o-cog-6-tooth',
                'invitees_cards' => 'heroicon-o-users',
                'distribution' => 'heroicon-o-paper-airplane',
                'rsvp_attendance' => 'heroicon-o-calendar-days',
                'event_day' => 'heroicon-o-qr-code',
                'post_event' => 'heroicon-o-document-check',
            ];
        @endphp

        @foreach ($data['categories'] as $category => $title)
            @php
                $group = $data['items']->where('category', $category);
                $applicable = $group->where('status', '!=', 'not_applicable');
                $done = $applicable->where('status', 'completed')->count();
                $total = $applicable->count();
                $progress = $total > 0 ? floor($done * 100 / $total) : 0;

                $visible = $this->statusFilter === 'all'
                    ? $group
                    : $group->where('status', $this->statusFilter);
            @endphp

            @if ($visible->isNotEmpty())
                <details class="ec-panel ec-list"
                    wire:key="checklist-category-{{ $category }}"
                    @if ($loop->first || $this->statusFilter !== 'all') open @endif>
                    <summary>

                        <div class="ec-category-header">
                            <div class="ec-icon ec-icon-blue">
                                @svg(
                                    $categoryIcons[$category]
                                    ?? 'heroicon-o-clipboard-document-list',
                                    'w-5 h-5'
                                )
                            </div>

                            <div class="ec-category-title">
                                <div>{{ $title }}</div>
                                <div class="ec-muted">
                                    {{ $done }} of {{ $total }} completed
                                </div>
                            </div>

                            <strong>{{ $progress }}%</strong>
                        </div>

                        <div class="ec-bar">
                            <div style="width:{{ $progress }}%"></div>
                        </div>
                    </summary>

                    @foreach ($visible as $item)
                        <div class="ec-row" wire:key="checklist-item-{{ $item->id }}">
                            <div class="ec-task">
                                <div class="ec-title">{{ $item->title }}</div>
                                @if ($item->assignee)
                                    <div class="ec-muted">
                                        Assigned to: {{ $item->assignee->name }}
                                    </div>
                                @endif

                                @if ($item->due_at)
                                    <div class="ec-muted">
                                        Due: {{ $item->due_at->format('d M Y') }}
                                        @if ($item->due_at->isPast() && ! in_array($item->status, ['completed', 'not_applicable'], true))
                                            <span style="color:#C2410C">
                                                · Overdue
                                            </span>
                                        @endif
                                    </div>
                                @endif

                                @if (filled($item->notes))
                                    <div class="ec-muted">
                                        {{ $item->notes }}
                                    </div>
                                @endif

                                @if (filled($item->description))
                                    <div class="ec-muted" style="margin-top:4px">
                                        {{ $item->description }}
                                    </div>
                                @endif
                                <div class="ec-muted">
                                    {{ $item->verification_type === 'automatic'
                                        ? 'Automatic verification'
                                        : 'Manual confirmation' }}
                                    · {{ $item->is_required ? 'Required' : 'Optional' }}
                                </div>
                            </div>

                            @if ($activityUrl = $this->getActivityUrl($item->item_key))
                                <a href="{{ $activityUrl }}"
                                    class="ec-select"
                                    style="color:var(--blue);font-weight:600">
                                    Open Module →
                                </a>
                            @endif

                            <button type="button"
                                class="ec-select"
                                wire:click="openActivity({{ $item->id }})"
                                wire:loading.attr="disabled">
                                Details
                            </button>

                            @if (! $item->is_required && $item->verification_type === 'automatic')
                                <button type="button"
                                    class="ec-select"
                                    wire:loading.attr="disabled"
                                    wire:click="changeApplicability({{ $item->id }}, {{ $item->getRawOriginal('status') === 'not_applicable' ? 'true' : 'false' }})">
                                    {{ $item->getRawOriginal('status') === 'not_applicable'
                                        ? 'Include activity'
                                        : 'Exclude activity' }}
                                </button>
                            @endif

                            @if ($item->verification_type === 'manual')
                                <select class="ec-select"
                                    aria-label="{{ $item->title }}"
                                    wire:change="updateStatus({{ $item->id }}, $event.target.value)"
                                    wire:loading.attr="disabled">
                                    @foreach ($labels as $value => $label)
                                        @continue($item->is_required && $value === 'not_applicable')
                                        <option value="{{ $value }}"
                                            @selected($item->status === $value)>
                                            {{ $label }}
                                        </option>
                                    @endforeach
                                </select>
                            @else
                                <span class="ec-status ec-{{ $item->status }}">
                                    {{ $labels[$item->status] ?? 'Pending' }}
                                </span>
                            @endif
                        </div>
                    @endforeach
                </details>
            @endif
        @endforeach

        <div class="ec-panel">
            <div class="ec-flex">
                <div class="ec-heading">Post-Event Completion</div>
                <strong>{{ $post['percentage'] }}%</strong>
            </div>
            <div class="ec-bar">
                <div style="width:{{ $post['percentage'] }}%"></div>
            </div>
            <div class="ec-muted" style="margin-top:8px">
                Tracked separately from event preparation readiness.
            </div>
        </div>
    </div>
</x-filament-panels::page>
