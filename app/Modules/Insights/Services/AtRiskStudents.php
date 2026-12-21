<?php

namespace App\Modules\Insights\Services;

use App\Modules\Branding\Models\AcademySettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Students of the academy in scope who may be dropping out, with the
 * reasons, from rules over their own data (no AI):
 *
 * - inactive:     no lesson activity for the academy's inactive days
 *                 (default 7), counted from the last activity or the start;
 * - behind:       progress at least 25 points below the course average,
 *                 in a course with at least 3 active students;
 * - failed_exams: an exam or quiz of the course failed in the last 30 days
 *                 and not passed since;
 * - absences:     2 or more absences in the course's classes in 30 days.
 *
 * Only active enrollments that started at least the inactive days ago are
 * checked, so a student who just joined is never listed. Row-level security
 * applies underneath every query.
 *
 * Each listed student also gets an engagement score from 0 to 100 (see
 * engagement()), and a risk level: high with two or more reasons, or when
 * inactive for twice the limit; medium otherwise.
 */
class AtRiskStudents
{
    public const int BEHIND_POINTS = 25;

    public const int MIN_STUDENTS = 3;

    public const int WINDOW_DAYS = 30;

    public const int ABSENCES = 2;

    public const int DEFAULT_INACTIVE_DAYS = 7;

    public function inactiveDays(): int
    {
        return AcademySettings::query()->value('at_risk_inactive_days') ?? self::DEFAULT_INACTIVE_DAYS;
    }

    /**
     * @param  list<string>|null  $courseIds  null: every course of the academy
     * @return list<array{membership_id: string, name: string, risk: string, score: int, courses: list<array<string, mixed>>}>
     */
    public function list(?array $courseIds, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now();
        $idle = $this->inactiveDays();
        $since = $now->subDays(self::WINDOW_DAYS);
        $settled = $now->subDays($idle);

        if ($courseIds === []) {
            return [];
        }

        $averages = DB::table('enrollments')
            ->where('status', 'active')
            ->selectRaw('course_id, avg(progress_percent) AS avg_progress, count(*) AS students')
            ->groupBy('course_id');

        $failed = DB::table('attempts as a')
            ->join('assessments as s', 's.id', '=', 'a.assessment_id')
            ->where('s.type', '<>', 'placement')
            ->whereNull('s.deleted_at')
            ->where('a.passed', false)
            ->where('a.submitted_at', '>=', $since)
            ->whereNotExists(fn ($q) => $q->from('attempts as b')
                ->whereColumn('b.assessment_id', 'a.assessment_id')
                ->whereColumn('b.student_membership_id', 'a.student_membership_id')
                ->where('b.passed', true))
            ->selectRaw('s.course_id, a.student_membership_id, count(DISTINCT a.assessment_id) AS failed')
            ->groupBy('s.course_id', 'a.student_membership_id');

        $scores = DB::table('attempts as a')
            ->join('assessments as s', 's.id', '=', 'a.assessment_id')
            ->where('s.type', '<>', 'placement')
            ->whereNotNull('a.score')
            ->where('a.max_score', '>', 0)
            ->where('a.submitted_at', '>=', $since)
            ->selectRaw('s.course_id, a.student_membership_id, avg(a.score / a.max_score) AS ratio')
            ->groupBy('s.course_id', 'a.student_membership_id');

        $absences = DB::table('attendance_records as r')
            ->join('class_sessions as cs', 'cs.id', '=', 'r.class_session_id')
            ->join('class_groups as g', 'g.id', '=', 'cs.class_group_id')
            ->whereNotNull('g.course_id')
            ->where('r.status', 'absent')
            ->where('cs.starts_at', '>=', $since)
            ->where('cs.starts_at', '<=', $now)
            ->selectRaw('g.course_id, r.student_membership_id, count(*) AS absences')
            ->groupBy('g.course_id', 'r.student_membership_id');

        $rows = DB::table('enrollments as e')
            ->join('courses as c', 'c.id', '=', 'e.course_id')
            ->join('memberships as m', 'm.id', '=', 'e.student_membership_id')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->leftJoinSub($averages, 'av', 'av.course_id', '=', 'e.course_id')
            ->leftJoinSub($failed, 'f', fn ($j) => $j->on('f.course_id', '=', 'e.course_id')->on('f.student_membership_id', '=', 'e.student_membership_id'))
            ->leftJoinSub($scores, 'sc', fn ($j) => $j->on('sc.course_id', '=', 'e.course_id')->on('sc.student_membership_id', '=', 'e.student_membership_id'))
            ->leftJoinSub($absences, 'ab', fn ($j) => $j->on('ab.course_id', '=', 'e.course_id')->on('ab.student_membership_id', '=', 'e.student_membership_id'))
            ->whereNull('c.deleted_at')
            ->where('m.status', 'active')
            ->where('e.status', 'active')
            ->where('e.starts_at', '<=', $settled)
            ->where(fn ($q) => $q->whereNull('e.expires_at')->orWhere('e.expires_at', '>', $now))
            ->when($courseIds !== null, fn ($q) => $q->whereIn('e.course_id', $courseIds))
            ->select([
                'e.student_membership_id', 'u.name', 'e.course_id', 'c.title', 'e.progress_percent',
                'e.last_activity_at', 'e.starts_at', 'av.avg_progress', 'av.students', 'f.failed', 'sc.ratio', 'ab.absences',
            ])
            ->orderBy('u.name')
            ->get();

        $students = [];
        foreach ($rows as $row) {
            $last = CarbonImmutable::parse($row->last_activity_at ?? $row->starts_at);
            $daysIdle = max(0, (int) $last->diffInDays($now));
            $average = $row->avg_progress === null ? null : (float) $row->avg_progress;
            $comparable = (int) $row->students >= self::MIN_STUDENTS;

            $reasons = [];
            if ($daysIdle >= $idle) {
                $reasons[] = 'inactive';
            }
            if ($comparable && $average !== null && $row->progress_percent <= $average - self::BEHIND_POINTS) {
                $reasons[] = 'behind';
            }
            if ((int) $row->failed > 0) {
                $reasons[] = 'failed_exams';
            }
            if ((int) $row->absences >= self::ABSENCES) {
                $reasons[] = 'absences';
            }

            $id = (string) $row->student_membership_id;
            $students[$id] ??= ['membership_id' => $id, 'name' => (string) $row->name, 'scores' => [], 'courses' => [], 'reasons' => 0, 'longest_idle' => 0];
            $students[$id]['scores'][] = $this->engagement(
                $daysIdle,
                (int) $row->progress_percent,
                $comparable ? $average : null,
                $row->ratio === null ? null : (float) $row->ratio,
            );

            if ($reasons === []) {
                continue;
            }

            $students[$id]['reasons'] += count($reasons);
            $students[$id]['longest_idle'] = max($students[$id]['longest_idle'], in_array('inactive', $reasons, true) ? $daysIdle : 0);
            $students[$id]['courses'][] = [
                'course_id' => (string) $row->course_id,
                'course' => (string) $row->title,
                'progress' => (int) $row->progress_percent,
                'course_average' => $comparable && $average !== null ? (int) round($average) : null,
                'days_idle' => $daysIdle,
                'failed_exams' => (int) $row->failed,
                'absences' => (int) $row->absences,
                'reasons' => $reasons,
            ];
        }

        $list = [];
        foreach ($students as $s) {
            if ($s['courses'] === []) {
                continue;
            }
            $list[] = [
                'membership_id' => $s['membership_id'],
                'name' => $s['name'],
                'risk' => $s['reasons'] >= 2 || $s['longest_idle'] >= 2 * $idle ? 'high' : 'medium',
                'score' => (int) round(array_sum($s['scores']) / count($s['scores'])),
                'courses' => $s['courses'],
            ];
        }

        usort($list, fn ($a, $b) => [$a['risk'] === 'high' ? 0 : 1, $a['score'], $a['name']] <=> [$b['risk'] === 'high' ? 0 : 1, $b['score'], $b['name']]);

        return $list;
    }

    /**
     * Engagement in one course, 0 to 100:
     * - recency, 40 points: full when active today, none after 14 days;
     * - progress, 30 points: progress against the course average (full
     *   when level or ahead, or when the course has too few students to
     *   compare);
     * - exams, 30 points: the average score of the last 30 days; with no
     *   exam in that time, 21 points (70%).
     */
    public function engagement(int $daysIdle, int $progress, ?float $courseAverage, ?float $examRatio): int
    {
        $recency = 40 * max(0.0, 1 - $daysIdle / 14);
        $pace = $courseAverage === null || $courseAverage <= 0 ? 30.0 : 30 * min(1.0, $progress / $courseAverage);
        $exams = 30 * ($examRatio === null ? 0.7 : max(0.0, min(1.0, $examRatio)));

        return (int) round($recency + $pace + $exams);
    }
}
