# Phase 4, part 2: people, bundles, certificates, classes and attendance

Second pull request of phase 4 (LMS core), stacked on part 1 (`docs/phase-4-courses.md`). Payments are still phase 5,
so bundles, like courses, are enrolled free or by staff.

## Tables (all tenant tables: `tenant_id`, forced RLS, `tenant_isolation` policy, composite foreign keys)

| Table                   | Purpose                                                                                           |
| ----------------------- | ------------------------------------------------------------------------------------------------- |
| `student_profiles`      | Phone, birth date, grade, school, staff-only notes. One per student membership.                   |
| `teacher_profiles`      | Headline, bio, specialties, photo, `is_public`, order on the teachers page.                       |
| `bundles`               | Course packages: title, slug, description, price, currency, status, optional access days.         |
| `bundle_items`          | Courses in a bundle, ordered.                                                                     |
| `certificate_templates` | Heading, body (with `:student`, `:course`, `:academy`, `:date`), signer, colour, language.        |
| `certificates`          | One per enrollment: serial (`XXXX-XXXX-XXXX`), copied student and course names, revocation.       |
| `class_groups`          | A class: name, optional course and branch, teacher, room.                                         |
| `class_group_members`   | Students of a class.                                                                              |
| `class_sessions`        | One meeting: start, end, place, topic, `scheduled`/`cancelled`. `live_session_id` is for part 4.  |
| `attendance_records`    | One mark per student and session: present, late, absent, excused; source `manual` (`zoom` later). |

Also: `enrollments.bundle_id` (the bundle that opened the enrollment), `courses.certificate_enabled` and
`courses.certificate_template_id`, and the `teacher_photo` file purpose. `guardian_links` already existed (phase 2).

## Who may do what (from the roles matrix)

- **Student directory** (`/manage/students`): `students.view` or `students.manage`. Academy-wide grants see every
  student; branch, own and assigned grants see students enrolled in courses they manage, or placed in classes they
  run. Students and parents never get the directory. Staff notes are only sent to people who may manage the student.
- **Parents**: staff with `guardians.manage` (and `students.manage` on the student) link a parent by the email of their
  M3een account; the parent joins with the parent role and the link is verified at once. Parents see `/children` and
  each verified child's courses, progress, classes, attendance and certificates.
- **Teacher profiles**: everyone with `courses.edit` edits their own (`/manage/teacher-profile`); `staff.manage`
  academy-wide edits anyone's. Only public profiles appear on `/teachers` and on course pages; a photo of a hidden
  profile is served only to its owner and staff managers.
- **Bundles**: `courses.publish` academy-wide (a bundle spans courses and sets a price). Enrolling students in a
  bundle needs `students.manage` academy-wide.
- **Certificates**: templates are branding (`settings.manage`); a course turns certificates on in its settings
  (`courses.edit`); issuing or revoking by hand needs `students.manage` on the course.
- **Classes and attendance**: `attendance.manage` with its scope: academy-wide, the class's branch, or classes one
  teaches (a teacher with only "own" scope is always the teacher of the classes they create). Support staff with
  `attendance.view` academy-wide see every class read-only.

## Behaviour

- **Bundle enrollment** enrolls the student in each course in one transaction, with the bundle's access period when
  set. A course the student already studies keeps its own terms, and ending the bundle (revoke) ends only the
  enrollments the bundle opened. Course prerequisites are not checked inside a bundle. Students take free, published
  bundles themselves; priced bundles wait for phase 5.
- **Certificates** are issued when an enrollment reaches 100% in a course with certificates on. The page
  `/certificates/{serial}` on the academy's host shows the certificate, its validity and a print / save-as-PDF button;
  anyone with the serial can verify it there, and a serial from another academy is not found. The wording comes from
  the course's template, else the academy's default, else M3een's built-in Arabic or English text. Revoking keeps the
  record and shows it as revoked; staff may restore it.
- **Sessions** can be a single meeting or a weekly series (up to 26). A session that already has attendance is
  cancelled, never deleted. The browser sends the start time in UTC, so sessions show in each viewer's time zone.
- **My schedule** (`/schedule`) lists the next four weeks: sessions one teaches, sessions of classes one studies in,
  and one's own recent attendance.

## Tests

- `tests/Feature/People/StudentsAndParentsTest.php`, `TeacherProfilesTest.php`
- `tests/Feature/Courses/BundleTest.php`
- `tests/Feature/Certificates/CertificateTest.php`
- `tests/Feature/Classes/AttendanceTest.php`
- `tests/Feature/Isolation/PeopleAndClassesIsolationTest.php`: forced RLS on all 10 new tables, B's rows invisible from
  A, 18 cross-academy references refused by composite keys, every new manage and parent address answers 404 for B's
  ids, and the certificate, bundle, teacher and photo pages never show B's records on A's host.

## Deviations from the phase 1 doc

1. `certificates_issued` is named `certificates`, and keeps copies of the student and course names.
2. Certificates are an HTML page printed or saved as PDF by the browser, not a server-made PDF: server PDF engines
   shape Arabic poorly, and the browser's print output is exact. A server PDF can be added later if needed.
3. Parents cannot yet request a link themselves (`guardians.request`); staff link them. Self-requests with staff
   approval can follow with notifications in part 4.
4. `student_devices` (device limits) is not built yet; it belongs with video security hardening.
5. Branch managers do not manage bundles or certificate templates (both need academy-wide grants).
