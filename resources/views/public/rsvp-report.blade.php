<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <meta name="robots" content="noindex, nofollow, noarchive">

    <title>{{ $event->title }} - RSVP Report</title>

    <style>
        :root {
            --elive-blue: #213B73;
            --elive-orange: #FD9618;
            --text: #111827;
            --muted: #64748B;
            --background: #F8FAFC;
            --white: #FFFFFF;
            --border: #E2E8F0;
            --green: #15803D;
            --green-bg: #DCFCE7;
            --red: #B91C1C;
            --red-bg: #FEE2E2;
            --amber: #C2410C;
            --amber-bg: #FFF7ED;
        }

        * {
            box-sizing: border-box;
        }

        html {
            color-scheme: light;
        }

        body {
            margin: 0;
            background: var(--background);
            color: var(--text);
            font-family: Inter, ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
        }

        a {
            color: inherit;
        }

        button,
        input,
        select {
            font: inherit;
        }

        .page {
            width: min(1180px, calc(100% - 32px));
            margin: 28px auto 48px;
        }

        .hero,
        .panel,
        .stat {
            border: 1px solid var(--border);
            background: var(--white);
            box-shadow: 0 10px 30px rgba(15, 23, 42, .05);
        }

        .hero {
            border-radius: 22px;
            overflow: hidden;
        }

        .hero-top {
            padding: 28px;
            background: var(--elive-blue);
            color: var(--white);
        }

        .hero-title-row {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 24px;
        }

        .hero-title-content {
            min-width: 0;
            flex: 1 1 auto;
        }

        .hero-logo-wrap {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            padding: 0;
            border: 0;
            border-radius: 0;
            background: transparent;
            box-shadow: none;
        }

        .hero-logo {
            display: block;
            width: auto;
            height: 46px;
            max-width: 200px;
            object-fit: contain;
            background: transparent;
            filter: none;
            opacity: 1;
            mix-blend-mode: normal;
        }

        .hero-report-label {
            display: none;
        }

        .eyebrow {
            color: #FD9618;
            font-size: 12px;
            font-weight: 900;
            letter-spacing: .08em;
            text-transform: uppercase;
        }

        h1 {
            margin: 8px 0 6px;
            font-size: clamp(26px, 4vw, 38px);
            line-height: 1.15;
        }

        .hero-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 8px 16px;
            color: rgba(255, 255, 255, .82);
            font-size: 14px;
        }

        .hero-bottom {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 12px;
            padding: 16px 20px;
            color: var(--muted);
            font-size: 13px;
        }

        .stats {
            display: grid;
            grid-template-columns: repeat(6, minmax(0, 1fr));
            gap: 12px;
            margin: 18px 0;
        }

        .stat {
            padding: 17px;
            border-radius: 16px;
        }

        .stat strong {
            display: block;
            color: var(--elive-blue);
            font-size: 28px;
            line-height: 1;
        }

        .stat span {
            display: block;
            margin-top: 7px;
            color: var(--muted);
            font-size: 12px;
            font-weight: 800;
        }

        /* Consistent, understated card-type summary alongside the RSVP KPIs. */
        .card-types-summary {
            grid-column: 1 / -1;
            min-width: 0;
            padding: 16px 18px;
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 16px;
        }
        .card-types-summary-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 12px;
        }
        .card-types-summary h2 {
            margin: 0;
            color: var(--elive-blue);
            font-size: 14px;
            font-weight: 800;
            letter-spacing: -0.01em;
        }
        .card-types-summary-total {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex: 0 0 auto;
            min-width: 32px;
            min-height: 27px;
            padding: 3px 9px;
            border: 1px solid #DCE8F8;
            border-radius: 8px;
            background: #EFF6FF;
            color: var(--elive-blue);
            font-size: 13px;
            font-weight: 800;
            font-variant-numeric: tabular-nums;
        }
        .card-types-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(min(170px, 100%), 1fr));
            gap: 10px;
        }
        .card-type-grid-item {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            min-width: 0;
            padding: 12px 14px;
            border: 1px solid #E2E8F0;
            border-radius: 11px;
            background: #F8FAFC;
        }
        .card-type-grid-name {
            min-width: 0;
            color: var(--text);
            font-size: 13px;
            font-weight: 650;
            line-height: 1.35;
            overflow-wrap: anywhere;
        }
        .card-type-grid-count {
            flex: 0 0 auto;
            color: var(--elive-blue);
            font-size: 22px;
            font-weight: 800;
            line-height: 1;
            letter-spacing: -0.02em;
            font-variant-numeric: tabular-nums;
        }
        .card-type-empty {
            color: var(--muted);
            font-size: 12px;
        }
        @media (max-width: 760px) {
            .card-types-summary { padding: 12px; border-radius: 12px; }
            .card-types-summary-header { margin-bottom: 10px; }
            .card-types-summary h2 { font-size: 13px; }
            .card-types-grid {
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 8px;
            }
            .card-type-grid-item { padding: 10px; gap: 6px; }
            .card-type-grid-name { font-size: 12px; }
            .card-type-grid-count { font-size: 18px; }
        }
        @media (max-width: 330px) {
            .card-types-grid { grid-template-columns: 1fr; }
        }

        .panel {
            border-radius: 20px;
            overflow: hidden;
        }

        .panel-heading {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            padding: 18px 20px;
            border-bottom: 1px solid var(--border);
        }

        .panel-heading h2 {
            margin: 0;
            color: var(--elive-blue);
            font-size: 18px;
        }

        .panel-heading p {
            margin: 4px 0 0;
            color: var(--muted);
            font-size: 13px;
        }

        .filters {
            display: grid;
            grid-template-columns: minmax(220px, 1fr) 200px auto;
            gap: 10px;
            padding: 16px 20px;
            background: #F8FAFC;
            border-bottom: 1px solid var(--border);
        }

        .input,
        .select,
        .button {
            min-height: 42px;
            border-radius: 11px;
        }

        .input,
        .select {
            width: 100%;
            border: 1px solid #CBD5E1;
            background: var(--white);
            color: var(--text);
            padding: 0 12px;
            outline: none;
        }

        .input:focus,
        .select:focus {
            border-color: var(--elive-blue);
            box-shadow: 0 0 0 3px rgba(33, 59, 115, .12);
        }

        .button {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid var(--elive-blue);
            background: var(--elive-blue);
            color: var(--white);
            padding: 0 16px;
            text-decoration: none;
            font-size: 13px;
            font-weight: 800;
            cursor: pointer;
        }

        .button.secondary {
            border-color: #CBD5E1;
            background: var(--white);
            color: #334155;
        }

        .table-wrap {
            overflow-x: auto;
        }

        table {
            width: 100%;
            min-width: 980px;
            border-collapse: collapse;
        }

        th,
        td {
            padding: 13px 14px;
            border-bottom: 1px solid var(--border);
            text-align: left;
            vertical-align: middle;
            font-size: 13px;
        }

        th {
            background: #F8FAFC;
            color: #475569;
            font-size: 11px;
            font-weight: 900;
            letter-spacing: .03em;
            text-transform: uppercase;
            white-space: nowrap;
        }

        tbody tr:hover {
            background: #FCFDFE;
        }

        tbody tr:last-child td {
            border-bottom: 0;
        }

        .name {
            font-weight: 850;
            color: #0F172A;
        }

        .subtle {
            margin-top: 3px;
            color: var(--muted);
            font-size: 11px;
        }

        .badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            padding: 6px 9px;
            font-size: 11px;
            font-weight: 850;
            white-space: nowrap;
        }

        .badge.attending {
            background: var(--green-bg);
            color: var(--green);
        }

        .badge.not-attending {
            background: var(--red-bg);
            color: var(--red);
        }

        .badge.pending {
            background: var(--amber-bg);
            color: var(--amber);
        }

        .comment {
            max-width: 240px;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
        }

        .empty {
            padding: 44px 20px;
            text-align: center;
            color: var(--muted);
        }

        .pagination {
            padding: 14px 20px;
            border-top: 1px solid var(--border);
        }

        .pagination-page-size {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 8px;
            padding: 10px 16px 2px;
            font-size: 12px;
            color: var(--muted);
        }
        .pagination-page-size select {
            min-height: 32px;
            padding: 4px 8px;
            background: #fff;
            border: 1px solid var(--border);
            border-radius: 7px;
            color: var(--text);
            font: inherit;
        }
        @media (max-width: 760px) {
            .pagination-page-size { padding: 8px 10px 2px; font-size: 11px; }
            .pagination-page-size select { min-height: 30px; }
        }

        .pagination-controls {
            display: flex;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
            gap: 8px;
        }

        .pagination-link,
        .pagination-current {
            display: inline-flex;
            justify-content: center;
            align-items: center;
            min-height: 34px;
            padding: 6px 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            font-size: 12px;
            text-decoration: none;
            line-height: 1.3;
        }

        .pagination-link {
            color: var(--elive-blue);
            background: #fff;
            font-weight: 700;
        }

        .pagination-link:hover {
            border-color: var(--elive-blue);
            background: var(--bg);
        }

        .pagination-link:focus-visible {
            outline: 2px solid var(--elive-orange);
            outline-offset: 2px;
        }

        .pagination-link.is-disabled {
            color: var(--muted);
            cursor: default;
            opacity: .65;
        }

        .pagination-current {
            color: var(--text);
            border-color: transparent;
        }

        .pagination-page,
        .pagination-current {
            min-width: 34px;
            padding-inline: 8px;
            font-variant-numeric: tabular-nums;
        }
        .pagination-current {
            background: var(--elive-blue);
            color: #fff;
            border-color: var(--elive-blue);
            font-weight: 800;
        }
        .pagination-ellipsis {
            color: var(--muted);
            font-size: 12px;
            padding-inline: 2px;
        }

        .pagination-summary {
            text-align: center;
            margin-top: 8px;
            color: var(--muted);
            font-size: 12px;
        }

        .channel-heading {
            text-align: center;
            color: var(--elive-blue);
        }

        .channel-icon-heading {
            text-align: center;
            vertical-align: middle;
            padding-top: 7px;
            padding-bottom: 8px;
        }

        .channel-icon {
            display: block;
            width: 20px;
            height: 20px;
            margin: 0 auto;
        }

        .channel-icon-whatsapp {
            color: #25D366;
        }

        .channel-icon-sms {
            color: var(--elive-blue);
        }

        @media (max-width: 760px) {
            .mobile-table-wrap .channel-icon {
                width: 18px;
                height: 18px;
            }

            .mobile-table-wrap .channel-icon-heading {
                padding: 5px 2px;
            }
        }

        .reply-value {
            display: -webkit-box;
            -webkit-line-clamp: 2;
            line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            overflow-wrap: anywhere;
            max-width: 240px;
            line-height: 1.4;
        }

        .reply-column-label {
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        .reply-column-label .channel-icon {
            width: 16px;
            height: 16px;
            margin: 0;
        }

        @media (max-width: 760px) {
            .mobile-table-wrap table {
                min-width: 490px;
            }

            .mobile-table-wrap .mobile-row-number {
                width: 6%;
                text-align: center;
                font-variant-numeric: tabular-nums;
                white-space: nowrap;
                padding-left: 3px;
                padding-right: 3px;
            }

            .mobile-table-wrap .reply-value {
                max-width: 120px;
                font-size: 10px;
            }

            .mobile-table-wrap .channel-pair {
                display: flex;
                flex-direction: column;
                gap: 3px;
            }

            .mobile-table-wrap .channel-pair > span {
                display: inline-flex;
                align-items: center;
                gap: 4px;
            }

            .mobile-table-wrap .channel-pair .channel-icon {
                margin: 0;
                flex: 0 0 auto;
                width: 13px;
                height: 13px;
            }

            .mobile-table-wrap .response-time {
                white-space: nowrap;
                font-variant-numeric: tabular-nums;
            }
        }

        .mobile-table-wrap {
            display: none;
        }

        .delivery-status {
            display: inline-block;
            font-size: 12px;
            font-weight: 700;
            white-space: nowrap;
        }

        .delivery-status.delivered,
        .delivery-status.read {
            color: var(--green);
        }

        .delivery-status.failed {
            color: var(--red);
        }

        .delivery-status.submitted,
        .delivery-status.queued {
            color: var(--amber);
        }

        .comment-details summary {
            color: var(--elive-blue);
            font-weight: 700;
            cursor: pointer;
        }

        .comment-details p {
            white-space: normal;
            overflow-wrap: anywhere;
            margin: 6px 0 0;
            font-weight: 400;
        }

        @media (max-width: 760px) {
            .desktop-table-wrap {
                display: none;
            }

            .mobile-table-wrap {
                display: block;
                overflow-x: auto;
            }

            .mobile-table-wrap table {
                width: 100%;
                min-width: 0;
                table-layout: fixed;
            }

            .mobile-table-wrap th,
            .mobile-table-wrap td {
                padding: 9px 5px;
                font-size: 11px;
                overflow-wrap: anywhere;
                vertical-align: top;
            }

            .mobile-table-wrap th {
                font-size: 10px;
                letter-spacing: 0;
                text-transform: none;
            }

            .mobile-table-wrap .name {
                font-size: 11px;
                font-weight: 700;
            }

            .mobile-table-wrap .delivery-status {
                font-size: 10px;
                white-space: normal;
            }

            .mobile-table-wrap .subtle {
                font-size: 10px;
            }

            .mobile-table-wrap details summary {
                min-height: 36px;
                cursor: pointer;
                padding-top: 4px;
                color: var(--elive-blue);
                font-size: 10px;
            }

            .mobile-table-wrap .mobile-extra {
                margin-top: 8px;
                font-size: 11px;
                line-height: 1.6;
                overflow-wrap: anywhere;
            }
        }

        @media (max-width: 1050px) {
            .stats {
                grid-template-columns: repeat(3, minmax(0, 1fr));
            }
        }

        @media (max-width: 760px) {
            .page {
                width: min(100% - 20px, 1180px);
                margin-top: 12px;
            }

            .hero-top {
                padding: 22px 18px;
            }

            .hero-title-row {
                align-items: flex-start;
                gap: 14px;
            }

            .hero-logo {
                height: 34px;
                max-width: 145px;
            }

            .hero-report-label {
                text-align: left;
            }

            .hero-bottom {
                padding: 14px 18px;
            }

            .stats {
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            .filters {
                grid-template-columns: 1fr;
                padding: 14px;
            }

            .panel-heading {
                padding: 16px;
            }
        }

        /* Compact mobile dashboard: preserve readable statistics and both filters. */
        @media (max-width: 760px) {
            .stats {
                gap: 8px;
                margin: 12px 0;
            }
            .stats .stat {
                padding: 11px 12px;
                border-radius: 12px;
                min-height: 61px;
            }
            .stats .stat strong {
                font-size: 24px;
                line-height: 1.05;
            }
            .stats .stat span {
                font-size: 10px;
                line-height: 1.2;
                margin-top: 3px;
            }
            .panel-heading {
                padding: 12px 14px;
            }
            .response-heading-content {
                display: flex;
                flex-wrap: wrap;
                align-items: baseline;
                justify-content: space-between;
                column-gap: 8px;
                row-gap: 2px;
                width: 100%;
            }
            .panel-heading h2 { font-size: 14px; }
            .panel-heading p { font-size: 11px; margin: 0; }
            .filters {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 8px;
                padding: 10px 12px;
            }
            .filters > input[type="search"] {
                grid-column: 1 / -1;
                min-width: 0;
            }
            .filters > select {
                width: 100%;
                min-width: 0;
                padding: 0 22px 0 8px;
                font-size: 11px;
            }
            .filters .input, .filters .select, .filters .button {
                min-height: 36px;
                border-radius: 8px;
            }
            .filters .filter-actions {
                grid-column: 1 / -1;
                display: flex;
                gap: 8px;
                align-items: center;
            }
            .rsvp-live-filtering .filters .apply-filters {
                display: none;
            }
            .rsvp-live-filtering .filters .filter-actions:has(#rsvp-clear-filters[hidden]) {
                display: none;
            }
        }
        @media (max-width: 370px) {
            .filters { grid-template-columns: 1fr; }
            .filters > input[type="search"], .filters .filter-actions {
                grid-column: 1;
            }
        }

        .invitee-phone {
            margin-top: 4px;
            color: #506785;
            font-size: 11px;
            font-weight: 600;
            white-space: normal;
            overflow-wrap: anywhere;
        }

        /* Phone-only invitee cards: do not squeeze delivery status into a table column. */
        .mobile-rsvp-cards { display: none; }

        @media (max-width: 760px) {
            .mobile-table-wrap { display: none; }
            .mobile-rsvp-cards {
                display: grid;
                gap: 12px;
                padding: 12px;
            }
            .mobile-rsvp-card {
                min-width: 0;
                background: #fff;
                border: 1px solid var(--border);
                border-radius: 12px;
                padding: 14px;
            }
            .mobile-card-top {
                display: flex;
                gap: 10px;
                align-items: flex-start;
                justify-content: space-between;
            }
            .mobile-card-identity { min-width: 0; flex: 1; }
            .mobile-card-identity .name { font-size: 13px; overflow-wrap: anywhere; }
            .mobile-card-identity .subtle { font-size: 11px; }
            .mobile-card-number { font-variant-numeric: tabular-nums; color: var(--muted); }
            .mobile-card-top .badge { flex: 0 0 auto; font-size: 10px; }
            .mobile-card-channels {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                gap: 10px;
                margin-top: 12px;
            }
            .mobile-channel {
                min-width: 0;
                padding: 10px;
                border-radius: 9px;
                background: var(--bg);
            }
            .mobile-channel-heading {
                display: flex;
                align-items: center;
                gap: 6px;
                font-size: 11px;
                font-weight: 800;
                margin-bottom: 8px;
            }
            .mobile-channel-heading .channel-icon {
                width: 16px;
                height: 16px;
                margin: 0;
                flex: 0 0 auto;
            }
            .mobile-channel .delivery-status {
                display: inline-block;
                font-size: 12px;
                white-space: nowrap;
                overflow-wrap: normal;
            }
            .mobile-channel-time {
                display: block;
                margin-top: 5px;
                color: var(--muted);
                font-size: 10px;
                line-height: 1.5;
                font-variant-numeric: tabular-nums;
            }
            .mobile-card-bottom {
                display: grid;
                grid-template-columns: minmax(0, 1fr) auto;
                gap: 12px;
                padding-top: 12px;
                margin-top: 12px;
                border-top: 1px solid var(--border);
            }
            .mobile-card-bottom > div { min-width: 0; }
            .mobile-card-label {
                display: block;
                color: var(--muted);
                font-size: 10px;
                font-weight: 700;
                margin-bottom: 4px;
            }
            .mobile-card-reply {
                font-size: 12px;
                line-height: 1.4;
                overflow-wrap: anywhere;
            }
            .mobile-card-rsvp-time {
                font-size: 11px;
                font-variant-numeric: tabular-nums;
                white-space: nowrap;
            }
            .mobile-rsvp-empty { text-align: center; padding: 30px 12px; color: var(--muted); }
        }

        @media (max-width: 760px) {
            .mobile-rsvp-columns { display: block; padding: 0; }
            .mobile-compact-table { width: 100%; table-layout: fixed; border-collapse: collapse; }
            .mobile-compact-table th {
                padding: 11px 8px; text-align: left; color: var(--muted);
                font-size: 10px; font-weight: 800; text-transform: uppercase;
                background: var(--bg); border-bottom: 1px solid var(--border);
            }
            .mobile-compact-table td {
                padding: 12px 8px; vertical-align: top; min-width: 0;
                border-bottom: 1px solid var(--border); overflow-wrap: anywhere;
            }
            .mobile-compact-table tr:last-child td { border-bottom: 0; }
            .mobile-compact-table .mobile-rsvp-card {
                display: table-row; background: #fff; border: 0; border-radius: 0;
            }
            .mobile-compact-identity .name { font-size: 12px; font-weight: 700; line-height: 1.35; }
            .mobile-compact-identity .subtle { font-size: 10px; margin-top: 3px; }
            .mobile-compact-identity .invitee-phone { color: #506785; }
            .mobile-compact-reply {
                font-size: 11px; line-height: 1.4; margin-top: 7px;
                color: var(--text); overflow-wrap: anywhere;
            }
            .mobile-compact-time {
                display: block; color: var(--muted); font-size: 9px;
                line-height: 1.4; margin-top: 3px; overflow-wrap: anywhere;
            }
            .mobile-compact-rsvp .badge {
                display: inline-block; white-space: normal; font-size: 10px;
                padding: 5px 7px; text-align: center; max-width: 100%;
                overflow-wrap: anywhere;
            }
            .mobile-compact-messages .mobile-compact-message + .mobile-compact-message {
                margin-top: 8px; padding-top: 8px; border-top: 1px solid var(--border);
            }
            .mobile-compact-channel {
                display: block; font-size: 10px; font-weight: 700;
                color: var(--muted); margin-bottom: 2px;
            }
            .mobile-compact-messages .delivery-status {
                display: block; font-size: 11px; white-space: normal;
                overflow-wrap: anywhere;
            }
        }

        /* On small screens use the complete report table rather than reducing
           the available information to a three-column summary. */
        .mobile-table-hint { display: none; }
        @media (max-width: 760px) {
            .mobile-table-hint {
                display: block;
                margin: 4px 14px 8px;
                font-size: 11px;
                color: var(--muted);
            }
            .desktop-table-wrap {
                display: block;
                max-width: 100%;
                overflow-x: auto;
                overscroll-behavior-x: contain;
                -webkit-overflow-scrolling: touch;
            }
            .desktop-table-wrap table {
                width: max-content;
                min-width: 0;
                table-layout: auto;
            }
            .desktop-table-wrap th,
            .desktop-table-wrap td {
                padding: 5px 6px;
                font-size: 11px;
                vertical-align: top;
            }
            .desktop-table-wrap th { font-size: 9px; letter-spacing: 0; }
            .desktop-table-wrap .name { min-width: 0; line-height: 1.3; }
            .desktop-table-wrap .reply-value { max-width: 100px; line-height: 1.25; }
            .desktop-table-wrap .response-time { font-size: 10px !important; }
            .desktop-table-wrap .badge { padding: 4px 6px; font-size: 10px; }
            .desktop-table-wrap .invitee-phone { white-space: nowrap; }
            .mobile-rsvp-cards { display: none; }
        }

        .mobile-reply-heading { display: none; }
        .desktop-reply-heading { display: inline; }
        .mobile-combined-channel-heading,
        .mobile-combined-channel { display: none; }

        @media (max-width: 760px) {
            .desktop-channel-heading,
            .desktop-channel-subheading,
            .desktop-whatsapp-channel,
            .desktop-sms-channel { display: none; }
            .desktop-reply-heading { display: none; }
            .mobile-reply-heading { display: inline; }
            .desktop-table-wrap .reply-time-heading { min-width: 0; white-space: nowrap; }
            .desktop-table-wrap th:first-child,
            .desktop-table-wrap td:first-child {
                padding-left: 2px;
                padding-right: 2px;
                width: 16px;
                white-space: nowrap;
            }
            .desktop-table-wrap .mobile-combined-channel-heading {
                display: table-cell;
                min-width: 0;
            }
            .desktop-table-wrap .mobile-combined-channel {
                display: table-cell;
                min-width: 0;
            }
            .desktop-table-wrap .guest-count-column {
                width: 54px;
                min-width: 54px;
                max-width: 54px;
                padding-left: 5px;
                padding-right: 5px;
                text-align: center;
                white-space: nowrap;
            }
            /* Compact two-line channel statuses on phones; timestamps remain
               available on the desktop report. */
            .mobile-channel-entry {
                display: grid;
                grid-template-columns: 16px minmax(0, 1fr);
                align-items: center;
                column-gap: 3px;
                row-gap: 0;
                min-height: 18px;
            }
            .mobile-channel-entry + .mobile-channel-entry {
                margin-top: 1px;
            }
            .mobile-channel-name {
                display: inline-flex;
                align-items: center;
                flex: 0 0 16px;
                height: 16px;
            }
            .mobile-channel-name .channel-icon {
                width: 16px;
                height: 16px;
                margin: 0;
            }
            .mobile-combined-channel .delivery-status {
                display: inline;
                font-size: 11px;
                line-height: 1.3;
                margin: 0;
                white-space: nowrap;
            }
            .mobile-combined-channel .subtle {
                display: none;
            }
            .mobile-combined-channel .mobile-channel-timestamp {
                display: block;
                grid-column: 2;
                margin: 0;
                font-size: 10px;
                line-height: 1.2;
                color: #64748b;
                white-space: nowrap;
            }
            /* Guests are retained on desktop, but do not occupy phone width. */
            .desktop-table-wrap .guest-count-column {
                display: none;
            }
            .desktop-table-wrap .rsvp-status-column {
                display: none;
            }
            .pagination {
                padding: 10px 8px;
            }
            .pagination-controls {
                gap: 4px;
                flex-wrap: nowrap;
            }
            .pagination-link,
            .pagination-current {
                min-height: 32px;
                padding: 5px 7px;
                font-size: 11px;
            }
            .pagination-summary {
                font-size: 10px;
                margin-top: 6px;
            }
        }

        .live-search-status {
            min-height: 1.25em;
            margin: 0 14px 8px;
            color: var(--muted);
            font-size: 12px;
        }
        #rsvp-live-results[aria-busy="true"] { opacity: .65; }
    </style>
</head>

<body>
    @php
        $showCardTypeColumn = (bool) ($visibleFields['card_type'] ?? false);
        $showCategoryColumn = (bool) ($visibleFields['category'] ?? false);
        $showTableColumn = (bool) ($visibleFields['table_number'] ?? false);
        $showGuestsColumn = (bool) ($visibleFields['guests'] ?? false);
        $showResponseDateColumn = (bool) ($visibleFields['response_date'] ?? false);
        $showCommentColumn = (bool) ($visibleFields['comment'] ?? false);

        $visibleColumnCount =
            6
            + ($showCardTypeColumn ? 1 : 0)
            + ($showCategoryColumn ? 1 : 0)
            + ($showTableColumn ? 1 : 0)
            + ($showGuestsColumn ? 1 : 0)
;
    @endphp
    <main class="page">
        <section class="hero">
            <div class="hero-top">
                <div class="hero-title-row">
                    <div class="hero-title-content">
                        <div class="eyebrow">Secure Client RSVP Report</div>

                        <h1>{{ $event->title }}</h1>

                        <div class="hero-meta">
                            @if ($event->event_date)
                                <span>{{ $event->event_date->format('d M Y') }}</span>
                            @endif

                            @if ($event->start_time)
                                <span>{{ $event->start_time->format('h:i A') }}</span>
                            @endif

                            @if ($event->venue_name)
                                <span>{{ $event->venue_name }}</span>
                            @endif
                        </div>
                    </div>

                    <a
                        href="{{ route('home') }}"
                        class="hero-logo-wrap"
                        aria-label="eLive Card home"
                    >
                        <img
                            src="{{ asset('images/elive-cardw-logo.png') }}"
                            alt="eLive Card"
                            class="hero-logo"
                        >
                    </a>
                </div>
            </div>

            <div class="hero-bottom">
                <span>Read-only report generated by eLive Card.</span>

                @if ($event->rsvp_share_expires_at)
                    <span>
                        Link expires {{ $event->rsvp_share_expires_at->format('d M Y H:i') }}
                    </span>
                @else
                    <span>No expiry date</span>
                @endif
            </div>
        </section>

        <section class="stats" id="rsvp-live-stats" aria-label="Live RSVP statistics">
            <div class="stat">
                <strong>{{ $total }}</strong>
                <span>Total Invitees</span>
            </div>

            <div class="stat">
                <strong>{{ $attending }}</strong>
                <span>Attending</span>
            </div>

            <div class="stat">
                <strong>{{ $notAttending }}</strong>
                <span>Not Attending</span>
            </div>

            <div class="stat">
                <strong>{{ $pending }}</strong>
                <span>Pending RSVP</span>
            </div>

            <div class="stat">
                <strong>{{ $confirmedGuests }}</strong>
                <span>Confirmed Guests</span>
            </div>

            <div class="stat">
                <strong>{{ $responseRate }}%</strong>
                <span>Response Rate</span>
            </div>

            <div class="card-types-summary" aria-label="Card types used">
                <div class="card-types-summary-header">
                    <h2>Card Types Used</h2>
                    <span class="card-types-summary-total" aria-label="{{ $cardTypesUsed }} card types">{{ $cardTypesUsed }}</span>
                </div>
                <div class="card-types-grid">
                    @forelse ($cardTypeCounts as $cardType)
                        <div class="card-type-grid-item">
                            <span class="card-type-grid-name">{{ $cardType['name'] }}</span>
                            <strong class="card-type-grid-count">{{ number_format($cardType['count']) }}</strong>
                        </div>
                    @empty
                        <span class="card-type-empty">No card types in use yet.</span>
                    @endforelse
                </div>
            </div>
        </section>

        <section class="panel">
            <div class="panel-heading">
                <div class="response-heading-content">
                    <h2>Invitee Responses</h2>
                    <p id="rsvp-live-response-count">{{ $responded }} of {{ $total }} invitees have responded.</p>
                </div>
            </div>

            <form method="GET" action="{{ request()->url() }}" class="filters" id="rsvp-report-filters" role="search">
                <input
                    type="search"
                    name="search"
                    id="rsvp-live-search"
                    aria-label="Search invitees"
                    autocomplete="off"
                    value="{{ $search }}"
                    class="input"
                    placeholder="{{ $showPhoneNumbers ? 'Search name, phone, category, card type or table' : 'Search name, category, card type or table' }}"
                >

                <select name="status" class="select">
                    <option value="">All RSVP statuses</option>
                    <option value="attending" @selected($status === 'attending')>Attending</option>
                    <option value="not_attending" @selected($status === 'not_attending')>Not Attending</option>
                    <option value="declined" @selected($status === 'declined')>Declined</option>
                    <option value="pending" @selected($status === 'pending')>Pending</option>
                    <option value="maybe" @selected($status === 'maybe')>Maybe</option>
                </select>

                <select name="whatsapp_delivery" class="select" aria-label="WhatsApp delivery status">
                    <option value="">All WhatsApp delivery statuses</option>
                    <option value="not_sent" @selected($whatsappDelivery === 'not_sent')>Not Sent</option>
                    <option value="queued" @selected($whatsappDelivery === 'queued')>Queued</option>
                    <option value="submitted" @selected($whatsappDelivery === 'submitted')>Submitted</option>
                    <option value="sent" @selected($whatsappDelivery === 'sent')>Sent</option>
                    <option value="delivered" @selected($whatsappDelivery === 'delivered')>Delivered</option>
                    <option value="read" @selected($whatsappDelivery === 'read')>Read</option>
                    <option value="failed" @selected($whatsappDelivery === 'failed')>Failed</option>
                    <option value="logged_only" @selected($whatsappDelivery === 'logged_only')>Logged Only</option>
                    <option value="unknown" @selected($whatsappDelivery === 'unknown')>Unverified</option>
                </select>

                <select name="sms_delivery" class="select" aria-label="SMS delivery status">
                    <option value="">All SMS delivery statuses</option>
                    @foreach (['not_sent' => 'Not Sent', 'queued' => 'Queued', 'submitted' => 'Submitted', 'delivered' => 'Delivered', 'failed' => 'Failed', 'logged_only' => 'Logged Only', 'unknown' => 'Unverified'] as $value => $label)
                        <option value="{{ $value }}" @selected($smsDelivery === $value)>{{ $label }}</option>
                    @endforeach
                </select>

                <select name="overall_delivery" class="select" aria-label="Overall invitation delivery">
                    <option value="">All invitation delivery</option>
                    <option value="delivered" @selected($overallDelivery === 'delivered')>Delivered via either channel</option>
                    <option value="not_sent" @selected($overallDelivery === 'not_sent')>Not sent via either channel</option>
                    <option value="unconfirmed" @selected($overallDelivery === 'unconfirmed')>No confirmed delivery</option>
                </select>

                <div class="filter-actions">
                    <button type="submit" class="button apply-filters">Apply Filters</button>

                    <a id="rsvp-clear-filters" href="{{ request()->url() }}" class="button secondary" @if ($search === '' && $status === '' && $whatsappDelivery === '' && $smsDelivery === '' && $overallDelivery === '') hidden @endif>
                        Clear
                    </a>
                </div>
            </form>
            <p id="rsvp-live-status" class="live-search-status" role="status" aria-live="polite" aria-atomic="true"></p>
            <div id="rsvp-live-results">

            <p class="mobile-table-hint">Swipe left or right to view all report columns.</p>
            <div class="table-wrap desktop-table-wrap" role="region" aria-label="Invitee responses table — scroll horizontally to view all columns" tabindex="0">
                <table>
                    <thead>
                        <tr>
                            <th rowspan="2">#</th>
                            <th rowspan="2">Invitee</th>


                            @if ($showCardTypeColumn)
                                <th rowspan="2">Card Type</th>
                            @endif

                            @if ($showCategoryColumn)
                                <th rowspan="2">Category</th>
                            @endif

                            @if ($showTableColumn)
                                <th rowspan="2">Table</th>
                            @endif

                            @if ($showGuestsColumn)
                                <th rowspan="2" class="guest-count-column">Guests</th>
                            @endif

                            <th rowspan="2" class="rsvp-status-column">RSVP</th>
                            <th colspan="2" scope="colgroup" class="channel-heading desktop-channel-heading">CHANNEL</th>
                            <th rowspan="2" scope="col" class="mobile-combined-channel-heading">CHANNEL</th>

                            <th rowspan="2" class="reply-time-heading"><span class="desktop-reply-heading">WhatsApp Reply / Response Time</span><span class="mobile-reply-heading">Reply / Time</span></th>
                        </tr>
                        <tr>
                            <th scope="col" class="channel-icon-heading desktop-channel-subheading"><svg class="channel-icon channel-icon-whatsapp" role="img" aria-label="WhatsApp" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><title>WhatsApp</title><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.966-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.198-.347.223-.644.075-.297-.149-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.058-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.496.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.371-.272.297-1.04 1.016-1.04 2.479s1.065 2.875 1.213 3.073c.149.198 2.095 3.2 5.076 4.487.709.306 1.262.489 1.693.625.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.002-5.443 4.43-9.87 9.875-9.87a9.81 9.81 0 0 1 6.987 2.894 9.8 9.8 0 0 1 2.89 6.99c-.003 5.443-4.43 9.872-9.868 9.872m8.403-18.274A11.9 11.9 0 0 0 12.05 0C5.495 0 .16 5.335 .157 11.893c-.001 2.096.547 4.143 1.588 5.945L0 24l6.3-1.653a11.88 11.88 0 0 0 5.747 1.464h.005c6.557 0 11.892-5.335 11.895-11.893a11.82 11.82 0 0 0-3.493-8.413"/></svg></th>
                            <th scope="col" class="channel-icon-heading desktop-channel-subheading"><svg class="channel-icon channel-icon-sms" role="img" aria-label="SMS" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><title>SMS</title><rect x="2.5" y="5" width="19" height="14" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="m3.5 7 8.5 6 8.5-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></th>
                        </tr>
                    </thead>

                    <tbody>
                        @forelse ($invitees as $invitee)
                            @php
                                $rsvpStatus = $invitee->rsvp_status ?: 'pending';

                                $badgeClass = match ($rsvpStatus) {
                                    'attending' => 'attending',
                                    'not_attending', 'declined' => 'not-attending',
                                    default => 'pending',
                                };

                                $allowedGuests = max(
                                    1,
                                    (int) (
                                        $invitee->final_allowed_guests
                                        ?? $invitee->allowed_guests
                                        ?? $invitee->cardType?->allowed_guests
                                        ?? $invitee->cardType?->allowed_people
                                        ?? 1
                                    )
                                );

                                $confirmedCount = in_array(
                                    $rsvpStatus,
                                    ['not_attending', 'declined'],
                                    true
                                )
                                    ? 0
                                    : max(0, (int) ($invitee->confirmed_guests ?? 0));
                            @endphp

                            <tr>
                                <td>{{ $invitees->firstItem() + $loop->index }}</td>

                                <td>
                                    <div class="name">{{ $invitee->name }}</div>
                                    @if ($showPhoneNumbers)
                                        <div class="subtle invitee-phone" aria-label="Phone number">{{ $invitee->phone ?: '—' }}</div>
                                    @endif
                                </td>

                                @if ($showCardTypeColumn)
                                    <td>{{ $invitee->cardType?->name ?: '—' }}</td>
                                @endif

                                @if ($showCategoryColumn)
                                    <td>{{ $invitee->category ?: '—' }}</td>
                                @endif

                                @if ($showTableColumn)
                                    <td>{{ $invitee->table_number ?: '—' }}</td>
                                @endif

                                @if ($showGuestsColumn)
                                    <td class="guest-count-column">{{ $confirmedCount }} / {{ $allowedGuests }}</td>
                                @endif

                                <td class="rsvp-status-column">
                                    <span class="badge {{ $badgeClass }}">
                                        {{ str($rsvpStatus)->replace('_', ' ')->title() }}
                                    </span>
                                </td>

                                <td class="desktop-whatsapp-channel"><span class="delivery-status {{ strtolower($deliveryStatuses[$invitee->id]['whatsapp'] ?? 'not sent') }}">{{ $deliveryStatuses[$invitee->id]['whatsapp'] ?? 'Not Sent' }}</span>@if ($deliveryTimes[$invitee->id]['whatsapp'] ?? null)<div class="subtle">At {{ $deliveryTimes[$invitee->id]['whatsapp'] }}</div>@endif</td>
                                <td class="desktop-sms-channel">
                                    <span class="delivery-status {{ strtolower($deliveryStatuses[$invitee->id]['sms'] ?? 'not sent') }}">{{ $deliveryStatuses[$invitee->id]['sms'] ?? 'Not Sent' }}</span>
                                    @if ($smsDeliveryNotes[$invitee->id] ?? null)
                                        <div class="subtle">{{ $smsDeliveryNotes[$invitee->id] }}</div>
                                    @endif
                                    @if ($deliveryTimes[$invitee->id]['sms'] ?? null)
                                        <div class="subtle">At {{ $deliveryTimes[$invitee->id]['sms'] }}</div>
                                    @endif
                                </td>

                                <td class="mobile-combined-channel">
                                    <div class="mobile-channel-entry">
                                        <span class="mobile-channel-name"><svg class="channel-icon channel-icon-whatsapp" role="img" aria-label="WhatsApp" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg"><title>WhatsApp</title><path fill="currentColor" d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.966-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.198-.347.223-.644.075-.297-.149-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.058-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.496.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.371-.272.297-1.04 1.016-1.04 2.479s1.065 2.875 1.213 3.073c.149.198 2.095 3.2 5.076 4.487.709.306 1.262.489 1.693.625.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 0 1-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 0 1-1.51-5.26c.002-5.443 4.43-9.87 9.875-9.87a9.81 9.81 0 0 1 6.987 2.894 9.8 9.8 0 0 1 2.89 6.99c-.003 5.443-4.43 9.872-9.868 9.872m8.403-18.274A11.9 11.9 0 0 0 12.05 0C5.495 0 .16 5.335 .157 11.893c-.001 2.096.547 4.143 1.588 5.945L0 24l6.3-1.653a11.88 11.88 0 0 0 5.747 1.464h.005c6.557 0 11.892-5.335 11.895-11.893a11.82 11.82 0 0 0-3.493-8.413"/></svg></span>
                                        <span class="delivery-status {{ strtolower($deliveryStatuses[$invitee->id]['whatsapp'] ?? 'not sent') }}">{{ $deliveryStatuses[$invitee->id]['whatsapp'] ?? 'Not Sent' }}</span>
                                        @if ($deliveryTimes[$invitee->id]['whatsapp'] ?? null)
                                            <div class="subtle mobile-channel-timestamp">At {{ $deliveryTimes[$invitee->id]['whatsapp'] }}</div>
                                        @endif
                                    </div>
                                    <div class="mobile-channel-entry">
                                        <span class="mobile-channel-name"><svg class="channel-icon channel-icon-sms" role="img" aria-label="SMS" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><title>SMS</title><rect x="2.5" y="5" width="19" height="14" rx="2" stroke="currentColor" stroke-width="1.8"/><path d="m3.5 7 8.5 6 8.5-6" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
                                        <span class="delivery-status {{ strtolower($deliveryStatuses[$invitee->id]['sms'] ?? 'not sent') }}">{{ $deliveryStatuses[$invitee->id]['sms'] ?? 'Not Sent' }}</span>
                                        @if ($smsDeliveryNotes[$invitee->id] ?? null)
                                            <div class="subtle">{{ $smsDeliveryNotes[$invitee->id] }}</div>
                                        @endif
                                        @if ($deliveryTimes[$invitee->id]['sms'] ?? null)
                                            <div class="subtle mobile-channel-timestamp">At {{ $deliveryTimes[$invitee->id]['sms'] }}</div>
                                        @endif
                                    </div>
                                </td>

                                <td>
                                    <div style="display:flex;flex-direction:column;align-items:flex-start;gap:5px">
                                        <div class="reply-value" title="{{ $invitee->meaningful_reply ?: 'No reply' }}">{{ $invitee->meaningful_reply ?: '—' }}</div>
                                        <div class="subtle response-time" style="display:block;font-size:11px;line-height:1.4">{{ $invitee->meaningful_reply_at?->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i') ?? '—' }}</div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ $visibleColumnCount }}">
                                    <div class="empty">
                                        No invitees match the selected filters.
                                    </div>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mobile-rsvp-cards mobile-rsvp-columns" aria-label="Compact invitee RSVP, delivery and reply report">
                <table class="mobile-compact-table">
                    <colgroup>
                        <col style="width:47%">
                        <col style="width:20%">
                        <col style="width:33%">
                    </colgroup>
                    <thead>
                        <tr>
                            <th scope="col">Invitee</th>
                            <th scope="col">RSVP</th>
                            <th scope="col">Messages</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($invitees as $invitee)
                            @php
                                $mobileRsvp = $invitee->rsvp_status ?: 'pending';
                                $mobileStatus = match ($mobileRsvp) {
                                    'attending' => 'attending',
                                    'not_attending', 'declined' => 'not-attending',
                                    default => 'pending',
                                };
                                $whatsappTime = $deliveryTimes[$invitee->id]['whatsapp'] ?? null;
                                $smsTime = $deliveryTimes[$invitee->id]['sms'] ?? null;
                            @endphp
                            <tr class="mobile-rsvp-card">
                                <td class="mobile-compact-identity">
                                    <div class="name"><span class="mobile-card-number">{{ $invitees->firstItem() + $loop->index }}.</span> {{ $invitee->name }}</div>
                                    <div class="subtle">{{ $invitee->cardType?->name ?: '—' }}</div>
                                    @if ($showPhoneNumbers)
                                        <div class="subtle invitee-phone" aria-label="Phone number">{{ $invitee->phone ?: '—' }}</div>
                                    @endif
                                    @if ($invitee->meaningful_reply)
                                        <div class="mobile-compact-reply" title="WhatsApp reply">{{ $invitee->meaningful_reply }}</div>
                                    @endif
                                    @if ($invitee->meaningful_reply_at)
                                        <time class="mobile-compact-time">Reply {{ $invitee->meaningful_reply_at->timezone('Africa/Dar_es_Salaam')->format('d M, H:i') }}</time>
                                    @endif
                                    @if ($invitee->rsvp_confirmed_at)
                                        <time class="mobile-compact-time">RSVP {{ $invitee->rsvp_confirmed_at->timezone('Africa/Dar_es_Salaam')->format('d M, H:i') }}</time>
                                    @endif
                                </td>
                                <td class="mobile-compact-rsvp"><span class="badge {{ $mobileStatus }}">{{ str($mobileRsvp)->replace('_', ' ')->title() }}</span></td>
                                <td class="mobile-compact-messages">
                                    <div class="mobile-compact-message">
                                        <span class="mobile-compact-channel">WhatsApp</span>
                                        <span class="delivery-status {{ strtolower($deliveryStatuses[$invitee->id]['whatsapp'] ?? 'not sent') }}">{{ $deliveryStatuses[$invitee->id]['whatsapp'] ?? 'Not Sent' }}</span>
                                        @if ($whatsappTime)
                                            <time class="mobile-compact-time">{{ $whatsappTime }}</time>
                                        @endif
                                    </div>
                                    <div class="mobile-compact-message">
                                        <span class="mobile-compact-channel">SMS</span>
                                        <span class="delivery-status {{ strtolower($deliveryStatuses[$invitee->id]['sms'] ?? 'not sent') }}">{{ $deliveryStatuses[$invitee->id]['sms'] ?? 'Not Sent' }}</span>
                                        @if ($smsDeliveryNotes[$invitee->id] ?? null)
                                            <span class="mobile-compact-time">{{ $smsDeliveryNotes[$invitee->id] }}</span>
                                        @endif
                                        @if ($smsTime)
                                            <time class="mobile-compact-time">{{ $smsTime }}</time>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="mobile-rsvp-empty">No invitees match the selected filters.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="pagination-page-size">
                <label for="rsvp-report-per-page">Rows per page</label>
                <select id="rsvp-report-per-page" name="per_page" aria-label="Rows per page">
                    @foreach ([10, 25, 50, 100] as $size)
                        <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }}</option>
                    @endforeach
                </select>
            </div>

            @if ($invitees->hasPages())
                <nav class="pagination" aria-label="Invitee report pages">
                    <div class="pagination-controls">
                        @if ($invitees->onFirstPage())
                            <span class="pagination-link is-disabled" aria-disabled="true">Previous</span>
                        @else
                            <a class="pagination-link" rel="prev" href="{{ $invitees->previousPageUrl() }}">Previous</a>
                        @endif

                        @php
                            $currentPage = $invitees->currentPage();
                            $lastPage = $invitees->lastPage();
                            $firstPage = max(1, min($currentPage - 1, $lastPage - 2));
                            $endPage = min($lastPage, $firstPage + 2);
                        @endphp

                        @if ($firstPage > 1)
                            <a class="pagination-link pagination-page" href="{{ $invitees->url(1) }}" aria-label="Page 1">1</a>
                            @if ($firstPage > 2)
                                <span class="pagination-ellipsis" aria-hidden="true">…</span>
                            @endif
                        @endif

                        @for ($page = $firstPage; $page <= $endPage; $page++)
                            @if ($page === $currentPage)
                                <span class="pagination-current" aria-current="page" aria-label="Current page {{ $page }}">{{ $page }}</span>
                            @else
                                <a class="pagination-link pagination-page" href="{{ $invitees->url($page) }}" aria-label="Page {{ $page }}">{{ $page }}</a>
                            @endif
                        @endfor

                        @if ($endPage < $lastPage)
                            @if ($endPage < $lastPage - 1)
                                <span class="pagination-ellipsis" aria-hidden="true">…</span>
                            @endif
                            <a class="pagination-link pagination-page" href="{{ $invitees->url($lastPage) }}" aria-label="Page {{ $lastPage }}">{{ $lastPage }}</a>
                        @endif

                        @if ($invitees->hasMorePages())
                            <a class="pagination-link" rel="next" href="{{ $invitees->nextPageUrl() }}">Next</a>
                        @else
                            <span class="pagination-link is-disabled" aria-disabled="true">Next</span>
                        @endif
                    </div>
                    <div class="pagination-summary">
                        Showing {{ $invitees->firstItem() }} to {{ $invitees->lastItem() }} of {{ $invitees->total() }} results
                    </div>
                </nav>
            @endif
            </div>
        </section>
    </main>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('rsvp-report-filters');
    const search = document.getElementById('rsvp-live-search');
    const results = document.getElementById('rsvp-live-results');
    const notice = document.getElementById('rsvp-live-status');

    if (!form || !search || !results || !notice || !window.fetch || !window.AbortController) {
        return;
    }

    document.documentElement.classList.add('rsvp-live-filtering');

    let debounceTimer;
    let activeRequest;
    let generation = 0;
    const refreshIntervalMs = 20000;

    const valuesUrl = () => {
        const url = new URL(form.action, window.location.href);
        const perPage = new URL(window.location.href).searchParams.get('per_page');
        if (perPage) url.searchParams.set('per_page', perPage);
        const values = new FormData(form);
        for (const [name, value] of values.entries()) {
            if (typeof value === 'string' && value.trim() !== '') {
                url.searchParams.set(name, value.trim());
            }
        }
        return url;
    };

    const cancelPending = () => {
        clearTimeout(debounceTimer);
        debounceTimer = null;
        generation += 1;
        if (activeRequest) {
            activeRequest.abort();
            activeRequest = null;
        }
    };

    const load = async (url, historyMode = 'replace', silent = false) => {
        if (silent && (activeRequest || debounceTimer || document.hidden)) return;
        cancelPending();
        const thisGeneration = generation;
        activeRequest = new AbortController();
        const signal = activeRequest.signal;
        results.setAttribute('aria-busy', 'true');
        if (!silent) notice.textContent = 'Searching invitees…';

        try {
            const response = await fetch(url.toString(), {
                signal,
                headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' },
                credentials: 'same-origin',
                cache: 'no-store',
            });
            if (!response.ok) throw new Error('Search request failed');
            const html = await response.text();
            if (signal.aborted || thisGeneration !== generation) return;
            const documentResult = new DOMParser().parseFromString(html, 'text/html');
            const updated = documentResult.getElementById('rsvp-live-results');
            if (!updated) throw new Error('Search results missing');
            // Update counts and the current filtered table from the same response.
            const nextStats = documentResult.getElementById('rsvp-live-stats');
            const currentStats = document.getElementById('rsvp-live-stats');
            const nextResponseCount = documentResult.getElementById('rsvp-live-response-count');
            const currentResponseCount = document.getElementById('rsvp-live-response-count');
            if (!nextStats || !currentStats || !nextResponseCount || !currentResponseCount) {
                throw new Error('Report statistics missing');
            }
            currentStats.innerHTML = nextStats.innerHTML;
            currentResponseCount.textContent = nextResponseCount.textContent;
            results.innerHTML = updated.innerHTML;
            if (historyMode === 'push') {
                window.history.pushState(null, '', url);
            } else if (historyMode === 'replace') {
                window.history.replaceState(null, '', url);
            }
            // Clear link is outside the results region; keep it synchronized.
            const nextClear = documentResult.querySelector('#rsvp-clear-filters');
            const currentClear = document.getElementById('rsvp-clear-filters');
            if (currentClear && nextClear) currentClear.hidden = nextClear.hidden;
            if (!silent) notice.textContent = '';
        } catch (error) {
            if (!signal.aborted && thisGeneration === generation) {
                if (!silent) notice.textContent = 'Unable to update results. Press Apply Filters to try again.';
            }
        } finally {
            if (thisGeneration === generation) {
                results.removeAttribute('aria-busy');
                activeRequest = null;
            }
        }
    };

    const schedule = () => {
        cancelPending();
        debounceTimer = setTimeout(() => load(valuesUrl()), 450);
    };

    search.addEventListener('input', schedule);

    for (const select of form.querySelectorAll('select[name]')) {
        select.addEventListener('change', () => {
            const url = valuesUrl();
            url.searchParams.delete('page');
            load(url);
        });
    }

    form.addEventListener('submit', (event) => {
        event.preventDefault();
        load(valuesUrl());
    });

    results.addEventListener('change', (event) => {
        if (event.target.id !== 'rsvp-report-per-page') return;
        const url = valuesUrl();
        url.searchParams.set('per_page', event.target.value);
        url.searchParams.delete('page');
        load(url, 'push');
    });

    results.addEventListener('click', (event) => {
        const link = event.target.closest('a[href]');
        if (!link || !link.closest('.pagination') || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
            return;
        }
        event.preventDefault();
        load(new URL(link.href, window.location.href), 'push');
    });

    // Poll while the report tab is visible. Keep the current URL, page and filters.
    // A failed background refresh leaves the last successful report visible.
    window.setInterval(() => {
        if (!document.hidden && !activeRequest && !debounceTimer) {
            load(new URL(window.location.href), 'none', true);
        }
    }, refreshIntervalMs);

    window.addEventListener('popstate', () => {
        const params = new URLSearchParams(window.location.search);
        for (const field of form.querySelectorAll('[name]')) {
            field.value = params.get(field.name) || '';
        }
        load(new URL(window.location.href), 'none');
    });
});
</script>
</body>
</html>
