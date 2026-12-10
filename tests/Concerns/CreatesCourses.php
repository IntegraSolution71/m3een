<?php

namespace Tests\Concerns;

use App\Models\User;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Identity\Models\Membership;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Learning\Services\EnrollmentService;
use App\Modules\Tenancy\Models\Tenant;

/**
 * Builds courses inside an academy's scope. Needs CreatesTenants.
 */
trait CreatesCourses
{
    /**
     * A published course with one section and $lessons published text
     * lessons ("Lesson 1", "Lesson 2", ...).
     *
     * @param  array<string, mixed>  $attributes
     */
    protected function course(Tenant $tenant, array $attributes = [], int $lessons = 3, ?User $owner = null): Course
    {
        return $this->inTenant($tenant, function () use ($tenant, $attributes, $lessons, $owner) {
            $ownerMembership = Membership::query()->where('user_id', ($owner ?? $this->ownerOf($tenant))->id)->firstOrFail();

            $course = Course::query()->create([
                'title' => 'Course '.uniqid(),
                'slug' => 'course-'.uniqid(),
                'status' => 'published',
                'visibility' => 'public',
                'published_at' => now(),
                'owner_membership_id' => $ownerMembership->id,
                ...$attributes,
            ]);

            CourseInstructor::query()->create(['course_id' => $course->id, 'membership_id' => $ownerMembership->id, 'role' => 'lead']);
            $section = $course->sections()->create(['title' => 'Section 1', 'position' => 1]);

            for ($i = 1; $i <= $lessons; $i++) {
                Lesson::query()->create([
                    'course_id' => $course->id,
                    'section_id' => $section->id,
                    'title' => "Lesson {$i}",
                    'type' => 'text',
                    'body' => "Body of lesson {$i}",
                    'position' => $i,
                    'status' => 'published',
                ]);
            }

            return $course;
        });
    }

    /** @return list<Lesson> */
    protected function lessonsOf(Tenant $tenant, Course $course): array
    {
        return $this->inTenant($tenant, fn () => Lesson::query()
            ->where('course_id', $course->id)
            ->orderBy('position')
            ->get()
            ->all());
    }

    protected function enroll(Tenant $tenant, Course $course, User $student): Enrollment
    {
        return $this->inTenant($tenant, fn () => app(EnrollmentService::class)->enroll(
            $course,
            $this->membershipOf($tenant, $student),
            'manual',
        ));
    }
}
