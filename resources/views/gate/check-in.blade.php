<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Gate Check-in - {{ $event->title ?? $event->name ?? 'Event' }}</title>
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @if ($usingSharedLink ?? false)
        <meta name="referrer" content="no-referrer">
        <meta name="robots" content="noindex, nofollow">
    @endif
    <meta name="theme-color" content="#213B73">

    <script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js" type="text/javascript" defer></script>

    <style>
        .gate-guest-totals { display:grid; grid-template-columns:repeat(3,minmax(0,1fr)); gap:8px; margin:12px 0 0; padding:12px 6px; border:1px solid var(--border); border-radius:12px; background:var(--white); text-align:center; }
        .gate-guest-totals strong { display:block; font-size:clamp(18px,5vw,24px); font-weight:700; font-variant-numeric:tabular-nums; color:var(--dark); }
        .gate-guest-totals span { display:block; font-size:12px; color:var(--muted); margin-top:4px; }
        #gateExpected { color:var(--blue); }
        #gateCheckedIn { color:#15803D; }
        #gateRemaining { color:#92400E; }
        .gate-attendance-progress { width:100%; height:8px; margin-top:14px; accent-color:var(--blue); display:block; }
        .gate-attendance-rate { font-size:12px; color:var(--muted); margin-top:6px; }
        .gate-tabs { display:flex; gap:8px; overflow-x:auto; margin:16px 0; }
        .gate-tab { border:1px solid #CBD5E1; border-radius:10px; background:#FFF; padding:12px 14px; cursor:pointer; white-space:nowrap; font-weight:600; color:#213B73; }
        .gate-tab.active { background:#213B73; color:#FFF; }
        [hidden] { display:none !important; }
        .gate-roster-controls { display:flex; gap:10px; flex-wrap:wrap; margin:16px 0; }
        .gate-roster-controls input { flex:1 1 220px; min-width:0; padding:11px; border:1px solid #CBD5E1; border-radius:8px; }
        .gate-roster-controls select { padding:11px; border:1px solid #CBD5E1; border-radius:8px; }
        .gate-table-scroll { overflow-x:auto; }
        .gate-table { width:100%; border-collapse:collapse; min-width:550px; }
        .gate-table td,.gate-table th { padding:12px 8px; border-bottom:1px solid #E5E7EB; text-align:left; }
        .gate-roster-footer { display:flex; align-items:center; justify-content:flex-end; flex-wrap:wrap; gap:10px; margin-top:14px; }
        :root {
            --blue: #213B73;
            --orange: #FD9618;
            --dark: #111827;
            --bg: #F8FAFC;
            --white: #FFFFFF;
            --green: #16A34A;
            --red: #DC2626;
            --yellow: #F59E0B;
            --border: #E5E7EB;
            --muted: #6B7280;
            --topbar-height: 74px;
        }

        * {
            box-sizing: border-box;
        }

        html {
            width: 100%;
            min-height: 100%;
            overflow-x: hidden;
        }

        body {
            width: 100%;
            min-height: 100vh;
            margin: 0;
            padding-top: var(--topbar-height);
            overflow-x: hidden;
            font-family: Inter, Arial, sans-serif;
            background: var(--bg);
            color: var(--dark);
            -webkit-font-smoothing: antialiased;
            text-rendering: optimizeLegibility;
        }

        img,
        video,
        canvas,
        svg {
            max-width: 100%;
        }

        button,
        input,
        select,
        textarea {
            font: inherit;
        }

        .topbar {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            z-index: 9980;
            min-height: var(--topbar-height);
            display: flex;
            align-items: center;
            background: var(--blue);
            color: white;
            padding: 16px;
            border-bottom: none;
            box-shadow: 0 10px 30px rgba(17, 24, 39, 0.18);
        }

        .topbar-inner {
            width: 100%;
            min-width: 0;
            max-width: 1100px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
        }

        .brand-wrap {
            display: flex;
            align-items: center;
            gap: 14px;
            min-width: 0;
        }

        .brand-logo {
            width: 100px;
            height: auto;
            max-height: 42px;
            object-fit: contain;
            display: block;
            flex-shrink: 0;
            background: transparent !important;
            border: none !important;
            box-shadow: none !important;
            padding: 0 !important;
            margin: 0 !important;
        }

        .header-strip {
            width: 2px;
            height: 34px;
            background: rgba(255, 255, 255, 0.35);
            flex-shrink: 0;
        }

        .brand {
            min-width: 0;
            color: #FFFFFF;
            font-size: 24px;
            font-weight: 800;
            line-height: 1.15;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .badge {
            background: rgba(255, 255, 255, 0.12);
            color: #FFFFFF;
            padding: 8px 14px;
            border-radius: 999px;
            font-size: 13px;
            font-weight: 800;
            white-space: nowrap;
        }

        .container {
            width: 100%;
            min-width: 0;
            max-width: 1100px;
            margin: 20px auto;
            padding: 0 16px 190px;
        }

        .event-card,
        .panel {
            min-width: 0;
            overflow: hidden;
            background: var(--white);
            border: 1px solid var(--border);
            border-radius: 14px;
            box-shadow: 0 4px 14px rgba(17, 24, 39, 0.05);
        }

        .event-card {
            padding: 16px;
            margin-bottom: 16px;
        }

        .event-title {
            margin: 0 0 6px;
            color: var(--blue);
            font-size: 22px;
            font-weight: 800;
            line-height: 1.25;
            overflow-wrap: anywhere;
        }

        .event-meta {
            color: var(--muted);
            font-size: 14px;
            line-height: 1.5;
            overflow-wrap: anywhere;
        }

        .grid {
            display: grid;
            grid-template-columns: 1.1fr .9fr;
            gap: 16px;
        }

        .panel {
            padding: 16px;
        }

        .panel-title {
            margin: 0 0 12px;
            font-size: 17px;
            font-weight: 800;
            color: var(--blue);
        }

        #reader {
            width: 100%;
            min-height: 320px;
            overflow: hidden;
            border-radius: 12px;
            background: #000;
        }

        #reader > div {
            width: 100% !important;
        }

        #reader video,
        #reader canvas {
            width: 100% !important;
            max-height: 520px;
            object-fit: cover;
            border-radius: 12px;
        }

        #reader video {
            border-radius: 12px;
        }

        .scanner-status {
            display: flex;
            align-items: center;
            gap: 8px;
            min-height: 24px;
            margin-top: 10px;
            color: var(--muted);
            font-size: 13px;
            font-weight: 700;
        }

        .scanner-status-dot {
            width: 9px;
            height: 9px;
            flex: 0 0 auto;
            border-radius: 999px;
            background: var(--muted);
        }

        .scanner-status.active .scanner-status-dot {
            background: var(--green);
            box-shadow: 0 0 0 4px rgba(22, 163, 74, 0.12);
        }

        .scanner-status.warning .scanner-status-dot {
            background: var(--yellow);
        }

        .scanner-status.error .scanner-status-dot {
            background: var(--red);
        }


        .camera-help {
            display: none;
            margin-top: 12px;
            padding: 12px 14px;
            border: 1px solid #FECACA;
            border-radius: 12px;
            background: #FEF2F2;
            color: #7F1D1D;
            font-size: 13px;
            line-height: 1.5;
        }

        .camera-help.active {
            display: block;
        }

        .camera-help strong {
            display: block;
            margin-bottom: 4px;
            color: var(--red);
            font-size: 14px;
        }

        .camera-help-list {
            margin: 8px 0 0;
            padding-left: 18px;
        }

        .camera-help-list li + li {
            margin-top: 4px;
        }

        .actions {
            display: flex;
            gap: 10px;
            margin-top: 12px;
            flex-wrap: wrap;
        }

        button {
            min-height: 48px;
            border: none;
            cursor: pointer;
            border-radius: 10px;
            padding: 12px 14px;
            font-size: 14px;
            font-weight: 800;
            touch-action: manipulation;
        }

        button:disabled {
            cursor: not-allowed;
            opacity: 0.62;
        }

        button:focus-visible,
        input:focus-visible,
        select:focus-visible {
            outline: 3px solid rgba(33, 59, 115, 0.22);
            outline-offset: 2px;
        }

        .btn-primary {
            background: var(--blue);
            color: white;
        }

        .btn-orange {
            background: var(--orange);
            color: var(--dark);
        }

        .btn-light {
            background: #EEF2FF;
            color: var(--blue);
        }

        .search-box {
            display: flex;
            gap: 10px;
            margin-bottom: 14px;
        }

        .search-box input,
        .guest-control input {
            width: 100%;
            min-height: 48px;
            padding: 12px 13px;
            border-radius: 10px;
            border: 1px solid var(--border);
            font-size: 16px;
            outline: none;
        }

        .search-box input:focus,
        .guest-control input:focus {
            border-color: var(--blue);
            box-shadow: 0 0 0 4px rgba(33, 59, 115, 0.10);
        }

        .result {
            display: none;
            border-radius: 12px;
            padding: 14px;
            margin-top: 12px;
            border: 1px solid var(--border);
        }

        .result.success {
            display: block;
            background: #ECFDF5;
            border-color: #BBF7D0;
        }

        .result.error {
            display: block;
            background: #FEF2F2;
            border-color: #FECACA;
        }

        .result.warning {
            display: block;
            background: #FFFBEB;
            border-color: #FDE68A;
        }

        .result-title {
            font-size: 20px;
            font-weight: 800;
            margin-bottom: 6px;
        }

        .result.success .result-title {
            color: var(--green);
        }

        .result.error .result-title {
            color: var(--red);
        }

        .result.warning .result-title {
            color: var(--yellow);
        }

        .info-list {
            margin-top: 12px;
            display: grid;
            gap: 6px;
        }

        .info-row {
            display: flex;
            justify-content: space-between;
            gap: 12px;
            padding: 9px 0;
            border-bottom: 1px solid rgba(17, 24, 39, 0.08);
        }

        .info-row span:first-child {
            color: var(--muted);
        }

        .info-row span:last-child {
            min-width: 0;
            font-weight: 800;
            text-align: right;
            overflow-wrap: anywhere;
        }

        .guest-control {
            display: none;
            margin-top: 14px;
            padding-top: 12px;
            border-top: 1px solid rgba(17, 24, 39, 0.08);
        }

        .guest-control label {
            display: block;
            font-size: 13px;
            color: var(--muted);
            margin-bottom: 6px;
            font-weight: 700;
        }

        .guest-control input {
            margin-bottom: 10px;
            font-size: 18px;
            font-weight: 800;
        }

        .recent-list {
            display: grid;
            gap: 10px;
        }

        .recent-item {
            border: 1px solid var(--border);
            border-radius: 12px;
            padding: 12px;
            background: #FFFFFF;
        }

        .recent-name {
            color: var(--dark);
            font-weight: 800;
            overflow-wrap: anywhere;
        }

        .recent-meta {
            color: var(--muted);
            font-size: 13px;
            margin-top: 3px;
        }

        .footer-panel {
            margin-top: 16px;
        }


        .popup-overlay {
            position: fixed;
            inset: 0;
            z-index: 9999;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 12px;
            overflow: hidden;
            background: rgba(17, 24, 39, 0.68);
        }

        .popup-overlay.active {
            display: flex;
        }

        .popup-card {
            width: 100%;
            max-width: 430px;
            max-height: calc(100dvh - 24px);
            display: flex;
            flex-direction: column;
            overflow: hidden;
            border-radius: 24px;
            background: #FFFFFF;
            box-shadow: 0 24px 80px rgba(0, 0, 0, 0.28);
            animation: popupIn 180ms ease-out;
        }

        @keyframes popupIn {
            from {
                opacity: 0;
                transform: translateY(12px) scale(0.97);
            }

            to {
                opacity: 1;
                transform: translateY(0) scale(1);
            }
        }

        .popup-header {
            flex-shrink: 0;
            padding: 22px 18px;
            text-align: center;
            color: #FFFFFF;
            background: var(--green);
        }

        .popup-header.warning {
            background: var(--orange);
            color: var(--dark);
        }

        .popup-header.error {
            background: var(--red);
        }

        .popup-icon {
            width: 72px;
            height: 72px;
            margin: 0 auto 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 999px;
            background: #FFFFFF;
            color: var(--green);
            font-size: 44px;
            font-weight: 900;
            line-height: 1;
        }

        .popup-header.warning .popup-icon {
            color: var(--orange);
        }

        .popup-header.error .popup-icon {
            color: var(--red);
        }

        .popup-title {
            margin: 0;
            font-size: 25px;
            font-weight: 900;
        }

        .popup-message {
            margin: 6px 0 0;
            font-size: 14px;
            opacity: 0.95;
        }

        .popup-body {
            min-height: 0;
            display: flex;
            flex-direction: column;
            padding: 16px;
            overflow-y: auto;
            overscroll-behavior: contain;
            -webkit-overflow-scrolling: touch;
        }

        .popup-name-box {
            margin-bottom: 12px;
            padding: 14px;
            border-radius: 18px;
            background: var(--bg);
            text-align: center;
        }

        .popup-label {
            margin: 0 0 4px;
            color: var(--muted);
            font-size: 11px;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.06em;
        }

        .popup-name {
            margin: 0;
            color: var(--dark);
            font-size: 22px;
            font-weight: 900;
            overflow-wrap: anywhere;
        }

        .popup-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            padding-bottom: 4px;
        }

        .popup-info {
            padding: 12px;
            border-radius: 16px;
            background: var(--bg);
        }

        .popup-info span {
            display: block;
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
        }

        .popup-info strong {
            display: block;
            margin-top: 3px;
            color: var(--dark);
            font-size: 16px;
            font-weight: 900;
            overflow-wrap: anywhere;
        }

        .popup-time {
            flex-shrink: 0;
            margin: 14px 0 0;
            color: var(--muted);
            font-size: 12px;
            text-align: center;
        }

        .popup-actions {
            position: sticky;
            bottom: 0;
            z-index: 5;
            display: grid;
            gap: 10px;
            margin-top: 16px;
            padding: 12px 0 calc(22px + env(safe-area-inset-bottom));
            background: linear-gradient(
                to bottom,
                rgba(255, 255, 255, 0.92),
                #FFFFFF 24%
            );
        }

        .popup-actions button {
            width: 100%;
            min-height: 56px;
            flex-shrink: 0;
            border-radius: 16px;
        }


        .sticky-checkin-bar {
            position: fixed;
            left: 0;
            right: 0;
            bottom: 0;
            z-index: 9990;
            display: none;
            padding: 12px 14px calc(12px + env(safe-area-inset-bottom));
            border-top: 1px solid rgba(17, 24, 39, 0.10);
            background: rgba(255, 255, 255, 0.96);
            box-shadow: 0 -18px 45px rgba(17, 24, 39, 0.18);
            backdrop-filter: blur(10px);
        }

        .sticky-checkin-bar.active {
            display: block;
        }

        .sticky-checkin-inner {
            max-width: 520px;
            margin: 0 auto;
        }

        .sticky-checkin-summary {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            margin-bottom: 10px;
            padding: 10px 12px;
            border-radius: 16px;
            background: var(--bg);
            border: 1px solid var(--border);
        }

        .sticky-checkin-name {
            min-width: 0;
        }

        .sticky-checkin-name strong {
            display: block;
            color: var(--dark);
            font-size: 15px;
            font-weight: 900;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .sticky-checkin-name span {
            display: block;
            margin-top: 2px;
            color: var(--muted);
            font-size: 12px;
            font-weight: 700;
        }

        .sticky-guest-select {
            min-width: 116px;
        }

        .sticky-guest-select label {
            display: block;
            margin-bottom: 4px;
            color: var(--muted);
            font-size: 11px;
            font-weight: 800;
            text-align: right;
        }

        .sticky-guest-select select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid var(--border);
            border-radius: 12px;
            background: #FFFFFF;
            color: var(--dark);
            font-size: 15px;
            font-weight: 900;
            outline: none;
        }

        .sticky-confirm-button {
            width: 100%;
            min-height: 54px;
            border-radius: 18px;
            background: var(--orange);
            color: var(--dark);
            font-size: 18px;
            font-weight: 900;
           
        }

        .sticky-confirm-button:active {
            transform: scale(0.99);
        }

        .sticky-confirm-button:disabled {
            cursor: not-allowed;
            opacity: 0.65;
            box-shadow: none;
        }

        @media (max-width: 1024px) {
            .grid {
                grid-template-columns: 1fr;
            }

            .search-box {
                flex-direction: column;
            }

            .search-box button,
            .actions button {
                width: 100%;
            }

            #reader {
                min-height: 300px;
            }
        }

        @media (max-width: 768px) {
            :root {
                --topbar-height: 66px;
            }

            .topbar {
                padding: 12px 14px;
            }

            .brand-logo {
                width: 84px;
                max-height: 36px;
            }

            .header-strip {
                height: 30px;
            }

            .brand {
                font-size: 20px;
            }

            .badge {
                display: none;
            }

            .container {
                margin-top: 14px;
                padding: 0 12px 200px;
            }

            .event-card,
            .panel {
                border-radius: 16px;
            }

            .panel {
                padding: 14px;
            }

            .actions {
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
            }

            #reader {
                min-height: 270px;
            }

            .popup-card {
                max-width: 390px;
                border-radius: 20px;
            }

            .popup-header {
                padding: 20px 16px;
            }

            .popup-body {
                padding: 16px;
            }
        }

        @media (max-width: 600px) {
            .popup-overlay {
                align-items: stretch;
                padding: 0;
            }

            .popup-card {
                width: 100%;
                max-width: none;
                height: 100dvh;
                max-height: 100dvh;
                border-radius: 0;
            }

            .popup-header {
                padding: calc(18px + env(safe-area-inset-top)) 16px 18px;
            }

            .popup-body {
                padding: 14px 14px 0;
            }

            .popup-name-box {
                margin-bottom: 10px;
                padding: 12px;
            }

            .popup-grid {
                grid-template-columns: 1fr;
                gap: 8px;
            }

            .popup-info {
                padding: 11px 12px;
            }

            .popup-icon {
                width: 58px;
                height: 58px;
                margin-bottom: 10px;
                font-size: 34px;
            }

            .popup-title {
                font-size: 21px;
            }

            .popup-message {
                font-size: 13px;
            }

            .event-title {
                font-size: 20px;
            }

            .actions {
                grid-template-columns: 1fr;
            }

            .info-row {
                display: grid;
                grid-template-columns: 1fr;
                gap: 4px;
            }

            .info-row span:last-child {
                text-align: left;
            }

            .sticky-checkin-summary {
                align-items: stretch;
                flex-direction: column;
            }

            .sticky-guest-select {
                width: 100%;
                min-width: 0;
            }

            .sticky-guest-select label {
                text-align: left;
            }

            .popup-name {
                font-size: 20px;
            }
        }

        @media (max-width: 390px) {
            :root {
                --topbar-height: 62px;
            }

            .topbar {
                padding: 10px 12px;
            }

            .brand-logo {
                width: 72px;
            }

            .brand {
                font-size: 18px;
            }

            .container {
                padding-left: 10px;
                padding-right: 10px;
            }

            .event-card,
            .panel {
                padding: 12px;
            }

            #reader {
                min-height: 240px;
            }

            .sticky-checkin-bar {
                padding-left: 10px;
                padding-right: 10px;
            }

            .sticky-confirm-button {
                min-height: 50px;
                font-size: 16px;
            }
        }
        [hidden] { display: none !important; }

        [hidden] { display: none !important; }
        .gate-settings-trigger { background: transparent; color: white; border: 1px solid #ffffff66; border-radius: 8px; padding: 8px; font-size: 18px; cursor: pointer; }
        .gate-dialog { border: 0; border-radius: 16px; padding: 18px; width: min(92vw, 390px); max-height: 90dvh; overflow: auto; color: #111827; background: white; box-shadow: 0 12px 48px #0004; }
        .gate-dialog::backdrop { background: #11182799; }
        .gate-dialog h2 { font-size: 18px; margin: 0 0 12px; }
        .gate-dialog p { margin: 6px 0; font-size: 13px; }
        .gate-pref { display:flex; align-items:center; justify-content:space-between; gap:12px; padding:12px 0; border-bottom:1px solid #e2e8f0; }
        .gate-pref input { width:22px; height:22px; accent-color:#213B73; }
        .gate-dialog select { padding:10px; border:1px solid #cbd5e1; border-radius:8px; background:white; color:#111827; font:inherit; min-width:0; }
        .gate-dialog-actions { display:grid; gap:8px; margin-top:12px; }
        .gate-dialog-actions button { min-height:44px; }
        #gateCorrection { margin:8px 0; padding:8px 12px; border:1px solid #cbd5e1; border-radius:10px; background:white; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:8px; font-size:13px; }
        #gateCorrection button, #popupUndoButton { min-height:44px; }
        .gate-quantity { display:flex; gap:5px; margin:12px 0; }
        .gate-quantity button { flex:1; min-width:0; min-height:44px; border:1px solid #cbd5e1; border-radius:8px; background:#f1f5f9; color:#111827; font-weight:700; }
        .gate-quantity button[aria-pressed="true"] { background:#213B73; color:white; }
        .gate-quantity select { flex:1; }
        .gate-correct-preview { background:#f8fafc; border-radius:8px; padding:10px; }
        .gate-correct-preview p { display:flex; justify-content:space-between; gap:8px; }
        .popup-overlay.gate-success .popup-grid { grid-template-columns:repeat(3,minmax(0,1fr)); gap:6px; }
        .popup-overlay.gate-success .popup-info { padding:8px; border-radius:10px; text-align:center; }
        .popup-overlay.gate-success .popup-info span { font-size:11px; }
        .popup-overlay.gate-success .popup-info strong { font-size:17px; }
        .popup-overlay.gate-success .popup-header { padding:14px 12px; }
        .popup-overlay.gate-success .popup-icon { width:40px; height:40px; font-size:24px; margin-bottom:5px; }
        .popup-overlay.gate-success .popup-title { font-size:21px; }
        .popup-overlay.gate-success .popup-name-box { padding:8px; margin-bottom:8px; }
        .popup-overlay.gate-success .popup-actions { position:static; padding:4px 0 8px; margin-top:8px; gap:6px; }
        .popup-overlay.gate-success .popup-actions button { min-height:44px; border-radius:10px; }
        .popup-overlay.gate-success .popup-time { margin-top:8px; }
        @media(max-width:600px) {
            .gate-dialog { margin:auto auto 0; width:100%; max-width:100%; border-radius:16px 16px 0 0; padding-bottom:calc(18px + env(safe-area-inset-bottom)); }
            .popup-overlay.gate-success { align-items:center; padding:12px; }
            .popup-overlay.gate-success .popup-card { height:auto; max-height:calc(100dvh - 24px); border-radius:16px; }
            .popup-overlay.gate-success .popup-body { padding:12px; }
        }
        .camera-preview { position:relative; }
        .camera-recovery { position:absolute; inset:0; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:10px; padding:16px; text-align:center; color:white; background:#18212d; border-radius:12px; }
        .camera-recovery button { min-height:44px; }
        .camera-choice { display:flex; align-items:center; gap:8px; margin:0 0 10px; font-size:13px; }
        .camera-choice select { flex:1; min-width:0; padding:8px; border:1px solid #cbd5e1; border-radius:8px; background:white; color:#111827; }
        @media(max-width:600px) {
            .gate-tabs { display:grid; grid-template-columns:repeat(4,minmax(0,1fr)); overflow:visible; gap:5px; margin:10px 0; }
            .gate-tab { padding:8px 3px; font-size:11px; white-space:normal; line-height:1.25; min-width:0; min-height:44px; }
            .event-card { padding:12px; margin-bottom:10px; }
            .event-title { font-size:18px; }
            .event-meta { font-size:12px; }
        }
        .gate-tab { display:flex; flex-direction:column; align-items:center; justify-content:center; gap:4px; flex:1; }
        .gate-tab svg,.gate-settings-trigger svg,.gate-camera-toggle svg { width:19px; height:19px; flex:none; }
        .gate-settings-trigger,.gate-camera-toggle { display:inline-flex; align-items:center; justify-content:center; min-width:44px; min-height:44px; padding:7px; }
        .gate-panel-heading { display:flex; align-items:center; justify-content:space-between; gap:8px; margin-bottom:8px; }
        .gate-panel-heading .panel-title { margin:0; }
        .gate-camera-toggle { color:var(--blue); background:transparent; }
        .camera-recovery > svg { width:36px; height:36px; color:#cbd5e1; }
        .camera-recovery span { font-size:13px; color:#cbd5e1; }
        .camera-recovery button { display:inline-flex; align-items:center; justify-content:center; gap:6px; padding:8px 14px; }
        .camera-recovery button svg { width:16px; height:16px; }
        .gate-search-field { display:flex; align-items:center; position:relative; min-width:0; flex:1; }
        .gate-search-field svg { position:absolute; left:11px; width:17px; height:17px; color:#64748b; pointer-events:none; }
        #manualInput { width:100%; padding-left:34px; }
        .gate-manual-panel .search-box { display:flex; flex-direction:column; gap:8px; }
        .gate-manual-panel .search-box button { width:100%; }
        @media(max-width:600px) {
            :root { --topbar-height:58px; }
            .topbar { padding:6px 12px; }
            .brand-wrap { gap:8px; }
            .brand-logo { width:82px; }
            .header-strip { display:none; }
            .brand { font-size:16px; }
            .container { margin:10px auto; padding-left:10px; padding-right:10px; }
            .event-card { padding:10px; border-radius:10px; margin-bottom:8px; }
            .event-title { font-size:16px; margin-bottom:3px; }
            .gate-tabs { margin:8px 0; gap:4px; }
            .gate-tab { min-height:52px; padding:6px 2px; border-radius:9px; }
            .gate-scan-layout { display:block; background:white; border:1px solid var(--border); border-radius:12px; overflow:hidden; }
            .gate-scan-layout > .panel { border:0; box-shadow:none; border-radius:0; padding:12px; }
            .gate-manual-panel { border-top:1px solid var(--border) !important; }
            .gate-manual-panel .panel-title { font-size:14px; margin-bottom:8px; }
            .gate-camera-panel #reader { min-height:220px; }
            .gate-camera-panel .camera-help.active { padding:6px 0; background:transparent; border:0; font-size:12px; }
            .gate-camera-panel .camera-help p { margin:4px 0; color:var(--muted); }
            .gate-camera-panel .scanner-status { font-size:12px; }
        }
        .gate-pref .gate-switch { position:relative; display:inline-flex; width:44px; height:26px; flex:0 0 44px; }
        .gate-pref .gate-switch input { position:absolute; inset:0; width:100%; height:100%; margin:0; opacity:0; cursor:pointer; z-index:1; }
        .gate-switch-track { width:44px; height:26px; border-radius:20px; background:#cbd5e1; position:relative; pointer-events:none; }
        .gate-switch-track::after { content:''; position:absolute; left:3px; top:3px; width:20px; height:20px; background:white; border-radius:50%; }
        .gate-switch input:checked + .gate-switch-track { background:#213B73; }
        .gate-switch input:checked + .gate-switch-track::after { transform:translateX(18px); }
        .gate-switch input:focus-visible + .gate-switch-track { outline:2px solid #FD9618; outline-offset:3px; }
        .gate-scan-layout { align-items:start; }
        .gate-camera-note { font-size:12px; color:var(--muted); margin:10px 0 0; }
        .gate-camera-panel .actions:has(> button[hidden]):not(:has(> button:not([hidden]))) { display:none; }
        .gate-camera-panel .actions:has(> button:not([hidden])) { margin-top:12px; }
        .camera-recovery { overflow:auto; }
        .camera-recovery span { max-width:280px; }
        .gate-feedback-dialog { margin:auto; padding:20px; width:min(calc(100vw - 24px),360px); max-width:360px; border:0; border-radius:18px; text-align:center; overflow:auto; max-height:calc(100dvh - 24px); background:#fff; color:#111827; box-shadow:0 20px 60px #11182740; }
        .gate-feedback-heading { padding:0; color:#111827; background:white; }
        #gateFeedbackSymbol { display:flex; align-items:center; justify-content:center; width:52px; height:52px; margin:0 auto 12px; border-radius:50%; background:#eff6ff; color:#213b73; font-size:30px; font-weight:700; }
        #gateFeedbackSymbol svg { width:27px; height:27px; }
        .gate-feedback-heading[data-kind="error"] #gateFeedbackSymbol { background:#fef2f2; color:#dc2626; }
        .gate-feedback-heading[data-kind="warning"] #gateFeedbackSymbol { background:#fffbeb; color:#b45309; }
        .gate-feedback-heading[data-kind="progress"] #gateFeedbackSymbol svg { animation:gateFeedbackSpin 0.9s linear infinite; }
        @keyframes gateFeedbackSpin { to { transform:rotate(360deg); } }
        .gate-feedback-heading h2 { margin:0; font-size:19px; line-height:1.3; font-weight:800; }
        #gateFeedbackMessage { padding:10px 0 16px; margin:0; color:#64748b; font-size:14px; overflow-wrap:anywhere; }
        #gateFeedbackAction { margin:0; width:100%; min-height:44px; background:#213b73; color:white; border-radius:10px; }
        .gate-feedback-dialog::backdrop { background:#11182799; }
        #checkInPopup { align-items:center; padding:12px; }
        #checkInPopup .popup-card { width:100%; max-width:360px; height:auto; max-height:calc(100dvh - 24px); border-radius:18px; }
        #checkInPopup .popup-header { padding:18px 16px 6px; background:white; color:#111827; }
        #checkInPopup .popup-icon { width:56px; height:56px; margin:0 auto 10px; font-size:30px; background:#dcfce7; color:#15803d; }
        #checkInPopup .popup-header.warning .popup-icon { background:#fffbeb; color:#b45309; }
        #checkInPopup .popup-header.error .popup-icon { background:#fef2f2; color:#dc2626; }
        #checkInPopup .popup-title { font-size:19px; line-height:1.25; }
        #checkInPopup.gate-success .popup-title { color:#15803d; }
        #checkInPopup .popup-message { color:#64748b; font-size:13px; }
        #checkInPopup .popup-body { padding:10px 16px 16px; }
        #checkInPopup .popup-name-box { background:transparent; padding:4px; margin-bottom:10px; }
        #checkInPopup .popup-label { display:none; }
        #checkInPopup .popup-name { font-size:20px; }
        #checkInPopup .popup-card-type { margin:3px 0 0; color:#64748b; font-size:12px; }
        #checkInPopup .popup-grid { grid-template-columns:repeat(3,minmax(0,1fr)); gap:6px; }
        #checkInPopup .popup-info { background:#f8fafc; border-radius:9px; padding:8px 4px; text-align:center; }
        #checkInPopup .popup-info span { font-size:10px; }
        #checkInPopup .popup-info strong { font-size:16px; color:#213b73; }
        #checkInPopup .popup-actions { position:static; padding:0; margin-top:10px; gap:6px; }
        #checkInPopup .popup-actions button { min-height:44px; border-radius:10px; }
        #checkInPopup .popup-actions .btn-primary { width:100%; background:#213b73; color:white; }
        #checkInPopup .popup-time { margin-top:6px; font-size:11px; }
        #popupCountdown { text-align:center; color:#64748b; font-size:11px; margin-top:6px; }
        #popupCountdownTrack { height:4px; border-radius:4px; background:#e2e8f0; overflow:hidden; margin-top:6px; }
        #popupCountdownBar { width:100%; height:100%; background:#fd9618; transform-origin:left; }
        @keyframes gatePopupCountdown { from { transform:scaleX(1); } to { transform:scaleX(0); } }
        @media(prefers-reduced-motion:reduce) { .gate-feedback-heading[data-kind="progress"] #gateFeedbackSymbol svg, #popupCountdownBar { animation:none !important; } }
    </style>
</head>
<body>

<header class="topbar">
    <div class="topbar-inner">
        <div class="brand-wrap">
            <img
                src="{{ asset('images/elive-cardw-logo.png') }}"
                alt="eLive Card Logo"
                class="brand-logo"
                onerror="this.style.display='none';"
            >

            <div class="header-strip"></div>

            <div class="brand">Gate Check-in</div>
        </div>

        <button type="button" class="gate-settings-trigger" onclick="openGateSettings()" aria-label="Scanner settings" title="Scanner settings"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="3"/><path d="m9 3-.6 2.4-2 .9L4 5.5 2 9l1.8 1.7v2.6L2 15l2 3.5 2.4-.8 2 .9L9 21h6l.6-2.4 2-.9 2.4.8 2-3.5-1.8-1.7v-2.6L22 9l-2-3.5-2.4.8-2-.9L15 3z"/></svg></button>
    </div>
</header>

<div class="container">
    <div class="event-card">
        <h1 class="event-title">{{ $event->title ?? $event->name ?? 'Event' }}</h1>
        <div class="event-meta">
            @if(isset($gateOfficerLink))
                {{ $gateOfficerLink->name }} @if($gateOfficerLink->gate_name) · {{ $gateOfficerLink->gate_name }} @endif
                @if(!empty($event->event_date)) · @endif
            @endif
            @if(! empty($event->event_date))
                {{ \Illuminate\Support\Carbon::parse($event->event_date)->format('d M Y') }}
            @endif

            @if(! empty($event->venue_name))
                · {{ $event->venue_name }}
            @endif
        </div>
    </div>

    <nav class="gate-tabs" aria-label="Gate scanner sections">
        <button type="button" class="gate-tab active" data-tab="scan" onclick="switchGateTab('scan')"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 8V4h4m8 0h4v4M4 16v4h4m8 0h4v-4M8 12h8M12 8v8"/></svg><span>Scan</span></button>
        <button type="button" class="gate-tab" data-tab="attendees" onclick="switchGateTab('attendees')"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3"/><path d="M3 20v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6m2 3a5 5 0 0 1 3 4v2"/></svg><span>Attendees</span></button>
        <button type="button" class="gate-tab" data-tab="statistics" onclick="switchGateTab('statistics')"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20V12h4v8m2 0V4h4v16m2 0v-11h4v11"/></svg><span>Statistics</span></button>
        <button type="button" class="gate-tab" data-tab="recent" onclick="switchGateTab('recent')" aria-label="{{ ($usingSharedLink ?? false) && !isset($gateOfficerLink) ? 'All Scans' : 'My Recent Scans' }}"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 1 2 6M3 4v8h8m1-5v5l4 2"/></svg><span>History</span></button>
    </nav>
    <section id="gateTabScan">
        <div id="gateCorrection" hidden><span id="gateRecentLabel"></span><button type="button" id="gateUndoButton" class="btn-light" onclick="openGateCorrection()">Undo / Correct</button></div>
    <div class="grid gate-scan-layout">
        <div class="panel gate-camera-panel">
            <div class="gate-panel-heading"><h2 class="panel-title">QR Scanner</h2><button type="button" class="gate-camera-toggle" aria-label="Choose camera" title="Choose camera" aria-expanded="false" onclick="toggleGateCameraChoice(this)"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="6" width="18" height="14" rx="2"/><path d="M8 6l2-3h4l2 3"/><circle cx="12" cy="13" r="3"/><path d="M15 12l2 2-2 2"/></svg></button></div>
            <label class="camera-choice" id="gateCameraChoiceRow" hidden>Camera <select id="gateCameraChoice" aria-label="Scanner camera"><option value="auto">Automatic (rear preferred)</option><option value="rear">Rear camera</option><option value="front">Front camera</option></select></label>
            <div class="camera-preview">
                <div id="reader"></div>
                <div id="cameraRecovery" class="camera-recovery" role="status" aria-live="polite" hidden>
                    <svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18M4 8v10h14M8 6l2-3h4l2 3h4v12M10 10a3 3 0 0 0 4 4"/></svg>
                    <strong id="cameraHelpTitle">Camera unavailable</strong>
                    <span id="cameraHelpMessage">Check camera access and try again.</span>
                    <details id="cameraTechnicalDetails" hidden style="max-width:100%;font-size:11px;color:#cbd5e1;overflow-wrap:anywhere"><summary>Technical details</summary><span id="cameraTechnicalMessage"></span></details>
                    <button type="button" class="btn-orange" onclick="startScanner()"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 7v5h-5M4 17v-5h5M5 8a8 8 0 0 1 14-2l1 6M4 12l1 6a8 8 0 0 0 14-2"/></svg> Retry Camera</button>
                </div>
            </div>

            <div id="scannerStatus" class="scanner-status" aria-live="polite">
                <span class="scanner-status-dot"></span>
                <span id="scannerStatusText">Camera is not running.</span>
            </div>


            <p id="cameraHelp" class="gate-camera-note" hidden>Manual search remains available.</p>

            <div class="actions">
                <button
                    type="button"
                    id="startScannerButton"
                    class="btn-primary"
                    onclick="startScanner()"
                >
                    Start Scanner
                </button>

                <button
                    type="button"
                    id="stopScannerButton"
                    hidden
                    class="btn-light"
                    onclick="stopScanner()"
                    disabled
                >
                    Stop Scanner
                </button>
            </div>
        </div>

        <div class="panel gate-manual-panel">
            <h2 class="panel-title">Manual search</h2>

            <form id="manualSearchForm" class="search-box">
                <div class="gate-search-field"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="10" cy="10" r="6"/><path d="m15 15 5 5"/></svg>
                <input
                    type="text"
                    id="manualInput"
                    name="search"
                    placeholder="Name, phone or serial number"
                    aria-label="Search by name, phone, serial number or short code"
                    autocomplete="off"
                ></div>
                <button type="submit" class="btn-primary">Search Invitee</button>
            </form>

            <div id="resultBox" class="result">
                <div class="result-title" id="resultTitle"></div>
                <div id="resultMessage"></div>

                <div class="info-list" id="inviteeInfo"></div>

                <div class="guest-control" id="guestControl">
                    <label>Check-in action</label>
                    <div class="recent-meta">
                        Use the fixed button at the bottom of the screen to confirm check-in.
                    </div>
                </div>
            </div>
        </div>
    </div>

    </section>
    <section id="gateTabAttendees" hidden>
        <div class="panel">
            <h2 class="panel-title">All Event Attendees</h2>
            <div class="gate-roster-controls">
                <input id="rosterSearch" type="search" placeholder="Search name, phone or serial" autocomplete="off">
                <select id="rosterStatus" aria-label="Filter attendance status">
                    <option value="all">All statuses</option>
                    <option value="not_checked_in">Not Checked In</option>
                    <option value="partial">Partially Checked In</option>
                    <option value="checked_in">Checked In</option>
                </select>
                <button type="button" class="btn-primary" onclick="loadGateRoster(1)">Search</button>
            </div>
            <div class="gate-table-scroll"><table class="gate-table">
                <thead><tr><th>Name</th><th>Card Type</th><th>Admitted</th><th>Status</th><th>Time</th></tr></thead>
                <tbody id="rosterRows"><tr><td colspan="5">Select this tab to load attendees.</td></tr></tbody>
            </table></div>
            <div class="gate-roster-footer"><span id="rosterCount"></span>
                <button type="button" id="rosterPrevious" class="btn-light" onclick="loadGateRoster(rosterPage-1)">Previous</button>
                <button type="button" id="rosterNext" class="btn-light" onclick="loadGateRoster(rosterPage+1)">Next</button>
            </div>
        </div>
    </section>
    <section id="gateTabStatistics" hidden>
    <div class="panel">
    <h2 class="panel-title">Event Attendance</h2>
    <div class="gate-guest-totals" aria-label="Event guest totals" aria-live="polite">
        <div><strong id="gateExpected">{{ number_format($guestTotals['expected']) }}</strong><span>Expected</span></div>
        <div><strong id="gateCheckedIn">{{ number_format($guestTotals['checked_in']) }}</strong><span>Checked in</span></div>
        <div><strong id="gateRemaining">{{ number_format($guestTotals['remaining']) }}</strong><span>Remaining</span></div>
    </div>
        @php
            $attendanceRate = $guestTotals['expected'] > 0 ? min(100, $guestTotals['checked_in'] / $guestTotals['expected'] * 100) : 0;
        @endphp
        <progress id="gateAttendanceProgress" class="gate-attendance-progress" max="100" value="{{ $attendanceRate }}" aria-label="Attendance percentage"></progress>
        <div class="gate-attendance-rate" id="gateAttendanceRate">{{ number_format($attendanceRate, 1) }}% attendance</div>
        <div class="gate-roster-footer"><span id="gateStatisticsStatus" class="gate-attendance-rate" role="status">Auto-refresh every 15s</span><button type="button" class="btn-light" onclick="refreshGateStatistics()">Refresh</button></div>
    </div>
    </section>
    <section id="gateTabRecent" hidden>
    <div class="panel footer-panel">
        <h2 class="panel-title">{{ ($usingSharedLink ?? false) && !isset($gateOfficerLink) ? 'All Scans' : 'My Recent Scans' }}</h2>

        @if ($usingSharedLink ?? false)
            <form class="gate-roster-controls" onsubmit="event.preventDefault(); loadGateScans(1)">
                <input id="scanSearch" type="search" maxlength="100"
                    aria-label="Search scans by name or card serial" placeholder="Search name or card serial">
                <button type="submit" class="btn-primary">Search</button>
            </form>
            <div id="gateScanRows" class="recent-list"></div>
            <div class="gate-roster-footer">
                <span id="scanCount" aria-live="polite"></span>
                <button type="button" id="scanPrevious" class="btn-light" onclick="loadGateScans(scanPage - 1)" disabled>Previous</button>
                <button type="button" id="scanNext" class="btn-light" onclick="loadGateScans(scanPage + 1)" disabled>Next</button>
            </div>
        @else
            <div id="recentCheckInsList" class="recent-list"><div class="recent-meta">Open this tab to load recent scans.</div></div>
        @endif
    </div>
    </section>
</div>



{{-- Sticky Confirm Check-in Bar --}}
<div id="stickyCheckInBar" class="sticky-checkin-bar" aria-live="polite">
    <div class="sticky-checkin-inner">
        <div class="sticky-checkin-summary">
            <div class="sticky-checkin-name">
                <strong id="stickyInviteeName">No invitee selected</strong>
                <span id="stickyInviteeSummary">Scan or search an invitee first.</span>
            </div>

            <div class="sticky-guest-select" id="stickyGuestSelect">
                <label for="stickyGuestCount">Guests</label>
                <select id="stickyGuestCount">
                    <option value="1">1 guest</option>
                </select>
            </div>
        </div>

        <div id="doubleAdmissionActions" hidden style="display:grid;grid-template-columns:1fr 1fr;gap:8px;width:100%">
            <button type="button" class="btn-primary" onclick="confirmCheckIn(2)">Check In Both Guests</button>
            <button type="button" class="btn-light" onclick="confirmCheckIn(1)">Check In 1 Guest</button>
        </div>
        <button type="button" class="btn-light" onclick="resetForNextGuest()">Cancel</button>
        <button
            type="button"
            id="stickyConfirmButton"
            class="sticky-confirm-button"
            onclick="confirmCheckIn()"
        >
            Confirm Check-in
        </button>
    </div>
</div>

<dialog id="gateSettings" class="gate-dialog" aria-labelledby="gateSettingsTitle">
    <h2 id="gateSettingsTitle">Scanner Settings</h2>
    <label class="gate-pref"><span>Sound</span><span class="gate-switch"><input id="gateSound" type="checkbox" role="switch" checked><span class="gate-switch-track" aria-hidden="true"></span></span></label>
    <label class="gate-pref"><span>Vibration</span><span class="gate-switch"><input id="gateVibration" type="checkbox" role="switch" checked><span class="gate-switch-track" aria-hidden="true"></span></span></label>
    <label class="gate-pref"><span>Auto Scan Next</span><span class="gate-switch"><input id="gateAutoNext" type="checkbox" role="switch" checked><span class="gate-switch-track" aria-hidden="true"></span></span></label>
    <label class="gate-pref" id="gateDelayRow">Auto scan delay <select id="gateDelay"><option value="1">1 second</option><option value="2" selected>2 seconds</option><option value="3">3 seconds</option><option value="5">5 seconds</option></select></label>
    <p>Preferences are saved on this browser. Sound and vibration depend on device support.</p>
    <div class="gate-dialog-actions"><button class="btn-orange" type="button" onclick="document.getElementById('gateSettings').close()">Done</button><button class="btn-light" type="button" onclick="resetGatePreferences()">Reset to defaults</button></div>
</dialog>
<dialog id="gateCorrectionDialog" class="gate-dialog" aria-labelledby="gateCorrectionTitle">
    <h2 id="gateCorrectionTitle">Correct Check-in</h2>
    <strong id="gateCorrectionSummary"></strong>
    <p id="gateCorrectionPrevious"></p>
    <div id="gateCorrectionOptions">
        <label for="gateCorrectedCount">Actual guests admitted in the last scan</label>
        <div class="gate-quantity" id="gateQuantityButtons"></div>
        <div class="gate-quantity" id="gateQuantitySelect"><button type="button" aria-label="Decrease quantity" onclick="stepGateQuantity(-1)">−</button><select id="gateCorrectedCount"></select><button type="button" aria-label="Increase quantity" onclick="stepGateQuantity(1)">+</button></div>
        <div class="gate-correct-preview"><p>New total admitted <strong id="gateCorrectTotal"></strong></p><p>Remaining guests <strong id="gateCorrectRemaining"></strong></p></div>
        <p id="gateReverseWarning" hidden>Reverses all guests from the last admission.</p>
        <div class="gate-dialog-actions"><button type="button" id="gateApplyCorrection" class="btn-orange" onclick="applyGateCorrection()">Apply correction</button><button type="button" class="btn-light" onclick="closeGateCorrection()">Cancel</button></div>
    </div>
    <p id="gateCorrectionStatus" aria-live="polite"></p>
</dialog>

{{-- Check-in Success Popup --}}
<dialog id="gateFeedbackDialog" class="gate-dialog gate-feedback-dialog" aria-labelledby="gateFeedbackTitle">
    <div id="gateFeedbackHeading" class="gate-feedback-heading" data-kind="progress">
        <span id="gateFeedbackSymbol" aria-hidden="true">
            <svg data-feedback-icon="progress" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><path d="M12 3a9 9 0 1 1-9 9"/></svg>
            <svg data-feedback-icon="error" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" hidden><circle cx="12" cy="12" r="9"/><path d="m9 9 6 6m0-6-6 6"/></svg>
            <svg data-feedback-icon="warning" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" hidden><path d="M12 3 2.5 20h19L12 3Z M12 9v4m0 3v.1"/></svg>
        </span>
        <h2 id="gateFeedbackTitle">Verifying invitation</h2>
    </div>
    <p id="gateFeedbackMessage" role="status"></p>
    <button type="button" id="gateFeedbackAction" class="btn-primary" hidden></button>
</dialog>

<div id="checkInPopup" class="popup-overlay" role="dialog" aria-modal="true" aria-labelledby="popupTitle">
    <div class="popup-card">
        <div id="popupHeader" class="popup-header">
            <div id="popupIcon" class="popup-icon">✓</div>
            <h2 id="popupTitle" class="popup-title">Check-in Successful</h2>
            <p id="popupMessage" class="popup-message">Invitee checked in successfully.</p>
        </div>

        <div class="popup-body">
            <div class="popup-name-box">
                <p class="popup-label">Invitee Name</p>
                <p id="popupInviteeName" class="popup-name">-</p>
                <p id="popupCardTypeLabel" class="popup-card-type" hidden></p>
            </div>

            <div class="popup-grid">
                <div class="popup-info">
                    <span>Card Type</span>
                    <strong id="popupCardType">-</strong>
                </div>

                <div class="popup-info">
                    <span>Table</span>
                    <strong id="popupTableNumber">-</strong>
                </div>

                <div class="popup-info">
                    <span>Previously Admitted</span>
                    <strong id="popupPreviouslyCheckedIn">-</strong>
                </div>

                <div class="popup-info">
                    <span>Guests Admitted Now</span>
                    <strong id="popupGuestsNow">-</strong>
                </div>

                <div class="popup-info">
                    <span>Total Admitted</span>
                    <strong id="popupCheckedIn">-</strong>
                </div>

                <div class="popup-info">
                    <span>Remaining Guests</span>
                    <strong id="popupRemaining">-</strong>
                </div>

                <div class="popup-info">
                    <span>Category</span>
                    <strong id="popupCategory">-</strong>
                </div>

                <div class="popup-info">
                    <span>Serial Number</span>
                    <strong id="popupSerialNumber">-</strong>
                </div>
            </div>

            <p id="popupTime" class="popup-time">-</p>

            <div class="popup-actions">
                <button type="button" class="btn-primary" onclick="closeCheckInPopup()">
                    Scan Next
                </button>
                <button type="button" id="popupUndoButton" class="btn-light" hidden onclick="openGateCorrection()">Undo / Correct</button>
            </div>
            <div id="popupCountdown" hidden><span id="popupCountdownText"></span><div id="popupCountdownTrack" aria-hidden="true"><div id="popupCountdownBar"></div></div></div>
        </div>
    </div>
</div>

<script>
    let html5QrCode = null;
    let selectedInviteeId = null;
    let selectedInvitee = null;
    let manualMatchesOpen = false;
    let selectedMethod = 'manual';
    let remainingGuests = 0;
    let scannerRunning = false;
    let scannerStarting = false;
    let scannerStopping = false;
    let verificationInProgress = false;
    let checkInInProgress = false;
    let lastScannedValue = null;
    let lastScannedAt = 0;
    let verifyAbortController = null;
    let scanLocked = false;
    let scannerRestartTimer = null;

    @php
        $scannerRoute = isset($gateOfficerLink) ? 'gate.share.officer.' : (($usingSharedLink ?? false) ? 'gate.share.' : 'gate.check-in.');
        $scannerEvent = isset($gateOfficerLink) ? $gateOfficerLink->token : (($usingSharedLink ?? false) ? $event->gateShareToken() : $event->getKey());
        $scanHistoryUrl = ($usingSharedLink ?? false) ? route($scannerRoute.'scans', ['event' => $scannerEvent]) : null;
    @endphp
    const verifyUrl = @json(route($scannerRoute.'verify', ['event' => $scannerEvent]));
    const correctionUrl = @json(route($scannerRoute.'correct', ['event' => $scannerEvent]));
    const confirmUrl = @json(route($scannerRoute.'confirm', ['event' => $scannerEvent]));
    const attendeesUrl = @json(route($scannerRoute.'attendees', ['event' => $scannerEvent]));
    const statisticsUrl = @json(route($scannerRoute.'statistics', ['event' => $scannerEvent]));
    let statisticsBusy = false;
    let totalsVersion = 0;
    let rosterPage = 1;
    let rosterLastPage = 1;
    const scanHistoryUrl = @json($scanHistoryUrl);
    let scanPage = 1;
    let scanRequest = null;

    function switchGateTab(tab) {
        if (checkInInProgress || verificationInProgress || correctionOpen || correctionBusy || unresolvedAdmission) return;
        ['scan', 'attendees', 'statistics', 'recent'].forEach(key => {
            document.getElementById('gateTab' + key.charAt(0).toUpperCase() + key.slice(1)).hidden = key !== tab;
            document.querySelector('[data-tab="' + key + '"]').classList.toggle('active', key === tab);
        });
        if (tab !== 'scan') { clearSelection(); stopScanner(); }
        if (tab === 'scan') startScanner();
        if (tab === 'attendees') loadGateRoster(rosterPage);
        if (tab === 'statistics') refreshGateStatistics();
        if (tab === 'recent') {
            if (scanHistoryUrl) loadGateScans(scanPage);
            else loadGateRoster(1);
        }
    }

    function updateGateGuestTotals(totals) {
        if (!totals) return;
        totalsVersion++;
        for (const [id, key] of [['gateExpected', 'expected'], ['gateCheckedIn', 'checked_in'], ['gateRemaining', 'remaining']]) {
            const value = Number(totals[key]);
            const element = document.getElementById(id);
            if (element && Number.isFinite(value) && element.textContent !== value.toLocaleString()) element.textContent = value.toLocaleString();
        }
        const expected = Number(totals.expected);
        const checked = Number(totals.checked_in);
        const rate = expected > 0 ? Math.min(100, Math.max(0, checked / expected * 100)) : 0;
        document.getElementById('gateAttendanceProgress').value = rate;
        document.getElementById('gateAttendanceRate').textContent = rate.toFixed(1) + '% attendance';
    }

    async function refreshGateStatistics() {
        const status = document.getElementById('gateStatisticsStatus');
        if (statisticsBusy || document.hidden || checkInInProgress || verificationInProgress || correctionBusy || unresolvedAdmission) return;
        statisticsBusy = true;
        const version = totalsVersion;
        status.textContent = 'Refreshing…';
        try {
            const response = await fetch(statisticsUrl, {
                credentials: 'same-origin', headers: {Accept: 'application/json'}, cache: 'no-store'
            });
            if (!response.ok) throw new Error('Statistics unavailable');
            const data = await response.json();
            if (!data.guest_totals) throw new Error('Statistics unavailable');
            if (version === totalsVersion && !checkInInProgress && !verificationInProgress && !correctionBusy && !unresolvedAdmission) updateGateGuestTotals(data.guest_totals);
            status.textContent = 'Auto-refresh every 15s';
        } catch (error) {
            status.textContent = 'Could not refresh. Showing last available totals.';
        } finally {
            statisticsBusy = false;
        }
    }

    async function loadGateRoster(page = 1) {
        if (page < 1 || page > rosterLastPage && rosterLastPage > 0) return;
        const params = new URLSearchParams({
            page: String(page),
            search: document.getElementById('rosterSearch').value,
            status: document.getElementById('rosterStatus').value,
        });
        try {
            const response = await fetch(attendeesUrl + '?' + params.toString(), {
                credentials: 'same-origin', headers: {Accept: 'application/json'}
            });
            if (!response.ok) throw new Error('Could not load attendee records.');
            const data = await response.json();
            updateGateGuestTotals(data.guest_totals);
            rosterPage = data.current_page;
            rosterLastPage = data.last_page;
            document.getElementById('rosterCount').textContent = data.total + ' attendees · Page ' + rosterPage + ' / ' + rosterLastPage;
            document.getElementById('rosterPrevious').disabled = rosterPage <= 1;
            document.getElementById('rosterNext').disabled = rosterPage >= rosterLastPage;
            document.getElementById('rosterRows').innerHTML = data.data.length ? data.data.map(a =>
                '<tr><td>' + escapeHtml(a.name) + '</td><td>' + escapeHtml(a.card_type) +
                '</td><td>' + a.checked_in_count + '/' + a.allowed_guests +
                '</td><td>' + escapeHtml(a.status) + '</td><td>' + escapeHtml(a.checked_in_at || '-') + '</td></tr>'
            ).join('') : '<tr><td colspan="5">No matching attendees found.</td></tr>';
            const recentList = document.getElementById('recentCheckInsList');
            if (!recentList) return;

            recentList.innerHTML = data.recent.length
                ? data.recent.map(a => '<div class="recent-item"><div class="recent-name">' + escapeHtml(a.name) +
                    '</div><div class="recent-meta">' + escapeHtml(a.card_type) + ' · ' + a.guests +
                    ' admitted · ' + escapeHtml(a.time || '-') + '</div></div>').join('')
                : '<div class="recent-meta">No successful scans yet.</div>';
        } catch (error) {
            document.getElementById('rosterRows').innerHTML = '<tr><td colspan="5">Could not load attendees. Retry.</td></tr>';
        }
    }

    async function loadGateScans(page) {
        if (!scanHistoryUrl || page < 1) return;

        scanRequest?.abort();
        const request = new AbortController();
        scanRequest = request;

        const rows = document.getElementById('gateScanRows');
        const count = document.getElementById('scanCount');
        const previous = document.getElementById('scanPrevious');
        const next = document.getElementById('scanNext');
        const search = document.getElementById('scanSearch').value.trim();
        const params = new URLSearchParams({page: String(page), search});

        previous.disabled = next.disabled = true;
        count.textContent = 'Loading scans…';

        try {
            const response = await fetch(scanHistoryUrl + '?' + params.toString(), {
                credentials: 'same-origin',
                headers: {Accept: 'application/json'},
                signal: request.signal,
            });
            if (!response.ok) throw new Error('Could not load scans.');

            const data = await response.json();
            if (request.signal.aborted) return;
            scanPage = data.current_page;
            previous.disabled = scanPage <= 1;
            next.disabled = scanPage >= data.last_page;
            count.textContent = data.total + ' scans · Page ' + scanPage + ' / ' + data.last_page;
            rows.innerHTML = data.data.length
                ? data.data.map(scan => `
                    <div class="recent-item">
                        <div class="recent-name">${escapeHtml(scan.name)}</div>
                        <div class="recent-meta">
                            ${escapeHtml(scan.serial_number)} · ${escapeHtml(scan.card_type)} ·
                            ${escapeHtml(scan.guests)} admitted · ${escapeHtml(scan.time)}
                        </div>
                    </div>`).join('')
                : '<div class="recent-meta">' + (search ? 'No matching scans found.' : 'No successful scans yet.') + '</div>';
        } catch (error) {
            if (request.signal.aborted) return;
            rows.innerHTML = '';
            count.textContent = 'Could not load scans. Try searching again.';
        }
    }

    const csrfToken = @json(csrf_token());

    function escapeHtml(value) {
        if (value === null || value === undefined || value === '') {
            return '-';
        }

        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function numberValue(value, fallback = 0) {
        const parsed = Number(value);

        return Number.isFinite(parsed) ? parsed : fallback;
    }

    function normalizedRsvpStatus(value) {
        return String(value || 'pending')
            .trim()
            .toLowerCase()
            .replaceAll(' ', '_');
    }

    function canAdmitInvitee(invitee) {
        if (!invitee) {
            return false;
        }

        const remaining = Math.max(numberValue(invitee.remaining_guests), 0);

        return remaining > 0;
    }

    function rsvpGateMessage(invitee) {
        const status = normalizedRsvpStatus(invitee?.rsvp_status);

        if (status === 'attending') {
            return 'Attendance confirmed. Select the number of guests entering now.';
        }

        if (status === 'not_attending' || status === 'declined') {
            return 'This invitee previously declined attendance, but the invitation is valid. Confirm before admitting guests.';
        }

        return 'Attendance was not confirmed, but the invitation is valid. Select the number of guests entering now.';
    }

    function setScannerStatus(type, message) {
        const status = document.getElementById('scannerStatus');
        const text = document.getElementById('scannerStatusText');

        if (status) {
            status.className = `scanner-status ${type || ''}`.trim();
        }

        if (text) {
            text.innerText = message;
        }
    }


    function refreshGateScanStatus() {
        if (!scannerRunning || scannerStarting || scannerStopping) return;
        if (unresolvedAdmission || recoveryBlocked) setScannerStatus('warning', 'Previous admission must be resolved.');
        else if (verificationInProgress || checkInInProgress) setScannerStatus('warning', 'Verifying attendance…');
        else if (selectedInviteeId || manualMatchesOpen) setScannerStatus('warning', 'Complete or cancel the current selection.');
        else if (document.getElementById('checkInPopup').classList.contains('active') || document.getElementById('gateFeedbackDialog').open) setScannerStatus('warning', 'Review the current result.');
        else setScannerStatus('active', 'Camera active — ready to scan.');
    }

    function cancelScannerRestart() {
        if (scannerRestartTimer) {
            window.clearTimeout(scannerRestartTimer);
            scannerRestartTimer = null;
        }
    }

    function scheduleScannerRestart(delay = 1400) {
        cancelScannerRestart();

        if (
            document.hidden ||
            selectedInviteeId ||
            checkInInProgress ||
            scannerRunning ||
            scannerStarting ||
            scannerStopping
        ) {
            return;
        }

        scannerRestartTimer = window.setTimeout(() => {
            scannerRestartTimer = null;

            if (
                !document.hidden &&
                !selectedInviteeId &&
                !checkInInProgress
            ) {
                startScanner();
            }
        }, delay);
    }

    function updateScannerButtons() {
        const startButton = document.getElementById('startScannerButton');
        const stopButton = document.getElementById('stopScannerButton');
        const failed = !document.getElementById('cameraRecovery').hidden;
        document.getElementById('scannerStatus').hidden = failed;
        document.getElementById('gateCameraChoice').disabled = scannerStarting || scannerStopping;

        if (startButton) {
            startButton.hidden = failed || scannerRunning || scannerStopping;
            startButton.disabled = scannerRunning || scannerStarting || scannerStopping;
            startButton.innerText = scannerStarting ? 'Starting...' : 'Start Scanner';
        }

        if (stopButton) {
            stopButton.hidden = failed || (!scannerRunning && !scannerStopping);
            stopButton.disabled = !scannerRunning || scannerStopping;
            stopButton.innerText = scannerStopping ? 'Stopping...' : 'Stop Scanner';
        }
    }

    function setManualSearchBusy(busy) {
        const input = document.getElementById('manualInput');
        const button = document.querySelector('#manualSearchForm button[type="submit"]');

        if (input) {
            input.disabled = busy;
        }

        if (button) {
            button.disabled = busy;
            button.innerText = busy ? 'Searching...' : 'Search Invitee';
        }
    }

    function hideStickyCheckInBar() {
        const bar = document.getElementById('stickyCheckInBar');
        const button = document.getElementById('stickyConfirmButton');

        if (bar) {
            bar.classList.remove('active');
        }

        if (button) {
            button.disabled = false;
            button.innerText = 'Confirm Check-in';
        }
    }

    function showStickyCheckInBar(invitee) {
        const bar = document.getElementById('stickyCheckInBar');
        const nameEl = document.getElementById('stickyInviteeName');
        const summaryEl = document.getElementById('stickyInviteeSummary');
        const selectEl = document.getElementById('stickyGuestCount');
        const button = document.getElementById('stickyConfirmButton');

        if (!bar || !invitee || !selectEl || !nameEl || !summaryEl) {
            return;
        }

        const remaining = Math.max(numberValue(invitee.remaining_guests), 0);
        const checkedIn = Math.max(numberValue(invitee.checked_in_count), 0);
        const gateLimit = Math.max(
            numberValue(invitee.gate_limit, numberValue(invitee.allowed_guests, 1)),
            1
        );

        nameEl.innerText = invitee.name || 'Selected invitee';
        summaryEl.innerText = `Remaining: ${remaining} • Total admitted: ${checkedIn}/${gateLimit}`;
        selectEl.innerHTML = '';

        for (let count = 1; count <= remaining; count++) {
            const option = document.createElement('option');
            option.value = String(count);
            option.textContent = count === 1 ? '1 guest' : `${count} guests`;
            selectEl.appendChild(option);
        }

        if (button) {
            button.disabled = remaining <= 0;
            button.innerText = remaining <= 0
                ? 'Guest limit reached'
                : 'Confirm Check-in';
        }

        selectEl.value = String(remaining);
        document.getElementById('stickyGuestSelect').hidden = gateLimit <= 2 || remaining === 1;
        document.getElementById('doubleAdmissionActions').hidden = !(gateLimit === 2 && remaining === 2);
        button.hidden = gateLimit === 2 && remaining === 2;
        button.innerText = remaining === 1 ? 'Check In 1 Guest' : 'Check In ' + selectEl.value + ' Guests';
        selectEl.onchange = () => { button.innerText = 'Check In ' + selectEl.value + (selectEl.value === '1' ? ' Guest' : ' Guests'); };
        bar.classList.toggle('active', remaining > 0);
    }

    function hideGateFeedback() {
        const dialog = document.getElementById('gateFeedbackDialog');
        if (dialog.open) dialog.close();
    }

    function showGateFeedback(kind, title, message, actionLabel = null, action = null) {
        const dialog = document.getElementById('gateFeedbackDialog');
        const button = document.getElementById('gateFeedbackAction');
        document.getElementById('gateFeedbackHeading').dataset.kind = kind;
        for (const icon of document.querySelectorAll('#gateFeedbackSymbol [data-feedback-icon]')) {
            icon.toggleAttribute('hidden', icon.dataset.feedbackIcon !== kind);
        }
        document.getElementById('gateFeedbackTitle').textContent = title;
        document.getElementById('gateFeedbackMessage').textContent = message;
        button.hidden = !actionLabel;
        button.textContent = actionLabel || '';
        button.onclick = action;
        if (!dialog.open) dialog.showModal();
        if (kind !== 'progress') gateFeedback(kind);
    }

    function showGateTerminalError(title, message, kind = 'error') {
        clearSelection();
        showGateFeedback(kind, title, message, 'Scan Next', () => {
            hideGateFeedback();
            resetForNextGuest();
        });
    }

    document.getElementById('gateFeedbackDialog').addEventListener('cancel', event => {
        event.preventDefault();
        const button = document.getElementById('gateFeedbackAction');
        if (!unresolvedAdmission && !recoveryBlocked && !button.hidden) button.click();
    });

    function clearSelection() {
        cancelScannerRestart();
        manualMatchesOpen = false;
        selectedInviteeId = null;
        selectedInvitee = null;
        remainingGuests = 0;
        hideStickyCheckInBar();
    }

    function hasCardField(invitee, key) {
        if (['table_number','category'].includes(key) && ['', '-', 'N/A', 'null'].includes(String(invitee?.[key] ?? '').trim())) return false;
        const keys = invitee?.visible_card_fields || [];
        return keys.includes(key) || (key === 'allowed_guests' && keys.includes('guest_count'));
    }

    const defaultGatePreferences = {sound:true, vibration:true, autoNext:true, delay:2, camera:"auto"};
    let gatePreferences = {...defaultGatePreferences};
    try {
        const saved = JSON.parse(localStorage.getItem('elive.gate.preferences.v1') || '{}');
        for (const key of ['sound','vibration','autoNext']) if (typeof saved?.[key] === 'boolean') gatePreferences[key] = saved[key];
        if ([1,2,3,5].includes(saved?.delay)) gatePreferences.delay = saved.delay;
        if (["auto","rear","front"].includes(saved?.camera)) gatePreferences.camera = saved.camera;
    } catch (_) {}
    const gatePreferenceInputs = {sound:'gateSound', vibration:'gateVibration', autoNext:'gateAutoNext', delay:'gateDelay'};
    function renderGatePreferences() {
        for (const [key,id] of Object.entries(gatePreferenceInputs)) {
            const input = document.getElementById(id);
            if (key === 'delay') input.value = String(gatePreferences.delay);
            else input.checked = gatePreferences[key];
        }
        document.getElementById('gateDelayRow').hidden = !gatePreferences.autoNext;
        document.getElementById('gateCameraChoice').value = gatePreferences.camera;
    }
    function saveGatePreferences() {
        try { localStorage.setItem('elive.gate.preferences.v1', JSON.stringify(gatePreferences)); } catch (_) {}
        renderGatePreferences();
    }
    function resetGatePreferences() { gatePreferences = {...defaultGatePreferences}; saveGatePreferences(); }
    function openGateSettings() {
        if (checkInInProgress || verificationInProgress || correctionOpen || correctionBusy || unresolvedAdmission) return;
        renderGatePreferences();
        document.getElementById('gateSettings').showModal();
    }
    for (const [key,id] of Object.entries(gatePreferenceInputs)) {
        document.getElementById(id).addEventListener('change', event => {
            gatePreferences[key] = key === 'delay' ? Number(event.target.value) : event.target.checked;
            saveGatePreferences();
        });
    }
    function toggleGateCameraChoice(button) {
        const row = document.getElementById('gateCameraChoiceRow');
        row.hidden = !row.hidden;
        button.setAttribute('aria-expanded', String(!row.hidden));
        if (!row.hidden) document.getElementById('gateCameraChoice').focus();
    }
    document.getElementById('gateCameraChoice').value = gatePreferences.camera;
    document.getElementById('gateCameraChoice').addEventListener('change', async event => {
        if (scannerStarting || scannerStopping || checkInInProgress || verificationInProgress || correctionOpen || correctionBusy || unresolvedAdmission) {
            event.target.value = gatePreferences.camera;
            return;
        }
        gatePreferences.camera = event.target.value;
        saveGatePreferences();
        await stopScanner();
        await startScanner();
    });
    renderGatePreferences();
    let gateAudio = null;
    function unlockGateAudio() {
        try {
            const Audio = window.AudioContext || window.webkitAudioContext;
            if (!Audio) return;
            gateAudio ??= new Audio();
            if (gateAudio.state === 'suspended') gateAudio.resume().catch(() => {});
        } catch (_) {}
    }
    document.addEventListener('pointerdown', unlockGateAudio, {passive:true});
    document.addEventListener('keydown', unlockGateAudio);
    function gateFeedback(type) {
        try { if (gatePreferences.vibration) navigator.vibrate?.(type === 'success' ? 100 : [100,80,100]); } catch (_) {}
        if (!gatePreferences.sound || !gateAudio || gateAudio.state !== 'running') return;
        try {
            const tones = type === 'success' ? [880,1175] : type === 'warning' ? [440,440] : [330,220];
            tones.forEach((frequency, index) => {
                const oscillator = gateAudio.createOscillator();
                const gain = gateAudio.createGain();
                const start = gateAudio.currentTime + index * 0.14;
                oscillator.frequency.value = frequency;
                gain.gain.setValueAtTime(0.0001,start);
                gain.gain.exponentialRampToValueAtTime(0.12,start+0.015);
                gain.gain.exponentialRampToValueAtTime(0.0001,start+0.12);
                oscillator.connect(gain); gain.connect(gateAudio.destination);
                oscillator.start(start); oscillator.stop(start+0.13);
            });
        } catch (_) {}
    }

    function showResult(type, title, message, invitee = null) {
        const box = document.getElementById('resultBox');
        const titleEl = document.getElementById('resultTitle');
        const messageEl = document.getElementById('resultMessage');
        const infoEl = document.getElementById('inviteeInfo');
        const guestControl = document.getElementById('guestControl');

        if (!box || !titleEl || !messageEl || !infoEl || !guestControl) {
            return;
        }

        box.className = `result ${type || 'error'}`;
        if (type === 'error') gateFeedback('error');
        titleEl.innerText = title || 'Result';
        messageEl.innerText = message || '';
        infoEl.innerHTML = '';
        guestControl.style.display = 'none';

        clearSelection();

        if (!invitee) {
            return;
        }

        selectedInvitee = invitee;
        selectedInviteeId = invitee.id;
        remainingGuests = Math.max(numberValue(invitee.remaining_guests), 0);

        infoEl.innerHTML = `
            <div class="info-row"><span>Name</span><span>${escapeHtml(invitee.name)}</span></div>

            
            <div class="info-row"><span>Card Type</span><span>${escapeHtml(invitee.card_type)}</span></div>

            ${hasCardField(invitee, 'allowed_guests') ? `<div class="info-row"><span>Allowed Guests</span><span>${escapeHtml(invitee.allowed_guests)}</span></div>` : ''}


            <div class="info-row"><span>Total Admitted</span><span>${escapeHtml(invitee.checked_in_count)}</span></div>
            <div class="info-row"><span>Remaining Guests</span><span>${escapeHtml(invitee.remaining_guests)}</span></div>
            ${hasCardField(invitee, 'table_number') ? `<div class="info-row"><span>Table</span><span>${escapeHtml(invitee.table_number)}</span></div>` : ''}
            ${hasCardField(invitee, 'category') ? `<div class="info-row"><span>Category</span><span>${escapeHtml(invitee.category)}</span></div>` : ''}
        `;

        if (type === 'success' && remainingGuests > 0) {
            guestControl.style.display = 'none';
            showStickyCheckInBar(invitee);
        }
    }

    let recentCorrection = null;
    let correctionTimer = null;
    let correctionCountdown = null;
    let correctionOpen = false;
    let correctionBusy = false;

    function clearGateCorrection() {
        recentCorrection = null;
        clearTimeout(correctionTimer);
        clearInterval(correctionCountdown);
        document.getElementById('gateCorrection').hidden = true;
        document.getElementById('popupUndoButton').hidden = true;
        if (!correctionBusy) closeGateCorrection();
    }

    function rememberGateCorrection(response) {
        clearGateCorrection();
        const details = response.success_message || {};
        const count = Number(details.guests_checked_in_now || 0);
        if (!response.correction_token || count < 1) return;
        const total = Number(details.total_checked_in ?? response.invitee?.checked_in_count ?? count);
        const allowed = Number(details.allowed_guests ?? response.invitee?.gate_limit ?? response.invitee?.allowed_guests ?? total);
        const name = details.invitee_name || response.invitee?.name || 'Invitee';
        recentCorrection = {token:response.correction_token,count,previous:Math.max(0,total-count),allowed,name,expires:Date.now()+30000};
        document.getElementById('gateRecentLabel').textContent = name + ' · ' + count + ' admitted';
        document.getElementById('gateCorrection').hidden = false;
        document.getElementById('popupUndoButton').hidden = false;
        const updateCountdown = () => {
            if (!recentCorrection) return;
            const seconds = Math.max(0, Math.ceil((recentCorrection.expires-Date.now())/1000));
            const label = count === 1 ? 'Undo admission' : 'Undo / Correct';
            for (const id of ['popupUndoButton','gateUndoButton']) document.getElementById(id).textContent = label + ' (' + seconds + 's)';
        };
        updateCountdown();
        correctionCountdown = setInterval(updateCountdown, 1000);
        correctionTimer = setTimeout(clearGateCorrection, 30000);
    }
    function renderGateQuantity() {
        if (!recentCorrection) return;
        const n = Number(document.getElementById('gateCorrectedCount').value);
        for (const button of document.querySelectorAll('#gateQuantityButtons button')) button.setAttribute('aria-pressed', String(Number(button.dataset.count) === n));
        document.getElementById('gateCorrectTotal').textContent = (recentCorrection.previous+n) + ' of ' + recentCorrection.allowed;
        document.getElementById('gateCorrectRemaining').textContent = Math.max(0,recentCorrection.allowed-recentCorrection.previous-n);
        document.getElementById('gateReverseWarning').hidden = n !== 0;
        document.getElementById('gateApplyCorrection').disabled = correctionBusy || n === recentCorrection.count;
    }
    function stepGateQuantity(delta) {
        if (!recentCorrection || correctionBusy) return;
        const select = document.getElementById('gateCorrectedCount');
        select.value = String(Math.min(recentCorrection.count,Math.max(0,Number(select.value)+delta)));
        renderGateQuantity();
    }
    document.getElementById('gateCorrectedCount').addEventListener('change', renderGateQuantity);
    function openGateCorrection() {
        if (!recentCorrection || Date.now() >= recentCorrection.expires || checkInInProgress || verificationInProgress || correctionBusy || unresolvedAdmission || selectedInviteeId && !document.getElementById('checkInPopup').classList.contains('active')) return;
        stopPopupCountdown();
        correctionOpen = true;
        const select = document.getElementById('gateCorrectedCount');
        const buttons = document.getElementById('gateQuantityButtons');
        select.replaceChildren(); buttons.replaceChildren();
        for (let n=0;n<=recentCorrection.count;n++) {
            const option = document.createElement('option'); option.value=String(n); option.textContent=n+' guest(s)'; select.appendChild(option);
            if (recentCorrection.count<=5) {
                const button=document.createElement('button'); button.type='button'; button.dataset.count=String(n); button.textContent=String(n);
                button.onclick=()=>{if(!correctionBusy){select.value=String(n);renderGateQuantity();}}; buttons.appendChild(button);
            }
        }
        select.value=String(recentCorrection.count);
        buttons.hidden=recentCorrection.count>5;
        document.getElementById('gateQuantitySelect').hidden=recentCorrection.count<=5;
        document.getElementById('gateCorrectionSummary').textContent=recentCorrection.name;
        document.getElementById('gateCorrectionPrevious').textContent='Previously admitted: '+recentCorrection.previous+' · Last admission: '+recentCorrection.count;
        document.getElementById('gateCorrectionStatus').textContent='';
        document.getElementById('gateCorrectionOptions').hidden=false;
        renderGateQuantity();
        document.getElementById('gateCorrectionDialog').showModal();
    }
    function closeGateCorrection() {
        if (correctionBusy) return;
        const wasOpen = correctionOpen;
        correctionOpen=false;
        const dialog=document.getElementById('gateCorrectionDialog');
        if(dialog.open) dialog.close();
        if (wasOpen && gatePreferences.autoNext && document.getElementById('checkInPopup').classList.contains('active')) {
            if (document.getElementById('checkInPopup').classList.contains('gate-success')) startPopupCountdown();
        }
    }
    document.getElementById('gateCorrectionDialog').addEventListener('cancel',event=>{event.preventDefault();closeGateCorrection();});

    async function applyGateCorrection() {
        if (!recentCorrection || correctionBusy || Date.now() >= recentCorrection.expires) return;
        const quantity = Number(document.getElementById('gateCorrectedCount').value);
        if (!Number.isInteger(quantity) || quantity < 0 || quantity >= recentCorrection.count) return;
        correctionBusy = true;
        const button = document.getElementById('gateApplyCorrection');
        const status = document.getElementById('gateCorrectionStatus');
        button.disabled = true;
        try {
            const response = await fetch(correctionUrl, {
                method: 'POST', credentials: 'same-origin',
                headers: {'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':csrfToken},
                body: JSON.stringify({correction_token: recentCorrection.token, guest_count: quantity})
            });
            const data = await readJsonResponse(response);
            if (!response.ok || data.status !== 'success') throw new Error(data.message || 'Correction unavailable.');
            updateGateGuestTotals(data.guest_totals);
            clearGateCorrection();
            correctionBusy = false;
            closeGateCorrection();
            closeCheckInPopup();
            lastScannedAt = Date.now();
            showResult('success', 'Check-in corrected', data.message || 'Admission corrected.');
        } catch (error) {
            status.textContent = error.message || 'Verify the admission before retrying.';
        } finally {
            correctionBusy = false;
            if (!recentCorrection) closeGateCorrection();
            else renderGateQuantity();
        }
    }

    function showCheckInPopup(response) {
        const popup = document.getElementById('checkInPopup');
        const header = document.getElementById('popupHeader');
        const icon = document.getElementById('popupIcon');

        if (!popup || !header || !icon) {
            return;
        }

        const details = response.success_message || {};
        const invitee = response.invitee || {};
        const status = response.status || 'success';

        header.className = 'popup-header';
        popup.classList.toggle('gate-success', status === 'success');
        document.getElementById('popupUndoButton').hidden = true;
        stopPopupCountdown();

        if (status === 'warning') {
            header.classList.add('warning');
            icon.innerText = '!';
        } else if (status === 'error') {
            header.classList.add('error');
            icon.innerText = '×';
        } else {
            icon.innerText = '✓';
        }

        document.getElementById('popupTitle').innerText =
            details.heading || response.title || 'Check-in Result';

        document.getElementById('popupMessage').innerText = status === 'success' && details.guests_checked_in_now
            ? `${details.guests_checked_in_now} guest(s) admitted`
            : response.message || details.body || 'Operation completed.';

        document.getElementById('popupInviteeName').innerText =
            details.invitee_name || invitee.name || '-';

        document.getElementById('popupCardType').closest('.popup-info').hidden = true;
        const cardTypeLabel = document.getElementById('popupCardTypeLabel');
        cardTypeLabel.textContent = details.card_type || invitee.card_type || '';
        cardTypeLabel.hidden = !hasCardField(invitee, 'card_type') || !cardTypeLabel.textContent;

        const setOptionalPopupField = (id, key, value) => {
            const element = document.getElementById(id);
            if (!element) return;
            element.closest('.popup-info').hidden = !hasCardField(invitee, key);
            element.innerText = value || 'N/A';
        };
        setOptionalPopupField('popupTableNumber', 'table_number', details.table_number || invitee.table_number);

        const totalCheckedIn =
            details.total_checked_in ?? invitee.checked_in_count ?? 0;

        const allowedGuests =
            details.allowed_guests ??
            invitee.gate_limit ??
            invitee.allowed_guests ??
            1;

        const guestsCheckedInNow = Math.max(
            numberValue(
                details.guests_checked_in_now ??
                invitee.guests_checked_in_now ??
                0
            ),
            0
        );

        const previouslyCheckedIn = Math.max(
            numberValue(
                details.previous_checked_in_count ??
                invitee.previous_checked_in_count ??
                (numberValue(totalCheckedIn) - guestsCheckedInNow)
            ),
            0
        );

        document.getElementById('popupPreviouslyCheckedIn').innerText =
            previouslyCheckedIn;

        document.getElementById('popupGuestsNow').innerText =
            guestsCheckedInNow;

        document.getElementById('popupCheckedIn').innerText =
            `${totalCheckedIn}/${allowedGuests}`;

        document.getElementById('popupRemaining').innerText =
            details.remaining_guests ?? invitee.remaining_guests ?? 0;

        setOptionalPopupField('popupCategory', 'category', details.category || invitee.category);

        setOptionalPopupField('popupSerialNumber', 'serial_number', details.serial_number || invitee.serial_number);

        const checkedInTime =
            details.checked_in_time ||
            invitee.checked_in_at ||
            invitee.last_check_in ||
            null;

        document.getElementById('popupTime').innerText =
            checkedInTime ? `Checked in at ${checkedInTime}` : '';

        document.getElementById('popupPreviouslyCheckedIn').closest('.popup-info').hidden = true;
        document.getElementById('popupSerialNumber').closest('.popup-info').hidden = true;
        document.getElementById('popupGuestsNow').closest('.popup-info').hidden = !details.guests_checked_in_now;
        popup.classList.add('active');
        document.body.style.overflow = 'hidden';
        gateFeedback(status);
        if (status === 'success') {
            rememberGateCorrection(response);
            if (gatePreferences.autoNext) startPopupCountdown();
        }
    }

    let popupAutoCloseTimer = null;
    let popupCountdownInterval = null;
    function stopPopupCountdown() {
        clearTimeout(popupAutoCloseTimer);
        clearInterval(popupCountdownInterval);
        document.getElementById('popupCountdown').hidden = true;
        document.getElementById('popupCountdownBar').style.animation = 'none';
    }
    function startPopupCountdown() {
        stopPopupCountdown();
        const delay = gatePreferences.delay;
        const end = Date.now() + delay * 1000;
        const countdown = document.getElementById('popupCountdown');
        const text = document.getElementById('popupCountdownText');
        const bar = document.getElementById('popupCountdownBar');
        countdown.hidden = false;
        const update = () => { const remaining = Math.max(0,Math.ceil((end-Date.now())/1000)); text.textContent = 'Next scan in '+remaining+' second'+(remaining===1?'':'s'); };
        update();
        void bar.offsetWidth;
        bar.style.animation = 'gatePopupCountdown '+delay+'s linear forwards';
        popupCountdownInterval = setInterval(update,250);
        popupAutoCloseTimer = setTimeout(closeCheckInPopup,delay*1000);
    }
    function closeCheckInPopup() {
        stopPopupCountdown();
        const popup = document.getElementById('checkInPopup');

        if (popup) {
            popup.classList.remove('active');
        }

        document.body.style.overflow = '';
        resetForNextGuest();
    }

    function resetForNextGuest() {
        if (checkInInProgress || verificationInProgress || unresolvedAdmission || correctionBusy) return;
        hideGateFeedback();
        scanLocked = false;
        clearSelection();

        const input = document.getElementById('manualInput');
        const resultBox = document.getElementById('resultBox');
        const inviteeInfo = document.getElementById('inviteeInfo');
        const guestControl = document.getElementById('guestControl');

        if (input) {
            input.value = '';
        }

        if (resultBox) {
            resultBox.className = 'result';
        }

        if (inviteeInfo) {
            inviteeInfo.innerHTML = '';
        }

        if (guestControl) {
            guestControl.style.display = 'none';
        }

        if (window.matchMedia('(min-width: 769px)').matches && input) {
            input.focus();
        }

        startScanner();
        refreshGateScanStatus();
    }

    function normalizeSearchValue(value) {
        value = String(value || '').trim();

        if (!value) {
            return '';
        }

        try {
            if (/^https?:\/\//i.test(value)) {
                const url = new URL(value);
                const parts = url.pathname.split('/').filter(Boolean);

                return parts.at(-1) || value;
            }
        } catch (error) {
            console.warn('QR URL parsing warning:', error);
        }

        return value;
    }

    async function readJsonResponse(response) {
        const contentType = response.headers.get('content-type') || '';

        if (contentType.includes('application/json')) {
            return await response.json();
        }

        const text = await response.text();

        return {
            status: 'error',
            title: response.ok ? 'Invalid Response' : 'Request Failed',
            message: response.ok
                ? 'The server returned an invalid response.'
                : `Server returned HTTP ${response.status}. Please sign in again or contact the administrator.`,
            debug: text,
        };
    }

    // Retry the exact same serialized admission payload, never a new admission.
    let unresolvedAdmission = null;
    const recoveryKey = 'elive.gate.pending.v1.' + @json($event->getKey());
    const recoverySession = @json(hash('sha256', csrf_token().'|'.(auth()->id() ?? 'shared').'|'.$scannerRoute.'|'.($gateOfficerLink->id ?? '')));
    let recoveryBlocked = false;

    function persistGateAdmission(kind, payload) {
        // Write before sending, so a reload during an in-flight request is recoverable.
        const record = {kind, payload, session: recoverySession};
        sessionStorage.setItem(recoveryKey, JSON.stringify(record));
    }

    function clearGateAdmission() {
        sessionStorage.removeItem(recoveryKey);
        unresolvedAdmission = null;
    }

    function blockGateRecovery(message) {
        recoveryBlocked = true;
        unresolvedAdmission = {blocked:true};
        showResult('warning', 'Attendance Verification Required', message);
        showGateFeedback('error', 'Attendance Verification Required', message);
        stopScanner();
    }

    function restoreGateAdmission() {
        try {
            const raw = sessionStorage.getItem(recoveryKey);
            if (!raw) return false;
            const record = JSON.parse(raw);
            if (record.session !== recoverySession || !['verify','confirm'].includes(record.kind)
                || !record.payload?.request_id) {
                blockGateRecovery('The previous admission belongs to a different session or is invalid. Ask the event manager to verify attendance before using a new scanner tab.');
                return true;
            }
            const payload = record.payload;
            unresolvedAdmission = payload;
            showUnresolvedAdmission(() => record.kind === 'verify'
                ? verifyValue(payload.scanned_value, 'scanner', null, payload)
                : confirmCheckIn(null, payload));
            return true;
        } catch (_) {
            blockGateRecovery('Browser recovery storage is unavailable. Verify attendance with the event manager before continuing.');
            return true;
        }
    }

    function newGateRequestId() {
        if (typeof crypto.randomUUID === 'function') return crypto.randomUUID();
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        bytes[6] = (bytes[6] & 15) | 64;
        bytes[8] = (bytes[8] & 63) | 128;
        const hex = Array.from(bytes, byte => byte.toString(16).padStart(2, '0')).join('');
        return [hex.slice(0,8),hex.slice(8,12),hex.slice(12,16),hex.slice(16,20),hex.slice(20)].join('-');
    }
    async function sendGateAdmission(url, payload, signal = undefined) {
        const body = JSON.stringify(payload);
        const options = {
            method: 'POST', credentials: 'same-origin',
            headers: {'Content-Type':'application/json','Accept':'application/json',
                'X-CSRF-TOKEN':csrfToken,'X-Requested-With':'XMLHttpRequest'},
            body
        };
        let response;
        for (let attempt = 0; attempt < 2; attempt++) {
            const controller = new AbortController();
            const abort = () => controller.abort();
            if (signal?.aborted) throw new DOMException('Request aborted', 'AbortError');
            signal?.addEventListener('abort', abort, {once:true});
            const timeout = setTimeout(abort, 12000);
            try {
                response = await fetch(url, {...options, signal:controller.signal});
                if (response.status >= 500 || [401,403,419,429].includes(response.status)) throw new Error('Server response uncertain');
                if (!(response.headers.get('content-type') || '').includes('application/json')) throw new Error('Unexpected response');
                const data = await response.json();
                if (!['success','warning','error','multiple_matches'].includes(data.status)) throw new Error('Unexpected admission response');
                return {response, data};
            } catch (error) {
                if (signal?.aborted || attempt === 1) throw error;
            } finally {
                clearTimeout(timeout);
                signal?.removeEventListener('abort', abort);
            }
        }
    }
    function showUnresolvedAdmission(retry) {
        clearSelection();
        showGateFeedback('error', 'Check-in Pending',
            'Attendance may already be recorded. Retry safely before scanning another card.',
            'Retry Verification', retry);
    }

    async function verifyValue(value, source = 'manual', matchId = null, retryPayload = null) {
        // Preserve the complete QR URL for server-side route and token validation.
        value = source === 'scanner' ? String(value || '').trim() : normalizeSearchValue(value);

        if (!value) {
            showGateTerminalError('Missing Input', 'Please scan or enter a serial number, phone, name, or short code.');
            return;
        }

        if (verificationInProgress || checkInInProgress || correctionOpen || correctionBusy || document.getElementById('gateSettings').open) {
            return;
        }

        if (recoveryBlocked || (unresolvedAdmission && !retryPayload)) return;
        let payload;
        try {
            payload = retryPayload || {scanned_value:value, search:value, source,
                selected_invitee_id:matchId, request_id:source === 'scanner' ? newGateRequestId() : null};
        } catch (_) {
            scanLocked = false;
            showGateTerminalError('Scanner unavailable', 'Secure request generation failed. Open the scanner using HTTPS.');
            return;
        }
        verificationInProgress = true;
        setManualSearchBusy(true);

        if (verifyAbortController) {
            verifyAbortController.abort();
        }

        verifyAbortController = new AbortController();

        showResult('warning', 'Verifying invitation...', 'Please wait while we validate this QR code.');
        showGateFeedback('progress', 'Verifying invitation', 'Checking invitation and attendance…');

        try {
            if (source === 'scanner') {
                try { persistGateAdmission('verify', payload); }
                catch (_) { blockGateRecovery('Browser recovery storage is unavailable. No new check-in was sent.'); return; }
            }
            const {response, data} = await sendGateAdmission(verifyUrl, payload, verifyAbortController.signal);
            if (source === 'scanner') clearGateAdmission();
            hideGateFeedback();
            if (data.replayed === true && response.ok) {
                updateGateGuestTotals(data.guest_totals);
                clearSelection();
                showCheckInPopup({...data, status:'warning'});
                return;
            }
            const invitee = data.invitee || null;
            const status = data.status || 'error';
            selectedMethod = source === 'scanner' ? 'qr' : 'manual';
            if (status === 'multiple_matches') {
                showResult('warning', data.title, data.message);
                manualMatchesOpen = true;
                const list = document.getElementById('inviteeInfo');
                for (const match of data.matches || []) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.className = 'btn-light';
                    button.style.cssText = 'width:100%;text-align:left;margin-top:8px;white-space:normal';
                    button.textContent = `${match.name} · ${match.card_type || 'Card'} · ${match.serial_number || ''} · ${match.checked_in_count}/${match.allowed_guests}`;
                    button.onclick = () => verifyValue(value, 'manual', match.id);
                    list.appendChild(button);
                }
                const cancel = document.createElement('button');
                cancel.type = 'button'; cancel.className = 'btn-light'; cancel.textContent = 'Cancel';
                cancel.onclick = resetForNextGuest; list.appendChild(cancel);
                return;
            }

            if (data.auto_checked_in === true && response.ok) {
                hideStickyCheckInBar();
                updateGateGuestTotals(data.guest_totals);
                prependRecentCheckIn(data);
                showCheckInPopup(data);
                return;
            }
            const inviteeCanEnter = canAdmitInvitee(invitee);

            if (
                invitee &&
                inviteeCanEnter &&
                status === 'success' && response.ok
            ) {
                showResult(
                    'success',
                    data.title || 'Invitation Valid',
                    data.message || rsvpGateMessage(invitee),
                    invitee
                );

                return;
            }

            showResult(
                status,
                data.title || 'Verification Result',
                data.message || '',
                invitee
            );

            if (status === 'warning' && invitee && !inviteeCanEnter) {
                showCheckInPopup({
                    ...data,
                    title: data.title || 'Already Checked In',
                    message: data.message || 'This card has already used all allowed guest entries.',
                    status: 'warning',
                });

                return;
            }

            showGateTerminalError(data.title || 'Invalid invitation', data.message || 'This invitation cannot be admitted.', status === 'warning' ? 'warning' : 'error');
        } catch (error) {
            if (source === 'scanner') {
                unresolvedAdmission = payload;
                showUnresolvedAdmission(() => verifyValue(value, source, matchId, payload));
            } else if (error.name !== 'AbortError') {
                showGateTerminalError('Connection Error', 'Could not verify this invitee. Check the connection and try again.');
            }
        } finally {
            verificationInProgress = false;
            scanLocked = false;
            setManualSearchBusy(false);
            refreshGateScanStatus();
        }
    }

    function manualVerify(event) {
        event.preventDefault();

        const input = document.getElementById('manualInput');
        const value = input?.value || '';

        verifyValue(value, 'manual');
    }

    async function confirmCheckIn(quantity = null, retryPayload = null) {
        if (correctionOpen || correctionBusy || document.getElementById('gateSettings').open || recoveryBlocked || (unresolvedAdmission && !retryPayload)) return;
        if ((!selectedInviteeId && !retryPayload) || checkInInProgress) {
            if (!selectedInviteeId) {
                showResult(
                    'error',
                    'No Invitee Selected',
                    'Please scan or search for an invitee first.'
                );
            }

            return;
        }

        const guestCountInput = document.getElementById('stickyGuestCount');
        const guestCount = retryPayload?.guest_count ?? quantity ?? Number.parseInt(guestCountInput?.value || '1', 10);

        if (
            !Number.isInteger(guestCount) ||
            guestCount < 1 ||
            (!retryPayload && guestCount > remainingGuests)
        ) {
            showGateFeedback('error', 'Invalid Guest Count', `Guest count must be between 1 and ${remainingGuests}.`, 'OK', hideGateFeedback);
            return;
        }

        let payload;
        try {
            payload = retryPayload || {invitee_id:selectedInviteeId, guest_count:guestCount,
                expected_checked_in_count:Number(selectedInvitee?.checked_in_count ?? 0),
                checkin_method:selectedMethod, request_id:newGateRequestId()};
        } catch (_) {
            showGateFeedback('error', 'Scanner unavailable', 'Secure request generation failed. Open the scanner using HTTPS.', 'OK', hideGateFeedback);
            return;
        }
        const confirmButton = document.getElementById('stickyConfirmButton');

        checkInInProgress = true;
        showGateFeedback('progress', 'Checking in', 'Recording guest attendance…');
        document.querySelectorAll('#doubleAdmissionActions button').forEach(b => b.disabled = true);

        if (confirmButton) {
            confirmButton.disabled = true;
            confirmButton.innerText = 'Checking in...';
        }

        try {
            try { persistGateAdmission('confirm', payload); }
            catch (_) { blockGateRecovery('Browser recovery storage is unavailable. No new check-in was sent.'); return; }
            const {response, data} = await sendGateAdmission(confirmUrl, payload);
            clearGateAdmission();
            hideGateFeedback();
            if (data.replayed === true && response.ok) {
                updateGateGuestTotals(data.guest_totals);
                clearSelection();
                showCheckInPopup({...data, status:'warning'});
                return;
            }

            if (data.status === 'success') {
                hideStickyCheckInBar();
                updateGateGuestTotals(data.guest_totals);
                prependRecentCheckIn(data);
                showCheckInPopup(data);
                return;
            }

            if (data.status === 'warning' && data.invitee) {
                hideStickyCheckInBar();
                showCheckInPopup({
                    ...data,
                    title: data.title || 'Card Already Used',
                    message: data.message || 'This invitation card has already been used.',
                    status: 'warning',
                });
                return;
            }

            showGateTerminalError(data.title || 'Check-in Failed', data.message || 'Check-in could not be completed.', data.status === 'warning' ? 'warning' : 'error');
        } catch (error) {
            unresolvedAdmission = payload;
            showUnresolvedAdmission(() => confirmCheckIn(null, payload));
        } finally {
            checkInInProgress = false;
            refreshGateScanStatus();
            document.querySelectorAll('#doubleAdmissionActions button').forEach(b => b.disabled = false);

            if (confirmButton && !document.getElementById('checkInPopup')?.classList.contains('active')) {
                confirmButton.disabled = false;
                confirmButton.innerText = 'Check In ' + (guestCountInput?.value || '1') + ' Guest(s)';
            }
        }
    }

    function prependRecentCheckIn(response) {
        const list = document.getElementById('recentCheckInsList');
        const details = response.success_message || {};
        const invitee = response.invitee || {};

        if (!list) {
            return;
        }

        document.getElementById('recentCheckInsEmpty')?.remove();

        const name = details.invitee_name || invitee.name || 'Invitee';
        const serial = invitee.serial_number || 'No Serial';
        const total = details.total_checked_in ?? invitee.checked_in_count ?? 1;
        const time = details.checked_in_time || new Date().toLocaleString();

        const item = document.createElement('div');
        item.className = 'recent-item';
        item.innerHTML = `
            <div class="recent-name">${escapeHtml(name)}</div>
            <div class="recent-meta">
                ${escapeHtml(serial)} · ${escapeHtml(total)} guest(s) · ${escapeHtml(time)}
            </div>
        `;

        list.prepend(item);

        while (list.children.length > 10) {
            list.lastElementChild?.remove();
        }
    }

    function hideCameraHelp() {
        const box = document.getElementById('cameraHelp');

        if (box) box.hidden = true;
        document.getElementById('cameraRecovery').hidden = true;
        document.getElementById('cameraTechnicalDetails').hidden = true;
        document.getElementById('cameraTechnicalDetails').open = false;
        document.getElementById('cameraTechnicalMessage').textContent = '';
        updateScannerButtons();
    }

    function showCameraHelp(title, message) {
        const box = document.getElementById('cameraHelp');
        const titleEl = document.getElementById('cameraHelpTitle');
        const messageEl = document.getElementById('cameraHelpMessage');

        if (titleEl) {
            titleEl.innerText = title || 'Camera unavailable';
        }

        if (messageEl) {
            messageEl.innerText = message || 'Could not start the camera.';
        }

        if (box) box.hidden = false;
        document.getElementById('cameraRecovery').hidden = false;
        updateScannerButtons();
    }

    function getCameraErrorDetails(error) {
        const name = error?.name || '';
        const rawMessage = String(error?.message || error || '').toLowerCase();

        if (
            name === 'NotAllowedError' ||
            name === 'PermissionDeniedError' || rawMessage.includes('notallowederror') ||
            rawMessage.includes('permission') ||
            rawMessage.includes('denied')
        ) {
            return {
                title: 'Camera Permission Required',
                status: 'Camera permission was denied.',
                message: 'Allow camera access for this page in the browser settings, then press Retry Camera.',
            };
        }

        if (
            name === 'NotFoundError' ||
            name === 'DevicesNotFoundError' || rawMessage.includes('notfounderror') ||
            rawMessage.includes('not found') ||
            rawMessage.includes('no camera')
        ) {
            return {
                title: 'No Camera Found',
                status: 'No camera was found on this device.',
                message: 'Connect or enable a camera, or continue with manual search.',
            };
        }

        if (
            name === 'NotReadableError' ||
            name === 'TrackStartError' ||
            rawMessage.includes('notreadableerror') || rawMessage.includes('trackstarterror') ||
            rawMessage.includes('could not start video source') ||
            rawMessage.includes('not readable') ||
            rawMessage.includes('trackstart')
        ) {
            return {
                title: 'Camera could not be opened',
                status: 'The camera could not be opened.',
                message: 'Close other apps or tabs using the camera, then retry.',
            };
        }

        if (
            name === 'OverconstrainedError' ||
            name === 'ConstraintNotSatisfiedError' || rawMessage.includes('overconstrained') || rawMessage.includes('constraintnotsatisfied')
        ) {
            return {
                title: 'Camera Settings Unsupported',
                status: 'The selected camera does not support the requested settings.',
                message: 'Try another camera or use manual search.',
            };
        }

        if (
            name === 'SecurityError' || rawMessage.includes('securityerror') ||
            !window.isSecureContext
        ) {
            return {
                title: 'Secure Connection Required',
                status: 'Camera access requires HTTPS.',
                message: 'Open the live scanner using HTTPS. Localhost and 127.0.0.1 are allowed for development.',
            };
        }

        if (name === 'AbortError' || rawMessage.includes('aborterror')) {
            return {
                title: 'Camera Startup Interrupted',
                status: 'Camera startup was interrupted.',
                message: 'Press Retry Camera to try again.',
            };
        }

        return {
            title: 'Camera unavailable',
            status: 'Camera could not be started.',
            message: 'Check camera permission, close other camera apps, then retry.',
        };
    }

    function preferredCameraFacing() {
        return gatePreferences.camera === 'front' ? 'user' : 'environment';
    }

    async function fallbackCameraId() {
        const devices = await Html5Qrcode.getCameras();
        if (!devices?.length) throw new DOMException('No camera found', 'NotFoundError');
        const preferred = preferredCameraFacing() === 'user' ? /front|user|facetime/i : /back|rear|environment/i;
        return (devices.find(device => preferred.test(device.label || '')) || devices[0]).id;
    }

    function canRetryCamera(error) {
        const details = getCameraErrorDetails(error);
        return !['Camera Permission Required','Secure Connection Required','No Camera Found'].includes(details.title);
    }

    async function clearScannerReader() {
        if (!html5QrCode) {
            return;
        }

        try {
            await html5QrCode.clear();
        } catch (error) {
            console.warn('Scanner clear warning:', error);
        } finally {
            html5QrCode = null;
            scannerRunning = false;
            scanLocked = false;
        }
    }

    let cameraStopRequested = false;
    async function startScanner() {
        cancelScannerRestart();

        if (document.hidden || document.getElementById('gateTabScan').hidden || unresolvedAdmission || correctionOpen || correctionBusy || scannerRunning || scannerStarting || scannerStopping) {
            return;
        }

        hideCameraHelp();

        if (typeof Html5Qrcode === 'undefined') {
            const message = 'The QR scanner library did not load. Refresh the page or use manual search.';

            setScannerStatus('error', 'Scanner library failed to load.');
            showCameraHelp('Scanner Unavailable', message);

            return;
        }

        if (!navigator.mediaDevices?.getUserMedia) {
            const message = 'This browser does not support camera access. Use Chrome, Edge, or Safari, or continue with manual search.';

            setScannerStatus('error', 'Camera access is not supported.');
            showCameraHelp('Camera Not Supported', message);

            return;
        }

        if (!window.isSecureContext) {
            const localHostNames = ['localhost', '127.0.0.1', '::1'];

            if (!localHostNames.includes(window.location.hostname)) {
                const message = 'Camera access requires HTTPS on the live website.';

                setScannerStatus('error', message);
                showCameraHelp('Secure Connection Required', message);

                return;
            }
        }

        cameraStopRequested = false;
        scannerStarting = true;
        updateScannerButtons();
        setScannerStatus('warning', 'Starting camera...');

        try {
            let started = false;
            for (let index = 0; index < 2; index++) {
                if (document.hidden || document.getElementById('gateTabScan').hidden || cameraStopRequested) break;
                try {
                    // html5-qrcode accepts a string-valued facingMode or a device ID.
                    // The nested ideal object is not accepted by its camera-selector API.
                    const camera = index === 0 ? {facingMode:preferredCameraFacing()} : await fallbackCameraId();
                    if (document.hidden || document.getElementById('gateTabScan').hidden || cameraStopRequested) break;
                    html5QrCode = new Html5Qrcode('reader', {verbose:false});
                    const config = index === 0 ? {fps:12, disableFlip:false, qrbox:(width,height) => { const size = Math.floor(Math.min(width,height)*0.8); return {width:size,height:size}; }} : {fps:8, disableFlip:false};
                    await html5QrCode.start(camera, config,
                        async (decodedText) => {
                    const now = Date.now();

                    if (
                        !scannerRunning || cameraStopRequested || document.hidden || scanLocked ||
                        selectedInviteeId ||
                        manualMatchesOpen ||
                        unresolvedAdmission ||
                        correctionOpen || correctionBusy || document.getElementById('gateSettings').open || document.getElementById('gateFeedbackDialog').open ||
                        document.getElementById('checkInPopup')?.classList.contains('active') ||
                        document.getElementById('gateTabScan').hidden ||
                        verificationInProgress ||
                        checkInInProgress ||
                        (
                            lastScannedValue === decodedText &&
                            now - lastScannedAt < 3000
                        )
                    ) {
                        return;
                    }

                    scanLocked = true;
                    lastScannedValue = decodedText;
                    lastScannedAt = now;

                    setScannerStatus('warning', 'QR detected. Verifying invitation...');

                    try { await verifyValue(decodedText, 'scanner'); } finally { scanLocked = false; refreshGateScanStatus(); }
                },
                () => {
                    // Frame-level decode failures are normal while scanning.
                });
                    started = true;
                    break;
                } catch (error) {
                    console.warn('Camera attempt '+(index+1)+' failed:',error);
                    await clearScannerReader();
                    if (index === 1 || !canRetryCamera(error)) throw error;
                    setScannerStatus('warning','Retrying with a detected camera...');
                }
            }
            if (!started) return;
            if (cameraStopRequested || document.hidden || document.getElementById('gateTabScan').hidden) {
                try { await html5QrCode.stop(); } finally { await clearScannerReader(); }
                return;
            }

            scannerRunning = true;
            scanLocked = false;
            hideCameraHelp();
            setScannerStatus('active', 'Camera active. Point it at the QR code.');
        } catch (error) {
            console.error('Camera startup error:', error);

            scannerRunning = false;

            const details = getCameraErrorDetails(error);

            setScannerStatus('error', details.status);
            showCameraHelp(details.title, details.message);
            const technical = document.getElementById('cameraTechnicalMessage');
            // Display bounded browser error text only; do not include credentials or scanner URLs.
            const raw = String(error?.message || error || '').replace(/https?:\/\/\S+/gi, '[URL]').slice(0, 300);
            technical.textContent = [error?.name, raw].filter(Boolean).join(': ');
            document.getElementById('cameraTechnicalDetails').hidden = !technical.textContent;

            await clearScannerReader();
        } finally {
            scannerStarting = false;
            updateScannerButtons();
        }
    }

    async function stopScanner() {
        if (scannerStarting) { cameraStopRequested = true; return; }
        if (!html5QrCode || scannerStopping) {
            return;
        }

        scannerStopping = true;
        updateScannerButtons();

        if (scannerRunning) {
            setScannerStatus('warning', 'Stopping camera...');
        }

        try {
            if (scannerRunning) {
                await html5QrCode.stop();
            }
            await clearScannerReader();
        } catch (error) {
            console.warn('Scanner stop warning:', error);
        } finally {
            scannerRunning = false;
            scannerStopping = false;
            updateScannerButtons();
            setScannerStatus('', 'Camera is not running.');
        }
    }

    const manualSearchForm = document.getElementById('manualSearchForm');
    const popup = document.getElementById('checkInPopup');

    manualSearchForm?.addEventListener('submit', manualVerify);

    popup?.addEventListener('click', function (event) {
        if (event.target === popup) {
            closeCheckInPopup();
        }
    });

    document.addEventListener('keydown', function (event) {
        if (event.key === 'Escape' && !correctionOpen && !correctionBusy && !document.getElementById('gateCorrectionDialog').open && popup?.classList.contains('active')) {
            closeCheckInPopup();
        }
    });

    document.addEventListener('visibilitychange', function () {
        if (document.hidden) {
            cancelScannerRestart();
            stopScanner();
            return;
        }

        if (!document.getElementById('gateTabStatistics').hidden) refreshGateStatistics();
        if (!document.getElementById('gateTabScan').hidden && !selectedInviteeId && !checkInInProgress) {
            scheduleScannerRestart(500);
        }
    });

    window.addEventListener('beforeunload', function () {
        cancelScannerRestart();
        verifyAbortController?.abort();

        if (html5QrCode && scannerRunning) {
            html5QrCode.stop().catch(() => {});
        }
    });

    document.addEventListener('DOMContentLoaded', function () {
        updateScannerButtons();
        window.setInterval(() => {
            if (!document.getElementById('gateTabStatistics').hidden) refreshGateStatistics();
        }, 15000);
        window.addEventListener('online', () => {
            if (!document.getElementById('gateTabStatistics').hidden) refreshGateStatistics();
        });

        if (window.matchMedia('(min-width: 769px)').matches) {
            document.getElementById('manualInput')?.focus();
        }

        if (restoreGateAdmission()) return;
        window.setTimeout(() => {
            startScanner();
        }, 350);
    });
</script>

</body>
</html>