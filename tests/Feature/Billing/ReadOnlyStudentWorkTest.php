<?php

namespace Tests\Feature\Billing;

use App\Modules\Assessments\Models\Attempt;
use App\Modules\Learning\Models\LessonProgress;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesBilling;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesExams;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Decision 2026-12-14: when an academy's subscription lapses to read-only,
 * its students can still finish their work (exams, lessons, their own
 * notification settings). Owners and staff still cannot change anything
 * until the academy pays.
 */
class ReadOnlyStudentWorkTest extends TestCase
{
    use CreatesBilling, CreatesCourses, CreatesExams, CreatesTenants, RefreshDatabase;

    public function test_students_keep_submitting_while_staff_changes_stay_blocked(): void
    {
        Mail::fake();
        $a = $this->academy('alpha');
        $course = $this->course($a, [], 1);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $exam = $this->exam($a, $course, ['pass_percent' => 50]);
        $lesson = $this->lessonsOf($a, $course)[0];

        // The trial ends unpaid: the academy becomes read-only.
        $this->travel(15)->days();
        $this->runBilling();
        $this->assertSame('read_only', $this->tenantStatus($a));

        // The student starts, saves and submits an exam.
        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/exams/{$exam->id}/start"))->assertRedirect();
        $attempt = $this->inTenant($a, fn () => Attempt::query()->sole());
        $this->put($this->host($a, "/attempts/{$attempt->id}"), ['answers' => $this->rightAnswers($a, $exam)])->assertSessionHasNoErrors();
        $this->post($this->host($a, "/attempts/{$attempt->id}/submit"))->assertRedirect();
        $this->assertSame(Attempt::GRADED, $this->inTenant($a, fn () => $attempt->refresh()->status));

        // Lessons can still be completed, and notification settings changed.
        $this->post($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}/complete"))->assertRedirect();
        $this->assertSame(1, $this->inTenant($a, fn () => LessonProgress::query()->whereNotNull('completed_at')->count()));
        $this->put($this->host($a, '/notifications/messaging'), ['phone' => '+201001234567', 'sms' => false, 'whatsapp' => false])->assertSessionHasNoErrors();

        // The owner still cannot change the academy.
        $owner = $this->ownerOf($a);
        $this->actingAs($owner)->post($this->host($a, '/manage/courses'), ['title' => 'New course'])->assertStatus(423);
        $this->actingAs($owner)->post($this->host($a, '/manage/marketing/coupons'), ['code' => 'SAVE10', 'kind' => 'percent', 'value' => 10, 'applies_to' => 'all'])
            ->assertStatus(423);
    }
}
