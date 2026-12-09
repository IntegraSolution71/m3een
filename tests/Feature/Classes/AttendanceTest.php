<?php

namespace Tests\Feature\Classes;

use App\Modules\Classes\Models\AttendanceRecord;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Models\ClassSession;
use App\Modules\Identity\Models\GuardianLink;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Classes, their sessions and attendance, the teacher's schedule, and
 * attendance as students and parents see it.
 */
class AttendanceTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_a_teacher_runs_a_class_takes_attendance_and_everyone_sees_it(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');
        $student = $this->member($a, 'student');
        $absent = $this->member($a, 'student');

        // A teacher with "own" scope is always the teacher of the class they create.
        $this->actingAs($teacher)->post($this->host($a, '/manage/classes'), [
            'name' => 'الصف الأول - أ',
            'teacher_membership_id' => $this->membershipOf($a, $this->ownerOf($a))->id,
        ])->assertRedirect();
        $class = $this->inTenant($a, fn () => ClassGroup::query()->sole());
        $this->assertSame($this->membershipOf($a, $teacher)->id, $class->teacher_membership_id);

        foreach ([$student, $absent] as $s) {
            $this->post($this->host($a, "/manage/classes/{$class->id}/members"), ['email' => $s->email])->assertRedirect()->assertSessionHasNoErrors();
        }

        $this->post($this->host($a, "/manage/classes/{$class->id}/sessions"), [
            'starts_at' => now()->addDay()->setTime(17, 0)->toIso8601String(),
            'duration_minutes' => 90,
            'repeat_weeks' => 3,
            'title' => 'Fractions',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $sessions = $this->inTenant($a, fn () => ClassSession::query()->orderBy('starts_at')->get());
        $this->assertCount(3, $sessions);
        $this->assertSame(90, (int) $sessions[0]->starts_at->diffInMinutes($sessions[0]->ends_at));
        $this->assertSame(7, (int) $sessions[0]->starts_at->diffInDays($sessions[1]->starts_at));

        $session = $sessions[0];
        $this->put($this->host($a, "/manage/classes/{$class->id}/sessions/{$session->id}"), ['marks' => [
            ['membership_id' => $this->membershipOf($a, $student)->id, 'status' => 'present'],
            ['membership_id' => $this->membershipOf($a, $absent)->id, 'status' => 'absent', 'note' => 'Sick'],
        ]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(2, $this->inTenant($a, fn () => AttendanceRecord::query()->count()));

        // Marking again updates, never duplicates.
        $this->put($this->host($a, "/manage/classes/{$class->id}/sessions/{$session->id}"), ['marks' => [
            ['membership_id' => $this->membershipOf($a, $absent)->id, 'status' => 'excused'],
        ]])->assertRedirect();
        $this->assertSame('excused', $this->inTenant($a, fn () => AttendanceRecord::query()->where('student_membership_id', $this->membershipOf($a, $absent)->id)->sole()->status));

        $this->get($this->host($a, '/schedule'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('schedule')->has('teaching', 3));

        $this->actingAs($student)->get($this->host($a, '/schedule'))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('studying', 3)->where('attendance.0.status', 'present'));

        // The parent of the excused student sees it.
        $parent = $this->member($a, 'parent');
        $this->inTenant($a, fn () => GuardianLink::query()->create([
            'parent_membership_id' => $this->membershipOf($a, $parent)->id,
            'student_membership_id' => $this->membershipOf($a, $absent)->id,
            'verified_at' => now(),
        ]));
        $this->actingAs($parent)->get($this->host($a, '/children/'.$this->membershipOf($a, $absent)->id))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('attendance.summary.excused', 1)->where('classes.0.name', 'الصف الأول - أ'));
    }

    public function test_attendance_is_only_for_students_of_the_class(): void
    {
        $a = $this->academy('alpha');
        [$class, $session] = $this->classWithSession($a);
        $outsider = $this->member($a, 'student');

        $this->actingAs($this->ownerOf($a))
            ->put($this->host($a, "/manage/classes/{$class->id}/sessions/{$session->id}"), ['marks' => [
                ['membership_id' => $this->membershipOf($a, $outsider)->id, 'status' => 'present'],
            ]])->assertSessionHasErrors('marks.0.membership_id');
    }

    public function test_a_teacher_cannot_run_another_teachers_class_and_students_cannot_run_classes(): void
    {
        $a = $this->academy('alpha');
        [$class, $session] = $this->classWithSession($a, $this->member($a, 'teacher'));
        $other = $this->member($a, 'teacher');

        $this->actingAs($other)->get($this->host($a, "/manage/classes/{$class->id}"))->assertForbidden();
        $this->put($this->host($a, "/manage/classes/{$class->id}/sessions/{$session->id}"), ['marks' => []])->assertForbidden();
        $this->get($this->host($a, '/manage/classes'))->assertInertia(fn (AssertableInertia $p) => $p->has('classes', 0));

        $this->actingAs($this->member($a, 'student'))->get($this->host($a, '/manage/classes'))->assertForbidden();
    }

    public function test_a_session_with_attendance_is_cancelled_not_deleted(): void
    {
        $a = $this->academy('alpha');
        $student = $this->member($a, 'student');
        [$class, $session] = $this->classWithSession($a, null, $student);
        $this->inTenant($a, fn () => AttendanceRecord::query()->create([
            'class_session_id' => $session->id, 'student_membership_id' => $this->membershipOf($a, $student)->id, 'status' => 'present',
        ]));

        $this->actingAs($this->ownerOf($a))->delete($this->host($a, "/manage/classes/{$class->id}/sessions/{$session->id}"))->assertRedirect();

        $this->assertSame('cancelled', $this->inTenant($a, fn () => $session->fresh()->status));
        $this->put($this->host($a, "/manage/classes/{$class->id}/sessions/{$session->id}"), ['marks' => [
            ['membership_id' => $this->membershipOf($a, $student)->id, 'status' => 'absent'],
        ]])->assertStatus(422);
    }

    /** @return array{0: ClassGroup, 1: ClassSession} */
    private function classWithSession($tenant, $teacher = null, $student = null): array
    {
        return $this->inTenant($tenant, function () use ($tenant, $teacher, $student) {
            $class = ClassGroup::query()->create([
                'name' => 'Class '.uniqid(),
                'teacher_membership_id' => $teacher ? $this->membershipOf($tenant, $teacher)->id : null,
            ]);
            if ($student) {
                $class->members()->create(['student_membership_id' => $this->membershipOf($tenant, $student)->id]);
            }
            $session = ClassSession::query()->create([
                'class_group_id' => $class->id,
                'teacher_membership_id' => $class->teacher_membership_id,
                'starts_at' => now()->addHour(),
                'ends_at' => now()->addHours(2),
            ]);

            return [$class, $session];
        });
    }
}
