<?php

namespace Tests\Feature\Courses;

use App\Modules\Learning\Models\Enrollment;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Courses and enrollments over /api/v1.
 */
class CourseApiTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_the_owner_lists_courses_and_enrolls_a_member_over_the_api(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, ['price_minor' => 10000]);
        $student = $this->member($a, 'student');
        $token = $this->apiToken($a, $this->ownerOf($a));

        $this->withToken($token)->getJson($this->host($a, '/api/v1/courses'))
            ->assertOk()
            ->assertJsonPath('data.0.id', $course->id)
            ->assertJsonPath('data.0.price_minor', 10000);

        $this->withToken($token)->postJson($this->host($a, "/api/v1/courses/{$course->id}/enrollments"), ['email' => $student->email])
            ->assertCreated()
            ->assertJsonPath('data.source', 'manual')
            ->assertJsonPath('data.status', 'active');

        $this->withToken($token)->getJson($this->host($a, "/api/v1/courses/{$course->id}/enrollments"))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->assertSame(1, $this->inTenant($a, fn () => Enrollment::query()->count()));
    }

    public function test_a_student_token_cannot_read_courses_or_enroll(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $student = $this->member($a, 'student');
        $token = $this->apiToken($a, $student);

        $this->withToken($token)->getJson($this->host($a, '/api/v1/courses'))->assertForbidden();
        $this->withToken($token)->postJson($this->host($a, "/api/v1/courses/{$course->id}/enrollments"), ['email' => $student->email])->assertForbidden();
    }
}
