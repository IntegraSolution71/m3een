<?php

namespace Tests\Feature\Isolation;

use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\AssessmentQuestion;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Assessments\Models\AttemptAnswer;
use App\Modules\Assessments\Models\Question;
use App\Modules\Assessments\Models\QuestionBank;
use App\Modules\Assessments\Models\QuestionOption;
use App\Modules\Courses\Models\Course;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesExams;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Tenant isolation for every phase 4 part 3 table: banks, questions,
 * options, exams, exam questions, attempts and answers. Row-level security
 * hides other academies' rows, composite keys refuse cross-academy (and
 * cross-course) references, and every address answers 404 for another
 * academy's ids.
 */
class AssessmentIsolationTest extends TestCase
{
    use CreatesCourses, CreatesExams, CreatesTenants, RefreshDatabase;

    private const array TABLES = [
        'question_banks', 'questions', 'question_options', 'assessments',
        'assessment_questions', 'attempts', 'attempt_answers',
    ];

    private Tenant $a;

    private Tenant $b;

    private Course $courseA;

    /** @var array<string, string> ids of academy B's records */
    private array $bIds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->academy('alpha');
        $this->b = $this->academy('bravo');
        $this->courseA = $this->course($this->a, [], 1);
        $this->bIds = $this->seedB();
    }

    public function test_the_new_tables_are_tenant_tables_with_forced_row_level_security(): void
    {
        foreach (self::TABLES as $table) {
            $row = DB::selectOne(<<<'SQL'
                SELECT c.relrowsecurity AS rls, c.relforcerowsecurity AS forced,
                       EXISTS (SELECT 1 FROM pg_policy p WHERE p.polrelid = c.oid AND p.polname = 'tenant_isolation') AS policy
                FROM pg_class c WHERE c.relname = ?
            SQL, [$table]);

            $this->assertNotNull($row, "{$table} is missing.");
            $this->assertTrue($row->rls && $row->forced && $row->policy, "{$table} is not protected by row-level security.");
        }
    }

    public function test_row_level_security_hides_every_row_of_another_academy(): void
    {
        foreach (self::TABLES as $table) {
            $inB = $this->inTenant($this->b, fn () => DB::table($table)->count());
            $seenFromA = $this->inTenant($this->a, fn () => DB::table($table)->where('tenant_id', $this->b->id)->count());

            $this->assertGreaterThan(0, $inB, "The setup created no {$table} row in B.");
            $this->assertSame(0, $seenFromA, "{$table}: academy A can read B's rows.");
        }
    }

    public function test_composite_keys_refuse_every_cross_academy_and_cross_course_reference(): void
    {
        $b = $this->bIds;
        $course = $this->courseA;
        $aStudent = $this->membershipOf($this->a, $this->member($this->a, 'student'))->id;
        $aExam = $this->exam($this->a, $course);
        [$aBank, $aQuestion, $aAttempt, $otherCourseQuestion] = $this->inTenant($this->a, function () use ($course, $aExam, $aStudent) {
            $question = Question::query()->whereIn('id', $aExam->items()->select('question_id'))->firstOrFail();
            $attempt = Attempt::query()->create(['assessment_id' => $aExam->id, 'student_membership_id' => $aStudent, 'number' => 9, 'started_at' => now(), 'layout' => []]);
            $other = $this->course($this->a, [], 0);
            $otherBank = QuestionBank::query()->create(['course_id' => $other->id, 'title' => 'other']);

            return [
                QuestionBank::query()->create(['course_id' => $course->id, 'title' => 'A']),
                $question,
                $attempt,
                Question::query()->create(['course_id' => $other->id, 'bank_id' => $otherBank->id, 'type' => 'essay', 'body' => 'x']),
            ];
        });

        $attempts = [
            'bank of B course' => fn () => QuestionBank::query()->create(['course_id' => $b['course'], 'title' => 'x']),
            'question in B bank' => fn () => Question::query()->create(['course_id' => $course->id, 'bank_id' => $b['bank'], 'type' => 'essay', 'body' => 'x']),
            'question of B course' => fn () => Question::query()->create(['course_id' => $b['course'], 'bank_id' => $aBank->id, 'type' => 'essay', 'body' => 'x']),
            'option of B question' => fn () => QuestionOption::query()->create(['question_id' => $b['question'], 'text' => 'x']),
            'exam of B course' => fn () => Assessment::query()->create(['course_id' => $b['course'], 'title' => 'x']),
            'exam on B lesson' => fn () => Assessment::query()->create(['course_id' => $course->id, 'title' => 'x', 'lesson_id' => $b['lesson']]),
            'B question in A exam' => fn () => AssessmentQuestion::query()->create(['course_id' => $course->id, 'assessment_id' => $aExam->id, 'question_id' => $b['question']]),
            'A question in B exam' => fn () => AssessmentQuestion::query()->create(['course_id' => $course->id, 'assessment_id' => $b['assessment'], 'question_id' => $aQuestion->id]),
            'another course\'s question in the exam' => fn () => AssessmentQuestion::query()->create(['course_id' => $course->id, 'assessment_id' => $aExam->id, 'question_id' => $otherCourseQuestion->id]),
            'attempt at B exam' => fn () => Attempt::query()->create(['assessment_id' => $b['assessment'], 'student_membership_id' => $aStudent, 'number' => 1, 'started_at' => now(), 'layout' => []]),
            'attempt of B student' => fn () => Attempt::query()->create(['assessment_id' => $aExam->id, 'student_membership_id' => $b['member'], 'number' => 1, 'started_at' => now(), 'layout' => []]),
            'answer in B attempt' => fn () => AttemptAnswer::query()->create(['attempt_id' => $b['attempt'], 'question_id' => $aQuestion->id, 'points' => 1]),
            'answer to B question' => fn () => AttemptAnswer::query()->create(['attempt_id' => $aAttempt->id, 'question_id' => $b['question'], 'points' => 1]),
            'answer with B file' => fn () => AttemptAnswer::query()->create(['attempt_id' => $aAttempt->id, 'question_id' => $aQuestion->id, 'points' => 1, 'file_id' => $b['file']]),
        ];

        foreach ($attempts as $what => $write) {
            try {
                $this->inTenant($this->a, $write);
                $this->fail("Accepted a cross-academy reference: {$what}.");
            } catch (QueryException $e) {
                $this->assertSame('23503', $e->getCode(), "{$what}: ".$e->getMessage());
            }
        }
    }

    public function test_every_new_address_answers_404_for_another_academys_ids(): void
    {
        $owner = $this->ownerOf($this->a);
        $b = $this->bIds;
        $checked = 0;

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            $names = ['{bank}', '{question}', '{assessment}', '{attempt}', '{answer}'];
            if (! array_filter($names, fn ($n) => str_contains($uri, $n))) {
                continue;
            }

            // Under A's own course, and with B's course where the address names one.
            foreach (array_unique([$this->courseA->id, $b['course']]) as $courseId) {
                $path = strtr($uri, [
                    '{course}' => str_starts_with($uri, 'learn/') ? ($courseId === $b['course'] ? 'b-course' : $this->courseA->slug) : $courseId,
                    '{bank}' => $b['bank'],
                    '{question}' => $b['question'],
                    '{assessment}' => $b['assessment'],
                    '{attempt}' => $b['attempt'],
                    '{answer}' => $b['answer'],
                ]);

                foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                    $response = $this->actingAs($owner)->call($method, $this->host($this->a, '/'.$path), ['title' => 'x', 'type' => 'exam', 'items' => [], 'marks' => [], 'answers' => []]);
                    $this->assertSame(404, $response->status(), "{$method} /{$path} answered {$response->status()} for another academy's record.");
                    $checked++;
                }
            }
        }

        $this->assertGreaterThanOrEqual(40, $checked);
    }

    public function test_a_person_in_both_academies_sees_only_this_academys_results(): void
    {
        $person = $this->ownerOf($this->b);
        $this->member($this->a, 'student', $person);

        $this->actingAs($person)->get($this->host($this->a, "/attempts/{$this->bIds['attempt']}"))->assertNotFound();
        $this->get($this->host($this->a, '/learn/b-course/exams'))->assertNotFound();
    }

    /** @return array<string, string> */
    private function seedB(): array
    {
        $b = $this->b;
        $course = $this->course($b, ['slug' => 'b-course', 'title' => 'B-MARKER course'], 1);
        $student = $this->member($b, 'student');
        $this->enroll($b, $course, $student);
        $exam = $this->exam($b, $course, [], ['file']);

        return $this->inTenant($b, function () use ($b, $course, $student, $exam) {
            $member = $this->membershipOf($b, $student)->id;
            $question = Question::query()->whereIn('id', $exam->items()->select('question_id'))->where('type', 'single')->firstOrFail();
            $fileQuestion = Question::query()->whereIn('id', $exam->items()->select('question_id'))->where('type', 'file')->firstOrFail();
            $attempt = Attempt::query()->create(['assessment_id' => $exam->id, 'student_membership_id' => $member, 'number' => 1, 'started_at' => now(), 'layout' => [], 'status' => 'graded', 'score' => 1, 'max_score' => 1]);
            $file = StoredFile::query()->create(['disk' => 'local', 'storage_key' => "tenants/{$b->id}/answer_file/x.pdf", 'purpose' => 'answer_file', 'mime' => 'application/pdf', 'size_bytes' => 1]);
            AttemptAnswer::query()->create(['attempt_id' => $attempt->id, 'question_id' => $question->id, 'points' => 2, 'selected_option_ids' => []]);
            $answer = AttemptAnswer::query()->create(['attempt_id' => $attempt->id, 'question_id' => $fileQuestion->id, 'points' => 3, 'file_id' => $file->id]);
            $lesson = $course->lessons()->firstOrFail();

            return [
                'member' => $member,
                'course' => $course->id,
                'lesson' => $lesson->id,
                'bank' => $question->bank_id,
                'question' => $question->id,
                'assessment' => $exam->id,
                'attempt' => $attempt->id,
                'answer' => $answer->id,
                'file' => $file->id,
            ];
        });
    }
}
