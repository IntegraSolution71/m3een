<?php

namespace Tests\Feature\Isolation;

use App\Modules\Certificates\Models\Certificate;
use App\Modules\Certificates\Models\CertificateTemplate;
use App\Modules\Classes\Models\AttendanceRecord;
use App\Modules\Classes\Models\ClassGroup;
use App\Modules\Classes\Models\ClassGroupMember;
use App\Modules\Classes\Models\ClassSession;
use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\BundleItem;
use App\Modules\Courses\Models\Course;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\People\Models\StudentProfile;
use App\Modules\People\Models\TeacherProfile;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Tenant isolation for every phase 4 part 2 table: profiles, bundles,
 * certificates, classes, sessions and attendance. Row-level security
 * hides other academies' rows, composite keys refuse cross-academy
 * references, and every address answers 404 for another academy's ids.
 */
class PeopleAndClassesIsolationTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private const array TABLES = [
        'student_profiles', 'teacher_profiles', 'bundles', 'bundle_items', 'certificate_templates',
        'certificates', 'class_groups', 'class_group_members', 'class_sessions', 'attendance_records',
    ];

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, string> ids of academy B's records */
    private array $bIds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->academy('alpha');
        $this->b = $this->academy('bravo');
        $this->courseA = $this->course($this->a);
        $this->bIds = $this->seedB();
    }

    private Course $courseA;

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

    public function test_composite_keys_refuse_every_cross_academy_reference(): void
    {
        $b = $this->bIds;
        $aMember = $this->membershipOf($this->a, $this->ownerOf($this->a))->id;
        $aStudent = $this->membershipOf($this->a, $this->member($this->a, 'student'))->id;
        $aEnrollment = $this->enroll($this->a, $this->courseA, $this->member($this->a, 'student'));
        [$aClass, $aSession, $aBundle] = $this->inTenant($this->a, function () {
            $class = ClassGroup::query()->create(['name' => 'A']);

            return [
                $class,
                ClassSession::query()->create(['class_group_id' => $class->id, 'starts_at' => now(), 'ends_at' => now()->addHour()]),
                Bundle::query()->create(['title' => 'A', 'slug' => 'a-pack']),
            ];
        });

        $attempts = [
            'student profile of B member' => fn () => StudentProfile::query()->create(['membership_id' => $b['member']]),
            'teacher profile of B member' => fn () => TeacherProfile::query()->create(['membership_id' => $b['member']]),
            'teacher photo from B' => fn () => TeacherProfile::query()->create(['membership_id' => $aMember, 'photo_file_id' => $b['file']]),
            'bundle item of B bundle' => fn () => BundleItem::query()->create(['bundle_id' => $b['bundle'], 'course_id' => $this->courseA->id]),
            'bundle item with B course' => fn () => BundleItem::query()->create(['bundle_id' => $aBundle->id, 'course_id' => $b['course']]),
            'enrollment through B bundle' => fn () => $aEnrollment->update(['bundle_id' => $b['bundle']]),
            'course with B template' => fn () => $this->courseA->update(['certificate_template_id' => $b['template']]),
            'certificate for B enrollment' => fn () => Certificate::query()->create(['enrollment_id' => $b['enrollment'], 'student_membership_id' => $aStudent, 'course_id' => $this->courseA->id, 'serial' => 'X1', 'student_name' => 'x', 'course_title' => 'x', 'issued_at' => now()]),
            'certificate of B student' => fn () => Certificate::query()->create(['enrollment_id' => $aEnrollment->id, 'student_membership_id' => $b['member'], 'course_id' => $this->courseA->id, 'serial' => 'X2', 'student_name' => 'x', 'course_title' => 'x', 'issued_at' => now()]),
            'certificate with B template' => fn () => Certificate::query()->create(['enrollment_id' => $aEnrollment->id, 'student_membership_id' => $aStudent, 'course_id' => $this->courseA->id, 'template_id' => $b['template'], 'serial' => 'X3', 'student_name' => 'x', 'course_title' => 'x', 'issued_at' => now()]),
            'class of B course' => fn () => ClassGroup::query()->create(['name' => 'x', 'course_id' => $b['course']]),
            'class taught by B member' => fn () => ClassGroup::query()->create(['name' => 'x', 'teacher_membership_id' => $b['member']]),
            'member of B class' => fn () => ClassGroupMember::query()->create(['class_group_id' => $b['class'], 'student_membership_id' => $aStudent]),
            'B student in A class' => fn () => ClassGroupMember::query()->create(['class_group_id' => $aClass->id, 'student_membership_id' => $b['member']]),
            'session of B class' => fn () => ClassSession::query()->create(['class_group_id' => $b['class'], 'starts_at' => now(), 'ends_at' => now()->addHour()]),
            'attendance in B session' => fn () => AttendanceRecord::query()->create(['class_session_id' => $b['session'], 'student_membership_id' => $aStudent, 'status' => 'present']),
            'attendance of B student' => fn () => AttendanceRecord::query()->create(['class_session_id' => $aSession->id, 'student_membership_id' => $b['member'], 'status' => 'present']),
            'parent link to B student' => fn () => GuardianLink::query()->create(['parent_membership_id' => $aMember, 'student_membership_id' => $b['member']]),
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

    public function test_every_new_manage_address_answers_404_for_another_academys_ids(): void
    {
        $owner = $this->ownerOf($this->a);
        $b = $this->bIds;
        $checked = 0;
        $prefixes = ['manage/students/{', 'manage/teachers/{', 'manage/bundles/{', 'manage/certificates/templates/{', 'manage/classes/{', 'children/{'];

        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            if (! array_filter($prefixes, fn ($p) => str_starts_with($uri, $p))) {
                continue;
            }

            $path = strtr($uri, [
                '{student}' => $b['member'],
                '{teacher}' => $b['member'],
                '{child}' => $b['member'],
                '{link}' => $b['link'],
                '{bundle}' => $b['bundle'],
                '{template}' => $b['template'],
                '{class}' => $b['class'],
                '{member}' => $b['class_member'],
                '{session}' => $b['session'],
            ]);

            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $response = $this->actingAs($owner)->call($method, $this->host($this->a, '/'.$path), ['name' => 'x', 'title' => 'x', 'email' => 'x@example.com', 'marks' => []]);
                $this->assertSame(404, $response->status(), "{$method} /{$path} answered {$response->status()} for another academy's record.");
                $checked++;
            }
        }

        $this->assertGreaterThanOrEqual(25, $checked);
    }

    public function test_public_addresses_never_show_another_academys_records(): void
    {
        $b = $this->bIds;
        $serial = $this->inTenant($this->b, fn () => Certificate::query()->sole()->serial);

        $this->get($this->host($this->b, "/certificates/{$serial}"))->assertOk();
        $this->get($this->host($this->a, "/certificates/{$serial}"))->assertNotFound();
        $this->get($this->host($this->a, '/bundles/b-pack'))->assertNotFound();
        $this->get($this->host($this->a, "/teacher-photos/{$b['teacher_profile']}"))->assertNotFound();
        $this->get($this->host($this->a, '/teachers'))->assertOk()->assertDontSee('B-MARKER');
    }

    public function test_a_person_in_both_academies_sees_only_this_academys_classes_and_children(): void
    {
        $person = $this->ownerOf($this->b);
        $this->member($this->a, 'parent', $person);

        $this->actingAs($person)->get($this->host($this->a, '/schedule'))
            ->assertOk()
            ->assertInertia(fn ($p) => $p->has('teaching', 0)->has('studying', 0));
        $this->get($this->host($this->a, '/children'))
            ->assertInertia(fn ($p) => $p->has('linked', 0));
    }

    /** @return array<string, string> */
    private function seedB(): array
    {
        $b = $this->b;
        $owner = $this->ownerOf($b);
        $course = $this->course($b, ['slug' => 'b-course', 'title' => 'B-MARKER course', 'certificate_enabled' => true]);
        $student = $this->member($b, 'student');
        $enrollment = $this->enroll($b, $course, $student);

        return $this->inTenant($b, function () use ($b, $owner, $course, $student, $enrollment) {
            $member = $this->membershipOf($b, $student)->id;
            $ownerId = $this->membershipOf($b, $owner)->id;
            $file = StoredFile::query()->create(['disk' => 'local', 'storage_key' => "tenants/{$b->id}/teacher_photo/x.png", 'purpose' => 'teacher_photo', 'mime' => 'image/png', 'size_bytes' => 1]);
            $profile = TeacherProfile::query()->create(['membership_id' => $ownerId, 'headline' => 'B-MARKER teacher', 'is_public' => true, 'photo_file_id' => $file->id]);
            StudentProfile::query()->create(['membership_id' => $member, 'grade' => 'B-MARKER']);
            $bundle = Bundle::query()->create(['title' => 'B-MARKER pack', 'slug' => 'b-pack', 'status' => 'published', 'published_at' => now()]);
            BundleItem::query()->create(['bundle_id' => $bundle->id, 'course_id' => $course->id]);
            $template = CertificateTemplate::query()->create(['name' => 'B', 'heading' => 'B', 'body' => 'B', 'is_default' => true]);
            Certificate::query()->create(['enrollment_id' => $enrollment->id, 'student_membership_id' => $member, 'course_id' => $course->id, 'template_id' => $template->id, 'serial' => 'BBBB-BBBB-BBBB', 'student_name' => 'B', 'course_title' => 'B', 'issued_at' => now()]);
            $class = ClassGroup::query()->create(['name' => 'B-MARKER class', 'course_id' => $course->id, 'teacher_membership_id' => $ownerId]);
            $classMember = ClassGroupMember::query()->create(['class_group_id' => $class->id, 'student_membership_id' => $member]);
            $session = ClassSession::query()->create(['class_group_id' => $class->id, 'starts_at' => now()->addHour(), 'ends_at' => now()->addHours(2)]);
            AttendanceRecord::query()->create(['class_session_id' => $session->id, 'student_membership_id' => $member, 'status' => 'present']);
            $link = GuardianLink::query()->create(['parent_membership_id' => $ownerId, 'student_membership_id' => $member, 'verified_at' => now()]);

            return [
                'member' => $member,
                'course' => $course->id,
                'enrollment' => $enrollment->id,
                'file' => $file->id,
                'teacher_profile' => $profile->id,
                'bundle' => $bundle->id,
                'template' => $template->id,
                'class' => $class->id,
                'class_member' => $classMember->id,
                'session' => $session->id,
                'link' => $link->id,
            ];
        });
    }
}
