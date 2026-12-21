# Students at risk

Phase 3, step 1. A list of students who may be dropping out, with the reasons, and a weekly summary. It uses rules
over the academy's own data. No AI is involved and nothing leaves M3een.

## Who is listed

Only active enrollments that started at least the academy's **inactive days** ago (default 7) are checked, so a
student who just joined is never listed. A student is listed when one of their courses has one of these reasons:

| Reason       | Rule                                                                                      |
| ------------ | ----------------------------------------------------------------------------------------- |
| Inactive     | No lesson activity for the inactive days, counted from the last activity or the start.    |
| Behind       | Progress 25 points or more below the course average, in a course with 3+ active students. |
| Failed exams | An exam or quiz of the course failed in the last 30 days and not passed since.            |
| Absences     | 2 or more absences in the course's classes in the last 30 days.                           |

Placement tests are not counted. Risk is **high** with two or more reasons, or when inactive for twice the limit;
otherwise **medium**. High-risk students come first, then the lowest engagement.

## Engagement score

Each student gets a score from 0 to 100 per course, averaged over their courses:

- 40 points for recent activity: full when active today, none after 14 days idle;
- 30 points for progress against the course average: full when level or ahead, or when the course has fewer than
  3 active students;
- 30 points for exam scores in the last 30 days; with no exam in that time, 21 points (70%).

## Who sees it

**Manage → Students at risk** (`/manage/at-risk`).

- Staff with `students.view` or `students.manage` everywhere (the owner, academy admins) see the whole academy.
- Teachers and assistants see the students of the courses their grants cover (own or assigned).
- Students and parents cannot open it.

## Settings

People with `settings.manage` set the inactive days (3 to 60) and whether parents are told. Changes are written to
the audit log (`insights.at_risk_settings_changed`).

## Weekly summary

`m3een:at-risk-digest` runs every Sunday at 08:00 (server time):

- the owner gets "Students at risk this week: N" with a link to the list;
- each teacher of a course with students at risk gets the number of their own students;
- when parent alerts are on, each verified parent of a listed student gets "Your child may be falling behind",
  linked to the child's page. Off by default.

Notification types: `weekly_at_risk`, `child_at_risk`. People can turn the e-mails off in their notification
settings like any other kind.

## Code

- `academy_settings.at_risk_inactive_days`, `academy_settings.at_risk_parent_alerts`.
- `m3een_tenants_with_active_enrollments()`: academy ids only, for the scheduled command.
- `App\Modules\Insights\Services\AtRiskStudents` (rules and score), `InsightScope` (which courses a member covers).
- `App\Modules\Insights\Http\Controllers\AtRiskController`, page `resources/js/pages/manage/at-risk.tsx`.
- `App\Modules\Insights\Console\SendAtRiskDigest`.
- Tests: `tests/Feature/Insights/AtRiskStudentsTest.php`.
