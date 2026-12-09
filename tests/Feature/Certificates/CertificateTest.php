<?php

namespace Tests\Feature\Certificates;

use App\Models\User;
use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Models\CertificateTemplate;
use App\Modules\Learning\Models\Enrollment;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class CertificateTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_completing_a_course_with_certificates_on_issues_one_that_anyone_can_verify(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, ['title' => 'الجبر', 'certificate_enabled' => true, 'language' => 'ar'], 2);
        $student = $this->member($a, 'student', User::factory()->create(['name' => 'سارة']));
        $this->enroll($a, $course, $student);
        [$l1, $l2] = $this->lessonsOf($a, $course);

        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/lessons/{$l1->id}/complete"));
        $this->assertSame(0, $this->inTenant($a, fn () => Certificate::query()->count()));
        $this->post($this->host($a, "/learn/{$course->slug}/lessons/{$l2->id}/complete"));

        $certificate = $this->inTenant($a, fn () => Certificate::query()->sole());
        $this->assertMatchesRegularExpression('/^[2-9A-Z]{4}-[2-9A-Z]{4}-[2-9A-Z]{4}$/', $certificate->serial);
        $this->assertSame('سارة', $certificate->student_name);

        $this->get($this->host($a, '/learn'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('certificates.0.serial', $certificate->serial));

        // A visitor verifies it on the academy's host, with the built-in Arabic wording.
        auth()->logout();
        $this->get($this->host($a, "/certificates/{$certificate->serial}"))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('certificate')
                ->where('certificate.valid', true)
                ->where('certificate.dir', 'rtl')
                ->where('certificate.heading', 'شهادة إتمام')
                ->where('certificate.student_name', 'سارة'));
        $this->post($this->host($a, '/certificates/verify'), ['serial' => strtolower($certificate->serial)])
            ->assertRedirect($this->host($a, "/certificates/{$certificate->serial}"));
        $this->get($this->host($a, '/certificates/NOPE-NOPE-NOPE'))->assertNotFound();
    }

    public function test_no_certificate_when_the_course_does_not_offer_one(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a, [], 1);
        $student = $this->member($a, 'student');
        $this->enroll($a, $course, $student);
        $lesson = $this->lessonsOf($a, $course)[0];

        $this->actingAs($student)->post($this->host($a, "/learn/{$course->slug}/lessons/{$lesson->id}/complete"));

        $this->assertSame('completed', $this->inTenant($a, fn () => Enrollment::query()->sole()->status));
        $this->assertSame(0, $this->inTenant($a, fn () => Certificate::query()->count()));
    }

    public function test_staff_issue_revoke_and_restore_by_hand_and_templates_set_the_wording(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $this->actingAs($owner)->post($this->host($a, '/manage/certificates/templates'), [
            'name' => 'Formal',
            'heading' => 'Certificate of Achievement',
            'body' => ':student completed :course at :academy.',
            'signature_name' => 'Dr. Hany',
            'locale' => 'en',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $template = $this->inTenant($a, fn () => CertificateTemplate::query()->sole());
        $this->assertTrue($template->is_default, 'The first template becomes the default.');

        $course = $this->course($a, ['title' => 'Physics']);
        $student = $this->member($a, 'student', User::factory()->create(['name' => 'Ali']));
        $enrollment = $this->enroll($a, $course, $student);

        $this->post($this->host($a, "/manage/courses/{$course->id}/students/{$enrollment->id}/certificate"))->assertRedirect()->assertSessionHasNoErrors();
        $certificate = $this->inTenant($a, fn () => Certificate::query()->sole());

        $this->get($this->host($a, "/certificates/{$certificate->serial}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('certificate.heading', 'Certificate of Achievement')
                ->where('certificate.body', 'Ali completed Physics at Alpha Academy.')
                ->where('certificate.signature_name', 'Dr. Hany')
                ->where('certificate.dir', 'ltr'));

        $this->delete($this->host($a, "/manage/courses/{$course->id}/students/{$enrollment->id}/certificate"), ['reason' => 'Issued by mistake'])->assertRedirect();
        $this->get($this->host($a, "/certificates/{$certificate->serial}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('certificate.valid', false));

        $this->post($this->host($a, "/manage/courses/{$course->id}/students/{$enrollment->id}/certificate"))->assertRedirect();
        $this->assertSame(1, $this->inTenant($a, fn () => Certificate::query()->count()));
        $this->assertNull($this->inTenant($a, fn () => Certificate::query()->sole()->revoked_at));
    }

    public function test_only_staff_issue_certificates_and_only_settings_managers_edit_templates(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);
        $student = $this->member($a, 'student');
        $enrollment = $this->enroll($a, $course, $student);

        $this->actingAs($student)->post($this->host($a, "/manage/courses/{$course->id}/students/{$enrollment->id}/certificate"))->assertForbidden();
        $this->get($this->host($a, '/manage/certificates'))->assertForbidden();
        $this->actingAs($this->member($a, 'teacher'))->get($this->host($a, '/manage/certificates'))->assertForbidden();
        $this->assertSame(0, $this->inTenant($a, fn () => Certificate::query()->count()));
    }

    public function test_the_course_editor_turns_certificates_on(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);

        $this->actingAs($this->ownerOf($a))->put($this->host($a, "/manage/courses/{$course->id}"), [
            'title' => $course->title,
            'slug' => $course->slug,
            'level' => 'all',
            'language' => 'ar',
            'price' => '0',
            'currency' => 'EGP',
            'visibility' => 'public',
            'certificate_enabled' => '1',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertTrue($this->inTenant($a, fn () => $course->fresh()->certificate_enabled));
    }
}
