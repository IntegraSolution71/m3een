# Weak topics

Phase 3, step 2. Shows which topics of a course the class and each student find hard, from graded exam answers.
It uses rules over the academy's own data. No AI is involved and nothing leaves M3een.

## Topics on questions

Each question in a question bank has an optional **topic** (up to 80 characters), for example "Fractions". The form
suggests the course's existing topics so the same name is reused. Spaces are tidied on save. A topic can be changed
even after students have answered the question; the report then uses the new name for all past answers.

## How mastery is counted

For a topic, mastery is the marks earned on its questions divided by the marks available, over every graded attempt
of the course. Manual marks replace automatic ones, and a question the staff gave everyone full marks for (exam
review) counts as full marks. Placement tests, deleted exams and attempts still being graded are left out.

A topic is **weak** below 60% once it has at least 3 answers, so one slip is never called a weakness.

## Where it shows

| Page                                                           | Who                                               | What                                                             |
| -------------------------------------------------------------- | ------------------------------------------------- | ---------------------------------------------------------------- |
| Course exams → **Weak topics** (`/manage/courses/{id}/topics`) | Course staff (managers and graders of the course) | Every topic, weakest first, and the students with weak topics.   |
| Staff student page                                             | Staff who may see the student                     | The student's weak topics in every course, under Exam results.   |
| Parent's child page                                            | Verified parents                                  | The same, counting only results already released to the student. |

Only active students are listed on the course page. Row-level security applies to every query, so another
academy's data is never counted.

## Code

- `questions.topic` (migration `2026_12_21_110000_add_question_topics`), saved through `QuestionBuilder::topic()`.
- `App\Modules\Insights\Services\TopicMastery`: `course()` for the class view, `weakFor()` for one student.
- `App\Modules\Insights\Http\Controllers\TopicsController`, page `manage/courses/topics`.
- `StudentController::record()` adds `weak_topics`.
- Tests: `tests/Feature/Insights/WeakTopicsTest.php`.
