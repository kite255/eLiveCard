# Scheduled Reminder and Thank You SMS

Development branch: feature/scheduled-event-sms, based on staging f740e6e.
Status: persistence foundation only; no UI, dispatch or deployment yet.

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
