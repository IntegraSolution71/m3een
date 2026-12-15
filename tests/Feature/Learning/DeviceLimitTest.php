<?php

namespace Tests\Feature\Learning;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Courses\Models\Course;
use App\Modules\Courses\Models\Lesson;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Learning\Models\StudentDevice;
use App\Modules\Learning\Services\DeviceGuard;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The academy's device limit: students open lessons on at most N
 * browsers; staff set the limit and free devices.
 */
class DeviceLimitTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private Course $course;

    private Lesson $lesson;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();

        $this->a = $this->academy('alpha');
        $this->course = $this->course($this->a);
        $this->lesson = $this->lessonsOf($this->a, $this->course)[0];
        $this->student = $this->member($this->a, 'student');
        $this->enroll($this->a, $this->course, $this->student);
    }

    public function test_without_a_limit_any_number_of_devices_work_and_none_are_recorded(): void
    {
        foreach (range(1, 4) as $_) {
            $this->open(Str::random(40))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('learn/lesson'));
        }

        $this->assertSame(0, $this->inTenant($this->a, fn () => StudentDevice::query()->count()));
    }

    public function test_the_limit_admits_the_first_devices_and_refuses_the_next(): void
    {
        $this->setLimit(2);
        [$phone, $laptop, $friend] = [Str::random(40), Str::random(40), Str::random(40)];

        $this->open($phone, 'Mozilla/5.0 (Linux; Android 14) AppleWebKit/537.36 Chrome/131.0 Mobile Safari/537.36')->assertInertia(fn (AssertableInertia $p) => $p->component('learn/lesson'));
        $this->travel(1)->minutes();
        $this->open($laptop, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36 Edg/131.0')->assertInertia(fn (AssertableInertia $p) => $p->component('learn/lesson'));
        // The same devices again: still fine.
        $this->open($phone)->assertInertia(fn (AssertableInertia $p) => $p->component('learn/lesson'));

        $this->open($friend)
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->component('learn/device-limit')
                ->missing('lesson')
                ->where('limit', 2)
                ->has('devices', 2)
                ->where('devices.0.label', 'Chrome · Android')
                ->where('devices.1.label', 'Edge · Windows')
                ->missing('devices.0.token_hash'));

        $this->inTenant($this->a, function () use ($phone) {
            $this->assertSame(2, StudentDevice::query()->count());
            $this->assertSame([hash('sha256', $phone)], StudentDevice::query()->where('label', 'Chrome · Android')->pluck('token_hash')->all());
            $this->assertSame(1, AuditLog::query()->where('action', 'learning.device_refused')->count());
        });
    }

    public function test_a_browser_without_the_cookie_gets_one_and_counts_as_a_device(): void
    {
        $this->setLimit(1);

        $response = $this->actingAs($this->student)->get($this->lessonUrl())->assertOk();
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === DeviceGuard::COOKIE);
        $this->assertNotNull($cookie);
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertGreaterThan(now()->addYears(4)->getTimestamp(), $cookie->getExpiresTime());

        // A second browser with no cookie is a second device.
        $this->actingAs($this->student)->get($this->lessonUrl())
            ->assertInertia(fn (AssertableInertia $p) => $p->component('learn/device-limit'));
    }

    public function test_lesson_files_are_refused_on_an_extra_device(): void
    {
        Storage::fake('local');
        $this->actingAs($this->ownerOf($this->a))
            ->post($this->host($this->a, "/manage/courses/{$this->course->id}/lessons/{$this->lesson->id}/resources"), [
                'title' => 'Worksheet', 'file' => UploadedFile::fake()->create('sheet.pdf', 10, 'application/pdf'),
            ])->assertSessionHasNoErrors();
        $file = $this->inTenant($this->a, fn () => StoredFile::query()->where('purpose', 'lesson_resource')->sole());
        $this->setLimit(1);

        $this->open(Str::random(40))->assertOk();
        $this->actingAs($this->student)->withCookie(DeviceGuard::COOKIE, Str::random(40))
            ->get($this->host($this->a, "/learn/files/{$file->id}"))
            ->assertForbidden();
    }

    public function test_staff_and_visitors_are_never_limited(): void
    {
        $this->setLimit(1);
        $this->open(Str::random(40));

        foreach (range(1, 3) as $_) {
            $this->actingAs($this->ownerOf($this->a))->withCookie(DeviceGuard::COOKIE, Str::random(40))
                ->get($this->lessonUrl())
                ->assertInertia(fn (AssertableInertia $p) => $p->component('learn/lesson'));
        }

        $this->inTenant($this->a, fn () => Lesson::query()->whereKey($this->lesson->id)->update(['is_preview' => true]));
        auth()->logout();
        $this->withCookie(DeviceGuard::COOKIE, Str::random(40))->get($this->lessonUrl())
            ->assertInertia(fn (AssertableInertia $p) => $p->component('learn/lesson'));

        $this->assertSame(1, $this->inTenant($this->a, fn () => StudentDevice::query()->count()));
    }

    public function test_the_owner_sets_the_limit_and_others_cannot(): void
    {
        $this->actingAs($this->ownerOf($this->a))
            ->get($this->host($this->a, '/manage/students'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('deviceLimit', null)->where('canSetDeviceLimit', true));

        $this->put($this->host($this->a, '/manage/students/device-limit'), ['device_limit' => 11])->assertSessionHasErrors('device_limit');
        $this->put($this->host($this->a, '/manage/students/device-limit'), ['device_limit' => 2])
            ->assertRedirect()->assertSessionHas('status', 'device-limit-saved');
        $this->assertSame(2, $this->inTenant($this->a, fn () => AcademySettings::current()->device_limit));

        $this->put($this->host($this->a, '/manage/students/device-limit'), ['device_limit' => null])->assertRedirect();
        $this->assertNull($this->inTenant($this->a, fn () => AcademySettings::current()->device_limit));
        $this->assertSame(2, $this->inTenant($this->a, fn () => AuditLog::query()->where('action', 'learning.device_limit_changed')->count()));

        $teacher = $this->member($this->a, 'teacher');
        $this->actingAs($teacher)->put($this->host($this->a, '/manage/students/device-limit'), ['device_limit' => 1])->assertForbidden();
        $this->actingAs($this->student)->put($this->host($this->a, '/manage/students/device-limit'), ['device_limit' => 1])->assertForbidden();
    }

    public function test_staff_free_a_device_and_the_student_can_use_a_new_one(): void
    {
        $this->setLimit(1);
        $old = Str::random(40);
        $new = Str::random(40);
        $this->open($old);
        $this->open($new)->assertInertia(fn (AssertableInertia $p) => $p->component('learn/device-limit'));

        $student = $this->membershipOf($this->a, $this->student);
        $device = $this->inTenant($this->a, fn () => StudentDevice::query()->sole());

        $this->actingAs($this->ownerOf($this->a))
            ->get($this->host($this->a, "/manage/students/{$student->id}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('deviceLimit', 1)->has('devices', 1)->where('devices.0.id', $device->id));

        $this->actingAs($this->student)->delete($this->host($this->a, "/manage/students/{$student->id}/devices/{$device->id}"))->assertNotFound();

        $this->actingAs($this->ownerOf($this->a))
            ->delete($this->host($this->a, "/manage/students/{$student->id}/devices/{$device->id}"))
            ->assertRedirect()->assertSessionHas('status', 'device-removed');

        $this->open($new)->assertInertia(fn (AssertableInertia $p) => $p->component('learn/lesson'));
        $this->open($old)->assertInertia(fn (AssertableInertia $p) => $p->component('learn/device-limit'));

        $this->inTenant($this->a, function () use ($device) {
            $this->assertNotNull($device->fresh()->removed_at);
            $this->assertSame(1, StudentDevice::query()->active()->count());
            $this->assertSame(1, AuditLog::query()->where('action', 'learning.device_removed')->count());
        });
    }

    public function test_devices_of_another_academy_cannot_be_seen_or_removed(): void
    {
        $this->setLimit(1);
        $this->open(Str::random(40));
        $student = $this->membershipOf($this->a, $this->student);
        $device = $this->inTenant($this->a, fn () => StudentDevice::query()->sole());

        $b = $this->academy('beta');
        $this->actingAs($this->ownerOf($b))
            ->delete($this->host($b, "/manage/students/{$student->id}/devices/{$device->id}"))
            ->assertNotFound();
        $this->assertNull($this->inTenant($this->a, fn () => $device->fresh()->removed_at));

        // A device of one student cannot be removed through another student's address.
        $other = $this->membershipOf($this->a, $this->member($this->a, 'student'));
        $this->actingAs($this->ownerOf($this->a))
            ->delete($this->host($this->a, "/manage/students/{$other->id}/devices/{$device->id}"))
            ->assertNotFound();
    }

    public function test_device_labels_are_short_and_readable(): void
    {
        $this->assertSame('Safari · iPhone', DeviceGuard::label('Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 Version/18.0 Mobile/15E148 Safari/604.1'));
        $this->assertSame('Firefox · Linux', DeviceGuard::label('Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0'));
        $this->assertSame('Unknown device', DeviceGuard::label(null));
    }

    private function setLimit(?int $limit): void
    {
        $this->inTenant($this->a, fn () => AcademySettings::current()->forceFill(['device_limit' => $limit])->save());
    }

    private function lessonUrl(): string
    {
        return $this->host($this->a, "/learn/{$this->course->slug}/lessons/{$this->lesson->id}");
    }

    private function open(string $token, string $agent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_0) AppleWebKit/605.1.15 Version/17.0 Safari/605.1.15'): TestResponse
    {
        return $this->actingAs($this->student)
            ->withCookie(DeviceGuard::COOKIE, $token)
            ->withHeader('User-Agent', $agent)
            ->get($this->lessonUrl());
    }
}
