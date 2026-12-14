<?php

namespace Tests\Feature\Integrations;

use App\Models\User;
use App\Modules\Integrations\Models\WebhookDelivery;
use App\Modules\Integrations\Models\WebhookEndpoint;
use App\Modules\Integrations\Services\SafeUrl;
use App\Modules\Integrations\Services\Webhooks;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Signed outgoing webhooks to the academy's own systems (phase 8).
 */
class WebhookTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private Tenant $a;

    private int $status = 200;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        SafeUrl::$resolver = fn (string $host) => match ($host) {
            'hooks.example.com' => ['93.184.216.34'],
            'sneaky.example.com' => ['10.0.0.5'],
            default => [],
        };
        Http::preventStrayRequests();
        Http::fake(['hooks.example.com/*' => fn () => Http::response('ok', $this->status)]);
        $this->a = $this->onPlan($this->academy('alpha'), 'business');
    }

    protected function tearDown(): void
    {
        SafeUrl::$resolver = null;
        parent::tearDown();
    }

    public function test_the_secret_is_shown_once_and_enrollments_are_delivered_signed(): void
    {
        $owner = $this->ownerOf($this->a);
        $response = $this->addEndpoint($owner, ['enrollment.created'])->assertSessionHas('webhook_secret');
        $secret = $response->getSession()->get('webhook_secret');
        $this->assertStringStartsWith('whsec_', $secret);

        $endpoint = $this->inTenant($this->a, fn () => WebhookEndpoint::query()->sole());
        $this->assertSame($secret, $endpoint->secret_enc);
        $raw = $this->inTenant($this->a, fn () => \DB::table('webhook_endpoints')->value('secret_enc'));
        $this->assertStringNotContainsString($secret, (string) $raw);

        $course = $this->course($this->a, ['title' => 'الجبر']);
        $student = $this->member($this->a, 'student');
        $this->enroll($this->a, $course, $student);

        Http::assertSent(function (HttpRequest $r) use ($secret, $course) {
            $body = $r->body();
            $payload = json_decode($body, true);

            return $r->url() === 'https://hooks.example.com/m3een'
                && $r->header('X-M3een-Event')[0] === 'enrollment.created'
                && $r->header('X-M3een-Signature')[0] === Webhooks::sign($secret, (int) $r->header('X-M3een-Timestamp')[0], $body)
                && $payload['academy']['slug'] === 'alpha'
                && $payload['data']['course_id'] === $course->id
                && str_contains($body, 'الجبر');
        });
        $this->assertSame('delivered', $this->inTenant($this->a, fn () => WebhookDelivery::query()->sole()->status));

        // Shown on the page right after creation, then never again.
        $this->actingAs($owner)->get($this->host($this->a, '/manage/webhooks'))
            ->assertInertia(fn ($p) => $p->where('newSecret', $secret));
        $this->actingAs($owner)->get($this->host($this->a, '/manage/webhooks'))
            ->assertInertia(fn ($p) => $p->component('manage/webhooks')->where('newSecret', null)->missing('endpoints.0.secret_enc'));
    }

    public function test_events_the_endpoint_did_not_choose_are_not_sent(): void
    {
        $this->addEndpoint($this->ownerOf($this->a), ['order.paid']);
        $this->enroll($this->a, $this->course($this->a), $this->member($this->a, 'student'));

        $this->assertSame(0, $this->inTenant($this->a, fn () => WebhookDelivery::query()->count()));
        Http::assertNothingSent();
    }

    public function test_webhooks_need_the_api_access_feature(): void
    {
        $b = $this->onPlan($this->academy('beta'), 'professional');
        $owner = $this->ownerOf($b);
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post($this->host($b, '/manage/webhooks'), ['url' => 'https://hooks.example.com/m3een', 'events' => ['order.paid']])
            ->assertSessionHasErrors('billing');
        $this->assertSame(0, $this->inTenant($b, fn () => WebhookEndpoint::query()->count()));

        // An endpoint left over from a bigger plan stops sending after a downgrade.
        $this->addEndpoint($this->ownerOf($this->a), ['enrollment.created']);
        $this->onPlan($this->a, 'professional');
        $this->enroll($this->a, $this->course($this->a), $this->member($this->a, 'student'));
        Http::assertNothingSent();
    }

    public function test_private_and_plain_http_addresses_are_refused(): void
    {
        $owner = $this->ownerOf($this->a);
        foreach ([
            'http://hooks.example.com/x',
            'https://localhost/x',
            'https://127.0.0.1/x',
            'https://169.254.169.254/latest',
            'https://sneaky.example.com/x',
            'https://user:pw@hooks.example.com/x',
            'https://hooks.example.com:22/x',
            'https://nowhere.example.com/x',
        ] as $url) {
            $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
                ->post($this->host($this->a, '/manage/webhooks'), ['url' => $url, 'events' => ['order.paid']])
                ->assertSessionHasErrors('url');
        }
        $this->assertSame(0, $this->inTenant($this->a, fn () => WebhookEndpoint::query()->count()));
    }

    public function test_a_failed_delivery_is_retried_later_and_the_endpoint_is_switched_off_after_many_failures(): void
    {
        config(['m3een.webhooks.disable_after_failures' => 2]);
        $this->status = 500;
        $owner = $this->ownerOf($this->a);
        $this->addEndpoint($owner, ['enrollment.created']);
        $endpoint = $this->inTenant($this->a, fn () => WebhookEndpoint::query()->sole());

        $this->enroll($this->a, $this->course($this->a), $this->member($this->a, 'student'));
        $d = $this->inTenant($this->a, fn () => WebhookDelivery::query()->sole());
        $this->assertSame('pending', $d->status);
        $this->assertSame(1, $d->attempts);
        $this->assertSame('HTTP 500', $d->last_error);
        $this->assertNotNull($d->next_attempt_at);

        // Not due yet: nothing happens.
        $this->artisan('m3een:webhooks-retry')->assertSuccessful();
        $this->assertSame(1, $this->inTenant($this->a, fn () => $d->refresh()->attempts));

        // Due, still failing: the second failure in a row switches it off.
        $this->travel(2)->minutes();
        $this->artisan('m3een:webhooks-retry')->assertSuccessful();
        $this->assertSame(2, $this->inTenant($this->a, fn () => $d->refresh()->attempts));
        $endpoint = $this->inTenant($this->a, fn () => $endpoint->refresh());
        $this->assertFalse($endpoint->is_active);
        $this->assertNotNull($endpoint->disabled_at);

        // Switched back on and the receiver works again: the next try succeeds.
        $this->status = 200;
        $this->actingAs($owner)->put($this->host($this->a, '/manage/webhooks/'.$endpoint->id.'/active'), ['is_active' => true])->assertSessionHasNoErrors();
        $this->travel(10)->minutes();
        $this->artisan('m3een:webhooks-retry')->assertSuccessful();
        $this->assertSame('delivered', $this->inTenant($this->a, fn () => $d->refresh()->status));
        $this->assertSame(0, $this->inTenant($this->a, fn () => $endpoint->refresh()->failures_in_row));
    }

    public function test_a_test_ping_and_a_redelivery_can_be_sent_by_hand(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->addEndpoint($owner, ['order.paid']);
        $endpoint = $this->inTenant($this->a, fn () => WebhookEndpoint::query()->sole());

        $this->actingAs($owner)->post($this->host($this->a, '/manage/webhooks/'.$endpoint->id.'/test'))->assertSessionHas('status', 'webhook-test-queued');
        $ping = $this->inTenant($this->a, fn () => WebhookDelivery::query()->sole());
        $this->assertSame('ping', $ping->event);
        $this->assertSame('delivered', $ping->status);

        $this->actingAs($owner)->post($this->host($this->a, '/manage/webhooks/deliveries/'.$ping->id.'/redeliver'))->assertSessionHasNoErrors();
        $this->assertSame(2, $this->inTenant($this->a, fn () => WebhookDelivery::query()->count()));
        Http::assertSentCount(2);
    }

    public function test_changing_the_address_needs_a_recently_confirmed_password(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->addEndpoint($owner, ['order.paid']);
        $endpoint = $this->inTenant($this->a, fn () => WebhookEndpoint::query()->sole());

        // A stolen session alone cannot point signed events somewhere else.
        $this->flushSession();
        $this->actingAs($owner)
            ->put($this->host($this->a, '/manage/webhooks/'.$endpoint->id), ['url' => 'https://93.184.216.35/x', 'events' => ['order.paid']])
            ->assertRedirect();
        $this->assertSame('https://hooks.example.com/m3een', $this->inTenant($this->a, fn () => $endpoint->fresh()?->url));
    }

    public function test_teachers_cannot_manage_webhooks(): void
    {
        $teacher = $this->member($this->a, 'teacher');
        $this->actingAs($teacher)->get($this->host($this->a, '/manage/webhooks'))->assertForbidden();
    }

    /** @param list<string> $events */
    private function addEndpoint(User $owner, array $events): TestResponse
    {
        return $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->post($this->host($this->a, '/manage/webhooks'), ['url' => 'https://hooks.example.com/m3een', 'events' => $events])
            ->assertSessionHasNoErrors();
    }
}
