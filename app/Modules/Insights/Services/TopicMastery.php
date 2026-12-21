<?php

namespace App\Modules\Insights\Services;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * How well students know each topic of a course, from their graded exam
 * answers (no AI). Staff give questions a topic in the question bank; the
 * mastery of a topic is the marks earned on its questions divided by the
 * marks available, over every graded attempt (placement tests left out).
 *
 * A topic is weak below 60% once it has at least 3 answers, so a single
 * slip is never called a weakness. Row-level security applies underneath
 * every query.
 */
class TopicMastery
{
    public const int WEAK_PERCENT = 60;

    public const int MIN_ANSWERS = 3;

    /**
     * The class view of one course: every topic, weakest first, and the
     * students with at least one weak topic.
     *
     * @return array{topics: list<array{topic: string, percent: int, answers: int, students: int, weak_students: int}>, students: list<array{membership_id: string, name: string, weak: list<array{topic: string, percent: int, answers: int}>}>}
     */
    public function course(string $courseId): array
    {
        $rows = $this->answers(false)
            ->join('memberships as m', 'm.id', '=', 'a.student_membership_id')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('q.course_id', $courseId)
            ->where('m.status', 'active')
            ->groupBy('q.topic', 'a.student_membership_id', 'u.name')
            ->selectRaw('q.topic, a.student_membership_id, u.name, sum(coalesce(aa.manual_score, aa.auto_score)) AS earned, sum(aa.points) AS available, count(*) AS answers')
            ->get();

        $topics = [];
        $students = [];
        foreach ($rows as $row) {
            $topic = (string) $row->topic;
            $topics[$topic] ??= ['topic' => $topic, 'earned' => 0.0, 'available' => 0.0, 'answers' => 0, 'students' => 0, 'weak_students' => 0];
            $topics[$topic]['earned'] += (float) $row->earned;
            $topics[$topic]['available'] += (float) $row->available;
            $topics[$topic]['answers'] += (int) $row->answers;
            $topics[$topic]['students']++;

            $percent = self::percent((float) $row->earned, (float) $row->available);
            if (self::isWeak($percent, (int) $row->answers)) {
                $topics[$topic]['weak_students']++;
                $id = (string) $row->student_membership_id;
                $students[$id] ??= ['membership_id' => $id, 'name' => (string) $row->name, 'weak' => []];
                $students[$id]['weak'][] = ['topic' => $topic, 'percent' => $percent, 'answers' => (int) $row->answers];
            }
        }

        $topicList = array_values(array_map(fn (array $t): array => [
            'topic' => $t['topic'],
            'percent' => self::percent($t['earned'], $t['available']),
            'answers' => $t['answers'],
            'students' => $t['students'],
            'weak_students' => $t['weak_students'],
        ], $topics));
        usort($topicList, fn ($a, $b) => [$a['percent'], $a['topic']] <=> [$b['percent'], $b['topic']]);

        $studentList = array_values($students);
        foreach ($studentList as &$student) {
            usort($student['weak'], fn ($a, $b) => [$a['percent'], $a['topic']] <=> [$b['percent'], $b['topic']]);
        }
        unset($student);
        usort($studentList, fn ($a, $b) => [-count($a['weak']), $a['name']] <=> [-count($b['weak']), $b['name']]);

        return ['topics' => $topicList, 'students' => $studentList];
    }

    /**
     * One student's weak topics in every course, weakest first. Parents and
     * students only count results that were released to them.
     *
     * @return list<array{course_id: string, course: string, topic: string, percent: int, answers: int}>
     */
    public function weakFor(string $membershipId, bool $releasedOnly): array
    {
        $rows = $this->answers($releasedOnly)
            ->join('courses as c', 'c.id', '=', 'q.course_id')
            ->whereNull('c.deleted_at')
            ->where('a.student_membership_id', $membershipId)
            ->groupBy('q.course_id', 'c.title', 'q.topic')
            ->selectRaw('q.course_id, c.title, q.topic, sum(coalesce(aa.manual_score, aa.auto_score)) AS earned, sum(aa.points) AS available, count(*) AS answers')
            ->get();

        $weak = [];
        foreach ($rows as $row) {
            $percent = self::percent((float) $row->earned, (float) $row->available);
            if (self::isWeak($percent, (int) $row->answers)) {
                $weak[] = [
                    'course_id' => (string) $row->course_id,
                    'course' => (string) $row->title,
                    'topic' => (string) $row->topic,
                    'percent' => $percent,
                    'answers' => (int) $row->answers,
                ];
            }
        }
        usort($weak, fn ($a, $b) => [$a['percent'], $a['course'], $a['topic']] <=> [$b['percent'], $b['course'], $b['topic']]);

        return $weak;
    }

    public static function isWeak(int $percent, int $answers): bool
    {
        return $answers >= self::MIN_ANSWERS && $percent < self::WEAK_PERCENT;
    }

    private static function percent(float $earned, float $available): int
    {
        return $available > 0 ? (int) round(100 * $earned / $available) : 0;
    }

    /** Scored answers to topic questions in graded, non-placement attempts. */
    private function answers(bool $releasedOnly): Builder
    {
        return DB::table('attempt_answers as aa')
            ->join('attempts as a', 'a.id', '=', 'aa.attempt_id')
            ->join('assessments as s', 's.id', '=', 'a.assessment_id')
            ->join('questions as q', 'q.id', '=', 'aa.question_id')
            ->whereNotNull('q.topic')
            ->where('a.status', 'graded')
            ->where('s.type', '<>', 'placement')
            ->whereNull('s.deleted_at')
            ->where(fn ($q) => $q->whereNotNull('aa.manual_score')->orWhereNotNull('aa.auto_score'))
            ->when($releasedOnly, fn ($q) => $q->where(fn ($r) => $r->where('s.results_release', 'immediate')->orWhereNotNull('s.results_published_at')));
    }
}
