<?php

namespace Tests\Feature\Messaging;

use App\Models\User;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Messaging\Channels\SmsText;
use App\Modules\Messaging\Models\MessageDelivery;
use App\Modules\Messaging\Services\PhoneNumbers;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Egyptian SMS providers on the academy's own account (phase 2 step 10):
 * CEQUENS and SMS Misr. Only simulated replies; the request shapes are not
 * yet checked against real accounts.
 */
class LocalSmsProvidersTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $a;

    /** SMS Misr reply code for the next call. */
    private int $misrCode = 1901;

    /** Whether CEQUENS refuses the token, with the error shape its API really returns. */
    private bool $cequensRefuses = false;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'apis.cequens.com/sms/v1/messages' => fn () => $this->cequensRefuses
                ? Http::response(['replyCode' => -1, 'replyMessage' => '[Request failed] Unauthorized - Invalid User', 'error' => ['status' => 401, 'description' => 'Not valid user credentials']], 401)
                : Http::response(['messageId' => 'cq-123', 'status' => 0]),
            'smsmisr.com/api/Balance/*' => fn () => Http::response(['Code' => $this->misrCode === 1901 ? 6000 : $this->misrCode, 'Balance' => 100]),
            'smsmisr.com/api/SMS/*' => fn () => Http::response(['Code' => $this->misrCode, 'SMSID' => 7788, 'Cost' => 1]),
        ]);
        $this->a = $this->academy('alpha');
    }

    public function test_cequens_sends_arabic_as_unicode_with_the_bearer_token(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->connect($owner, 'cequens', ['api_token' => 'cequens-secret-token', 'sender' => 'Alpha'])
            ->assertSessionHas('status', 'messaging-connected');

        $raw = $this->inTenant($this->a, fn () => DB::table('integration_accounts')->value('credentials_enc'));
        $this->assertStringNotContainsString('cequens-secret-token', (string) $raw);
        $page = $this->actingAs($owner)->get($this->host($this->a, '/manage/messaging'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('cequens.status', 'active')->where('cequens.has_secret', true)->where('twilio', null));
        $this->assertStringNotContainsString('cequens-secret-token', $page->getContent());

        $student = $this->student('01001234567');
        $this->notify($student, 'results_released', ['title' => 'Algebra quiz']);

        $d = $this->inTenant($this->a, fn () => MessageDelivery::query()->sole());
        $this->assertSame('sent', $d->status);
        $this->assertSame('cq-123', $d->provider_message_id);
        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/sms/v1/messages')
            && $r->hasHeader('Authorization', 'Bearer cequens-secret-token')
            && $r['recipients'] === '201001234567'
            && $r['senderName'] === 'Alpha'
            && $r['messageType'] === 'unicode'
            && str_contains($r['messageText'], 'Algebra quiz'));
    }

    public function test_a_refused_cequens_token_shows_the_providers_reason(): void
    {
        $this->cequensRefuses = true;
        $this->connect($this->ownerOf($this->a), 'cequens', ['api_token' => 'wrong-token', 'sender' => 'Alpha']);

        $this->notify($this->student('01001234567'), 'results_released', ['title' => 'Quiz']);

        $d = $this->inTenant($this->a, fn () => MessageDelivery::query()->sole());
        $this->assertSame('failed', $d->status);
        $this->assertStringContainsString('Invalid User', (string) $d->error);
    }

    public function test_sms_misr_checks_the_balance_and_sends(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->connect($owner, 'smsmisr', ['username' => 'alpha', 'password' => 'misr-pass', 'sender' => 'b611afb996655a94c8e942a823f1421de42bf8335d24ba1f84c437b2ab11ca27', 'environment' => 2])
            ->assertSessionHas('status', 'messaging-connected');
        Http::assertSent(fn (HttpRequest $r) => str_contains($r->url(), '/api/Balance/?') && str_contains($r->url(), 'environment=2'));

        $this->notify($this->student('01001234567'), 'results_released', ['title' => 'Algebra quiz']);

        $d = $this->inTenant($this->a, fn () => MessageDelivery::query()->sole());
        $this->assertSame('sent', $d->status);
        $this->assertSame('7788', $d->provider_message_id);
        Http::assertSent(function (HttpRequest $r) {
            parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);

            return str_contains($r->url(), '/api/SMS/?') && $q['mobile'] === '201001234567' && $q['language'] === '2'
                && $q['username'] === 'alpha' && str_contains((string) $q['message'], 'Algebra quiz');
        });
    }

    public function test_a_wrong_sms_misr_password_fails_the_check_and_a_permanent_send_error_is_not_retried(): void
    {
        $this->misrCode = 1902;
        $this->connect($this->ownerOf($this->a), 'smsmisr', ['username' => 'alpha', 'password' => 'bad', 'sender' => 'Alpha', 'environment' => 1])
            ->assertSessionHas('status', 'messaging-failed');
        $account = $this->inTenant($this->a, fn () => IntegrationAccount::query()->sole());
        $this->assertSame('failed', $account->status);
        $this->assertStringContainsString('SMS Misr', (string) $account->last_error);

        // Activated by hand, then the account runs out of credit.
        $this->inTenant($this->a, fn () => $account->forceFill(['status' => 'active'])->save());
        $this->misrCode = 1903;
        $this->notify($this->student('01001234567'), 'results_released', ['title' => 'Quiz']);
        $this->assertSame('failed', $this->inTenant($this->a, fn () => MessageDelivery::query()->sole()->status));
    }

    public function test_only_one_sms_provider_at_a_time(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->connect($owner, 'cequens', ['api_token' => 'token', 'sender' => 'Alpha']);
        $this->connect($owner, 'smsmisr', ['username' => 'alpha', 'password' => 'p', 'sender' => 'Alpha', 'environment' => 1])
            ->assertSessionHasErrors('provider');
        $this->assertSame(['cequens'], $this->inTenant($this->a, fn () => IntegrationAccount::query()->pluck('provider')->all()));

        // The member settings offer SMS once, whichever provider sends it.
        $student = $this->student('01001234567');
        $this->actingAs($student)->get($this->host($this->a, '/notifications'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('channels', ['sms']));
    }

    public function test_gsm_detection(): void
    {
        $this->assertTrue(SmsText::isGsm('Results are out: Algebra quiz https://a.m3een.io/x'));
        $this->assertFalse(SmsText::isGsm('ظهرت النتائج'));
        $this->assertFalse(SmsText::isGsm('Emoji 🎉'));
    }

    /** @param array<string, mixed> $data */
    private function connect(User $owner, string $provider, array $data): TestResponse
    {
        return $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($this->a, '/manage/messaging/'.$provider), $data);
    }

    private function student(string $phone): User
    {
        $user = User::factory()->create(['phone' => PhoneNumbers::normalize($phone)]);
        $this->member($this->a, 'student', $user);
        $this->inTenant($this->a, fn () => DB::table('notification_preferences')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->a->id,
            'membership_id' => $this->membershipOf($this->a, $user)->id,
            'email_muted_types' => '[]',
            'sms_opted_in_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        return $user;
    }

    /** @param array<string, mixed> $data */
    private function notify(User $user, string $type, array $data): void
    {
        $this->inTenant($this->a, fn () => app(Notifier::class)->send(
            [$this->membershipOf($this->a, $user)->id], $type, $data, '/learn', email: false,
        ));
    }
}
