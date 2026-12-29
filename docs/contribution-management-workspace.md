# Contribution Management workspace

## Phase 1: independent access

Contribution Management appears as a separate group in the existing eLive Card admin panel. Campaigns retain their existing resource routes, card designer, recipient records and WhatsApp features. The existing panel logo and theme apply automatically.

- Standalone: create a campaign without an associated event (for example, a church fundraising campaign).
- Event-linked: choose an event the current user may manage.
- Filter campaigns by campaign scope and type.
- Existing active event managers and super administrators retain access; inactive users and gate-only staff are denied.
- No migrations or data backfills are required for this navigation change because standalone campaigns already support nullable event IDs.

## Phase 1 checkpoint: campaign pledge settings

The campaign form now includes an optional fundraising target in whole TZS, optional minimum pledge amount, independently optional quick-selection buttons (one to six unique suggested amounts), and expanded campaign categories. Both switches default to off, including for existing campaigns. Custom pledge amounts are not restricted to the suggestions. Disabling a setting clears its stored value; re-enabling requires configuration again.

The shared server-side validator enforces positive whole-TZS amounts up to 999,999,999,999, the enabled minimum, and rejects invalid or duplicate suggestions. These settings are persisted via a new additive migration. No pledge records, public forms, payments, automated reminders or new financial roles are enabled yet. Card generation and delivery retain the existing behavior; a card template is still required at this checkpoint.

## Follow-up phases

Introduce campaign-specific financial permissions, pledges, payments with verification and reversals, distinct campaign modes (including pledge-only without a card template), contributor pages with secure tokens, contribution SMS and WhatsApp reminders, reporting and reconciliation. No new financial functionality is enabled in this change.

## Validation

Run `php artisan test --filter=ContributionWorkspaceAccessTest`, `php artisan test --filter=ContributionPledgeSettingsTest`, the existing contribution tests and the full suite against the staging-compatible test database before merge. Check the sidebar, standalone and event-linked creation, filtering, existing URLs, and card generation/sending in staging with real messaging disabled or safely routed to test recipients.
