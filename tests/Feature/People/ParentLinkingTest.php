<?php

namespace Tests\Feature\People;

use App\Models\User;
use App\Modules\Identity\Models\GuardianInvite;
use App\Modules\Identity\Models\GuardianLink;
use App\Modules\Learning\Models\Enrollment;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Payments\Models\PaymentReceipt;
use App\Modules\Payments\Services\ManualTransfers;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Parents linking themselves with a code the student makes, and parents
 * paying for a linked child.
 */
class ParentLinkingTest extends TestCase
{
    use CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private User $child;

    private User $parent;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();

        $this->a = $this->academy('alpha');
        $this->child = $this->member($this->a, 'student');
        // A parent who signed up on the academy site joins as a student first.
        $this->parent = $this->member($this->a, 'student');
    }

    public function test_a_student_makes_a_code_that_is_shown_once_and_stored_as_a_hash(): void
    {
        $code = $this->makeCode();
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $code);

        $this->actingAs($this->child)->get($this->host($this->a, '/family'))
            ->assertInertia(fn (AssertableInertia $p) => $p->component('family/index')->where('newCode', null)->whereType('codeExpiresAt', 'string'));

        $this->inTenant($this->a, function () use ($code) {
            $invite = GuardianInvite::query()->sole();
            $this->assertSame(hash('sha256', $code), $invite->code_hash);
            $this->assertTrue($invite->expires_at->between(now()->addDays(6), now()->addDays(8)));
        });
    }

    public function test_a_parent_links_with_the_code_and_becomes_a_parent_of_the_child(): void
    {
        $code = $this->makeCode();
        $childMembership = $this->membershipOf($this->a, $this->child);

        $this->actingAs($this->parent)
            ->post($this->host($this->a, '/family/link'), ['code' => strtolower(substr($code, 0, 4).'-'.substr($code, 4)), 'relationship' => 'mother'])
            ->assertRedirect($this->host($this->a, "/children/{$childMembership->id}"));

        $this->assertContains('parent', $this->rolesIn($this->a, $this->parent));
        $this->actingAs($this->parent)->get($this->host($this->a, "/children/{$childMembership->id}"))->assertOk();

        $this->inTenant($this->a, function () use ($childMembership) {
            $link = GuardianLink::query()->sole();
            $this->assertNotNull($link->verified_at);
            $this->assertSame('mother', $link->relationship);
            $this->assertNotNull(GuardianInvite::query()->sole()->used_at);
            $this->assertSame(1, Notification::query()->where('membership_id', $childMembership->id)->where('type', 'parent_linked')->count());
        });

        // One use only.
        $other = $this->member($this->a, 'student');
        $this->actingAs($other)->post($this->host($this->a, '/family/link'), ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_bad_expired_replaced_and_own_codes_are_refused(): void
    {
        $this->actingAs($this->parent)->post($this->host($this->a, '/family/link'), ['code' => 'ABCDEFGH'])->assertSessionHasErrors('code');

        $old = $this->makeCode();
        $new = $this->makeCode();
        $this->actingAs($this->parent)->post($this->host($this->a, '/family/link'), ['code' => $old])->assertSessionHasErrors('code');

        $this->actingAs($this->child)->post($this->host($this->a, '/family/link'), ['code' => $new])->assertSessionHasErrors('code');

        $this->travel(8)->days();
        $this->actingAs($this->parent)->post($this->host($this->a, '/family/link'), ['code' => $new])->assertSessionHasErrors('code');

        $this->assertSame(0, $this->inTenant($this->a, fn () => GuardianLink::query()->count()));
    }

    public function test_the_student_removes_a_parent_who_then_loses_access(): void
    {
        $this->linkParent();
        $childMembership = $this->membershipOf($this->a, $this->child);
        $link = $this->inTenant($this->a, fn () => GuardianLink::query()->sole());

        $this->actingAs($this->child)->get($this->host($this->a, '/family'))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('parents', 1)->where('parents.0.id', $link->id));

        // Someone else cannot remove the link.
        $this->actingAs($this->member($this->a, 'student'))->delete($this->host($this->a, "/family/parents/{$link->id}"))->assertNotFound();

        $this->actingAs($this->child)->delete($this->host($this->a, "/family/parents/{$link->id}"))
            ->assertRedirect()->assertSessionHas('status', 'parent-removed');

        $this->actingAs($this->parent)->get($this->host($this->a, "/children/{$childMembership->id}"))->assertNotFound();
    }

    public function test_a_code_from_one_academy_does_not_work_in_another(): void
    {
        $code = $this->makeCode();
        $b = $this->academy('beta');
        $bParent = $this->member($b, 'student');

        $this->actingAs($bParent)->post($this->host($b, '/family/link'), ['code' => $code])->assertSessionHasErrors('code');
        $this->assertNull($this->inTenant($this->a, fn () => GuardianInvite::query()->sole()->used_at));
    }

    public function test_a_parent_pays_by_transfer_for_a_child_who_is_then_enrolled(): void
    {
        Storage::fake((string) config('m3een.files_disk'));
        $this->linkParent();
        $this->manualAccount();
        $course = $this->course($this->a, ['slug' => 'algebra', 'price_minor' => 50000, 'currency' => 'EGP']);
        $childMembership = $this->membershipOf($this->a, $this->child);
        $parentMembership = $this->membershipOf($this->a, $this->parent);

        $this->actingAs($this->parent)->get($this->host($this->a, '/courses/algebra'))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('buyFor', 1)->where('buyFor.0.id', $childMembership->id));
        $this->actingAs($this->child)->get($this->host($this->a, '/courses/algebra'))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('buyFor', []));

        $response = $this->actingAs($this->parent)->post($this->host($this->a, '/courses/algebra/buy'), ['provider' => 'manual', 'for' => $childMembership->id], ['X-Inertia' => 'true']);
        $order = $this->latestOrder($this->a);
        $this->assertSame('http://alpha.m3een.test/orders/'.$order->id, $response->headers->get('X-Inertia-Location'));
        $this->assertSame([$childMembership->id, $parentMembership->id], [$order->student_membership_id, $order->payer_membership_id]);

        $this->actingAs($this->parent)->get($this->host($this->a, "/orders/{$order->id}"))
            ->assertInertia(fn (AssertableInertia $p) => $p->where('forStudent', $this->child->name)->whereNot('transfer', null));
        $this->actingAs($this->parent)->get($this->host($this->a, '/orders'))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('orders', 1)->where('orders.0.for', $this->child->name));
        $this->actingAs($this->child)->get($this->host($this->a, '/orders'))
            ->assertInertia(fn (AssertableInertia $p) => $p->has('orders', 1)->where('orders.0.for', null));

        $this->actingAs($this->parent)->post($this->host($this->a, "/orders/{$order->id}/receipt"), [
            'receipt' => UploadedFile::fake()->image('receipt.jpg'),
            'method' => 'instapay',
        ])->assertSessionHasNoErrors();

        $owner = $this->membershipOf($this->a, $this->ownerOf($this->a));
        $this->inTenant($this->a, function () use ($owner, $childMembership, $parentMembership, $course) {
            app(ManualTransfers::class)->approve(PaymentReceipt::query()->sole(), $owner);

            $this->assertSame(Order::PAID, Order::query()->sole()->status);
            $this->assertTrue(Enrollment::query()->where('student_membership_id', $childMembership->id)->where('course_id', $course->id)->sole()->grantsAccess());
            $this->assertSame(0, Enrollment::query()->where('student_membership_id', $parentMembership->id)->count());
            $this->assertEqualsCanonicalizing(
                [$childMembership->id, $parentMembership->id],
                Notification::query()->where('type', 'payment_received')->pluck('membership_id')->all(),
            );
        });
    }

    public function test_nobody_buys_for_a_student_who_is_not_their_linked_child(): void
    {
        $this->manualAccount();
        $this->course($this->a, ['slug' => 'algebra', 'price_minor' => 50000, 'currency' => 'EGP']);
        $childMembership = $this->membershipOf($this->a, $this->child);

        $this->actingAs($this->parent)->post($this->host($this->a, '/courses/algebra/buy'), ['provider' => 'manual', 'for' => $childMembership->id])->assertForbidden();
        $this->actingAs($this->parent)->post($this->host($this->a, '/courses/algebra/buy'), ['provider' => 'manual', 'for' => '00000000-0000-4000-8000-000000000000'])->assertForbidden();

        // A link that is not verified does not count either.
        $parentMembership = $this->membershipOf($this->a, $this->parent);
        $this->inTenant($this->a, fn () => GuardianLink::query()->create(['parent_membership_id' => $parentMembership->id, 'student_membership_id' => $childMembership->id]));
        $this->actingAs($this->parent)->post($this->host($this->a, '/courses/algebra/buy'), ['provider' => 'manual', 'for' => $childMembership->id])->assertForbidden();

        $this->assertSame(0, $this->inTenant($this->a, fn () => Order::query()->count()));
    }

    private function makeCode(): string
    {
        $this->actingAs($this->child)->post($this->host($this->a, '/family/code'))->assertRedirect();

        $code = null;
        $this->actingAs($this->child)->get($this->host($this->a, '/family'))
            ->assertInertia(function (AssertableInertia $p) use (&$code) {
                $p->component('family/index');
                $code = $p->toArray()['props']['newCode'];
            });
        $this->assertIsString($code);

        return $code;
    }

    private function linkParent(): void
    {
        $code = $this->makeCode();
        $this->actingAs($this->parent)->post($this->host($this->a, '/family/link'), ['code' => $code])->assertRedirect();
    }

    private function manualAccount(): GatewayAccount
    {
        return $this->inTenant($this->a, fn () => GatewayAccount::query()->create([
            'provider' => 'manual',
            'mode' => 'live',
            'status' => 'active',
            'verified_at' => now(),
            'credentials_enc' => ['wallet_number' => '01000000000'],
        ]));
    }
}
