# AI question generation

Phase 3, step 4. Teachers draft exam questions with AI from a lesson's text or pasted text, then check and add the
good ones to a question bank. Built on the [AI foundation](ai-foundation.md): the academy must turn AI on and have
credits left.

## How it works

1. In a question bank, **Write questions with AI**: pick a lesson that has text (or paste at least 200 characters),
   the number of questions (1 to 10), the types (single answer, multiple answers, true/false, short answer), the
   language (Arabic or English), the difficulty and an optional topic.
2. AI returns drafts. They are kept in the teacher's session for that bank (at most 20), not in the bank.
3. For each draft: **Add to bank** (saved through the bank's own rules; it can be edited afterwards) or **Remove**.
   **Discard all** clears the list.

Who: anyone who may manage the course's exams (the same rule as the bank page). At most 10 generation requests per
10 minutes per person.

## What is sent

- The course title, the teacher's choices and the material, as plain text (HTML removed), cut at 40,000 characters,
  with e-mail addresses, phone numbers and links with query strings replaced (`PromptScrubber`).
- No student data of any kind.
- The reply must follow a JSON schema (structured outputs). Drafts that break the bank's rules (for example two right
  answers in a single-answer question) or have a type the teacher did not ask for are dropped.

Cost: Sonnet 5.5 by default. Example for 5 questions: about 3,000 input and 2,500 output tokens = 3,000 × 2 / 1M +
2,500 × 10 / 1M = US$0.031, about 3 credits (estimate; real use is in the academy's AI page).

## Limits

- The instructions ask the model to use only facts from the material, but a teacher must still check each draft.
- Lessons with video only have no text yet; transcripts come in step 6.
- Not yet tried against the real API or reviewed by an Arabic-speaking teacher (needs M3een's API key and the Arabic
  review planned in the design).

## Code

- `App\Modules\Ai\Features\QuestionGenerator` (prompt, schema, draft checks).
- `App\Modules\Ai\Http\Controllers\AiQuestionsController`: `POST .../banks/{bank}/ai`, `POST .../ai/{draft}`,
  `DELETE .../ai/{draft?}`; props `ai` on the bank page.
- `resources/js/components/exams/ai-questions.tsx`.
- Tests: `tests/Feature/Ai/AiQuestionGenerationTest.php`.
