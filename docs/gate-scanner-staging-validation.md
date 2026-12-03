# Gate scanner staging acceptance

Use a disposable staging event and synthetic invitees. Do not send invitations or welcome SMS to real contacts. Verify the staging messaging configuration before testing. Never copy production scanner credentials into this document.

## Before staging deployment
- Confirm the latest feature branch CI is green.
- Obtain staging merge/deployment approval.
- Back up the staging database, confirm APP_KEY continuity, and review pending migrations.
- Apply migrations using the normal deployment process. Do not run migrate:fresh.

## Acceptance scenarios

| Scenario | Expected |
| --- | --- |
| Single active card, exact QR | One automatic admission; repeated scan cannot admit another guest |
| Single card manual search | Requires explicit admission |
| Double, both together | Admit two with one selection |
| Double, arriving separately | Admit one, then one; never more than two |
| Family/group | Select valid remaining count |
| Blocked, cancelled, wrong-event card | No admission |
| Two officers, same old attendance count | At most one stale selection succeeds; refresh before retry |
| Lost response or reload in same tab | Recover original request ID; no duplicate admission |
| Session changed or storage unavailable | Stop and reconcile attendance with manager |
| Correction within allowed window | Cancel original record, record corrected count, update totals |
| Expired or cross-officer correction | Reject |
| General shared link | No login, event-scoped history |
| Individual link | No login, assigned identity and own history |
| Revoke one officer link | Reject future requests; other links remain valid |
| Disable general link | Individual links remain active |
| Statistics | Correct totals and progress; automatic refresh while tab visible |
| Android Chrome and iOS Safari | Camera permission, rear camera, manual search, responsive controls |
| Background and return to page | Camera restarts only on Scan tab |

Record browser/device, observed result, timestamps and any error. Simultaneous requests require separate devices or browser sessions; sequential stale-selection tests do not prove real concurrency.

## Performance
Inspect PostgreSQL query plans for event-scoped exact QR lookup, roster search, statistics and recent scans using representative synthetic data. Compare actual latency before and after; do not assume improvement merely from index presence. Avoid logging raw QR tokens or officer links.

## Rollback
If staging validation fails, stop rollout. Prefer reverting application changes while retaining compatible additive schema and historical check-in records. Do not roll back the officer-link migration if it would erase attribution or credentials without an approved data preservation plan.

Production rollout requires explicit approval after staging and device acceptance.
