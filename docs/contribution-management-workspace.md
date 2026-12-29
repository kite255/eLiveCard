# Contribution Management workspace

## Phase 1: independent access

Contribution Management appears as a separate group in the existing eLive Card admin panel. Campaigns retain their existing resource routes, card designer, recipient records and WhatsApp features. The existing panel logo and theme apply automatically.

- Standalone: create a campaign without an associated event (for example, a church fundraising campaign).
- Event-linked: choose an event the current user may manage.
- Filter campaigns by campaign scope and type.
- Existing active event managers and super administrators retain access; inactive users and gate-only staff are denied.
- No migrations or data backfills are required for this navigation change because standalone campaigns already support nullable event IDs.

## Follow-up phases

Introduce campaign-specific financial permissions, target amounts, pledges, payments with verification and reversals, distinct campaign modes (including pledge-only without a card template), contributor pages with secure tokens, contribution SMS and WhatsApp reminders, reporting and reconciliation. No new financial functionality is enabled in this change.

## Validation

Run `php artisan test --filter=ContributionWorkspaceAccessTest`, the existing contribution tests and the full suite against the staging-compatible test database before merge. Check the sidebar, standalone and event-linked creation, filtering, existing URLs, and card generation/sending in staging with real messaging disabled or safely routed to test recipients.
