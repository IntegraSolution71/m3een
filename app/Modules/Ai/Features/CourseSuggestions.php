<?php

namespace App\Modules\Ai\Features;

use App\Modules\Ai\Data\AiPrompt;
use App\Modules\Ai\Exceptions\AiFailed;
use App\Modules\Ai\Exceptions\AiUnavailable;
use App\Modules\Ai\Services\AiGateway;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Insights\Services\TopicMastery;
use App\Modules\People\Models\StudentProfile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Next-course suggestions (Phase 3, step 9): up to three of the academy's
 * own listed courses the student is not enrolled in, chosen by the fast
 * model from the student's courses, grade and weak topics, each with a
 * one-line reason. Kept for 7 days per student, so a student costs at most
 * one call a week. Only course ids from the candidate list are accepted.
 */
class CourseSuggestions
{
    public const int MAX_CANDIDATES = 40;

    public const int KEEP_DAYS = 7;

    private const string SYSTEM = <<<'TXT'
        You suggest the next courses for one student of an online academy, on a platform used mostly in Egypt and the Arab world.

        Rules:
        - Choose 0 to 3 courses, only from "candidates", by their "id". Never invent a course.
        - Prefer courses that follow on from what the student studied or finished, match their grade, or help with their weak topics. Choose none if nothing fits.
        - For each, write one short reason (at most 20 words) addressed to the student, in the language given by "language" ("ar" = Modern Standard Arabic, "en" = English).
        - Do not mention prices.
        TXT;

    public function __construct(
        private readonly AiGateway $ai,
        private readonly TopicMastery $topics,
    ) {}

    /**
     * The kept suggestions, or fresh ones.
     *
     * @return list<array{course_id: string, reason: string}>
     *
     * @throws AiUnavailable
     * @throws AiFailed
     */
    public function for(Membership $student, string $language): array
    {
        $key = sprintf('ai-course-suggestions:%s:%s:%s', $student->tenant_id, $student->id, $language);
        $kept = Cache::get($key);
        if (is_array($kept)) {
            /** @var list<array{course_id: string, reason: string}> $kept */
            return $kept;
        }

        $suggestions = $this->fresh($student, $language);
        Cache::put($key, $suggestions, now()->addDays(self::KEEP_DAYS));

        return $suggestions;
    }

    /**
     * @return list<array{course_id: string, reason: string}>
     *
     * @throws AiUnavailable
     * @throws AiFailed
     */
    private function fresh(Membership $student, string $language): array
    {
        $mine = DB::table('enrollments as e')
            ->join('courses as c', 'c.id', '=', 'e.course_id')
            ->where('e.student_membership_id', $student->id)
            ->get(['c.id', 'c.title', 'e.status', 'e.progress_percent']);

        $grade = StudentProfile::query()->where('membership_id', $student->id)->value('grade');
        $candidates = Course::query()
            ->listed()
            ->whereNotIn('id', $mine->pluck('id'))
            ->orderByRaw('CASE WHEN grade = ? THEN 0 WHEN grade IS NULL THEN 1 ELSE 2 END', [$grade])
            ->orderByDesc('published_at')
            ->limit(self::MAX_CANDIDATES)
            ->get(['id', 'title', 'subtitle', 'level', 'grade', 'language']);
        if ($candidates->isEmpty()) {
            return [];
        }

        $facts = [
            'language' => $language === 'en' ? 'en' : 'ar',
            'student_grade' => $grade,
            'my_courses' => $mine->map(fn ($c) => ['title' => (string) $c->title, 'status' => (string) $c->status, 'progress_percent' => (int) $c->progress_percent])->values()->all(),
            'weak_topics' => array_map(fn (array $w) => ['course' => $w['course'], 'topic' => $w['topic']], array_slice($this->topics->weakFor($student->id, releasedOnly: true), 0, 5)),
            'candidates' => $candidates->map(fn (Course $c) => [
                'id' => $c->id, 'title' => $c->title, 'subtitle' => $c->subtitle, 'level' => $c->level, 'grade' => $c->grade, 'language' => $c->language,
            ])->values()->all(),
        ];

        $reply = $this->ai->run('course_suggestions', new AiPrompt(
            system: self::SYSTEM,
            messages: [['role' => 'user', 'content' => (string) json_encode($facts, JSON_UNESCAPED_UNICODE)]],
            tier: 'fast',
            maxTokens: 800,
            effort: 'low',
            schema: [
                'type' => 'object',
                'additionalProperties' => false,
                'required' => ['suggestions'],
                'properties' => ['suggestions' => ['type' => 'array', 'items' => [
                    'type' => 'object',
                    'additionalProperties' => false,
                    'required' => ['id', 'reason'],
                    'properties' => ['id' => ['type' => 'string'], 'reason' => ['type' => 'string']],
                ]]],
            ],
        ), $student);

        if ($reply->refused) {
            throw new AiFailed('refused');
        }
        $data = json_decode($reply->text, true);
        $allowed = $candidates->pluck('id')->flip();
        $out = [];
        foreach (is_array($data) && is_array($data['suggestions'] ?? null) ? $data['suggestions'] : [] as $s) {
            $id = is_array($s) ? ($s['id'] ?? null) : null;
            if (! is_string($id) || ! $allowed->has($id) || isset($out[$id])) {
                continue;
            }
            $out[$id] = ['course_id' => $id, 'reason' => mb_substr(trim((string) ($s['reason'] ?? '')), 0, 200)];
            if (count($out) === 3) {
                break;
            }
        }

        return array_values($out);
    }
}
