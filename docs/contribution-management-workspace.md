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


## Phase 5 checkpoint: manual contribution SMS

Active pledge-enabled campaigns have individual and selected-contributor SMS actions (up to 200 per operation), with Swahili and English defaults for pledge request, pledge confirmation, verified total acknowledgement, outstanding reminder and thank-you. The Communication Officer, Manager and campaign owner may send within assigned campaigns. The separate SMS History shows request, submission and manually checked delivery status. Only a provider receipt explicitly matching the recipient phone and a recognized status changes a pending submission; unavailable/ambiguous reports do not imply delivery. No existing invitation or WhatsApp card statuses are changed. No automatic reminders, new WhatsApp templates, card-only SMS links, or payment collection are enabled in this checkpoint.

Enable only after running migrations and queue workers for the communications queue. CONTRIBUTION_SMS_ENABLED defaults to false. Live recipients additionally require CONTRIBUTION_SMS_ALLOW_LIVE=true, APP_ENV=production and the exact production APP_URL host digital.elive.co.tz. Everywhere else set CONTRIBUTION_SMS_TEST_PHONE to the exact approved Tanzanian test recipient; other numbers are rejected. Test with SMS_DRIVER=log first (recorded as logged, not sent; actual links are not generated). Verify HTTP mode with the test recipient only. Old hash-only pledge links must be regenerated manually before automatic reuse; new links are stored encrypted with APP_KEY and revoked on phone changes. Protect APP_KEY and existing provider logs. Never log private links in test output.

Queue claims and request UUIDs prevent duplicate execution of the same request. An uncertain gateway outcome is marked review_required and blocks a new send of the same kind; a stalled processing or queued record also blocks new sends until operational review. No automatic retry occurs. Operators must reconcile such records with provider evidence before any manual recovery; a dedicated recovery UI is a follow-up. Re-checks occur immediately before the external provider call, but a subsequent payment or permission change can race with network submission. Message history is removed with a deleted contributor/campaign, not a financial ledger; financial records retain their prior restrictions.

Run php artisan test --filter=ContributionSmsWorkflowTest, all contribution tests and the existing SMS/invitation tests. Check delivery reports using real test-provider evidence before production. The new migration must not be rolled back on a live campaign without preserving encrypted links and messaging history.


## Phase 6 checkpoint: opt-in scheduled balance reminders

The Scheduled Reminders menu in both contribution panels allows authorized owners, managers and communication officers to choose an active pledge-enabled campaign, one future date/time (application timezone, default Africa/Dar_es_Salaam), and English or Kiswahili. Repeat on additional dates only when desired. No recurring rule or automatic scheduling on campaign creation. The campaign can have at most one schedule per calendar date unless its previous schedule was cancelled/expired/blocked before any requests were queued.

CONTRIBUTION_SMS_SCHEDULED_ENABLED=false by default and CONTRIBUTION_SMS_ENABLED must also be enabled. Live and test-recipient safeguards remain those of Phase 5. The scheduler runs contributions:dispatch-reminders every minute, guarded by both flags, and processes at most five due schedules of 100 contributors per run. A stable request UUID, locked schedule and cursor avoid double-queueing; the contributor ID upper bound is captured at first dispatch. Only outstanding recorded pledges qualify; no pledge, fully paid, direct-only contributors, invalid phones and earlier unresolved sends are skipped. Verified payments, not pending approvals, determine balance. Each worker checks the schedule, recipient, campaign, permission and latest balance again before gateway submission. No automatic retry of uncertain SMS outcomes. Cancel stops remaining dispatch and workers that have not passed the final check; already submitted/in-flight messages cannot be recalled. Late work expires 24 hours after scheduled time. Dispatch complete only means recipient scanning completed, not delivery. SMS History shows scheduled time and manual delivery checks. This checkpoint does not add WhatsApp reminder scheduling or automatic delivery polling.

Before deployment run php artisan test --filter=ContributionReminderScheduleTest, the prior contribution tests and full regression suite. Verify timezone, partial payment, full settlement after enqueue, cancellation, permissions, flag switches and test-phone restriction using log mode and then an approved test phone. Ensure scheduler and communications workers are running. Do not enable real automatic messages before these checks.


## Phase 7 checkpoint: contribution dashboard and financial reports

Dashboard & Reports is the contribution-panel home when the user has a finance-authorized pledge campaign. Other users still land on Campaigns. Across accessible pledge/full campaigns (all statuses, not only active), the dashboard shows latest pledged, verified collected, pending verification, total individual outstanding balances, contributor count and settled pledge count. The campaign table includes deadline, optional target and uncapped target progress (verified payments / target). Cards-only campaigns are excluded. Dashboard totals reflect all authorized pledge campaigns; table filters affect the campaign table only. No new financial data is stored.

Reports aggregate the latest pledge by max revision ID and payment totals independently to avoid double counting. Reversed payments are excluded; pending approvals are tracked separately. Direct contributions and overpayments increase collected totals but do not offset another contributor's outstanding pledge. No-target campaigns show no percentage. Contributor Balances supports campaign and balance-status filters, with a link to the existing transaction ledger. Authorized finance users may download a campaign-only CSV (including names and amounts, excluding phone numbers, tokens and payment references). The CSV route verifies authentication, campaign finance permission and pledge mode. Formula-like names are escaped, exports are private/no-store, and requests are recorded in the existing audit log. The report queries apply campaign scope server-side, including filters and direct URL requests. The CSV is a current-state report, not a historical as-of ledger.

Run php artisan test --filter=ContributionReportTest and the full suite, including PostgreSQL validation and Filament smoke tests for both panels. Verify latest pledge revisions, verified/pending/reversed payments, overpayment and direct contributions, revoked permissions, private exports, optional targets and responsive layout. Benchmark SQL report queries against realistic campaign counts before production. Existing event and card-only workflows remain unchanged.
