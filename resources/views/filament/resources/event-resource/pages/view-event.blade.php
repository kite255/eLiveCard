<x-filament-panels::page>
    @php
        $event = $this->record;
        $user = auth()->user();

        $isCheckInOfficer = $user?->isCheckInOfficer() ?? false;
        $canManageEvent = $user?->canManageEvent($event) ?? false;
        $canCheckIn = $user?->canCheckInForEvent($event) ?? false;

        $eventImageUrl = $this->getEventImageUrl();
        $stats = $this->getWorkspaceStatCards();
        $quickActions = $this->getWorkspaceQuickActions();

        $selectedRelation = request()->query('relation');
        $selectedRelationLabels = [
            \App\Filament\Resources\EventResource::RELATION_ASSIGNED_USERS => 'Assigned Users',
            \App\Filament\Resources\EventResource::RELATION_CARD_TYPES => 'Card Types',
            \App\Filament\Resources\EventResource::RELATION_INVITEES => 'Invitees',
            \App\Filament\Resources\EventResource::RELATION_INVITEE_UPLOADS => 'Wishes & Photos',
            \App\Filament\Resources\EventResource::RELATION_CARD_TEMPLATES => 'Card Templates',
            \App\Filament\Resources\EventResource::RELATION_GENERATED_CARDS => 'Generated Cards',
            \App\Filament\Resources\EventResource::RELATION_MESSAGE_TEMPLATES => 'Message Templates',
            \App\Filament\Resources\EventResource::RELATION_MESSAGE_LOGS => 'Message Logs',
            \App\Filament\Resources\EventResource::RELATION_SMS_LOGS => 'SMS Logs',
            \App\Filament\Resources\EventResource::RELATION_CHECK_INS => 'Check-ins',
            \App\Filament\Resources\EventResource::RELATION_AUDIT_LOGS => 'Activity Log',
        ];
        $selectedRelationLabel = is_string($selectedRelation)
            ? ($selectedRelationLabels[$selectedRelation] ?? null)
            : null;
        $workspaceUrl = \App\Filament\Resources\EventResource::getUrl('view', [
            'record' => $event,
        ]);

        $officerExpectedGuests = (int) $event->invitees()->sum('allowed_guests');
        $officerCheckedInGuests = (int) $event->invitees()->sum('checked_in_count');
        $officerRemainingGuests = max(
            $officerExpectedGuests - $officerCheckedInGuests,
            0
        );
        $officerTransactions = (int) $event->checkIns()->count();

        $officerStats = [
            [
                'label' => 'Expected Guests',
                'value' => number_format($officerExpectedGuests),
                'description' => 'Total guest allowance',
                'icon' => 'heroicon-o-users',
                'tone' => 'blue',
            ],
            [
                'label' => 'Guests Checked In',
                'value' => number_format($officerCheckedInGuests),
                'description' => 'Guests admitted',
                'icon' => 'heroicon-o-check-badge',
                'tone' => 'green',
            ],
            [
                'label' => 'Remaining Guests',
                'value' => number_format($officerRemainingGuests),
                'description' => 'Guest capacity remaining',
                'icon' => 'heroicon-o-user-plus',
                'tone' => 'amber',
            ],
            [
                'label' => 'Transactions',
                'value' => number_format($officerTransactions),
                'description' => 'Recorded check-in attempts',
                'icon' => 'heroicon-o-clipboard-document-check',
                'tone' => 'sky',
            ],
        ];

        $officerQuickActions = [
            [
                'title' => 'Check-in Dashboard',
                'description' => 'Search guests and review gate activity',
                'hint' => $officerTransactions . ' transactions',
                'icon' => 'heroicon-o-chart-bar-square',
                'tone' => 'blue',
                'url' => \App\Filament\Resources\EventResource::getUrl(
                    'check-in-dashboard',
                    ['record' => $event]
                ),
                'new_tab' => false,
            ],
            [
                'title' => 'Gate Check-in',
                'description' => 'Scan and verify invitation QR codes',
                'hint' => 'Open scanner',
                'icon' => 'heroicon-o-qr-code',
                'tone' => 'orange',
                'url' => route('gate.check-in.entry', [
                    'event' => $event->getKey(),
                ]),
                'new_tab' => true,
            ],
        ];
    @endphp

    <style>
        .elive-workspace {
            --elive-blue: #213B73;
            --elive-orange: #FD9618;
            --elive-text: #111827;
            --elive-muted: #64748B;
            --elive-border: #E5E7EB;
            --elive-soft: #F8FAFC;
            width: 100%;
            min-width: 0;
            overflow-x: hidden;
        }

        .elive-workspace,
        .elive-workspace *,
        .elive-workspace *::before,
        .elive-workspace *::after {
            box-sizing: border-box;
        }

        .elive-workspace img,
        .elive-workspace svg,
        .elive-workspace video,
        .elive-workspace canvas {
            max-width: 100%;
        }

        .elive-workspace a,
        .elive-workspace button,
        .elive-workspace input,
        .elive-workspace select,
        .elive-workspace textarea {
            max-width: 100%;
        }

        .elive-card {
            min-width: 0;
            overflow: hidden;
            border: 1px solid var(--elive-border);
            border-radius: 18px;
            background: #FFFFFF;
            box-shadow: 0 8px 24px rgba(15, 23, 42, .05);
        }

        .elive-event-summary {
            display: flex;
            flex-direction: column;
            width: 100%;
            min-width: 0;
            gap: 20px;
            padding: 18px;
        }

        .elive-event-main {
            display: flex;
            align-items: flex-start;
            width: 100%;
            min-width: 0;
            gap: 18px;
        }

        .elive-event-image {
            width: 150px;
            height: 118px;
            flex-shrink: 0;
            overflow: hidden;
            border-radius: 14px;
            background: #EEF2F7;
        }

        .elive-event-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }

        .elive-event-image-placeholder {
            width: 100%;
            height: 100%;
            display: grid;
            place-items: center;
            color: #94A3B8;
        }

        .elive-event-image-placeholder svg {
            width: 38px;
            height: 38px;
        }

        .elive-event-copy {
            flex: 1 1 auto;
            width: 100%;
            min-width: 0;
            padding: 4px 0;
        }

        .elive-event-heading {
            display: flex;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        .elive-event-name {
            margin: 0;
            color: var(--elive-text);
            font-size: 22px;
            font-weight: 900;
            line-height: 1.25;
            overflow-wrap: break-word;
        }

        .elive-badge {
            display: inline-flex;
            align-items: center;
            min-height: 24px;
            padding: 4px 8px;
            border-radius: 8px;
            font-size: 10px;
            font-weight: 900;
        }

        .elive-badge-type {
            color: #1D4ED8;
            background: #DBEAFE;
        }

        .elive-badge-status {
            color: #475569;
            background: #F1F5F9;
        }

        .elive-status-success {
            color: #15803D;
            background: #DCFCE7;
        }

        .elive-status-info {
            color: #0369A1;
            background: #E0F2FE;
        }

        .elive-status-danger {
            color: #B91C1C;
            background: #FEE2E2;
        }

        .elive-status-warning {
            color: #C2410C;
            background: #FFEDD5;
        }

        .elive-status-gray {
            color: #475569;
            background: #F1F5F9;
        }

        .elive-event-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 10px 20px;
            margin-top: 15px;
            color: #475569;
            font-size: 12px;
            font-weight: 700;
        }

        .elive-event-meta-item {
            display: inline-flex;
            align-items: center;
            min-width: 0;
            gap: 6px;
            overflow-wrap: break-word;
        }

        .elive-event-meta-item svg {
            width: 16px;
            height: 16px;
            flex: 0 0 16px;
            color: #64748B;
        }

        .elive-event-actions {
            display: flex;
            flex-wrap: wrap;
            align-content: flex-start;
            gap: 10px;
            padding-top: 16px;
            border-top: 1px solid #E5E7EB;
        }

        .elive-event-actions > * {
            flex: 0 1 190px;
        }

        .elive-action-button {
            width: 100%;
            min-height: 46px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 10px 14px;
            border: 1px solid #DDE4EE;
            border-radius: 9px;
            color: var(--elive-text);
            background: #FFFFFF;
            font-size: 11px;
            font-weight: 900;
            text-align: center;
            text-decoration: none;
            overflow-wrap: anywhere;
            transition: .18s ease;
        }

        .elive-action-button:hover {
            transform: translateY(-1px);
            box-shadow: 0 7px 16px rgba(15, 23, 42, .08);
        }

        .elive-action-button svg {
            width: 16px;
            height: 16px;
        }

        .elive-action-primary {
            color: #FFFFFF;
            border-color: var(--elive-blue);
            background: var(--elive-blue);
        }

        .elive-action-success {
            color: #15803D;
            border-color: #86EFAC;
        }

        .elive-action-warning {
            color: #EA580C;
            border-color: #FDBA74;
        }

        .elive-stats-grid {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 12px;
        }

        .elive-stats-grid.elive-officer-stats {
            grid-template-columns: repeat(4, minmax(0, 1fr));
        }

        .elive-officer-stats + .elive-quick-wrap .elive-quick-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .elive-stat {
            display: flex;
            align-items: center;
            gap: 13px;
            min-width: 0;
            padding: 16px;
        }

        .elive-stat-icon,
        .elive-quick-icon {
            display: grid;
            place-items: center;
            flex-shrink: 0;
            border-radius: 999px;
        }

        .elive-stat-icon {
            width: 46px;
            height: 46px;
        }

        .elive-stat-icon svg {
            width: 23px;
            height: 23px;
        }

        .elive-tone-blue { color: #2563EB; background: #E8F0FF; }
        .elive-tone-green { color: #16A34A; background: #E8F8ED; }
        .elive-tone-amber { color: #F59E0B; background: #FFF3D6; }
        .elive-tone-purple { color: #7C3AED; background: #F0E8FF; }
        .elive-tone-sky { color: #0284C7; background: #E5F5FF; }
        .elive-tone-orange { color: #EA580C; background: #FFF0E4; }
        .elive-tone-red { color: #DC2626; background: #FEE2E2; }

        .elive-stat-copy {
            min-width: 0;
        }

        .elive-stat-label {
            color: #475569;
            font-size: 10px;
            font-weight: 800;
        }

        .elive-stat-value {
            margin-top: 2px;
            color: var(--elive-text);
            font-size: 22px;
            font-weight: 900;
            line-height: 1;
        }

        .elive-stat-description {
            margin-top: 5px;
            color: #64748B;
            font-size: 10px;
            font-weight: 700;
        }

        .elive-quick-wrap {
            overflow: hidden;
        }

        .elive-section-header {
            padding: 15px 17px 10px;
        }

        .elive-section-title {
            margin: 0;
            color: var(--elive-text);
            font-size: 14px;
            font-weight: 900;
        }

        .elive-section-description {
            margin-top: 3px;
            color: var(--elive-muted);
            font-size: 10px;
            font-weight: 600;
        }

        .elive-quick-grid {
            display: grid;
            grid-template-columns: repeat(5, minmax(0, 1fr));
            gap: 9px;
            padding: 0 14px 14px;
        }

        .elive-quick-action {
            min-width: 0;
            min-height: 78px;
            display: flex;
            align-items: center;
            gap: 11px;
            padding: 11px;
            border: 1px solid #E5E7EB;
            border-radius: 12px;
            color: inherit;
            background: #FFFFFF;
            text-decoration: none;
            transition: .18s ease;
        }

        .elive-quick-action:hover {
            transform: translateY(-1px);
            border-color: #CBD5E1;
            box-shadow: 0 8px 18px rgba(15, 23, 42, .06);
        }

        .elive-quick-icon {
            width: 38px;
            height: 38px;
        }

        .elive-quick-icon svg {
            width: 19px;
            height: 19px;
        }

        .elive-quick-copy {
            min-width: 0;
        }

        .elive-quick-title {
            display: block;
            color: var(--elive-text);
            font-size: 11px;
            font-weight: 900;
            line-height: 1.35;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .elive-quick-description {
            display: block;
            margin-top: 3px;
            color: var(--elive-muted);
            font-size: 9px;
            font-weight: 600;
            line-height: 1.4;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        .elive-quick-hint {
            display: inline-flex;
            margin-top: 5px;
            padding: 3px 6px;
            border-radius: 7px;
            color: #475569;
            background: #F1F5F9;
            font-size: 8px;
            font-weight: 900;
            line-height: 1;
        }

        .elive-relations {
            min-width: 0;
            padding: 16px;
        }

        .elive-relation-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 14px;
            margin-bottom: 14px;
        }

        .elive-relation-heading {
            min-width: 0;
        }

        .elive-relation-title {
            margin: 0;
            color: var(--elive-text);
            font-size: 16px;
            font-weight: 900;
        }

        .elive-relation-description {
            margin-top: 3px;
            color: var(--elive-muted);
            font-size: 10px;
            font-weight: 600;
        }

        .elive-back-button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            gap: 7px;
            min-height: 38px;
            padding: 8px 12px;
            border: 1px solid #DDE4EE;
            border-radius: 9px;
            color: var(--elive-blue);
            background: #FFFFFF;
            font-size: 10px;
            font-weight: 900;
            text-decoration: none;
        }

        .elive-back-button svg {
            width: 15px;
            height: 15px;
        }

        @media (max-width: 1450px) {
            .elive-stats-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .elive-stats-grid.elive-officer-stats {
                grid-template-columns: repeat(4, minmax(0, 1fr));
            }

            .elive-quick-grid {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }

            .elive-officer-stats + .elive-quick-wrap .elive-quick-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }
        }

        @media (max-width: 1180px) {
            .elive-event-actions > * {
                flex-basis: min(190px, calc(50% - 5px));
            }

            .elive-stats-grid,
            .elive-stats-grid.elive-officer-stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .elive-relations {
                grid-column: 1 / -1;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }
        }

        @media (max-width: 860px) {
            .elive-event-summary {
                gap: 16px;
                padding: 16px;
            }

            .elive-event-main {
                align-items: flex-start;
            }

            .elive-event-image {
                width: 128px;
                height: 108px;
            }

            .elive-event-meta {
                gap: 10px 14px;
            }

            .elive-quick-grid,
            .elive-officer-stats + .elive-quick-wrap .elive-quick-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .elive-stat {
                padding: 14px;
            }
        }

        @media (max-width: 640px) {
            .elive-workspace {
                margin-inline: 0;
            }

            .elive-card {
                border-radius: 16px;
            }

            .elive-event-summary {
                padding: 14px;
            }

            .elive-event-main {
                flex-direction: column;
                gap: 14px;
            }

            .elive-event-image {
                width: 100%;
                height: clamp(180px, 54vw, 240px);
                border-radius: 12px;
            }

            .elive-event-copy {
                width: 100%;
                padding: 0;
            }

            .elive-event-name {
                font-size: 20px;
                overflow-wrap: anywhere;
            }

            .elive-event-meta {
                display: grid;
                grid-template-columns: 1fr;
                gap: 10px;
                margin-top: 14px;
                font-size: 12px;
            }

            .elive-event-actions > * {
                flex: 1 1 100%;
            }

            .elive-event-actions,
            .elive-stats-grid,
            .elive-stats-grid.elive-officer-stats,
            .elive-quick-grid,
            .elive-officer-stats + .elive-quick-wrap .elive-quick-grid,
            .elive-event-actions {
                gap: 9px;
                padding-top: 14px;
            }

            .elive-action-button {
                min-height: 48px;
                padding: 12px 14px;
                font-size: 12px;
            }

            .elive-stat {
                min-height: 86px;
            }

            .elive-stat-icon {
                width: 44px;
                height: 44px;
            }

            .elive-stat-value {
                font-size: 24px;
            }

            .elive-section-header {
                padding: 14px 14px 10px;
            }

            .elive-quick-grid {
                gap: 10px;
                padding: 0 12px 12px;
            }

            .elive-quick-action {
                min-height: 76px;
                padding: 12px;
            }

            .elive-quick-icon {
                width: 42px;
                height: 42px;
            }

            .elive-info-card {
                padding: 14px;
            }

            .elive-info-row {
                flex-direction: column;
                gap: 5px;
                font-size: 11px;
            }

            .elive-info-value {
                width: 100%;
                text-align: left;
                overflow-wrap: anywhere;
            }

            .elive-relations {
                width: 100%;
                padding: 12px;
                overflow-x: auto;
                -webkit-overflow-scrolling: touch;
            }

            .elive-relation-header {
                align-items: flex-start;
                flex-direction: column;
            }

            .elive-back-button {
                width: 100%;
            }
        }

        @media (max-width: 390px) {
            .elive-event-summary {
                padding: 12px;
            }

            .elive-event-name {
                font-size: 18px;
            }

            .elive-stat {
                padding: 12px;
            }

            .elive-stat-value {
                font-size: 22px;
            }

            .elive-action-button {
                font-size: 11px;
            }
        }

        .dark .elive-card,
        .dark .elive-quick-action {
            border-color: #374151;
            background: #111827;
        }

        .dark .elive-event-name,
        .dark .elive-stat-value,
        .dark .elive-section-title,
        .dark .elive-quick-title,
        .dark .elive-info-heading,
        .dark .elive-info-value {
            color: #FFFFFF;
        }

        .dark .elive-event-actions {
            border-color: #374151;
        }

        .dark .elive-action-button {
            border-color: #4B5563;
            color: #E5E7EB;
            background: #111827;
        }

        .dark .elive-action-primary {
            color: #FFFFFF;
            border-color: #31589F;
            background: #213B73;
        }

        .dark .elive-quick-hint {
            color: #CBD5E1;
            background: #1F2937;
        }

        .dark .elive-relation-title {
            color: #FFFFFF;
        }

        .dark .elive-back-button {
            border-color: #4B5563;
            color: #FFFFFF;
            background: #111827;
        }

        #gate-scanner-links { padding: 14px 16px; }
        #gate-scanner-links summary { cursor: pointer; font-weight: 600; }
        #gate-scanner-links .scanner-body { display: grid; gap: 12px; margin-top: 12px; }
        #gate-scanner-links .scanner-general, #gate-scanner-links .scanner-row { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px 16px; }
        #gate-scanner-links .scanner-individual { border-top: 1px solid #e2e8f0; padding-top: 12px; }
        #gate-scanner-links .scanner-heading { font-size: 14px; font-weight: 600; }
        #gate-scanner-links .scanner-caption { font-size: 12px; color: #64748b; margin-top: 2px; }
        #gate-scanner-links .scanner-form { display: flex; align-items: flex-end; flex-wrap: wrap; gap: 8px; margin: 10px 0; }
        #gate-scanner-links .scanner-field { flex: 0 1 220px; min-width: 120px; }
        #gate-scanner-links .scanner-field label { display: block; font-size: 12px; margin-bottom: 4px; }
        #gate-scanner-links .scanner-field input { width: 100%; height: 36px; border: 1px solid #cbd5e1; border-radius: 7px; padding: 6px 10px; background: transparent; color: inherit; font-size: 13px; }
        #gate-scanner-links .scanner-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 6px; }
        #gate-scanner-links .scanner-btn { display: inline-flex; flex: 0 0 auto; width: auto; min-width: 0; align-items: center; justify-content: center; gap: 6px; height: 36px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 7px; font-size: 12px; font-weight: 600; color: #213B73; background: transparent; white-space: nowrap; cursor: pointer; }
        #gate-scanner-links .scanner-btn:hover { background: #f1f5f9; }
        #gate-scanner-links .scanner-btn:focus-visible { outline: 2px solid #FD9618; outline-offset: 2px; }
        #gate-scanner-links .scanner-btn:disabled { opacity: .5; cursor: not-allowed; }
        #gate-scanner-links .scanner-btn svg { width: 17px; height: 17px; flex: none; }
        #gate-scanner-links .scanner-primary { background: #213B73; color: white; border-color: #213B73; }
        #gate-scanner-links .scanner-primary:hover { background: #172d5a; }
        #gate-scanner-links .scanner-icon { width: 36px; padding: 0; }
        #gate-scanner-links .scanner-share { color: #15803d; }
        #gate-scanner-links .scanner-danger { color: #b91c1c; }
        #gate-scanner-links .scanner-row { border-top: 1px solid #e2e8f0; padding: 8px 0; }
        #gate-scanner-links .scanner-person { flex: 1 1 140px; min-width: 0; overflow-wrap: anywhere; }
        #gate-scanner-links .scanner-status { font-size: 12px; color: #15803d; }
        #gate-scanner-links .scanner-revoked { color: #64748b; }
        #gate-scanner-links .scanner-error { color: #b91c1c; font-size: 12px; }
        .dark #gate-scanner-links .scanner-individual, .dark #gate-scanner-links .scanner-row { border-color: #374151; }
        .dark #gate-scanner-links .scanner-caption, .dark #gate-scanner-links .scanner-revoked { color: #94a3b8; }
        .dark #gate-scanner-links .scanner-field input, .dark #gate-scanner-links .scanner-btn { border-color: #475569; }
        .dark #gate-scanner-links .scanner-btn:not(.scanner-primary) { color: #bfdbfe; }
        .dark #gate-scanner-links .scanner-btn:not(.scanner-primary):hover { background: #334155; }
        .dark #gate-scanner-links .scanner-share, .dark #gate-scanner-links .scanner-status:not(.scanner-revoked) { color: #86efac; }
        .dark #gate-scanner-links .scanner-danger, .dark #gate-scanner-links .scanner-error { color: #fca5a5; }
        @media (max-width: 640px) {
            #gate-scanner-links { padding: 12px; }
            #gate-scanner-links .scanner-field { flex: 1 1 135px; }
            #gate-scanner-links .scanner-btn { height: 44px; }
            #gate-scanner-links .scanner-icon { width: 44px; }
        }

    </style>

    <div class="elive-workspace space-y-4">
        <section class="elive-card elive-event-summary">
            <div class="elive-event-main">
                <div class="elive-event-image">
                    @if ($eventImageUrl)
                        <img
                            src="{{ $eventImageUrl }}"
                            alt="{{ $this->getEventName() }}"
                        >
                    @else
                        <div class="elive-event-image-placeholder">
                            @svg('heroicon-o-photo')
                        </div>
                    @endif
                </div>

                <div class="elive-event-copy">
                    <div class="elive-event-heading">
                        <h2 class="elive-event-name">
                            {{ $this->getEventName() }}
                        </h2>

                        <span class="elive-badge elive-badge-status elive-status-{{ $this->getStatusColor() }}">
                            {{ $this->getStatusLabel() }}
                        </span>
                    </div>

                    <div class="mt-2">
                        <span class="elive-badge elive-badge-type">
                            {{ $this->getEventTypeLabel() }}
                        </span>
                    </div>

                    <div class="elive-event-meta">
                        <span class="elive-event-meta-item">
                            @svg('heroicon-o-calendar-days')
                            {{ $this->getFormattedEventDate() }}
                        </span>

                        <span class="elive-event-meta-item">
                            @svg('heroicon-o-clock')
                            {{ $this->getFormattedEventTime() }}
                        </span>

                        <span class="elive-event-meta-item">
                            @svg('heroicon-o-map-pin')
                            {{ $this->getVenueName() }}
                        </span>

                        <span class="elive-event-meta-item">
                            @svg('heroicon-o-user')
                            Event Owner: {{ $this->getEventOwnerName() }}
                        </span>

                        <span class="elive-event-meta-item">
                            @svg('heroicon-o-phone')
                            {{ $this->getOrganizerPhone() }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="elive-event-actions">
                @if ($isCheckInOfficer)
                    @if ($canCheckIn)
                        <a
                            href="{{ \App\Filament\Resources\EventResource::getUrl(
                                'check-in-dashboard',
                                ['record' => $event]
                            ) }}"
                            class="elive-action-button elive-action-primary"
                        >
                            @svg('heroicon-o-chart-bar-square')
                            Check-in Dashboard
                        </a>

                        <a
                            href="{{ route('gate.check-in.entry', [
                                'event' => $event->getKey(),
                            ]) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="elive-action-button elive-action-warning"
                        >
                            @svg('heroicon-o-qr-code')
                            Gate Check-in
                        </a>
                    @endif
                @else
                    @if ($this->canEditEvent())
                        <a
                            href="{{ $this->getEditEventUrl() }}"
                            class="elive-action-button"
                        >
                            @svg('heroicon-o-pencil-square')
                            Edit Event
                        </a>
                    @endif

                    @if ($this->canSendEventMessages())
                        <a
                            href="{{ $this->getMessageCenterUrl() }}"
                            class="elive-action-button elive-action-primary"
                        >
                            @svg('heroicon-o-envelope')
                            Message Center
                        </a>
                    @endif

                    <a
                        href="{{ $this->getInviteeResponsesUrl() }}"
                        class="elive-action-button elive-action-success"
                    >
                        @svg('heroicon-o-chat-bubble-left-right')
                        RSVP Responses
                    </a>

                    @if ($canCheckIn)
                        <a
                            href="{{ $this->getGateCheckInUrl() }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="elive-action-button elive-action-warning"
                        >
                            @svg('heroicon-o-qr-code')
                            Gate Check-in
                        </a>
                    @endif
                @endif

                @if ($canManageEvent)
                    <a href="#gate-scanner-links" class="elive-action-button" x-on:click.prevent="const section = document.getElementById('gate-scanner-links'); section.querySelector('details').open = true; section.scrollIntoView({block: 'nearest'})">
                        @svg('heroicon-o-link')
                        Scanner Links
                    </a>
                @endif
            </div>
        </section>

        @if ($canManageEvent)
            <section id="gate-scanner-links" class="elive-card elive-quick-wrap">
                <details>
                    <summary class="cursor-pointer font-semibold text-gray-900 dark:text-white">Gate Scanner Links</summary>
                    <div class="scanner-body">
                        <div class="scanner-general">
                            <div><h3 class="scanner-heading">General shared link</h3><p class="scanner-caption">One no-login link for this event. Scans are not individually attributed.</p></div>
                @if ($canManageEvent && $event->gateShareUrl())
                    <div
                        x-data="{
                            scannerUrl: @js($event->gateShareUrl()),
                            copied: false,
                            async copyScanner() {
                                try {
                                    await navigator.clipboard.writeText(this.scannerUrl);
                                    this.copied = true;
                                } catch (error) {
                                    window.prompt('Copy the event scanner link:', this.scannerUrl);
                                }
                            },
                            shareScanner() {
                                const message = 'eLive Card Gate Scanner - ' + @js($event->title) + '\\n' + this.scannerUrl;
                                window.open('https://wa.me/?text=' + encodeURIComponent(message), '_blank', 'noopener,noreferrer');
                            }
                        }"
                        class="scanner-actions"
                    >
                        <button type="button" class="scanner-btn" x-on:click="copyScanner()">
                            @svg('heroicon-o-clipboard-document')
                            <span x-text="copied ? 'Link Copied' : 'Copy Scanner Link'"></span>
                        </button>
                        <button type="button" class="scanner-btn scanner-share" x-on:click="shareScanner()">
                            @svg('heroicon-o-share')
                            Share Scanner
                        </button>
                        <button
                            type="button"
                            class="scanner-btn"
                            wire:click="disableGateShare"
                            wire:confirm="Disable the general scanner link? Individual officer links remain active."
                        >
                            Disable General Link
                        </button>
                    </div>
                @elseif ($canManageEvent)
                    <button
                        type="button"
                        class="scanner-btn scanner-primary"
                        wire:click="enableGateShare"
                        wire:loading.attr="disabled"
                        wire:target="enableGateShare"
                    >
                        @svg('heroicon-o-link')
                        Create General Scanner Link
                    </button>
                @endif

                        </div>
            <div class="scanner-individual">
                <h2 class="scanner-heading">Individual scanner links</h2>
                <p class="scanner-caption">Assign a private link to each officer for individual scan history.</p>
                <form wire:submit="createGateOfficerLink" class="scanner-form">
                    <div class="scanner-field">
                        <label for="gateOfficerName" >Officer name</label>
                        <input id="gateOfficerName" wire:model="gateOfficerName" required maxlength="100"  />
                        @error('gateOfficerName') <p class="scanner-error">{{ $message }}</p> @enderror
                    </div>
                    <div class="scanner-field">
                        <label for="gateOfficerEntrance" >Entrance (optional)</label>
                        <input id="gateOfficerEntrance" wire:model="gateOfficerEntrance" maxlength="100"  />
                        @error('gateOfficerEntrance') <p class="scanner-error">{{ $message }}</p> @enderror
                    </div>
                    <button type="submit" wire:loading.attr="disabled" class="scanner-btn scanner-primary">Create Officer Link</button>
                </form>
                @foreach (\App\Models\GateOfficerLink::query()->where('event_id', $event->getKey())->latest('id')->get() as $officer)
                    <div wire:key="gate-officer-{{ $officer->id }}" class="scanner-row">
                        <div class="scanner-person">
                            <p class="scanner-heading">{{ $officer->name }} @if($officer->gate_name) · {{ $officer->gate_name }} @endif</p>
                            <p class="scanner-status {{ $officer->revoked_at ? 'scanner-revoked' : '' }}">{{ $officer->revoked_at ? 'Revoked' : 'Active' }}</p>
                        </div>
                        @unless($officer->revoked_at)
                            <div x-data="{ url: @js($officer->scannerUrl()), copied: false, async copyLink() { try { await navigator.clipboard.writeText(this.url); this.copied = true } catch (e) { window.prompt('Copy scanner link:', this.url) } }, shareLink() { window.open('https://wa.me/?text=' + encodeURIComponent('eLive Card Gate Scanner - ' + @js($event->title) + '\n' + this.url), '_blank', 'noopener,noreferrer') } }" class="scanner-actions">
                                <button type="button" class="scanner-btn scanner-icon" x-on:click="copyLink()" :title="copied ? 'Copied' : 'Copy link'" :aria-label="copied ? 'Copied' : 'Copy link'"><span x-show="!copied">@svg('heroicon-o-clipboard-document')</span><span x-show="copied" x-cloak>@svg('heroicon-o-check')</span></button>
                                <button type="button" class="scanner-btn scanner-icon scanner-share" x-on:click="shareLink()" title="Share via WhatsApp" aria-label="Share via WhatsApp">@svg('heroicon-o-share')</button>
                                <a href="{{ $officer->scannerUrl() }}" target="_blank" rel="noopener noreferrer" class="scanner-btn scanner-icon" title="Open scanner" aria-label="Open scanner">@svg('heroicon-o-arrow-top-right-on-square')</a>
                                <button type="button" class="scanner-btn scanner-icon scanner-danger" wire:click="revokeGateOfficerLink({{ $officer->id }})" wire:confirm="Revoke this officer link?" title="Revoke link" aria-label="Revoke link">@svg('heroicon-o-no-symbol')</button>
                            </div>
                        @endunless
                    </div>
                @endforeach
            </div>


                    </div>
                </details>
            </section>
        @endif

        <section class="elive-stats-grid {{ $isCheckInOfficer ? 'elive-officer-stats' : '' }}">
            @foreach (($isCheckInOfficer ? $officerStats : $stats) as $stat)
                <article class="elive-card elive-stat">
                    <span class="elive-stat-icon elive-tone-{{ $stat['tone'] }}">
                        @svg($stat['icon'])
                    </span>

                    <div class="elive-stat-copy">
                        <div class="elive-stat-label">
                            {{ $stat['label'] }}
                        </div>

                        <div class="elive-stat-value">
                            {{ $stat['value'] }}
                        </div>

                        <div class="elive-stat-description">
                            {{ $stat['description'] }}
                        </div>
                    </div>
                </article>
            @endforeach
        </section>

        <section class="elive-card elive-quick-wrap">
            <div class="elive-section-header">
                <h3 class="elive-section-title">Quick Actions</h3>
                <p class="elive-section-description">
                    {{ $isCheckInOfficer
                        ? 'Use the assigned gate tools for this event.'
                        : 'Manage the complete event workflow from one place.'
                    }}
                </p>
            </div>

            <div class="elive-quick-grid">
                @foreach (($isCheckInOfficer ? $officerQuickActions : $quickActions) as $action)
                    <a
                        href="{{ $action['url'] }}"
                        @if (($action['new_tab'] ?? false) === true)
                            target="_blank"
                            rel="noopener noreferrer"
                        @endif
                        class="elive-quick-action"
                    >
                        <span class="elive-quick-icon elive-tone-{{ $action['tone'] }}">
                            @svg($action['icon'])
                        </span>

                        <span class="elive-quick-copy">
                            <span class="elive-quick-title">
                                {{ $action['title'] }}
                            </span>

                            <span class="elive-quick-description">
                                {{ $action['description'] }}
                            </span>

                            @if (filled($action['hint'] ?? null))
                                <span class="elive-quick-hint">
                                    {{ $action['hint'] }}
                                </span>
                            @endif
                        </span>
                    </a>
                @endforeach
            </div>
        </section>

        @if (! $isCheckInOfficer && filled($selectedRelationLabel))
            @if (count($relationManagers = $this->getRelationManagers()))
                <section class="elive-card elive-relations">
                    <div class="elive-relation-header">
                        <div class="elive-relation-heading">
                            <h3 class="elive-relation-title">
                                {{ $selectedRelationLabel }}
                            </h3>

                            <p class="elive-relation-description">
                                Manage {{ strtolower($selectedRelationLabel) }} for
                                {{ $this->getEventName() }}.
                            </p>
                        </div>

                        <a href="{{ $workspaceUrl }}" class="elive-back-button">
                            @svg('heroicon-o-arrow-left')
                            Back to Workspace
                        </a>
                    </div>

                    <x-filament-panels::resources.relation-managers
                        :active-manager="$this->activeRelationManager"
                        :managers="$relationManagers"
                        :owner-record="$record"
                        :page-class="static::class"
                    />
                </section>
            @endif
        @endif
    </div>
</x-filament-panels::page>
