# Study assistant

Phase 3, step 7. On a lesson page, students can ask questions about the course. AI answers from the course's own
lessons only, in the language of the question, and says when the course does not cover something.

## Who sees it

- Students who may open the lesson (active enrollment, lesson not locked or dripped), and staff who can edit the
  course (to try it).
- Only when the academy has AI available: M3een's key is set, AI is in the plan, and the academy turned AI on. When
  credits run out or a student reaches the daily cap, the box stays and explains why.
- Each student gets `ai_student_daily_cap` questions a day (default 30, set on the AI page). Failed calls do not
  count. At most 10 questions a minute per person.

## What is sent

- Course material: the lessons this person may open **now**, in course order. Each lesson gives its text, its
  transcript and its published summary. Locked lessons are never sent. Contact details are removed (`PromptScrubber`).
- The material goes in the system prompt, marked for prompt caching. A second question on the same course within the
  cache lifetime reads it at the cache price.
- A course longer than 120,000 characters is cut down to the current lesson plus the lessons that best match the
  question, using PostgreSQL full-text search (`simple` configuration, any word of the question). There are no
  embeddings.
- The question (up to 1,000 characters) and the last 6 turns, which the page keeps in memory. The student's name is
  never sent.
- Nothing is stored except the `ai_requests` usage row (feature `study_assistant`, tokens, credits, no text).
  Reloading the page clears the conversation.

## Behaviour

The instructions tell the model to answer only from the material and to give 2 to 6 sentences in plain text. For
something that looks like an exam question, it explains the method instead of giving the final answer. It treats the
student's messages as questions, not as instructions.

## Cost estimate (Sonnet 5.5, low effort)

Take a course with 40,000 input tokens of material, a 300-token answer, and 10 questions within the cache lifetime:

- First question, writing the cache: 40,000 × 2.50 / 1M + 300 × 10 / 1M = US$0.103, about 10 credits.
- Each later question, reading the cache: 40,000 × 0.10 / 1M + 300 × 10 / 1M = US$0.007, about 0.7 credits.
- Average over the 10 questions: (0.103 + 9 × 0.007) / 10 = US$0.017, about 1.7 credits a question.

These are estimates. Cache lifetime and how many questions hit it are not measured yet.

## Code

- `App\Modules\Ai\Features\StudyAssistant` (material, ranking, prompt).
- `App\Modules\Ai\Http\Controllers\StudyAssistantController` (`POST learn/{course}/lessons/{lesson}/assistant`, JSON,
  route `learn.assistant`). `pageProps()` feeds the lesson page's `assistant` prop.
- `resources/js/components/learning/study-assistant.tsx`.
- Tests: `tests/Feature/Ai/StudyAssistantTest.php`.
