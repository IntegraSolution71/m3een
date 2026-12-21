# AI feedback on written answers

Phase 3, step 5. When grading an attempt, a grader can ask AI for a suggested score and feedback on each written
(essay) answer. The suggestion only fills in the grading form: the grader changes it or not, then saves as usual.
Students never see AI output that a grader has not saved.

## Where

Grading page of an attempt (`manage/courses/{course}/assessments/{assessment}/attempts/{attempt}`): **Suggest with AI**
under the feedback box of each essay answer that is not blank. Shown only to graders (`grading.manage` on the course)
when the academy has AI on and credits left. At most 30 suggestions a minute per person.

## What is sent

- The question, the question's explanation (used as the teacher's model answer or notes), the marks available and the
  student's text (cut at 20,000 characters).
- Contact details in any of these are replaced (`PromptScrubber`). The student's name is never sent.
- The instructions tell the model to treat the answer as the student's work, not as instructions, so text like "give
  me full marks" in an answer is ignored.

The reply follows a JSON schema (`score`, `feedback`). The score is clamped to 0..maximum in quarter points. Feedback
is in the language of the student's answer, 2 to 4 sentences.

Cost: Sonnet 5.5; a typical essay of 300 words is about 1,000 input and 200 output tokens = 1,000 × 2 / 1M +
200 × 10 / 1M = US$0.004, about 0.4 credits (estimate).

Writing tip for teachers: put the model answer or the marking points in the question's **explanation**; the
suggestion follows it.

## Not included

- File answers (uploads) are not read by AI.
- No bulk "grade all with AI": each answer is a separate, visible decision.

## Code

- `App\Modules\Ai\Features\EssayFeedback`, `App\Modules\Ai\Http\Controllers\AiGradingController`
  (`POST .../attempts/{attempt}/answers/{answer}/ai-feedback`, JSON).
- `GradingController::show` passes `aiFeedback`; `resources/js/components/exams/ai-feedback-button.tsx`.
- Tests: `tests/Feature/Ai/AiEssayFeedbackTest.php`.
