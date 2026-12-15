# Lesson questions and answers

Phase 2, step 3 (roadmap #9).

## How it works

- Under every lesson there is a **Questions about this lesson** section.
  A student who can open the lesson (enrolled, access not expired, and the
  lesson unlocked in a sequential course) can ask a question (3 to 3,000
  characters).
- Everyone who can open the lesson sees its questions and answers, so a
  question answered once helps the whole class.
- The course owner and its instructors answer. The first staff answer marks
  the question **Answered**. The student who asked can reply under it; other
  students can read but not reply.
- Notifications (in-app and e-mail, by the student's notification settings):
    - a new question tells the course owner and instructors;
    - a staff answer tells the student who asked;
    - a student reply tells the staff who answered (or all course staff if
      nobody has answered yet).
- The student who asked can delete a question until staff answer it.
  Answered questions stay for other students.
- Staff can hide a question (for example abusive text). It disappears for
  other students; the person who asked still sees it marked as hidden and
  can no longer reply. Hiding and showing are written to the audit log.

## Staff page

**Student questions** (`/manage/student-questions`) lists questions on the
courses the staff member manages, in three tabs: waiting for an answer
(oldest first), answered, and all. Each row links to the question inside the
lesson, where staff answer. The page shows the latest 100 questions per tab.

## Data

| Table              | Purpose                                                                |
| ------------------ | ---------------------------------------------------------------------- |
| `lesson_questions` | course, lesson, author membership, body, `answered_at`, `hidden_at/by` |
| `lesson_answers`   | question, author membership, body, `by_staff`                          |

Both tables carry `tenant_id` with forced row-level security and
tenant-scoped foreign keys, like every other academy table.

## Limits

- Asking: 10 per minute per user; replies: 20 per minute.
- No attachments or images in questions yet.
- No search or pagination on the staff page beyond the latest 100.

## Tests

`tests/Feature/Learning/LessonQuestionTest.php` (ask, answer, notify,
access rules, sequential lock, delete, hide, cross-academy). Question ids are
included in the cross-tenant web sweep.
