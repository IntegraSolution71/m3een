<?php

namespace Tests\Feature\Insights;

use App\Models\User;
use App\Modules\Assessments\Models\Attempt;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Classes\Models\AttendanceRecord;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Models\ClassSession;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\CourseInstructor;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Insights\Services\AtRiskStudents;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesExams;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The at-risk students list: inactive, behind the course average, failed
 * exams and absences; the owner sees the whole academy, a teacher only
 * their own courses, students and other academies nothing; the weekly
 * digest reaches owners, teachers and (when turned on) parents.
 */
class AtRiskStudentsTest extends TestCase
{
    use CreatesCourses, CreatesExams, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private User $owner;

    private User $teacher;

    /** @var array<string, User> */
    private array $s = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setDate(2026, 12, 21)->setTime(10, 0));

        $this->a = $this->academy('alpha');
        $this->owner = $this->ownerOf($this->a);
        $this->teacher = $this->member($this->a, 'teacher');
        $algebra = $this->course($this->a, ['slug' => 'algebra', 'title' => 'Algebra']);
        $physics = $this->course($this->a, ['slug' => 'physics', 'title' => 'Physics']);
        $this->inTenant($this->a, fn () => CourseInstructor::query()->create([
            'course_id' => $algebra->id, 'membership_id' => $this->membershipOf($this->a, $this->teacher)->id, 'role' => 'lead',
        ]));

        // Algebra: average progress (0 + 80 + 70 + 60 + 0) / 5 = 42.
        $this->student('s1', 'Amal', $algebra, progress: 0, startedDaysAgo: 30, activeDaysAgo: null);  // inactive 30 days, behind
        $this->student('s2', 'Basma', $algebra, progress: 80, startedDaysAgo: 30, activeDaysAgo: 1);
        $this->student('s3', 'Chadi', $algebra, progress: 70, startedDaysAgo: 30, activeDaysAgo: 2);
        $this->student('s4', 'Dalia', $algebra, progress: 60, startedDaysAgo: 30, activeDaysAgo: 1);   // failed an exam
        $this->student('s8', 'Hoda', $algebra, progress: 0, startedDaysAgo: 2, activeDaysAgo: null);    // just joined: not listed
        // Physics: average (10 + 70 + 70) / 3 = 50.
        $this->student('s5', 'Emad', $physics, progress: 10, startedDaysAgo: 30, activeDaysAgo: 1);    // behind
        $this->student('s6', 'Farah', $physics, progress: 70, startedDaysAgo: 30, activeDaysAgo: 1);
        $this->student('s7', 'Ghada', $physics, progress: 70, startedDaysAgo: 30, activeDaysAgo: 1);   // 2 absences

        $exam = $this->exam($this->a, $algebra);
        $this->inTenant($this->a, function () use ($exam, $physics) {
            Attempt::query()->create([
                'assessment_id' => $exam->id, 'student_membership_id' => $this->membershipOf($this->a, $this->s['s4'])->id,
                'number' => 1, 'status' => 'graded', 'started_at' => now()->subDays(5), 'submitted_at' => now()->subDays(5),
                'layout' => [], 'score' => 2, 'max_score' => 5, 'passed' => false,
            ]);
            // Failed long ago: does not count.
            Attempt::query()->create([
                'assessment_id' => $exam->id, 'student_membership_id' => $this->membershipOf($this->a, $this->s['s2'])->id,
                'number' => 1, 'status' => 'graded', 'started_at' => now()->subDays(60), 'submitted_at' => now()->subDays(60),
                'layout' => [], 'score' => 1, 'max_score' => 5, 'passed' => false,
            ]);

            $class = ClassGroup::query()->create(['name' => 'Physics A', 'course_id' => $physics->id]);
            foreach ([3, 10] as $daysAgo) {
                $session = ClassSession::query()->create([
                    'class_group_id' => $class->id, 'starts_at' => now()->subDays($daysAgo), 'ends_at' => now()->subDays($daysAgo)->addHour(),
                ]);
                AttendanceRecord::query()->create(['class_session_id' => $session->id, 'student_membership_id' => $this->membershipOf($this->a, $this->s['s7'])->id, 'status' => 'absent']);
                AttendanceRecord::query()->create(['class_session_id' => $session->id, 'student_membership_id' => $this->membershipOf($this->a, $this->s['s6'])->id, 'status' => $daysAgo === 3 ? 'absent' : 'present']);
            }
        });
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        parent::tearDown();
    }

    public function test_the_owner_sees_every_student_at_risk_with_reasons(): void
    {
        $this->actingAs($this->owner)->get($this->host($this->a, '/manage/at-risk'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('manage/at-risk')
                ->has('students', 4)
                // Two reasons: high risk, listed first.
                ->where('students.0.name', 'Amal')
                ->where('students.0.risk', 'high')
                ->where('students.0.courses.0.reasons', ['inactive', 'behind'])
                ->where('students.0.courses.0.days_idle', 30)
                ->where('students.0.courses.0.course_average', 42)
                ->where('canChangeSettings', true)
                ->where('settings.inactive_days', 7));

        $page = $this->get($this->host($this->a, '/manage/at-risk'))->viewData('page')['props']['students'];
        $byName = collect($page)->keyBy('name');
        $this->assertSame(['Amal', 'Dalia', 'Emad', 'Ghada'], $byName->keys()->sort()->values()->all());
        $this->assertSame(['failed_exams'], $byName['Dalia']['courses'][0]['reasons']);
        $this->assertSame(['behind'], $byName['Emad']['courses'][0]['reasons']);
        $this->assertSame(['absences'], $byName['Ghada']['courses'][0]['reasons']);
        $this->assertSame(2, $byName['Ghada']['courses'][0]['absences']);
    }

    public function test_a_teacher_sees_only_their_own_courses_and_students_see_nothing(): void
    {
        $this->actingAs($this->teacher)->get($this->host($this->a, '/manage/at-risk'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->has('students', 2)
                ->where('students.0.name', 'Amal')
                ->where('students.1.name', 'Dalia')
                ->where('canChangeSettings', false));
        $this->put($this->host($this->a, '/manage/at-risk/settings'), ['inactive_days' => 10, 'parent_alerts' => true])->assertForbidden();

        $this->actingAs($this->s['s1'])->get($this->host($this->a, '/manage/at-risk'))->assertForbidden();

        // Another academy's owner sees only their own (none).
        $b = $this->academy('bravo');
        $this->actingAs($this->ownerOf($b))->get($this->host($b, '/manage/at-risk'))->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->has('students', 0));
    }

    public function test_the_inactive_days_setting_changes_the_list(): void
    {
        $this->actingAs($this->owner)->put($this->host($this->a, '/manage/at-risk/settings'), ['inactive_days' => 2, 'parent_alerts' => false])->assertSessionHasErrors('inactive_days');
        $this->put($this->host($this->a, '/manage/at-risk/settings'), ['inactive_days' => 31, 'parent_alerts' => false])->assertSessionHasNoErrors();

        // Everyone started 30 days ago, inside the new 31-day settling-in time: nobody is checked yet.
        $this->get($this->host($this->a, '/manage/at-risk'))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('settings.inactive_days', 31)
            ->has('students', 0));

        // 14 days: Amal (30 days idle) is listed again.
        $this->put($this->host($this->a, '/manage/at-risk/settings'), ['inactive_days' => 14, 'parent_alerts' => false])->assertSessionHasNoErrors();
        $this->get($this->host($this->a, '/manage/at-risk'))->assertInertia(fn (AssertableInertia $p) => $p
            ->has('students', 4)
            ->where('students.0.name', 'Amal')
            ->where('students.0.courses.0.reasons', ['inactive', 'behind']));
    }

    public function test_the_weekly_digest_reaches_owner_teacher_and_opted_in_parents(): void
    {
        $parent = $this->member($this->a, 'parent');
        $this->inTenant($this->a, fn () => GuardianLink::query()->create([
            'parent_membership_id' => $this->membershipOf($this->a, $parent)->id,
            'student_membership_id' => $this->membershipOf($this->a, $this->s['s1'])->id,
            'verified_at' => now(),
        ]));

        $this->artisan('m3een:at-risk-digest')->assertSuccessful();

        $this->inTenant($this->a, function () {
            $owner = Notification::query()->where('type', 'weekly_at_risk')->where('membership_id', $this->membershipOf($this->a, $this->owner)->id)->sole();
            $this->assertSame(4, $owner->data['count']);
            $this->assertSame('/manage/at-risk', $owner->url);
            $teacher = Notification::query()->where('type', 'weekly_at_risk')->where('membership_id', $this->membershipOf($this->a, $this->teacher)->id)->sole();
            $this->assertSame(2, $teacher->data['count']);
            // Parent alerts are off by default.
            $this->assertSame(0, Notification::query()->where('type', 'child_at_risk')->count());
            AcademySettings::current()->forceFill(['at_risk_parent_alerts' => true])->save();
        });

        $this->artisan('m3een:at-risk-digest')->assertSuccessful();

        $this->inTenant($this->a, function () use ($parent) {
            $alert = Notification::query()->where('type', 'child_at_risk')->sole();
            $this->assertSame($this->membershipOf($this->a, $parent)->id, $alert->membership_id);
            $this->assertSame('Amal', $alert->data['child']);
        });
    }

    public function test_engagement_score(): void
    {
        $score = app(AtRiskStudents::class);

        // Active today, level with the course, full marks.
        $this->assertSame(100, $score->engagement(0, 50, 50.0, 1.0));
        // 7 days idle (20), half the average (15), no exams (21).
        $this->assertSame(56, $score->engagement(7, 25, 50.0, null));
        // 14+ days idle, no progress, 0 score.
        $this->assertSame(0, $score->engagement(20, 0, 50.0, 0.0));
    }

    private function student(string $key, string $name, Course $course, int $progress, int $startedDaysAgo, ?int $activeDaysAgo): void
    {
        $user = $this->s[$key] ?? User::factory()->create(['name' => $name]);
        $this->s[$key] = $this->member($this->a, 'student', $user);
        $enrollment = $this->enroll($this->a, $course, $user);
        $this->inTenant($this->a, fn () => $enrollment->forceFill([
            'progress_percent' => $progress,
            'starts_at' => now()->subDays($startedDaysAgo),
            'last_activity_at' => $activeDaysAgo === null ? null : now()->subDays($activeDaysAgo),
        ])->save());
    }
}
