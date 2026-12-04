# Scheduled Reminder and Thank You SMS

Development branch: feature/scheduled-event-sms, based on staging f740e6e.
Status: initial UI and guarded processing implemented; validation and deployment pending. Historical checkpoints below describe earlier states.

- Preserve existing invitation, WhatsApp, reminder and automatic thank-you workflows.
- Store a single event-scoped campaign, immutable request identity, creator, message, audience and scheduled time.
- Store recipient snapshots with unique campaign/invitee and campaign/normalized-phone constraints; recheck current event, permission, card status, audience and phone generation before dispatch and delivery. Null recipient identity after deletion must never be sent.
- Request key must be generated once per confirmed form, and ownership/context checked when replayed.
- Persist scheduling timestamps in UTC; display Africa/Dar_es_Salaam.
- Manual scheduling must not change automatic event settings. Explicitly distinguish campaign processing and provider delivery.
- Use existing SMS service and logs. Never retry an ambiguous provider submission automatically. A claimed send without a terminal result needs manual reconciliation.
- Pending schedules can be edited/cancelled atomically; processing schedules cannot be edited or cancelled silently.
- Existing automatic sends need coordinated duplicate protection before enabling overlapping manual reminder types. Intentional additional custom reminders may be separate campaigns.
- The additive schema restricts event deletion while schedule history exists; review the existing event deletion workflow before integration. Do not run a destructive rollback against populated tables.
- Next: authorization, recipient eligibility, safe scheduler and queue dispatch, UI and regression tests. No live sends until verified.

## Processing checkpoint

- Scheduling service and guarded processing command/job committed. Dispatch flag defaults off; command not registered in scheduler.
- Scheduled thank-you recipient job now shares the existing automatic_thank_you_sends claim. Dispatcher still excludes thank-you until legacy manual actions, historical logs, log-driver semantics and regression tests are reconciled.
- Remaining: standard reminder coordination, bounded queue dispatch, UI, tests, deletion compatibility and staging acceptance. No live sends.


## Automatic reminder audit

- Located SendRsvpPendingReminderSms, SendOneDayBeforeReminderSms and SendEventDayReminderSms. All use ReminderSmsService. RSVP and one-day reminders share reminder_sms_status, which may suppress a later distinct reminder.
- Added ScheduledSmsDeliveryEvidence as a type-specific log lookup. It is not yet wired into live send paths and is not an atomic claim. Historical ambiguous failures and log-only evidence must be reconciled before enabling dispatch.
- Next: durable common claim and integrate all standard reminder entry points, then tests. Keep existing automatic commands unchanged until that integration is verified.

## Integration checkpoint (2026-12-04)

- Added editable reminder and thank-you forms in Message Center, Invitees toolbar/individual/bulk actions and RSVP Tracker header/individual actions. Shared eligibility preview, segment estimator and isolated test SMS controls are present.
- Scheduled Messages tab shows manual campaign history, pending edit/cancel/send-now actions and automatic event settings separately.
- Standard reminders and typed thank-you sends share persistent delivery claims when enabled. Legacy Invitees typed routing is guarded by the same feature flag.
- Registered sms:process-scheduled-events every minute, gated by scheduled_sms.enabled, with withoutOverlapping and onOneServer. Recipient jobs use unique queue identity in addition to durable sending claims, and deleted recipient identities are skipped.
- Feature remains disabled by default. No automated tests have been executed, no live SMS sent, no staging/main merge or deployment.
- Release blockers: runtime validation of Filament actions and timezones, preview side effects from invitee URL accessors, historical ambiguous failures, deliberate resend flow, audit attribution, event deletion compatibility, exact recipient-scope semantics and worker performance. Confirm PostgreSQL migration and shared cache/queue behavior. Add targeted tests and run full regression before enabling.

## Verified regression checkpoint

- User executed targeted tests on the local WSL PHP environment: 13 passed, 46 assertions, 2.06 seconds.
- Full suite: 253 passed, 1538 assertions, 75.03 seconds, SQLite in-memory, SMS log driver. Baseline commit 9bd0f63. PostgreSQL concurrency not verified.
- Added conservative typed resend eligibility policy: terminal prior SMS evidence, same normalized phone, no unresolved historical attempt. Generic failed records remain ambiguous. This is a foundation only; not wired into sending or UI. Persistent resend authorization and integration remain release blockers. No live sends or deployment.

## Controlled resend integration checkpoint

- Added persistent prior-log/recipient unique authorization, audited reserve and single-use consumption, transactional campaign creation and authorized SMS worker route. Integrated shared resend fields and preview into Invitees, Message Center and RSVP Tracker.
- Normal first-send claims remain in place. Resend requires terminal typed prior evidence, same normalized phone, explicit reason and additional-charge confirmation. Generic failed records are treated as ambiguous.
- Remaining before enabling: test the complete flow (including repeated jobs, automatic/manual overlap and new log attribution), cancellation reservation lifecycle, event deletion compatibility, PostgreSQL concurrency, UI runtime checks and Scheduled Messages identification. Existing 253-pass baseline predates these changes. No deployment or live sends.

## UI and cancellation checkpoint

- Simplified shared SMS composer: Send SMS / Resend SMS, optional reason (default audit reason), no redundant message or resend checkbox, dynamic submit labels. Existing toolbar recipient-scope confirmation retained.
- Added resend labels in scheduled campaign history, cancellation of unconsumed reservations with retained authorization records, and partial unique index for active authorizations.
- Event deletion preserves events with any scheduled SMS history, including cancelled campaigns, independently of the feature flag. Model guard and edit/list/bulk Filament warnings added. Existing deletion of events without scheduled SMS history is retained. Database foreign keys remain the final safeguard. Concurrent creation/deletion race and direct query deletion exception handling still need PostgreSQL and runtime validation; no historical rows removed.
- Targeted test suite now contains 23 methods (including 10 added since baseline); execution pending. Previous verified baseline: 253 passed, 1538 assertions at 9bd0f63. Feature flag remains disabled. No staging/main merge or live SMS.

## Local regression result — 2026-12-04

User-reported full local regression run: **263 passed (1583 assertions), 80.48 seconds**, with no failures reported. This matches the previous 253-test baseline plus the ten added regression methods. Exact locally tested HEAD and database driver are not shown in the supplied test output; confirm them before attributing the result to a specific commit or claiming PostgreSQL validation. The latest documented implementation checkpoint before this report is 5a7cc91. Remaining gates: PostgreSQL concurrency/constraints, live Filament composer interaction, scheduled campaign lifecycle, staging acceptance with controlled recipients, and explicit deployment authorization. No deployment or live SMS is evidenced by the test output.

### Confirmed local test provenance

User terminal output confirms clean working tree on feature/scheduled-event-sms at 5a7cc91 (HEAD and origin matched at the time of the check). phpunit.xml specifies DB_CONNECTION=sqlite and DB_DATABASE=:memory:. The reported 263 passing tests (1583 assertions, 80.48s) therefore establish the SQLite baseline for that implementation checkpoint, not PostgreSQL concurrency readiness. Next: isolated PostgreSQL test database, targeted and full database regression, then separate concurrency tests and staging acceptance. Preserve the existing SQLite test configuration.

### PostgreSQL targeted regression — 2026-12-04

User terminal evidence: PostgreSQL 17.12 in local elive_postgres container, host port 5434, isolated database elive_card_test; Laravel testing connection confirmed pgsql and actual database elive_card_test. Branch advanced to d392191 (documentation-only changes since tested SQLite implementation). Targeted SmsSegmentEstimateTest, ScheduledEventSmsTest and ScheduledSmsResendFieldsTest: **23 passed, 91 assertions, 11.23 seconds**. pg_indexes confirms 13 expected indexes across scheduled_event_sms, scheduled_event_sms_recipients, scheduled_sms_resend_authorizations and event_reminder_sms_claims, including partial unique scheduled_sms_active_prior_log_unique WHERE status <> 'cancelled', unique request key, campaign/recipient and campaign/phone uniqueness, unique recipient authorization and event/invitee/purpose reminder claims. PostgreSQL full regression and simultaneous independent transaction tests remain pending. No staging or production deployment, no live SMS.

### PostgreSQL full regression — 2026-12-04

User-reported terminal result in the isolated PostgreSQL testing workflow: **263 passed, 1583 assertions, 149.30 seconds**, no failures reported. Matches the previously verified SQLite full regression (263 passed, 1583 assertions, 80.48 seconds) and follows the verified PostgreSQL 17.12 targeted suite and index inspection. No application code changes since implementation checkpoint 5a7cc91; local checkout last confirmed at documentation checkpoint d392191. Full database compatibility regression gate passed based on supplied output and established testing environment. Independent concurrent transactions, first-send/resend coordination, live Filament action behavior, and controlled staging acceptance remain outstanding. Do not infer production readiness from sequential tests. Keep feature disabled until rollout gates are satisfied; no deployment performed.

### PostgreSQL concurrency checkpoint — 2026-12-04

User terminal evidence: repeat PostgreSQL full regression 263 passed, 1583 assertions, 141.49 seconds. Explicit opt-in tests/Integration/ScheduledSmsPostgresConcurrencyTest.php (introduced at 4619680): **1 passed, 22 assertions, 2.47 seconds**. Independent PostgreSQL sessions demonstrated contention and duplicate protection for reminder claims, request-key uniqueness, cancellation versus dispatch, recipient state claims, active resend authorization uniqueness and consumed authorization protection. This is database-level overlap validation, not an end-to-end simultaneous worker/provider test. Remaining release gates include first-send versus historical failed/resend coordination, actual Filament modal behavior, provider-safe staging configuration and controlled queue/scheduler acceptance. No live SMS or deployment authorized by test results. Keep production feature disabled.

### Final sending-path review: historical attempt guard

Found normal typed SMS eligibility and shared claims excluded several historical failure states, allowing ordinary sends to bypass explicit resend authorization. With scheduled_sms enabled, shared reminder and thank-you claims now reject any prior typed attempt, and normal campaign preview/snapshot uses the same rule. Resend policy also fails closed on null historical status. Two regression methods added for prior failed/rejected reminder and undelivered thank-you records. Expected regular suite count 265, targeted 25; not executed yet. Last verified full suite remains 263 tests/1583 assertions and opt-in concurrency 1 test/22 assertions before these code changes. Remaining review includes campaign mode persistence, audit attribution and ambiguous legacy automatic thank-you records, phone-update race and live UI acceptance. Feature remains disabled; no deployment.

### Historical attempt guard regression — 2026-12-04

User-reported full regression after the historical-attempt guard changes: **265 passed, 1590 assertions, 141.38 seconds**, no failures reported. Counts match the prior 263-test baseline plus two new guard tests. The established local workflow uses PostgreSQL 17 and elive_card_test; the latest supplied excerpt does not independently show the active database driver or exact tested HEAD. Latest implementation documentation checkpoint before this report: dc9c8d7. Earlier concurrency result (1 test, 22 assertions) predates the guard changes and must be rerun before release. Remaining: explicit persisted campaign sending mode with fail-closed worker routing, audit attribution, historical automatic thank-you compatibility, phone-update race review and staging UI/worker acceptance. No deployment or live sends.

### Consolidated SMS safeguards regression — 2026-12-04

User-reported full regression following persistent send mode, campaign attribution, final recipient revalidation and legacy thank-you compatibility changes through 43f240a: **270 passed, 1608 assertions, 141.58 seconds**, no failures reported. Counts match the preceding 265-test/1590-assertion baseline plus five new tests. Exact tested HEAD and active database driver are not independently shown in this excerpt; the established local workflow used the isolated PostgreSQL database. Previous SQLite and PostgreSQL concurrency passes predate these changes. Rerun opt-in concurrency and SQLite regressions on the latest implementation; validate actual Filament action behavior, staging provider isolation and queue/scheduler lifecycle before enabling. Final phone revalidation narrows but does not eliminate the race with edits during external provider submission. Ambiguous legacy automatic thank-you records remain blocked from resend pending reconciliation. No deployment or live sends evidenced.

### Final local validation checkpoint — 2026-12-04

User supplied terminal results after the 270-test full regression: opt-in PostgreSQL concurrency test **1 passed (22 assertions), 2.72 seconds**; SQLite in-memory full regression **270 passed (1608 assertions), 77.95 seconds**. No failures reported. Together with the preceding full regression (270 passed, 1608 assertions, 141.58 seconds, established PostgreSQL workflow), the requested local automated validation is complete. The concurrency test validates database claim/reservation and cancellation protections, not end-to-end provider exactly-once behavior. All runs used the SMS log driver commands for the latest concurrency and SQLite checks; no real provider submission is evidenced. Next checkpoint: authorized staging integration and migration, queue/scheduler verification, manual UI acceptance, controlled provider validation with test recipients only. Keep feature disabled until staging configuration and isolation are verified. Production remains unchanged. Residual external submission/phone edit race and ambiguous legacy resend reconciliation limitations remain as documented.

### Main integration checkpoint — 2026-12-04

Staging merge 94e24b7 deployed successfully according to Coolify logs at 16:30:33 EAT; all five migrations ran in batch 12, all four tables exist, Blade cache compiled. Redeployment completed at 16:51:06 EAT; staging URL/database and enabled flag verified, SMS driver log, queue sync. Scheduled processor registered every minute and executed without error on an empty campaign database. No actual UI campaign creation, recipient dispatch or asynchronous worker acceptance evidenced. Main diverged by 78 commits; integrated via PR #247 into integration/scheduled-sms-main (41a6bc9), preserving main history. User-reported combined regression **276 passed, 1641 assertions, 157.40s** and PostgreSQL concurrency **1 passed, 22 assertions, 2.54s**. Main release must retain SCHEDULED_EVENT_SMS_ENABLED=false initially and preserve existing production SMS driver, queue, scheduler and data. Production activation remains blocked pending functional staging acceptance and asynchronous queue validation. Back up production, verify database identity and apply migrations before activation; no destructive migration commands. Existing event deletion protection checks for scheduled history even with flag off. No production deployment evidenced at this checkpoint.
