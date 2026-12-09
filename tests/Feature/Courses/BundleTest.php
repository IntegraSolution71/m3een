<?php

namespace Tests\Feature\Courses;

use App\Modules\Courses\Models\Bundle;
use App\Modules\Courses\Models\BundleItem;
use App\Modules\Learning\Models\Enrollment;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Course bundles (packages): building, publishing, and enrollment that
 * opens each course of the bundle.
 */
class BundleTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_the_owner_builds_and_publishes_a_bundle(): void
    {
        $a = $this->academy('alpha');
        $c1 = $this->course($a, ['price_minor' => 30000]);
        $c2 = $this->course($a, ['price_minor' => 20000]);
        $owner = $this->ownerOf($a);

        $this->actingAs($owner)->post($this->host($a, '/manage/bundles'), ['title' => 'باقة الرياضيات'])->assertRedirect();
        $bundle = $this->inTenant($a, fn () => Bundle::query()->sole());

        // Publishing an empty bundle is refused.
        $this->put($this->host($a, "/manage/bundles/{$bundle->id}/status"), ['status' => 'published'])->assertSessionHasErrors('status');

        $this->put($this->host($a, "/manage/bundles/{$bundle->id}"), [
            'title' => 'باقة الرياضيات',
            'slug' => 'math-pack',
            'price' => '400',
            'currency' => 'EGP',
            'course_ids' => [$c2->id, $c1->id],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->put($this->host($a, "/manage/bundles/{$bundle->id}/status"), ['status' => 'published'])->assertSessionHasNoErrors();

        $this->get($this->host($a, '/bundles/math-pack'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $p) => $p->component('site/bundle')
                ->where('bundle.price_minor', 40000)
                ->where('bundle.separate_minor', 50000)
                ->where('courses.0.id', $c2->id)
                ->has('courses', 2));
        $this->get($this->host($a, '/courses'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('bundles.0.slug', 'math-pack')->where('bundles.0.courses_count', 2));
        $this->get($this->host($a, "/courses/{$c1->slug}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('bundles.0.slug', 'math-pack'));
    }

    public function test_enrolling_in_a_bundle_opens_every_course_and_ending_it_keeps_courses_taken_separately(): void
    {
        $a = $this->academy('alpha');
        $c1 = $this->course($a);
        $c2 = $this->course($a);
        $student = $this->member($a, 'student');
        // The student already studies c1 on their own.
        $own = $this->enroll($a, $c1, $student);
        $bundle = $this->bundle($a, [$c1->id, $c2->id], ['price_minor' => 10000]);

        $this->actingAs($this->ownerOf($a))
            ->post($this->host($a, "/manage/bundles/{$bundle->id}/students"), ['email' => $student->email])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $rows = $this->inTenant($a, fn () => Enrollment::query()->get()->keyBy('course_id'));
        $this->assertNull($rows[$c1->id]->bundle_id, 'A course already taken stays the student\'s own.');
        $this->assertSame($own->id, $rows[$c1->id]->id);
        $this->assertSame($bundle->id, $rows[$c2->id]->bundle_id);
        $this->assertTrue($rows[$c2->id]->grantsAccess());

        $membership = $this->membershipOf($a, $student);
        $this->post($this->host($a, "/manage/bundles/{$bundle->id}/students/{$membership->id}/revoke"))->assertRedirect();

        $rows = $this->inTenant($a, fn () => Enrollment::query()->get()->keyBy('course_id'));
        $this->assertSame('active', $rows[$c1->id]->status);
        $this->assertSame('revoked', $rows[$c2->id]->status);
    }

    public function test_a_student_takes_a_free_bundle_but_not_a_priced_one(): void
    {
        $a = $this->academy('alpha');
        $c1 = $this->course($a, ['price_minor' => 5000]);
        $free = $this->bundle($a, [$c1->id], ['slug' => 'free-pack', 'price_minor' => 0, 'access_days' => 30]);
        $paid = $this->bundle($a, [$c1->id], ['slug' => 'paid-pack', 'price_minor' => 100]);
        $student = $this->member($a, 'student');

        $this->actingAs($student)->post($this->host($a, '/bundles/paid-pack/enroll'))->assertSessionHasErrors('bundle');
        $this->assertSame(0, $this->inTenant($a, fn () => Enrollment::query()->count()));

        $this->post($this->host($a, '/bundles/free-pack/enroll'))->assertRedirect($this->host($a, '/learn'));
        $enrollment = $this->inTenant($a, fn () => Enrollment::query()->sole());
        $this->assertSame('free', $enrollment->source);
        $this->assertSame($free->id, $enrollment->bundle_id);
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $enrollment->expires_at?->timestamp, 5);
    }

    public function test_draft_bundles_are_not_shown_and_teachers_cannot_manage_bundles(): void
    {
        $a = $this->academy('alpha');
        $c1 = $this->course($a);
        $this->bundle($a, [$c1->id], ['slug' => 'draft-pack', 'status' => 'draft']);
        $teacher = $this->member($a, 'teacher');

        $this->get($this->host($a, '/bundles/draft-pack'))->assertNotFound();
        $this->actingAs($teacher)->get($this->host($a, '/manage/bundles'))->assertForbidden();
        $this->post($this->host($a, '/manage/bundles'), ['title' => 'x'])->assertForbidden();
    }

    /** @param  list<string>  $courseIds */
    private function bundle($tenant, array $courseIds, array $attributes = []): Bundle
    {
        return $this->inTenant($tenant, function () use ($courseIds, $attributes) {
            $bundle = Bundle::query()->create([
                'title' => 'Bundle',
                'slug' => 'bundle-'.uniqid(),
                'status' => 'published',
                'published_at' => now(),
                ...$attributes,
            ]);
            foreach ($courseIds as $i => $id) {
                BundleItem::query()->create(['bundle_id' => $bundle->id, 'course_id' => $id, 'position' => $i]);
            }

            return $bundle;
        });
    }
}
