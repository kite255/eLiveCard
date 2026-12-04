# Adaptive private invitation

Checkpoint: 2026-12-04. Branch feature/adaptive-private-invitation, based on main 066bc7b. No staging or production deployment.

## Approved direction
One adaptive invitation page, existing URLs preserved, card access prioritized, optional sections based on organizer configuration. RSVP is confirm/decline only; no displayed confirmation counts or count selector. Preserve internal guest counts and historical partial attendance on repeat confirmation.

## Implemented on branch, not yet validated
Simplified RSVP and localized private-page feedback; shared invitation access checks including used cards; throttling and no-store responses; prioritized card/download; conditional navigation; actual event program only; wishes and gallery with pending submission editing and moderation; scoped media routes; new private guest uploads; organizer storage compatibility; legacy photo preparation command (ee06528).

## Migration and release gates
Run `php artisan invitee-media:prepare-private` on isolated staging first, optionally with `--event=ID`. Default is dry run. Explicit `--apply` copies files, verifies SHA-256, and changes references; it retains public originals. Do not run apply against production until authorized, backed up, and storage mounts and tests are verified. Quiesce upload and moderation writes during migration: a row lock does not protect all filesystem writers. Inspect skipped/failed records and orphan copies. Public originals remain accessible until separately retired after verified backup, inventory and approval. Generated cards are still on public storage. Legacy organizer replacements may still use the public disk. Verify private disk persistence across Coolify redeployments and availability to all serving instances. Do not delete files or rotate issued links without approval.

## Validation pending
No automated or browser tests executed for this branch. Test route authorization, cross-event isolation, active/used/revoked cards, RSVP behavior and legacy links, disabled features, all-feature configuration, media upload/moderation/replacement/deletion, migration dry run and repeat execution, storage failure, and persistence. Run full regression against isolated database and log-only SMS configuration. Remaining: event lifecycle, complete bilingual UI, asset performance, media retirement, and staging acceptance. No SMS sending or changes to live campaigns are authorized by this work.


## Development checkpoint — 2026-12-04

Implemented since the original checkpoint: lifecycle-aware invitation layout and completed-event RSVP protection; conditional section visibility and compact navigation; validated map-link scheme; selective wish/gallery data loading; shared controller navigation state; local Vite CSS integration; pagination (12 shared photos, 15 shared wishes, 10 personal submissions per list); bilingual pagination, placeholders and submission feedback. Per user instruction, successful wish/photo submission and edit notifications do not mention pending approval in either language. Internal moderation and status labels are unchanged.

References: lifecycle 03db6e8/ec8f4d3; visibility 0183d7d; location 17b6ba3; selective loading e43c2e2; navigation/CSS 2f934f4/069b0f4; pagination bffce4c/6b9d450/311e03b; localization bb550e4/95c1790/4e5d7cb; regression coverage 2b62448.

Added tests/Feature/PrivateInvitationAccessRegressionTest.php covering active/used/legacy invitations, denied card statuses, cancelled/missing events, disk selection, guest media URL exposure and isolated file deletion using fake disks. Tests authored, not executed. This coverage does not replace HTTP route authorization, tenant isolation, RSVP, pagination, localization and browser acceptance tests.

Release remains blocked pending Vite/Tailwind content scanning and build verification, remaining translation gaps, targeted HTTP regression coverage, full automated suite on an isolated database, private disk persistence and staging acceptance. Missing media can leave sparse paginated gallery pages; verify before release. No production changes, migrations, real SMS/WhatsApp submissions, staging deployment or Codex usage for this checkpoint.

## Local validation results — 2026-12-04

User-supplied terminal results: full feature-branch suite 279 passed, 1661 assertions, 144.52 seconds. Targeted PrivateInvitationAccessRegressionTest: 3 passed, 20 assertions, 0.65 seconds at 14237ec. Previous baseline: 276 passed, 1641 assertions, 157.40 seconds; opt-in scheduled SMS PostgreSQL concurrency test: 1 passed, 22 assertions, 2.54 seconds before switching branches. Do not treat the baseline concurrency result as a new feature-branch concurrency run.

Initial Vite build succeeded in 3.49 seconds but warned of missing Tailwind content configuration. Root configuration added in d2d6331; corrected build output and visual verification still required. npm ci reported 11 vulnerabilities (1 low, 2 moderate, 6 high, 2 critical); audit details and remediation pending. Full regression output does not establish HTTP coverage for every new invitation workflow. Staging acceptance, media persistence, legacy media migration verification and production authorization remain outstanding. No deployment performed.

## Compact landing page refinement

Staging branch previously fast-forwarded to 95bbcfc. User supplied screenshot confirms the earlier page renders. Prior regression: 279 passed / 1661 assertions after dependency remediation; npm audit and omit-dev audit both zero reported vulnerabilities. User approved a simplified lifecycle-aware landing page: compact banner with available date/time and venue, configured directions only before/during event, side-by-side view/save, collapsible details, inline countdown, no completed-event RSVP display, no completed-event table/dress code/directions, and gallery/wishes shortcuts only when enabled. Implemented in a5ce891 and subsequent controller alignment. Existing public routes and internal RSVP history retained. New refinement requires fresh asset build, regression and browser acceptance before updating staging again. No production deployment.

## Staging screenshot polish — 2026-12-04

Prior checkpoint f970583: user verified 279 tests / 1661 assertions in 161.67s, Vite build 3.18s, Blade cache successful, clean synchronized checkout. Staging fast-forwarded to f970583; screenshot shows compact completed-event layout. Follow-up 36b1dd9 aligns header, centers date, increases title size, adds outline icons, balances card actions, capitalizes initial display character without changing records, moves optional cover above hero and preserves full image aspect ratio within bounded display. Existing Event cover accessor resolves its own configured cover_image; screenshot showing unrelated names requires checking staging event data, not assuming a cross-event leak. No image data modified. Fresh build, regression and staging visual acceptance pending. No production deployment.

## Adaptive gradient hero — 2026-12-04

Previous checkpoint ca9e53f: user reported 279 tests / 1661 assertions in 169.21s, Vite build in 4.06s and successful Blade compilation. Staging fast-forwarded to ca9e53f; subsequent screenshot confirmed the polished layout. User approved a single responsive gradient image hero with event title, date and message over the configured cover; compact navy fallback when absent, disabled or failed; no emoji, rings or decorative event symbols. Implemented in 85f7737 using a real image element, navy base, dark gradient and error listener, with existing lifecycle rules and routes preserved. Cover cropping is intentional (object-fit cover); actual legibility and image positioning require browser verification. No stock image substitution or stored image changes. Fresh regression, asset build and visual acceptance pending; staging remains at ca9e53f and production unchanged.

## Per-event gradient preferences — 2026-12-04

Prior c6585fc checkpoint: 279 tests / 1661 assertions in 166.29s; Vite build 4.46s; Blade cache succeeded; clean checkout; staging fast-forwarded to c6585fc. User screenshot confirmed gradient rendering and explicitly approved preserving its exact default style. Latest user instruction supersedes prior fixed-colour requirement: add per-event overlay toggle and custom colour picker with reset. Additive migration adds show_cover_gradient default true and nullable cover_gradient_color. Existing default CSS stops remain unchanged, including the original two navy shades. Custom colours accept six-digit hex, normalize at render time and cap RGB maximum at 112 to darken bright colours. The native picker and reset are implemented; preset swatches and live visual preview from the conversational mockup are not implemented. Overlay disabled shows the original contained photo and separate navy banner; missing, disabled or failed image uses navy banner. Existing event audit records new fields. No data migration executed. Added four model-level tests; full suite, migration, form persistence and visual contrast/interaction checks remain pending. Staging and production unchanged for this checkpoint.

## Gradient opacity control

Previous e6c18a6 checkpoint: 283 tests / 1675 assertions in 217.98s, local gradient migration applied, Vite build 5.01s and Blade cache successful; staging ref updated to e6c18a6. User reported staging SQLSTATE 42703 because initial gradient migration had not been applied there; resolution not yet confirmed. User approved adding opacity control. Additive migration adds cover_gradient_opacity default 94; native range input 40–100, per-event persistence, reset restores colour and opacity, existing audit fields extended. Scales original alpha stops proportionally, preserves default exactly, adds text shadow for lighter settings (not a guaranteed contrast ratio). No live image preview or preset swatches added. Three model tests added; migration, full regression, asset build and form/browser acceptance pending. Apply both pending gradient migrations on staging only after verified backup and database identity, never destructive refresh. Staging and production unchanged for this refinement.
