# Phase 4, part 1: courses, lessons, enrollment and progress

Implements the first part of P4 (core LMS) from the approved phase 1 architecture doc and section 7 of the project
instructions: the course catalogue, curriculum, video/text/file lessons, Bunny Stream video, enrollment without payments,
lesson progression and course completion. The rest of P4 follows in separate pull requests (see "Phase 4 split").

## Tables (all tenant tables: `tenant_id`, forced RLS, `tenant_isolation` policy, composite foreign keys)

| Table                  | Purpose                                                     | Notes                                                                                   |
| ---------------------- | ----------------------------------------------------------- | --------------------------------------------------------------------------------------- |
| `course_categories`    | Catalogue categories (optional parent)                      | Unique slug per academy                                                                 |
| `subjects`             | School subjects                                             | Unique slug per academy                                                                 |
| `courses`              | Course, price, visibility, sequential flag, access period   | `price_minor` (price × 100), soft deletes, unique slug per academy                      |
| `course_instructors`   | Lead teacher or assistant on a course                       | A lead instructor counts as an owner for the `own` scope                                |
| `course_sections`      | Chapters                                                    | `UNIQUE (tenant_id, course_id, id)` so lessons can reference "a section of this course" |
| `lessons`              | `video`, `text`, `file` (`live`, `quiz` reserved for later) | FK `(tenant_id, course_id, section_id)` → a lesson can never sit in another course      |
| `lesson_resources`     | Downloadable files on a lesson                              | Files live under `tenants/<tenant_id>/lesson_resource/`                                 |
| `course_prerequisites` | Courses to complete first                                   | `CHECK (course_id <> required_course_id)`                                               |
| `media_assets`         | Videos held by Bunny Stream                                 | Stores the provider's id and status only; bytes never touch M3een                       |
| `enrollments`          | One row per student and course                              | Sources `free`, `manual`, `order` (phase 5); `order_id` gets its key when orders exist  |
| `lesson_progress`      | Started/completed, seconds watched                          | One row per enrollment and lesson; not audited (changes every few seconds)              |

`files.purpose` now also allows `course_cover`, `lesson_file` and `lesson_resource`.

## Who may do what

| Action                                          | Needs                                                                                                |
| ----------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| Create courses, edit curriculum and lessons     | `courses.edit` with its scope (owner/admin: all; branch manager: branch; teacher: own; TA: assigned) |
| Price, visibility, publish, delete, instructors | `courses.publish` on the course (owner, academy admin, branch manager for their branch)              |
| Upload video                                    | `courses.edit` and `media.upload` on the course                                                      |
| Categories and subjects                         | `courses.publish` for the whole academy                                                              |
| See a course's students                         | `students.view` or `students.manage` on the course                                                   |
| Enroll, end and restore access                  | `students.manage` on the course                                                                      |
| Open lessons                                    | Staff who may edit the course; otherwise the progression rules below                                 |

A teacher whom an owner adds as **lead** instructor may edit that course with the teacher role's `own` scope.

## Enrollment (until payments arrive in phase 5)

- **Free courses**: a signed-in person enrolls from the course page. Someone with an M3een account who is not yet in the
  academy joins it as a student in the same transaction.
- **Priced courses**: the course page says online payment is coming; staff enroll students by email from the course's
  Students screen (optionally with an end date). The API has the same endpoint.
- Prerequisites must be completed for self-enrollment; staff may override.
- A revoked student cannot re-enroll on their own. Staff can restore access.
- `access_days` on the course sets `expires_at`; access ends then. Data is never deleted.

## Progression

- Visitors and people not enrolled can open **free preview** lessons of published, non-private courses.
- Enrolled students open published lessons, except:
    - **drip**: a lesson with `drip_after_days` opens that many days after the enrollment started;
    - **sequence**: in a sequential course, a lesson opens once every earlier lesson is completed.
- Completing every published lesson marks the enrollment `completed` (100%). Completed courses stay open for review.
- Draft lessons are hidden from students; staff see everything, marked "Staff preview".

## Video (Bunny Stream)

- The browser uploads straight to Bunny over TUS (`tus-js-client`, resumable). M3een creates the video
  (`POST /library/{id}/videos`) and signs the upload: `sha256(library_id + api_key + expires + video_id)`. The API key
  never reaches the browser.
- Playback uses the Bunny embed player with token authentication: `sha256_hex(token_key + video_id + expires)`, signed
  per page view and valid 4 hours, only after the lesson access check above.
- Processing status arrives by webhook at `POST app.m3een.io/webhooks/video`, verified with HMAC-SHA256 of the raw body
  keyed by the library's read-only API key (`X-BunnyStream-Signature`, version `v1`). The video id is mapped to its
  academy by the SECURITY DEFINER function `m3een_media_asset_owner`; the update then runs in that academy's scope.
  Replays are harmless, and "ready" never goes back to "processing".
- `M3EEN_VIDEO_PROVIDER=fake` (default) works offline for local development and tests.
- Sources: https://bunny.net/docs/stream/tus-resumable-uploads, https://bunny.net/docs/stream/token-authentication,
  https://bunny.net/docs/stream/webhooks

Production setup (needs the Bunny account): create one Stream library, turn on embed token authentication, add the
webhook URL, and set `M3EEN_VIDEO_PROVIDER=bunny`, `BUNNY_STREAM_LIBRARY_ID`, `BUNNY_STREAM_API_KEY`,
`BUNNY_STREAM_TOKEN_KEY` and `BUNNY_STREAM_READ_ONLY_KEY`. A library per academy (per-academy usage and DRM) is possible
later: each asset already stores its library id.

## Lesson files

Lesson files and resources are streamed from the academy's own host (`/learn/files/{id}`) after the same access check as
their lesson, with `Cache-Control: private, no-store`, `nosniff` and `default-src 'none'`. Another academy's file id is a 404. Signed object-storage URLs replace streaming when files move to S3-compatible storage.

## Screens (Arabic first, RTL)

- Manage: courses list, course editor (curriculum with reordering, details, price and visibility, publishing, cover,
  teachers, prerequisites), lesson editor (video upload, text, file, resources, preview, drip), students, categories.
- Academy site: catalogue with search and category/subject filters, course page with outline and enroll button.
- Student: "My courses" with progress, lesson player with outline, previous/next and "Mark as complete".

## API (`/api/v1`, academy host, token)

`GET courses`, `GET courses/{course}`, `GET courses/{course}/enrollments`, `POST courses/{course}/enrollments`
(`email`, optional `expires_at`). `CrossTenantApiTest` sweeps them with another academy's ids.

## Tests

46 new tests: `tests/Feature/Courses` (management 13, video 6, API 2), `tests/Feature/Learning` (enrollment 9,
progression 7) and `tests/Feature/Isolation/CourseIsolationTest` (9). Isolation coverage: RLS on all 11 new tables;
17 cross-academy references refused by composite keys; every `manage/courses/{course}/…` route answers 404 for another
academy's course; catalogue, course page, player, cover and lesson files never show another academy's data, even with
the same slug; "My courses" lists only this academy's enrollments for a person in both; the video webhook only touches
the asset's own academy.

## Deviations from the phase 1 doc

1. `bundles`/`bundle_items` (course packages) and `certificates_issued` moved to part 2
   (`docs/phase-4-people-classes.md`).
2. `courses` gained `subtitle`, `language`, `sequential`, `access_days` and `owner_membership_id`; `lessons` gained
   `body`, `file_id`, `duration_seconds` and `status`.
3. `lesson_progress` and enrollments use `progress_percent` on the enrollment for fast lists.
4. Student video progress (`seconds_watched`) has an endpoint but the player does not report it yet; it needs the
   Bunny player's postMessage events.

## Phase 4 split

1. **This PR**: courses, categories, subjects, curriculum, video/text/file lessons, Bunny Stream, enrollment, progress.
2. **Part 2** (`docs/phase-4-people-classes.md`): student profiles, parents, packages (bundles), certificates with templates, teacher profiles and schedules,
   class groups and attendance.
3. **Part 3** (`docs/phase-4-exams.md`): examinations (question banks, MCQ, written, assignments, automatic and manual
   grading, results).
4. **Part 4** (`docs/phase-4-live-notifications.md`): live sessions with Zoom, announcements, notifications and email
   reminders.
