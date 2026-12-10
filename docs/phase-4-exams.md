# Phase 4, part 3: question banks, exams, attempts and grading

Third pull request of phase 4 (LMS core), stacked on part 2 (`docs/phase-4-people-classes.md`).

## Tables (all tenant tables: `tenant_id`, forced RLS, `tenant_isolation` policy, composite foreign keys)

| Table                  | Purpose                                                                                                  |
| ---------------------- | -------------------------------------------------------------------------------------------------------- |
| `question_banks`       | A course's collection of questions.                                                                      |
| `questions`            | Type, body, explanation, points, accepted answers (short answers). Soft-deleted once answered.           |
| `question_options`     | Options of choice questions, with `is_correct`. True/false keeps the texts `true` and `false`.           |
| `assessments`          | Quiz, exam or assignment: status, time limit, attempts, shuffling, pass mark, window, results release.   |
| `assessment_questions` | The questions of an exam, ordered, with an optional points override.                                     |
| `attempts`             | One sitting: number, status, start, deadline, hand-in, layout (order seen), score, pass.                 |
| `attempt_answers`      | The answer to each question: chosen options, text or file, points, automatic and manual score, feedback. |

Also the `answer_file` file purpose. Banks, questions and exams carry `course_id`, and the keys
`(tenant_id, course_id, …)` make sure a question, its bank, the exam that uses it, and an exam's quiz lesson all belong
to the same course, so a question of another course (or another academy) can never enter an exam.

## Who may do what (from the roles matrix)

- **Building banks and exams**: `assessments.manage` on the course, with its scope (academy-wide, branch, own course,
  assigned course), like editing the course.
- **Grading and releasing results**: `grading.manage` on the course. Builders without it can look at attempts but not
  grade.
- **Taking an exam**: `assessments.take` (students), an enrollment that gives access now, the exam published and
  inside its window, attempts left, and, for an exam behind a quiz lesson, that lesson open to the student (drip and
  sequence rules apply).
- **Seeing results**: the student (`results.view` self) and verified parents (`results.view` children), only once the
  attempt is graded and the results are released. Staff see results in the student record; parents see released
  results on their child's page.

## Behaviour

- **Question types**: single choice (exactly one right option), multiple choice (at least one right option), true/false,
  short answer (one or more accepted spellings), essay and file upload (graded by hand).
- **Automatic grading**: single and true/false give full points for the right option; multiple choice gives full
  points only for exactly the set of right options (no partial credit, so ticking everything never pays); short
  answers match after normalising case, spaces, end punctuation, Arabic diacritics and tatweel, letter forms
  (أ/إ/آ→ا, ة→ه, ى→ي, ؤ→و, ئ→ي) and Arabic-Indic digits.
- **Starting** fixes the attempt's layout (questions and options shuffled per student when the exam says so) and each
  question's points, so later edits do not change an attempt under way. Two clicks make one attempt (lock on the
  student, and one open attempt per exam enforced by a partial unique index).
- **Time**: the deadline is the time limit after the start, or the exam's closing time if that comes first. Saves are
  accepted for 30 seconds after the deadline (slow connections); after that the attempt is handed in with what was
  saved, the next time the student, a grader or the attempts list opens it. The page counts down using the server's
  clock and hands in by itself at zero.
- **Hand-in** grades the automatic answers. A blank essay or file answer scores 0 at once. With nothing left for a
  grader, the attempt is graded immediately; otherwise it waits as "submitted".
- **Grading**: graders score essay and file answers (0 to the question's points, quarter points allowed), may
  override any automatic score, and leave feedback. Every change is written to the audit log (`attempts.graded`).
- **Results release**: "immediate" shows each score once graded; "manual" holds scores until a grader releases them
  (and can hide them again). "Show answers" adds the right options, accepted answers and explanations to released
  results. The taking page never carries the answer key.
- **Quiz lessons**: an exam can be tied to a quiz lesson of its course. The lesson page opens the exam instead of a
  "mark as complete" button; passing the exam (or finishing it, with no pass mark) completes the lesson and so counts
  towards course progress and the certificate.
- **Changes after students start**: an exam's question list is locked once anyone has started it. A question that has
  been answered keeps its type, options, right answers and points; only its wording and explanation can change.
  Removing an answered question hides it from the bank and from exams not yet taken; deleting an exam with attempts
  keeps the attempts and results.

## Addresses

- Staff: `/manage/courses/{course}/assessments` (exams and banks), `.../banks/{bank}`, `.../assessments/{assessment}`
  (settings, questions, release), `.../assessments/{assessment}/attempts` and `.../attempts/{attempt}` (grading).
- Students: `/learn/{course}/exams`, `/learn/{course}/exams/{assessment}`, `/attempts/{attempt}` (take or result),
  `/attempt-files/{answer}` (a handed-in file, for its student, graders and parents after release).

## Tests

- `tests/Feature/Assessments/QuestionBankTest.php`: every question type, right-answer checks, permissions, answered
  questions locked and soft-deleted, Arabic short-answer normalising.
- `tests/Feature/Assessments/ExamFlowTest.php`: building and publishing, taking with shuffling and automatic grading,
  no answer key while taking, foreign options and questions refused, attempt limits and windows, the clock with grace,
  closing time shortening the deadline, manual grading with files, release to student and parent, graders only, quiz
  lesson completion, locked question lists.
- `tests/Feature/Isolation/AssessmentIsolationTest.php`: forced RLS on all 7 new tables, B's rows invisible from A,
  14 cross-academy and cross-course references refused by keys, every new address (staff and student) answers 404 for
  B's ids, and a person in both academies never sees B's results on A's host.

## Deviations from the phase 1 doc

1. Banks, questions and exam questions carry `course_id` so the database itself keeps them inside one course.
2. `attempt_answers` keeps the question's points at the start of the attempt, and `attempts.layout` keeps the order
   the student saw.
3. Assignments are exams of type `assignment`, usually with essay or file questions; there is no separate table.
4. Expired attempts are handed in when next opened, not by a scheduled job; a job can be added with notifications in
   part 4 (for example to remind graders).
5. Multiple-choice questions have no partial credit yet.
