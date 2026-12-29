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

## Phase 2 checkpoint: pledge records and links

Campaign modes default to cards for existing campaigns. Pledge-only campaigns do not require a card template, and card generation/sending is guarded by mode. Full campaigns can use both. Pledge history is append-only, one current amount per recipient (latest revision), with row locks, stale-revision protection and idempotent duplicate submissions. Campaign and recipient deletion is restricted once pledge history exists. Manager-generated bearer links are stored as hashes, rotate on regeneration and are revoked when the phone changes. Copy the link from the transient notification; the raw token is not recoverable. Public pages use the official logo, English/Kiswahili, CSRF, rate limits, no-store and no-referrer. Only active pledge-enabled campaigns accept pledges. Deadlines remain informational at this checkpoint. Restrict access to reverse-proxy logs containing private links. No payment records, contribution-only roles, pledge notifications, SMS or automatic reminders are included in this checkpoint.

Run `php artisan test --filter=ContributionPledgeWorkflowTest` and existing contribution tests before staging. The migration down method drops pledge history, so do not roll it back in an environment with real pledge data without a verified backup and migration plan.

Pledge-enabled campaigns cannot be downgraded to cards-only or reassigned to another event; this protects the existing history and scope. Existing cards-only campaigns can be upgraded.

## Phase 3 checkpoint: manual payment management

Record payments from the contributor table with amount, payment method, received date (today by default), and optional transaction reference; cash hides the reference. No payment gateway or money movement is involved. A campaign can use direct verification (default) or separate approval by a different authorized user. Approval requirements are snapshotted on each payment. Only verified, non-reversed records count toward balances. The payments ledger provides scoped filtering, verification and reversal actions. The owner, event owner and super administrator may reverse records; a reversal requires a reason and is not a refund. Restrict-delete foreign keys retain contributor, campaign and actor history; deactivate financial users rather than deleting them. Reference uniqueness applies to non-reversed records per campaign and payment method; request UUIDs make repeated submissions idempotent. Payments without references cannot be automatically reconciled against external transfers. There is no automatic acknowledgement or reminder in this checkpoint. Existing campaign managers and super administrators are used for financial authorization; contribution-only roles and committee assignments remain a follow-up phase. New recording is restricted to active pledge-enabled campaigns; verification and reversal remain available for reconciliation after closure. Run `php artisan test --filter=ContributionPaymentWorkflowTest` and the full suite before staging. Never roll back the payment migration with live financial records without a reviewed data-preservation plan.

## Phase 4 checkpoint: contribution-only panel and committee permissions

The existing /admin panel and its contribution menu remain available to existing event managers and super administrators. New Contribution Owner and Contribution Staff system roles sign in at /contributions/login. They do not gain event or gate permission and cannot enter the invitation admin panel. Contribution Owner can create standalone campaigns; Contribution Staff can use only assigned campaigns. Super administrators provision accounts and can deactivate accounts. Campaign owners and super administrators grant or revoke campaign assignments by exact existing account email; assignment does not change the user's global role. Campaign Manager, Treasurer, Secretary, Communication Officer and Report Viewer have separate capabilities. Only owners (including eligible linked event owners) and super administrators may manage committee access or reverse payment records. Payment and campaign queries both use campaign-level authorization scopes. Staff revocation takes effect on subsequent actions; existing public bearer links are separately revoked using the pledge link action. Existing event-admin users retain their original event capabilities.

Run `php artisan test --filter=ContributionCommitteeAccessTest` and all contribution and existing event tests. Visually check both panels, each role's available actions, direct URL access, a revoked assignment, and a two-person payment approval before deployment. No contribution SMS/WhatsApp automation or new financial dashboards are enabled in this checkpoint.
