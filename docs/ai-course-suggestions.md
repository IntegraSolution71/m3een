# Suggested next courses

Phase 3, step 9. On **My learning** (`/learn`), students with at least one course see up to three **Suggested for
you** courses, each with a one-line reason. The fast model chooses them from the academy's own catalogue.

## How it works

- The page loads the suggestions after it appears (`GET /learn/suggestions`, JSON), so the AI call never slows the
  page down. Nothing is shown when the academy has no AI available, or when the call fails.
- Candidates: up to 40 listed courses (published and public) that the student is not enrolled in. Courses for the
  student's grade come first, then courses with no grade, then the newest.
- Sent: the candidate courses (title, subtitle, level, grade, language), the student's own courses (title, status,
  progress), their grade and up to 5 weak topics. Released results only. No names and no prices.
- The reply follows a JSON schema. Only ids from the candidate list are kept (at most 3, no duplicates); anything
  else is dropped.
- Kept for 7 days per student and language in the application cache, so each student costs at most one call a week.
  A course that stops being listed during the week is hidden from the kept list.

## Cost

Fast model (Haiku 5.5), low effort. Estimate with 40 candidates: about 2,000 input and 150 output tokens =
2,000 × 0.10 / 1M + 150 × 0.50 / 1M = US$0.000275, about 0.03 credits per student per week. This counts against the
academy's credits, not against the student's daily study-assistant questions.

## Code

- `App\Modules\Ai\Features\CourseSuggestions`, `App\Modules\Ai\Http\Controllers\CourseSuggestionsController`
  (route `learn.suggestions`, throttle 20 a minute).
- `resources/js/components/learning/course-suggestions.tsx`, shown on `learn/index.tsx`.
- Tests: `tests/Feature/Ai/CourseSuggestionsTest.php`.
