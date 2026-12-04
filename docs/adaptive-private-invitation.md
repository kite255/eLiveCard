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
