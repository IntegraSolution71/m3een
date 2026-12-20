<?php

namespace Tests\Feature\HelpDesk;

use App\Modules\HelpDesk\Mail\HelpRequestMail;
use App\Modules\HelpDesk\Models\HelpRequest;
use App\Modules\HelpDesk\Models\HelpRequestMessage;
use App\Modules\Notifications\Models\Notification;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The academy's contact form and help desk: visitors write and follow
 * the conversation from a private link; members see theirs under /help;
 * staff answer, add internal notes, assign and close; nobody else (and
 * no other academy) can read a request.
 */
class HelpDeskTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private const array MESSAGE = [
        'name' => 'منى علي',
        'email' => 'Mona@Example.com',
        'phone' => '+20 100 000 0000',
        'category' => 'payment',
        'subject' => 'Paid but no access',
        'body' => 'I paid yesterday by wallet and still cannot open the course.',
    ];

    public function test_a_visitor_writes_and_follows_the_conversation_from_the_private_link(): void
    {
        Mail::fake();
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $ownerMembership = $this->membershipOf($a, $owner);

        $response = $this->post($this->host($a, '/contact'), self::MESSAGE)->assertSessionHasNoErrors();
        $help = $this->inTenant($a, fn () => HelpRequest::query()->sole());
        $this->assertSame('mona@example.com', $help->email);
        $this->assertNull($help->membership_id);
        $this->assertSame(HelpRequest::OPEN, $help->status);
        $this->assertMatchesRegularExpression('#/help/'.$help->id.'/[A-Za-z0-9]{40}$#', (string) $response->headers->get('Location'));
        $link = (string) $response->headers->get('Location');

        $this->inTenant($a, fn () => $this->assertSame(
            [$ownerMembership->id],
            Notification::query()->where('type', 'help_request')->pluck('membership_id')->all(),
        ));
        Mail::assertQueued(HelpRequestMail::class, fn (HelpRequestMail $m) => $m->hasTo('mona@example.com') && $m->kind === 'received' && $m->link === $link);

        $this->get($link)->assertOk()->assertInertia(fn ($p) => $p->component('site/help-request')
            ->where('request.reference', $help->reference)->has('messages', 1));
        $this->get($this->host($a, '/help/'.$help->id.'/'.str_repeat('a', 40)))->assertNotFound();

        // Staff reply: e-mailed with a new link; both links keep working.
        $this->actingAs($owner)->post($this->host($a, "/manage/help-desk/{$help->id}/messages"), ['body' => 'We activated it, sorry.'])
            ->assertSessionHasNoErrors();
        $this->actingAs($owner)->post($this->host($a, "/manage/help-desk/{$help->id}/messages"), ['body' => 'Receipt was late.', 'internal' => true])
            ->assertSessionHasNoErrors();
        $fresh = $this->inTenant($a, fn () => $help->fresh());
        $this->assertSame(HelpRequest::ANSWERED, $fresh->status);
        $this->assertSame($ownerMembership->id, $fresh->assigned_to);

        $replyLink = null;
        Mail::assertQueued(HelpRequestMail::class, function (HelpRequestMail $m) use (&$replyLink) {
            $replyLink = $m->kind === 'reply' ? $m->link : $replyLink;

            return $m->kind === 'reply' && $m->messageText === 'We activated it, sorry.';
        });
        Mail::assertQueuedCount(2);
        $this->assertNotSame($link, $replyLink);

        auth()->logout();
        foreach ([$link, $replyLink] as $url) {
            $this->get($url)->assertOk()->assertInertia(fn ($p) => $p->has('messages', 2)
                ->where('messages.1.body', 'We activated it, sorry.')->where('messages.1.by_staff', true));
        }

        // The visitor replies: back to "waiting for the academy", the
        // assigned staff member is told.
        $this->post($link.'/reply', ['body' => 'Works now, thanks!'])->assertSessionHasNoErrors();
        $this->inTenant($a, function () use ($help) {
            $this->assertSame(HelpRequest::OPEN, $help->fresh()->status);
            $this->assertSame(4, HelpRequestMessage::query()->count());
            $this->assertSame(2, Notification::query()->where('type', 'help_request')->count());
        });
        $this->post($this->host($a, '/help/'.$help->id.'/'.str_repeat('b', 40).'/reply'), ['body' => 'Spoof'])->assertNotFound();
    }

    public function test_staff_work_the_inbox_and_others_cannot(): void
    {
        Mail::fake();
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $this->post($this->host($a, '/contact'), self::MESSAGE);
        $help = $this->inTenant($a, fn () => HelpRequest::query()->sole());
        $assistant = $this->member($a, 'teaching_assistant');
        $student = $this->member($a, 'student');

        $this->actingAs($owner)->get($this->host($a, '/manage/help-desk'))
            ->assertOk()->assertInertia(fn ($p) => $p->component('manage/help-desk/index')->has('requests', 1)->where('counts.open', 1));
        $this->get($this->host($a, "/manage/help-desk/{$help->id}"))
            ->assertOk()->assertInertia(fn ($p) => $p->component('manage/help-desk/show')->where('request.phone', '+20 100 000 0000')->has('staff', 1));

        $this->put($this->host($a, "/manage/help-desk/{$help->id}"), ['status' => 'closed'])->assertSessionHasNoErrors();
        $this->assertNotNull($this->inTenant($a, fn () => $help->fresh()->closed_at));
        $this->get($this->host($a, '/manage/help-desk'))->assertInertia(fn ($p) => $p->has('requests', 0));
        $this->get($this->host($a, '/manage/help-desk?status=closed'))->assertInertia(fn ($p) => $p->has('requests', 1));

        // Only staff can be assigned.
        $this->put($this->host($a, "/manage/help-desk/{$help->id}"), ['assigned_to' => $this->membershipOf($a, $student)->id])
            ->assertSessionHasErrors('assigned_to');

        foreach ([$assistant, $student] as $person) {
            $this->actingAs($person)->get($this->host($a, '/manage/help-desk'))->assertForbidden();
            $this->get($this->host($a, "/manage/help-desk/{$help->id}"))->assertForbidden();
            $this->post($this->host($a, "/manage/help-desk/{$help->id}/messages"), ['body' => 'x'])->assertForbidden();
        }

        // Another academy's owner cannot reach it on their own host.
        $b = $this->academy('bravo');
        $this->actingAs($this->ownerOf($b))->get($this->host($b, "/manage/help-desk/{$help->id}"))->assertNotFound();
        $this->assertSame(1, $this->inTenant($a, fn () => HelpRequestMessage::query()->count()));
    }

    public function test_a_member_sees_their_own_messages_and_gets_replies_in_the_app(): void
    {
        Mail::fake();
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);
        $student = $this->member($a, 'student');
        $studentMembership = $this->membershipOf($a, $student);

        $this->actingAs($student)->post($this->host($a, '/contact'), self::MESSAGE)->assertSessionHasNoErrors();
        $help = $this->inTenant($a, fn () => HelpRequest::query()->sole());
        $this->assertSame($studentMembership->id, $help->membership_id);

        $this->get($this->host($a, '/help'))->assertOk()->assertInertia(fn ($p) => $p->component('help/index')->has('requests', 1));
        $this->get($this->host($a, "/help/{$help->id}"))->assertOk()->assertInertia(fn ($p) => $p->component('help/show'));

        $this->actingAs($owner)->post($this->host($a, "/manage/help-desk/{$help->id}/messages"), ['body' => 'Done.']);
        $this->actingAs($owner)->post($this->host($a, "/manage/help-desk/{$help->id}/messages"), ['body' => 'Secret', 'internal' => true]);
        $this->inTenant($a, fn () => $this->assertSame(
            [$studentMembership->id],
            Notification::query()->where('type', 'help_reply')->pluck('membership_id')->all(),
        ));

        $this->actingAs($student)->get($this->host($a, "/help/{$help->id}"))
            ->assertInertia(fn ($p) => $p->has('messages', 2)->where('messages.1.body', 'Done.'));
        $this->post($this->host($a, "/help/{$help->id}/reply"), ['body' => 'Thanks'])->assertSessionHasNoErrors();

        // Someone else's request is not found.
        $other = $this->member($a, 'student');
        $this->actingAs($other)->get($this->host($a, "/help/{$help->id}"))->assertNotFound();
        $this->post($this->host($a, "/help/{$help->id}/reply"), ['body' => 'Hi'])->assertNotFound();
        $this->get($this->host($a, '/help'))->assertInertia(fn ($p) => $p->has('requests', 0));
    }

    public function test_the_form_is_validated_and_bots_filling_the_hidden_field_are_ignored(): void
    {
        Mail::fake();
        $a = $this->academy('alpha');

        $this->post($this->host($a, '/contact'), [...self::MESSAGE, 'website' => 'http://spam.example'])->assertRedirect();
        $this->post($this->host($a, '/contact'), [...self::MESSAGE, 'email' => 'nope', 'category' => 'refunds', 'body' => 'short'])
            ->assertSessionHasErrors(['email', 'category', 'body']);

        $this->assertSame(0, $this->inTenant($a, fn () => HelpRequest::query()->count()));
        Mail::assertNothingQueued();
    }
}
