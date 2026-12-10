# Phase 4, part 4: live sessions (Zoom), announcements and notifications

Fourth and last pull request of phase 4 (LMS core), stacked on part 3 (`docs/phase-4-exams.md`).

## Tables (all tenant tables: `tenant_id`, forced RLS, `tenant_isolation` policy, composite foreign keys)

| Table                      | Purpose                                                                                                          |
| -------------------------- | ---------------------------------------------------------------------------------------------------------------- |
| `integration_accounts`     | The academy's own Zoom connection: encrypted credentials and webhook secret, status, last error, account email.  |
| `live_sessions`            | A live class for a course's or a class's students: time, length, Zoom meeting or pasted link, status, recording. |
| `live_session_attendees`   | Who came: Zoom join/leave stretches (keyed by join time), minutes, and "join" clicks in M3een.                   |
| `announcements`            | A message to the academy, all students, parents or staff, or one course's or class's students (and parents).     |
| `notifications`            | One in-app notification per member: type, values, link, read and emailed times. The text is not stored.          |
| `notification_preferences` | A member's email choices: email on or off, and kinds they do not want by email.                                  |

`class_sessions.live_session_id` (added in part 2) now has its composite key, and `live_sessions` has a key
`(tenant_id, class_group_id, class_session_id)` so a session can only fill in attendance for a meeting of its own class.

Two SECURITY DEFINER functions owned by `m3een_resolver` return ids only:

- `m3een_integration_owner(id, provider)`: the academy of a Zoom connection, for the webhook.
- `m3een_live_sessions_due_for_reminder()`: scheduled sessions starting within the hour with no reminder yet.

## Who may do what (from the roles matrix)

- **Zoom connection**: `settings.manage` (owner, academy admin). Saving it also asks for the password again.
- **Scheduling and running**: `live.manage` on the course or class, with its scope (academy-wide, branch, own,
  assigned); the host always counts as the session's owner. `live.view` academy-wide (support) sees every session
  read-only.
- **Joining**: `live.join` and being invited: a member of the class, or a student whose enrollment gives access to the
  course now. The link and passcode are given only from 15 minutes before the start until the end.
- **Announcements**: `announcements.manage` academy-wide for the academy-wide audiences; on the course or class
  (own or assigned scope) for a course's or class's students. A reader is someone it was delivered to.
- **Notifications**: every member reads and marks only their own.

## Zoom

Each academy brings its own Zoom account through a **Server-to-Server OAuth app** (account id, client id, client
secret) made in its Zoom App Marketplace account, so meetings use the academy's licence, recording settings and limits,
not Bedaya's [Source: developers.zoom.us Server-to-Server OAuth]. Tokens last an hour and are cached for 55 minutes per
connection. Scopes the app needs (granular names) [Source: developers.zoom.us granular scopes]:
`meeting:write:meeting:admin`, `meeting:read:meeting:admin`, `meeting:update:meeting:admin`,
`meeting:delete:meeting:admin`. Reading the account owner's email (`GET /users/me`) is optional; without that scope
the connection still works and shows no email.

- **Schedule**: Zoom is called first (`POST /users/me/meetings`, scheduled meeting, waiting room, muted on entry,
  cloud recording); if Zoom refuses, nothing is saved; if the save fails, the meeting is deleted again.
- **Change / cancel**: `PATCH` / `DELETE /meetings/{id}`; a meeting already gone counts as deleted.
- **Start as host**: a fresh `start_url` from `GET /meetings/{id}` each time; it is never stored.
- **Webhook**: `POST https://app.m3een.io/webhooks/zoom/{connection id}`. The id is mapped to the academy by the
  resolver function; the signature (`x-zm-signature` = `v0=` + HMAC-SHA256 of `v0:{timestamp}:{body}` with the
  app's secret token) is then checked inside that academy's scope; requests older than 5 minutes are refused.
  `endpoint.url_validation` is answered with the token's HMAC. An unknown id and a bad signature get the same 401.
  [Source: hookdeck.com guide to Zoom webhooks; the exact payload fields of participant and recording events are from
  memory and should be checked against a real Zoom account before launch.]
- **Events used**: meeting started, meeting ended, participant joined, participant left, recording completed.
  Participants are matched to members by email. Each join/leave stretch is stored by its join time, so Zoom's retries
  never count time twice; open stretches close when the meeting ends.
- **Attendance**: when a meeting tied to a class meeting ends, each student of the class gets present (joined within
  10 minutes of the start), late, or absent, with source `zoom`. Marks made by hand are never changed.
- **Recordings**: the share link and passcode are stored once; students are told once.

**Link sessions** (Google Meet, Teams, any https link) work without Zoom: the host's "start" marks them live and "end"
ends them. They report only who clicked "join", and do not fill in attendance.

## Notifications

- Kinds: announcement, live scheduled, changed, cancelled, reminder, recording ready, exam marked, results released.
- In-app rows store the kind and values only; the title and text are translated when shown or emailed, so each
  reader sees their own language (Arabic or English).
- Email goes through the academy's mail identity (part 3 of phase 3), queued, once per notification, unless the member
  turned email off or muted that kind. Announcements are emailed only when the sender ticks "also send by email", and
  the email carries the announcement's own text.
- Reminders: `m3een:live-reminders` runs every five minutes (scheduler) and queues one reminder per session, inside its
  academy; the session row is locked and marked first, so it is sent once.
- Exams: "exam marked" when hand marking finishes and results are visible; "results released" to students with marked
  attempts when held-back results are released.
- The sidebar shows the unread count in this academy.

## Tests

- `tests/Feature/Live/LiveSessionTest.php`: connecting Zoom (secrets encrypted, never sent to the page, failures kept
  with Zoom's reason), scheduling, changing, cancelling, joining windows, invitation rules, permissions, Zoom refusing,
  signed webhooks (validation, bad signature, stale timestamp, unknown id), attendance with retries, manual marks kept,
  recordings, link sessions, reminders sent once. Zoom is faked with `Http::fake`; no real Zoom account was used.
- `tests/Feature/Notifications/NotificationTest.php`: academy-wide and course/class announcements, parents included,
  who may send what, readers only, email preferences, unread count, mark read, exam notifications.
- `tests/Feature/Isolation/LiveAndNotificationIsolationTest.php`: forced RLS on all six tables, B's rows hidden from A,
  13 cross-academy references refused by keys, every new address answers 404 for B's ids, one academy's signed Zoom
  webhook cannot touch another's sessions, and a person in both academies sees only this academy's notifications.

## Deviations from the phase 1 doc

1. SMS and WhatsApp are not in this part; notifications are in-app and email. They fit as more channels on the same
   notification rows (phase 8, integrations).
2. Zoom recordings stay on Zoom (share link); they are not copied to Bunny Stream.
3. Parents do not get live session notifications yet; they can be added as an audience option.
4. Only Zoom is a built-in provider; other providers are link sessions.

## Before production

- Each academy creates its own Zoom app; M3een needs no Zoom account of its own.
- The queue worker and the scheduler (`php artisan schedule:run` every minute) must run for emails and reminders.
