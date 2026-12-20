<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/** Printable payment receipts (phase 2 step 11). */
class OrderReceiptTest extends TestCase
{
    use CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private GatewayAccount $paymob;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->fakePaymob();

        $this->a = $this->academy('alpha');
        $this->paymob = $this->gatewayAccount($this->a);
        $this->course($this->a, ['slug' => 'algebra', 'title' => 'Algebra', 'price_minor' => 50000, 'currency' => 'EGP']);
        $this->student = User::factory()->create(['name' => 'Mona Ali']);
    }

    public function test_the_student_and_staff_print_a_paid_order_and_nobody_else_can(): void
    {
        $this->buy($this->a, $this->student, 'algebra');
        $pending = $this->latestOrder($this->a);

        // Not paid yet: no receipt.
        $this->actingAs($this->student)->get($this->host($this->a, "/orders/{$pending->id}"))
            ->assertInertia(fn ($p) => $p->where('canPrint', false));
        $this->actingAs($this->student)->get($this->host($this->a, "/orders/{$pending->id}/print"))->assertNotFound();

        $this->paymobCallback($this->paymob, $this->paymobTransaction($pending))->assertOk();
        $order = $this->latestOrder($this->a);
        $this->assertSame(Order::PAID, $order->status);

        $this->actingAs($this->student)->get($this->host($this->a, "/orders/{$order->id}"))
            ->assertInertia(fn ($p) => $p->where('canPrint', true));
        $this->actingAs($this->student)->get($this->host($this->a, "/orders/{$order->id}/print"))->assertOk()
            ->assertInertia(fn ($p) => $p->component('receipt')
                ->where('receipt.number', $order->number)
                ->where('receipt.student.name', 'Mona Ali')
                ->where('receipt.academy.name', $this->a->name)
                ->where('receipt.paid_minor', 50000)
                ->where('receipt.items.0.title', 'Algebra')
                ->where('receipt.provider', 'paymob')
                ->where('receipt.reference', '70000001'));

        $this->actingAs($this->ownerOf($this->a))->get($this->host($this->a, "/manage/orders/{$order->id}/print"))->assertOk()
            ->assertInertia(fn ($p) => $p->component('receipt')->where('receipt.number', $order->number));

        // Another student, and a teacher without payment access, get nothing.
        $other = $this->member($this->a, 'student');
        $this->actingAs($other)->get($this->host($this->a, "/orders/{$order->id}/print"))->assertNotFound();
        $teacher = $this->member($this->a, 'teacher');
        $this->actingAs($teacher)->get($this->host($this->a, "/manage/orders/{$order->id}/print"))->assertNotFound();
    }
}
