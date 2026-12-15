# Course reviews and ratings

Phase 2, step 2 (roadmap #8).

## How it works

- A student enrolled in a course can rate it from 1 to 5 stars, with an
  optional comment (up to 2,000 characters), from the course page. There is
  one review per student and course; saving again changes it, and the
  student can delete it.
- Course pages show the average, the count, a 5-to-1 star breakdown and the
  newest 20 reviews. Course cards (course list, home page sections, related
  courses, placement suggestions) show the average and count.
- Staff who can edit a course see its reviews under **Reviews** in the
  menu, filter by shown/hidden and stars, and hide a review with an optional
  reason only staff see. Hidden reviews are kept but are not shown and do
  not count in the average. If the student edits the text of a hidden
  review, it is shown again; staff can hide it again.
- Owners and admins (`settings.manage`) can turn reviews off for the whole
  academy. Then students cannot write reviews and nothing is shown; stored
  reviews are kept.

## Technical notes

- Table `course_reviews` (`tenant_id`, row-level security, unique per
  course and student, rating check 1-5) and `academy_settings.reviews_enabled`.
- Hiding, showing and the on/off switch are written to the audit log.
- Saving is limited to 10 per minute per user.
- Tests: `tests/Feature/Learning/CourseReviewTest.php`; the isolation sweep
  covers `{review}`.
