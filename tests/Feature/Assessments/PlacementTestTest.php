<?php

namespace Tests\Feature\Assessments;

use App\Models\User;
use App\Modules\Assessments\Models\Assessment;
use App\Modules\Assessments\Models\PlacementResult;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Tenancy\Models\Tenant;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesExams;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Placement tests: building one with score bands, visitors taking it from
 * the public link, suggested courses, results kept after sign-up, and
 * isolation between academies.
 */
class PlacementTestTest extends TestCase
{
    use CreatesCourses, CreatesExams, CreatesTenants, RefreshDatabase;

    public function test_a_teacher_builds_a_placement_test_with_bands(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $course = $this->course($a);
        $beginner = $this->course($a, ['title' => 'Beginner course']);
        $draft = $this->course($a, ['status' => 'draft', 'published_at' => null]);
        $source = $this->exam($a, $course, ['status' => 'draft']);
        $questionIds = $this->inTenant($a, fn () => $source->items()->pluck('question_id')->all());

        $this->actingAs($owner)->post($this->host($a, "/manage/courses/{$course->id}/assessments"), ['title' => 'حدد مستواك', 'type' => 'placement'])
            ->assertRedirect();
        $test = $this->inTenant($a, fn () => Assessment::query()->where('type', 'placement')->sole());
        $this->assertMatchesRegularExpression('/^[a-z0-9]{10}$/', (string) $test->public_code);
        $base = $this->host($a, "/manage/courses/{$course->id}/assessments/{$test->id}");

        $this->put("{$base}/questions", ['items' => array_map(fn ($id) => ['question_id' => $id], $questionIds)])->assertSessionHasNoErrors();
        $this->put($base, $this->settings(['status' => 'published']))->assertSessionHasNoErrors();

        // Only published courses of this academy can be suggested.
        $this->put("{$base}/bands", ['bands' => [
            ['min_percent' => 0, 'label' => 'مبتدئ', 'course_ids' => [$draft->id]],
        ]])->assertSessionHasErrors('bands.0.course_ids.0');
        $foreign = $this->course($this->academy('beta'));
        $this->put("{$base}/bands", ['bands' => [
            ['min_percent' => 0, 'label' => 'مبتدئ', 'course_ids' => [$foreign->id]],
        ]])->assertSessionHasErrors('bands.0.course_ids.0');

        $this->put("{$base}/bands", ['bands' => [
            ['min_percent' => 60, 'label' => 'متقدم', 'message' => 'ممتاز', 'course_ids' => [$course->id]],
            ['min_percent' => 0, 'label' => 'مبتدئ', 'course_ids' => [$beginner->id, $course->id]],
        ]])->assertSessionHasNoErrors();

        $this->get($base)->assertOk()->assertInertia(fn ($p) => $p
            ->component('manage/assessments/edit')
            ->where('placement.url', $this->host($a, "/placement/{$test->public_code}"))
            ->has('placement.bands', 2)
            ->where('placement.bands.0.label', 'مبتدئ')
            ->where('placement.bands.0.course_ids', [$beginner->id, $course->id])
            ->where('assessment.lesson_id', null));
    }

    public function test_a_placement_test_cannot_hold_hand_graded_questions(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $test = $this->exam($a, $course, ['type' => 'placement', 'status' => 'draft'], ['essay']);

        $this->actingAs($this->ownerOf($a))
            ->put($this->host($a, "/manage/courses/{$course->id}/assessments/{$test->id}"), $this->settings(['status' => 'published']))
            ->assertSessionHasErrors('status');
    }

    public function test_a_visitor_takes_the_test_and_gets_suggested_courses(): void
    {
        [$a, $course, $test, $advanced] = $this->placementTest();

        $page = $this->get($this->host($a, "/placement/{$test->public_code}"));
        $page->assertOk()->assertInertia(fn ($p) => $p->component('site/placement')->has('questions', 4));
        // The right answers never reach the visitor.
        $this->assertStringNotContainsString('is_correct', $page->getContent());
        $this->assertStringNotContainsString('accepted_answers', $page->getContent());

        $this->post($this->host($a, "/placement/{$test->public_code}"), ['answers' => $this->placementAnswers($a, $test)])->assertRedirect();
        $result = $this->inTenant($a, fn () => PlacementResult::query()->sole());
        $this->assertSame(100, $result->percent);
        $this->assertNull($result->membership_id);

        $this->get($this->host($a, "/placement/results/{$result->id}"))
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->component('site/placement-result')
                ->where('result.percent', 100)
                ->where('band.label', 'متقدم')
                ->has('courses', 1)
                ->where('courses.0.slug', $advanced->slug));
    }

    public function test_a_low_score_gets_the_lower_band(): void
    {
        [$a, , $test] = $this->placementTest();

        $this->post($this->host($a, "/placement/{$test->public_code}"), ['answers' => []])->assertRedirect();
        $result = $this->inTenant($a, fn () => PlacementResult::query()->sole());

        $this->assertSame(0, $result->percent);
        $this->get($this->host($a, "/placement/results/{$result->id}"))
            ->assertInertia(fn ($p) => $p->where('band.label', 'مبتدئ')->has('courses', 0));
    }

    public function test_a_visitors_result_becomes_theirs_when_they_sign_up(): void
    {
        [$a, $course, $test] = $this->placementTest();

        $this->post($this->host($a, "/placement/{$test->public_code}"), ['answers' => $this->placementAnswers($a, $test)]);
        $result = $this->inTenant($a, fn () => PlacementResult::query()->sole());

        $this->post($this->host($a, '/register'), [
            'name' => 'Mona',
            'email' => 'mona@example.com',
            'password' => 'a-Strong-password-123',
            'password_confirmation' => 'a-Strong-password-123',
        ])->assertRedirect();

        $user = User::query()->where('email', 'mona@example.com')->sole();
        $membership = $this->inTenant($a, fn () => Membership::query()->where('user_id', $user->id)->sole());
        $this->assertSame($membership->id, $this->inTenant($a, fn () => $result->fresh()?->membership_id));

        // Staff see who took it.
        $this->actingAs($this->ownerOf($a))
            ->get($this->host($a, "/manage/courses/{$course->id}/assessments/{$test->id}"))
            ->assertInertia(fn ($p) => $p->where('placement.results_count', 1)->where('placement.results.0.name', 'Mona'));
    }

    public function test_someone_else_cannot_open_a_result(): void
    {
        [$a, , $test] = $this->placementTest();
        $this->post($this->host($a, "/placement/{$test->public_code}"), ['answers' => []]);
        $result = $this->inTenant($a, fn () => PlacementResult::query()->sole());

        $this->flushSession();
        $this->get($this->host($a, "/placement/results/{$result->id}"))->assertNotFound();

        $stranger = $this->member($a, 'student');
        $this->actingAs($stranger)->get($this->host($a, "/placement/results/{$result->id}"))->assertNotFound();
    }

    public function test_drafts_other_academies_and_the_exam_list_do_not_show_it(): void
    {
        [$a, $course, $test] = $this->placementTest();
        $b = $this->academy('beta');

        // Another academy's host does not know the code.
        $this->get($this->host($b, "/placement/{$test->public_code}"))->assertNotFound();

        // Enrolled students do not see it among the course's exams.
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $this->actingAs($student)->get($this->host($a, "/learn/{$course->slug}/exams"))
            ->assertOk()->assertInertia(fn ($p) => $p->has('assessments', 0));
        $this->get($this->host($a, "/learn/{$course->slug}/exams/{$test->id}"))->assertNotFound();

        // The catalogue offers it while it is open.
        $this->get($this->host($a, '/courses'))->assertInertia(fn ($p) => $p->where('placement.url', $this->host($a, "/placement/{$test->public_code}")));

        $this->inTenant($a, fn () => $test->update(['status' => 'draft']));
        $this->get($this->host($a, "/placement/{$test->public_code}"))->assertNotFound();
        $this->get($this->host($a, '/courses'))->assertInertia(fn ($p) => $p->where('placement', null));
    }

    /**
     * A published placement test with two bands: 0+ suggests a draft course
     * (hidden), 60+ suggests $advanced.
     *
     * @return array{0: Tenant, 1: Course, 2: Assessment, 3: Course}
     */
    private function placementTest(): array
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $advanced = $this->course($a, ['title' => 'Advanced']);
        $hidden = $this->course($a, ['title' => 'Hidden']);
        $test = $this->exam($a, $course, ['type' => 'placement']);
        $test = $this->inTenant($a, function () use ($test) {
            $test->forceFill(['public_code' => 'abcde12345'])->save();

            return $test;
        });

        $this->actingAs($this->ownerOf($a))->put($this->host($a, "/manage/courses/{$course->id}/assessments/{$test->id}/bands"), ['bands' => [
            ['min_percent' => 0, 'label' => 'مبتدئ', 'course_ids' => [$hidden->id]],
            ['min_percent' => 60, 'label' => 'متقدم', 'course_ids' => [$advanced->id]],
        ]])->assertSessionHasNoErrors();
        $this->inTenant($a, fn () => Course::query()->whereKey($hidden->id)->update(['status' => 'draft']));
        auth()->logout();

        return [$a, $course, $test, $advanced];
    }

    /** @return array<string, mixed> */
    private function placementAnswers(Tenant $tenant, Assessment $test): array
    {
        return collect($this->rightAnswers($tenant, $test))
            ->map(fn (array $a) => $a['option_ids'] ?? $a['text'])
            ->all();
    }

    /** @return array<string, mixed> */
    private function settings(array $overrides = []): array
    {
        return [
            'title' => 'حدد مستواك',
            'type' => 'placement',
            'status' => 'draft',
            'attempts_allowed' => 1,
            'shuffle_questions' => false,
            'shuffle_options' => false,
            'results_release' => 'immediate',
            'show_answers' => false,
            ...$overrides,
        ];
    }
}
