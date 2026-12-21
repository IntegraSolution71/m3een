<?php

namespace App\Modules\Ai\Features;

use App\Modules\Ai\Data\AiPrompt;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Insights\Services\TopicMastery;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The weekly summary for parents (Phase 3, step 8). The week's facts come
 * from the academy's own records (courses, lessons completed, released exam
 * results, attendance, weak topics); the fast model turns them into a short
 * note. The child's name, the parent's name and contact details are never
 * sent: the note says "your child".
 */
class ParentWeeklySummary
{
    private const string SYSTEM = <<<'TXT'
        You write a short weekly note to a parent about their child's learning at an online academy, on a platform used mostly in Egypt and the Arab world.

        Rules:
        - Use only the facts given as JSON. Never guess or add anything that is not in them. If there was no activity this week, say so kindly and suggest one small step.
        - Call the student "your child" ("ابنك/ابنتك" in Arabic). Never invent a name.
        - Write in the language given by "language": "ar" = clear, warm Modern Standard Arabic; "en" = English.
        - 3 to 5 short sentences in one paragraph, plain text: what went well, what needs attention, and one practical tip for the parent at home.
        - Be encouraging and calm. Do not compare the child with other students, and do not use alarming words.
        - Percentages are of the course or of the exam marks.
        TXT;

    public function __construct(
        private readonly AiGateway $ai,
        private readonly TopicMastery $topics,
    ) {}

    /** The Monday that starts the week the summary covers. */
    public static function weekStart(CarbonImmutable $now): CarbonImmutable
    {
        return $now->subDays(6)->startOfWeek(CarbonImmutable::MONDAY);
    }

    /**
     * The last 7 days for one student, or null when they have no active course.
     *
     * @return array<string, mixed>|null
     */
    public function facts(string $studentId, CarbonImmutable $now): ?array
    {
        $since = $now->subDays(7);

        $courses = DB::table('enrollments as e')
            ->join('courses as c', 'c.id', '=', 'e.course_id')
            ->whereNull('c.deleted_at')
            ->where('e.student_membership_id', $studentId)
            ->where('e.status', 'active')
            ->where(fn ($q) => $q->whereNull('e.expires_at')->orWhere('e.expires_at', '>', $now))
            ->orderBy('c.title')
            ->get(['e.id', 'c.title', 'e.progress_percent', 'e.last_activity_at']);
        if ($courses->isEmpty()) {
            return null;
        }

        $completed = DB::table('lesson_progress')
            ->whereIn('enrollment_id', $courses->pluck('id'))
            ->where('status', 'completed')
            ->where('completed_at', '>=', $since)
            ->selectRaw('enrollment_id, count(*) AS n')
            ->groupBy('enrollment_id')
            ->pluck('n', 'enrollment_id');

        $exams = DB::table('attempts as a')
            ->join('assessments as s', 's.id', '=', 'a.assessment_id')
            ->whereNull('s.deleted_at')
            ->where('s.type', '<>', 'placement')
            ->where('a.student_membership_id', $studentId)
            ->whereNotNull('a.score')
            ->where('a.max_score', '>', 0)
            ->where('a.submitted_at', '>=', $since)
            ->where(fn ($q) => $q->where('s.results_release', 'immediate')->orWhereNotNull('s.results_published_at'))
            ->orderBy('a.submitted_at')
            ->get(['s.title', 'a.score', 'a.max_score', 'a.passed'])
            ->map(fn ($r) => [
                'exam' => (string) $r->title,
                'percent' => (int) round(100 * (float) $r->score / (float) $r->max_score),
                'passed' => $r->passed === null ? null : (bool) $r->passed,
            ])->all();

        $attendance = DB::table('attendance_records as r')
            ->join('class_sessions as cs', 'cs.id', '=', 'r.class_session_id')
            ->where('r.student_membership_id', $studentId)
            ->where('cs.starts_at', '>=', $since)
            ->where('cs.starts_at', '<=', $now)
            ->selectRaw('r.status, count(*) AS n')
            ->groupBy('r.status')
            ->pluck('n', 'status')
            ->map(fn ($n) => (int) $n)
            ->all();

        return [
            'courses' => $courses->map(fn ($c) => [
                'course' => (string) $c->title,
                'progress_percent' => (int) $c->progress_percent,
                'lessons_completed_this_week' => (int) ($completed[$c->id] ?? 0),
                'days_since_last_activity' => $c->last_activity_at === null ? null : (int) CarbonImmutable::parse($c->last_activity_at)->diffInDays($now),
            ])->values()->all(),
            'exam_results_this_week' => $exams,
            'live_class_attendance_this_week' => $attendance,
            'weak_topics' => array_map(fn (array $w) => ['course' => $w['course'], 'topic' => $w['topic'], 'percent' => $w['percent']],
                array_slice($this->topics->weakFor($studentId, releasedOnly: true), 0, 3)),
        ];
    }

    /**
     * @param  array<string, mixed>  $facts
     *
     * @throws AiUnavailable
     * @throws AiFailed
     */
    public function write(array $facts, string $language): string
    {
        $reply = $this->ai->run('parent_summary', new AiPrompt(
            system: self::SYSTEM,
            messages: [['role' => 'user', 'content' => (string) json_encode(['language' => $language === 'en' ? 'en' : 'ar', ...$facts], JSON_UNESCAPED_UNICODE)]],
            tier: 'fast',
            maxTokens: 600,
            effort: 'low',
        ));

        if ($reply->refused || trim($reply->text) === '') {
            throw new AiFailed($reply->refused ? 'refused' : 'invalid_reply');
        }

        return mb_substr(trim($reply->text), 0, 2_000);
    }
}
