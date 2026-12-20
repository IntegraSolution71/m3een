# Exam review: regrade, extra attempts, CSV and question analysis

Phase 2, step 5 (roadmap #11).

All four tools are on an exam's **Attempts** page (Manage, course, Exams,
Attempts). Course staff can look at the analysis and download the CSV;
changing marks or attempts needs the grading permission on the course.

## Extra attempt

**Extra attempt** on a student's row gives that student one more attempt
than the exam allows (for example after a power cut), with an optional
reason. Each click adds one. The student's exam page then shows the new
limit and the **Start** button. Each grant is kept in
`assessment_extra_attempts` and written to the audit log.

## Question analysis

**Question analysis** lists every question with, over the handed-in
attempts (submitted or graded):

- **Got it right**: the share of scored answers with full marks;
- **Average score** and **Left blank**;
- **Discrimination**: share right in the top 27% of students (by total
  score) minus share right in the bottom 27%. Shown once there are at least
  6 graded attempts. Below 0.1 the question is flagged **Check this
  question**: a low or negative value often means a faulty question or key;
- for choice questions, how many chose each option;
- for short-answer questions, the accepted answers and the five most common
  wrong answers (normalised as when marking).

## Regrade

From the analysis, for an automatically marked question (single, multiple,
true/false, short):

- **Change the right answer**: pick the right option(s), or edit the
  accepted short answers. The new key applies to the question everywhere it
  is used in the course's exams, and every handed-in attempt is marked
  again.
- **Give everyone full marks**: this exam only; every handed-in attempt and
  any later attempt scores full points for the question. It can be undone.

Graded attempts get their total, percent and pass/fail recomputed. Essay and
file questions are graded by hand as before. Each regrade is audited.

## CSV

**Download CSV** gives one row per attempt: student, e-mail, attempt
number, status, start and hand-in times, score, maximum, percent and
passed (UTF-8 with BOM for Excel; cells starting with `=`, `+`, `-` or `@`
are escaped).

## Tests

`tests/Feature/Assessments/ExamReviewTest.php` (extra attempt, new key,
full marks and accepted answers, analysis and CSV, cross-academy).
