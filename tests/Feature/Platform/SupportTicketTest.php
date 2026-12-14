<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Notifications\Models\Notification;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesBilling;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Support tickets between an academy and M3een (phase 7): the academy
 * opens and answers on its own host, staff answer on admin.m3een.io, and
 * staff-only notes never reach the academy.
 */
class SupportTicketTest extends TestCase
{
    use CreatesBilling, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->a = $this->academy('alpha');
    }

    public function test_a_ticket_goes_back_and_forth_and_internal_notes_stay_private(): void
    {
        $owner = $this->ownerOf($this->a);
        $support = $this->staff('support');

        $this->actingAs($owner)->post($this->host($this->a, '/manage/support'), [
            'subject' => 'Paymob payments fail', 'category' => 'payments', 'priority' => 'high', 'body' => 'Students cannot pay since this morning.',
        ])->assertRedirect();
        $ticket = $this->inTenant($this->a, fn () => SupportTicket::query()->sole());
        $this->assertSame(SupportTicket::OPEN, $ticket->status);
        $this->assertMatchesRegularExpression('/^S-\d{4}-[A-Z0-9]{6}$/', $ticket->number);

        $this->actingAs($support)->get($this->admin('/tickets'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('tickets.0.number', $ticket->number)->where('tickets.0.slug', 'alpha'));

        $path = '/tenants/'.$this->a->id.'/tickets/'.$ticket->id;
        $this->actingAs($support)->post($this->admin($path.'/messages'), ['body' => 'STAFF ONLY: check their HMAC key', 'internal' => true])->assertRedirect();
        $this->actingAs($support)->post($this->admin($path.'/messages'), ['body' => 'Please check your HMAC secret.'])->assertRedirect();

        $ticket = $this->inTenant($this->a, fn () => $ticket->fresh());
        $this->assertSame(SupportTicket::ANSWERED, $ticket->status);
        $this->assertSame($support->id, $ticket->assigned_staff_id, 'The first staff reply takes the ticket.');
        $this->assertTrue($this->inTenant($this->a, fn () => Notification::query()->where('type', 'support_reply')->exists()));

        $this->actingAs($owner)->get($this->host($this->a, '/manage/support/'.$ticket->id))->assertOk()
            ->assertInertia(fn ($p) => $p->has('messages', 2)->where('messages.1.author', null))
            ->assertDontSee('STAFF ONLY');
        $this->actingAs($support)->get($this->admin($path))->assertOk()->assertSee('STAFF ONLY');

        $this->actingAs($owner)->post($this->host($this->a, '/manage/support/'.$ticket->id.'/messages'), ['body' => 'Fixed, thanks'])->assertRedirect();
        $this->assertSame(SupportTicket::OPEN, $this->inTenant($this->a, fn () => $ticket->fresh()->status));

        $this->actingAs($support)->put($this->admin($path), ['priority' => 'low', 'closed' => true])->assertRedirect();
        $ticket = $this->inTenant($this->a, fn () => $ticket->fresh());
        $this->assertSame(SupportTicket::CLOSED, $ticket->status);
        $this->assertSame('low', $ticket->priority);

        // Finance staff do not work the ticket desk.
        $this->actingAs($this->staff('finance'))->get($this->admin($path))->assertForbidden();
    }

    public function test_the_academy_cannot_write_internal_notes(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->actingAs($owner)->post($this->host($this->a, '/manage/support'), [
            'subject' => 'Question', 'category' => 'other', 'priority' => 'normal', 'body' => 'Hello',
        ]);
        $ticket = $this->inTenant($this->a, fn () => SupportTicket::query()->sole());

        $this->actingAs($owner)->post($this->host($this->a, '/manage/support/'.$ticket->id.'/messages'), ['body' => 'Note', 'internal' => true])->assertRedirect();
        $this->assertFalse($this->inTenant($this->a, fn () => $ticket->messages()->where('internal', true)->exists()));
    }

    public function test_staff_with_scope_own_see_only_their_tickets(): void
    {
        $teacher = $this->member($this->a, 'teacher', User::factory()->withTwoFactor()->create());
        $owner = $this->ownerOf($this->a);
        $student = $this->member($this->a, 'student');

        $this->actingAs($owner)->post($this->host($this->a, '/manage/support'), ['subject' => 'Owner ticket', 'category' => 'billing', 'priority' => 'normal', 'body' => 'x']);
        $this->actingAs($teacher)->post($this->host($this->a, '/manage/support'), ['subject' => 'Teacher ticket', 'category' => 'technical', 'priority' => 'normal', 'body' => 'y']);
        $ownerTicket = $this->inTenant($this->a, fn () => SupportTicket::query()->where('subject', 'Owner ticket')->sole());

        $this->actingAs($teacher)->get($this->host($this->a, '/manage/support'))->assertOk()
            ->assertInertia(fn ($p) => $p->has('tickets', 1)->where('tickets.0.subject', 'Teacher ticket'));
        $this->actingAs($teacher)->get($this->host($this->a, '/manage/support/'.$ownerTicket->id))->assertNotFound();
        $this->actingAs($owner)->get($this->host($this->a, '/manage/support'))->assertInertia(fn ($p) => $p->has('tickets', 2));

        // Students do not open tickets with M3een.
        $this->actingAs($student)->get($this->host($this->a, '/manage/support'))->assertForbidden();
    }

    public function test_support_stays_open_while_the_academy_is_suspended(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->actingAs($this->staff('super_admin'))->post($this->admin('/tenants/'.$this->a->id.'/status'), ['suspended' => true, 'reason' => 'Unpaid']);

        $this->actingAs($owner)->get($this->host($this->a, '/manage/support'))->assertOk();
        $this->actingAs($owner)->post($this->host($this->a, '/manage/support'), ['subject' => 'Why suspended?', 'category' => 'billing', 'priority' => 'high', 'body' => 'Please help'])->assertRedirect();
    }
}
