# Device limit per student

Phase 1, step 2 of the post-launch roadmap ("Egypt-market readiness"). Academies selling recorded lessons want one paid
account to stay with one student, not a whole class. An academy can now cap how many devices (browsers) each student
uses for its lessons.

## How it works

- **Setting.** _Students_ page, "Devices per student": no limit (default) or 1 to 5 (the database allows up to 10).
  Needs `settings.manage` (owner, academy admin). Changes are audited (`learning.device_limit_changed`).
- **What counts as a device.** The first time an enrolled student opens a lesson, the browser gets a random 40-character
  token in an encrypted, http-only cookie `m3een_device` that lasts five years. Only the SHA-256 hash of the token is
  stored in `student_devices`, with a readable label from the user agent ("Chrome · Android") and first and last use.
  Clearing site data or using a private window makes a new device; the student page says so.
- **Where it is enforced.** Lesson pages (which also carry the signed video URL) and lesson files and resources, for
  enrolled students only. Staff who can edit the course, visitors on preview lessons, and parents are never limited.
  Exams, live sessions and the dashboard are not limited.
- **When the limit is reached.** The lesson is replaced by a "Device limit reached" page that lists the student's
  devices and asks them to contact the academy; files return 403. Each refusal is audited
  (`learning.device_refused`).
- **Freeing a device.** On a student's page in the management area, staff who can manage that student see the devices
  and can remove one (`learning.device_removed`). The row is kept with `removed_at` and `removed_by`; the removed browser
  would count as new again if it comes back.
- Turning the limit off does not delete the recorded devices; turning it back on counts them again.

## Schema

Migration `2026_12_15_010000_create_student_devices`: `academy_settings.device_limit` (null or 1 to 10) and
`student_devices` (`membership_id`, `token_hash`, `label`, `first_seen_at`, `last_seen_at`, `removed_at`, `removed_by`)
with forced row-level security, tenant foreign keys, and a partial unique index on active devices. New devices are
registered under a lock on the student's membership row, so two new browsers at once cannot both take the last place.

## Tests

`tests/Feature/Learning/DeviceLimitTest.php` (9 tests): no limit, admit then refuse, new cookie, lesson files, staff and
visitors exempt, setting permissions and validation, staff removal, cross-academy isolation, labels.
`CrossTenantWebSweepTest` covers the new `{device}` route.

## Not built

- Students removing their own devices (for example once a month).
- Limiting by concurrent sessions or by IP address.
- Device checks inside the video player itself: the limit protects the page that issues the signed video URL, and
  that URL expires after a few hours.
