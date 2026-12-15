# School grades: sign-up, courses and catalogue

Phase 1, step 4 of the post-launch roadmap ("Egypt-market readiness"). Academies that teach school students organise
everything by grade (for example الصف الأول الثانوي). This makes the grade a first-class setting.

## How it works

- **Academy setting.** _Students_ page, "School grades": one grade per line, in order, up to 30 (80 characters each).
  Blank lines and duplicates are dropped. Needs `settings.manage`; audited (`people.grades_changed`). An empty list
  turns the feature off; courses and students keep the grade they had.
- **Sign-up.** On an academy with grades, the sign-up form asks for the grade and requires one of the listed grades.
  It is saved in the student's profile (`student_profiles.grade`). Without grades, sign-up is unchanged (a `grade`
  field is refused). People who join an academy another way (checkout, staff enrolment) have no grade until they choose
  one.
- **Courses.** The course editor shows "Grade" (one of the academy's grades, or "All grades"). Saving the course
  without the field keeps the current grade.
- **Catalogue.** `/courses` shows a Grade filter. A signed-in student with a grade sees their grade first: courses for
  that grade plus courses for all grades. "All grades" (`?grade=all`) shows everything; visitors see everything until
  they pick a grade. A signed-in student can save the grade they are looking at as their own (`PUT /my-grade`).
- Staff can still change a student's grade on the student's page (unchanged).

## Schema

Migration `2026_12_15_030000_add_grades`: `academy_settings.grade_levels` (JSON array, at most 30) and `courses.grade`
(nullable, indexed with `tenant_id`).

## Tests

`tests/Feature/People/GradeLevelsTest.php` (5 tests): setting and permissions, sign-up with and without grades, course
grade validation and keeping, catalogue defaults and filters, saving one's own grade, and an academy without grades.

## Not built

- A grade badge on course cards and pages (the card data already carries `grade`).
- Bundles by grade, and moving all students up a grade at the end of the school year.
