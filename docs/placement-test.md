# Placement test

Phase 2, step 1. A visitor takes a free test from a public link and gets
the courses that fit their score. Built on the phase 4 exams.

## For the academy

1. In a course's **Exams** page, create an exam of type **Placement test**.
   Pick its questions from the course's question banks, like any exam. Only
   automatically marked questions are allowed (single choice, multiple
   choice, true/false, short answer); essay and file questions block
   publishing.
2. Add **score bands**: each band starts at a score (%) and runs up to the
   next band. A band has a name, an optional message and up to 12 suggested
   courses (published courses of the academy only).
3. Publish the test and share its link, `/placement/<code>`, on the
   academy site, WhatsApp or Facebook. While a placement test is open, the
   course list also offers it ("Not sure where to start?").
4. The test page lists the latest 50 results. A visitor shows as "Visitor"
   until they sign up.

Opening and closing times work as for other exams. Time limits, attempt
limits, pass marks, held results and quiz lessons do not apply.

## For visitors

- No account is needed. Right answers and explanations are never sent to
  the browser; the server marks the answers.
- The result page shows the score, the band, its message and the suggested
  courses that are still published.
- The result is remembered in the browser session (up to 20 results). When
  the visitor signs up on the academy, those results are attached to their
  new account. A signed-in member who opens their result claims it too.
- Nobody else can open a result: only the same browser session or the
  member it belongs to.

## Technical notes

- `assessments.type = 'placement'`, `assessments.public_code` (10 lowercase
  letters and digits, unique per academy). A check constraint keeps placement
  tests off quiz lessons.
- `placement_bands`, `placement_band_courses`, `placement_results`, all with
  `tenant_id` and row-level security; foreign keys include the tenant.
- `PlacementService` builds the public question list, scores with the same
  `AnswerChecker` as exams, and picks the band.
- Submitting is limited to 10 per 10 minutes per visitor.
- Placement tests never appear in a course's exam list, and the exam routes
  return 404 for them. Once anyone has taken the test, its questions are
  locked and its type cannot change.
- Tests: `tests/Feature/Assessments/PlacementTestTest.php`.
