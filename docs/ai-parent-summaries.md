# Weekly AI summary for parents

Phase 3, step 8. Each Thursday at 18:00 (scheduler time), academies that turned this on get a short AI note per
student, saved on the parent's page for that child. Linked parents are told by in-app notification and e-mail.
The note is not sent by SMS or WhatsApp.

## Turning it on

AI page (`/manage/ai`, `settings.manage`): **Send parents a weekly AI summary of their child's learning**. It is off by
default. It also needs AI on, AI in the plan and credits left. When credits run out partway through, the run stops for
that academy, and the remaining students get no note that week.

Who gets a note: students with an active membership, at least one verified parent (`guardian_links.verified_at`) and
at least one active course.

## What is sent

The facts from the last 7 days, as JSON, from the academy's own records:

- each active course: title, progress percent, lessons completed this week, and days since the last activity;
- exam results this week, released results only (exam title, percent, passed or not);
- live class attendance this week, counted by status;
- up to 3 weak topics (released results only; see [weak topics](weak-topics.md));
- the language, taken from the academy's default language (`ar` or `en`).

The child's and parent's names are never sent; the note says "your child". The child's name is added only in the
notification title, which the platform writes itself. The facts are not stored; the note is stored in
`weekly_summaries`, one per student per week (week starting Monday). A rerun in the same week skips students who
already have a note, so it costs nothing.

## Model and cost

The fast model (Haiku 5.5), low effort, 3 to 5 sentences. Estimate per student: 500 input and 200 output tokens =
500 × 0.10 / 1M + 200 × 0.50 / 1M = US$0.00015, about 0.015 credits. So 200 students cost about 3 credits a week
(200 × 0.015 = 3).

## Code

- Migration `2026_12_21_140000_create_weekly_summaries` (`academy_settings.ai_parent_summaries`, `weekly_summaries`).
- `App\Modules\Ai\Features\ParentWeeklySummary` (facts, prompt), `App\Modules\Ai\Console\SendParentSummaries`
  (`m3een:parent-summaries`, `routes/console.php`), model `WeeklySummary`.
- Notification type `child_weekly_summary`; latest note on `children/show.tsx` (`weeklySummary` prop).
- Tests: `tests/Feature/Ai/ParentWeeklySummaryTest.php`.
