<?php

namespace Tests\Feature\Messaging;

use App\Models\User;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Messaging\Channels\TwilioSms;
use App\Modules\Messaging\Channels\WhatsAppCloud;
use App\Modules\Messaging\Models\MessageDelivery;
use App\Modules\Messaging\Services\PhoneNumbers;
use App\Modules\Messaging\Services\QuietHours;
use App\Modules\Notifications\Services\Notifier;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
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
 * SMS (Twilio) and WhatsApp (Meta Cloud API) on the academy's own accounts
 * (phase 8): connecting, opt-in, sending, quiet hours and signed status
 * callbacks.
 */
class MessagingTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private Tenant $a;

    /** @var array{0: int, 1: string}|null */
    private ?array $twilioError = null;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        Http::preventStrayRequests();
        Http::fake([
            'api.twilio.com/*' => fn (HttpRequest $r) => $this->twilioError !== null
                ? Http::response(['message' => $this->twilioError[1]], $this->twilioError[0])
                : (str_ends_with($r->url(), '/Messages.json')
                    ? Http::response(['sid' => 'SM'.str_repeat('a', 32)], 201)
                    : Http::response(['friendly_name' => 'Alpha Twilio'])),
            'graph.facebook.com/*/messages' => Http::response(['messages' => [['id' => 'wamid.ABC']]]),
            'graph.facebook.com/*' => Http::response(['verified_name' => 'Alpha', 'display_phone_number' => '+20 100 000 0000']),
        ]);
        $this->a = $this->academy('alpha');
    }

    public function test_phone_numbers_are_normalized_to_e164(): void
    {
        $this->assertSame('+201001234567', PhoneNumbers::normalize('01001234567'));
        $this->assertSame('+201001234567', PhoneNumbers::normalize('+20 100 123 4567'));
        $this->assertSame('+201001234567', PhoneNumbers::normalize('٠١٠٠١٢٣٤٥٦٧'));
        $this->assertSame('+201001234567', PhoneNumbers::normalize('00201001234567'));
        $this->assertNull(PhoneNumbers::normalize('hello'));
        $this->assertNull(PhoneNumbers::normalize('123'));
        $this->assertStringEndsWith('67', PhoneNumbers::hint('+201001234567'));
        $this->assertStringNotContainsString('1234', PhoneNumbers::hint('+201001234567'));
    }

    public function test_an_owner_connects_twilio_and_the_token_never_reaches_the_browser(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->connectTwilio($owner)->assertSessionHas('status', 'messaging-connected');

        $account = $this->inTenant($this->a, fn () => IntegrationAccount::query()->sole());
        $this->assertSame('active', $account->status);
        $this->assertSame('MG'.str_repeat('b', 32), $account->external_account_email);
        $raw = $this->inTenant($this->a, fn () => DB::table('integration_accounts')->value('credentials_enc'));
        $this->assertStringNotContainsString('twilio-auth-token', (string) $raw);

        $page = $this->actingAs($owner)->get($this->host($this->a, '/manage/messaging'))->assertOk()
            ->assertInertia(fn ($p) => $p->component('manage/messaging')
                ->where('twilio.status', 'active')
                ->where('twilio.has_secret', true)
                ->where('twilio.webhook_url', fn ($url) => str_ends_with($url, '/webhooks/messaging/twilio/'.$account->id))
                ->where('whatsapp', null));
        $this->assertStringNotContainsString('twilio-auth-token', $page->getContent());

        // Staff without settings.manage cannot see or change it.
        $teacher = $this->member($this->a, 'teacher');
        $this->actingAs($teacher)->get($this->host($this->a, '/manage/messaging'))->assertForbidden();
    }

    public function test_a_rejected_twilio_account_is_kept_as_failed(): void
    {
        $this->twilioError = [401, 'Authenticate'];
        $owner = $this->ownerOf($this->a);
        $this->connectTwilio($owner)->assertSessionHas('status', 'messaging-failed');

        $account = $this->inTenant($this->a, fn () => IntegrationAccount::query()->sole());
        $this->assertSame('failed', $account->status);
        $this->assertSame('Twilio: Authenticate', $account->last_error);
    }

    public function test_opted_in_members_get_an_sms_and_others_do_not(): void
    {
        $this->connectTwilio($this->ownerOf($this->a));
        $yes = $this->student('01001234567', sms: true);
        $no = $this->student('01007654321', sms: false);
        $muted = $this->student('01005555555', sms: true, muted: ['results_released']);

        $this->notify([$yes, $no, $muted], 'results_released', ['title' => 'Algebra quiz']);

        $deliveries = $this->inTenant($this->a, fn () => MessageDelivery::query()->get());
        $this->assertCount(1, $deliveries);
        $d = $deliveries->sole();
        $this->assertSame('sms', $d->channel);
        $this->assertSame('sent', $d->status);
        $this->assertSame('SM'.str_repeat('a', 32), $d->provider_message_id);
        $this->assertNotNull($d->sent_at);
        $this->assertStringNotContainsString('1234', (string) $d->to_hint);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/Messages.json')
            && $r['To'] === '+201001234567'
            && $r['MessagingServiceSid'] === 'MG'.str_repeat('b', 32)
            && str_contains($r['Body'], 'ظهرت النتائج: Algebra quiz')
            && str_ends_with($r['StatusCallback'], '/webhooks/messaging/twilio/'.$d->integration_account_id));
    }

    public function test_types_outside_the_list_and_a_disabled_account_send_nothing(): void
    {
        $this->connectTwilio($this->ownerOf($this->a));
        $student = $this->student('01001234567', sms: true);

        $this->notify([$student], 'announcement', ['title' => 'Hello']); // only with send_messages
        $this->assertSame(0, $this->inTenant($this->a, fn () => MessageDelivery::query()->count()));

        $this->inTenant($this->a, fn () => IntegrationAccount::query()->update(['is_enabled' => false]));
        $this->notify([$student], 'results_released', ['title' => 'Quiz']);
        $this->assertSame(0, $this->inTenant($this->a, fn () => MessageDelivery::query()->count()));
    }

    public function test_opting_in_needs_a_valid_mobile_number(): void
    {
        $student = User::factory()->create(['phone' => null]);
        $this->member($this->a, 'student', $student);

        $this->actingAs($student)->put($this->host($this->a, '/notifications/messaging'), ['phone' => '', 'sms' => true, 'whatsapp' => false])
            ->assertSessionHasErrors('phone');
        $this->actingAs($student)->put($this->host($this->a, '/notifications/messaging'), ['phone' => 'abc', 'sms' => false, 'whatsapp' => false])
            ->assertSessionHasErrors('phone');
        $this->actingAs($student)->put($this->host($this->a, '/notifications/messaging'), ['phone' => '0100 123 4567', 'sms' => false, 'whatsapp' => true])
            ->assertSessionHasNoErrors();

        $this->assertSame('+201001234567', $student->refresh()->phone);
        $pref = $this->inTenant($this->a, fn () => DB::table('notification_preferences')->sole());
        $this->assertNull($pref->sms_opted_in_at);
        $this->assertNotNull($pref->whatsapp_opted_in_at);
    }

    public function test_announcement_sms_waits_for_quiet_hours_and_is_released_later(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->connectTwilio($owner);
        $student = $this->student('01001234567', sms: true);

        // Thursday 23:30 Cairo time: after the 21:00 curfew, and Friday and
        // Saturday are days off, so it waits until Sunday 09:00.
        $this->travelTo(CarbonImmutable::parse('2026-12-17 23:30', 'Africa/Cairo'));
        $this->actingAs($owner)->post($this->host($this->a, '/manage/announcements'), [
            'audience' => 'students', 'title' => 'Summer offer', 'body' => 'Join now', 'send_email' => false, 'send_messages' => true,
        ])->assertSessionHasNoErrors();

        $d = $this->inTenant($this->a, fn () => MessageDelivery::query()->sole());
        $this->assertSame('queued', $d->status);
        $this->assertTrue($d->not_before->equalTo(CarbonImmutable::parse('2026-12-20 09:00', 'Africa/Cairo')));
        Http::assertNotSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/Messages.json'));

        $this->artisan('m3een:messages-release')->assertSuccessful();
        $this->assertSame('queued', $this->inTenant($this->a, fn () => $d->refresh()->status));

        $this->travelTo(CarbonImmutable::parse('2026-12-20 09:05', 'Africa/Cairo'));
        $this->artisan('m3een:messages-release')->assertSuccessful();
        $this->assertSame('sent', $this->inTenant($this->a, fn () => $d->refresh()->status));
        Http::assertSentCount(2); // account check + one message

        $this->assertNotNull($student);
    }

    public function test_quiet_hours_only_apply_to_listed_countries(): void
    {
        $quiet = app(QuietHours::class);
        $night = CarbonImmutable::parse('2026-12-15 22:00', 'Africa/Cairo');
        $this->assertNotNull($quiet->holdUntil('+201001234567', $night));
        $this->assertNull($quiet->holdUntil('+447700900123', $night));
        $this->assertNull($quiet->holdUntil('+201001234567', CarbonImmutable::parse('2026-12-15 10:00', 'Africa/Cairo')));
    }

    public function test_twilio_status_callbacks_need_a_valid_signature_and_only_move_forward(): void
    {
        $this->connectTwilio($this->ownerOf($this->a));
        $this->student('01001234567', sms: true);
        $this->notify([$this->latestStudent], 'results_released', ['title' => 'Quiz']);
        $account = $this->inTenant($this->a, fn () => IntegrationAccount::query()->sole());
        $url = $account->messagingWebhookUrl();
        $sid = 'SM'.str_repeat('a', 32);

        $params = ['MessageSid' => $sid, 'MessageStatus' => 'delivered'];
        $this->post($url, $params, ['X-Twilio-Signature' => 'bad'])->assertStatus(401);
        $this->post($url, $params)->assertStatus(401);
        $this->assertSame('sent', $this->delivery()->status);

        $this->post($url, $params, ['X-Twilio-Signature' => TwilioSms::signature('twilio-auth-token', $url, $params)])->assertOk();
        $this->assertSame('delivered', $this->delivery()->status);
        $this->assertNotNull($this->delivery()->delivered_at);

        // A late "sent" callback does not move it back.
        $late = ['MessageSid' => $sid, 'MessageStatus' => 'sent'];
        $this->post($url, $late, ['X-Twilio-Signature' => TwilioSms::signature('twilio-auth-token', $url, $late)])->assertOk();
        $this->assertSame('delivered', $this->delivery()->status);

        // An unknown account id is refused.
        $this->post(str_replace($account->id, (string) Str::uuid(), $url), $params)->assertStatus(401);
    }

    public function test_whatsapp_sends_the_approved_template_and_handles_meta_callbacks(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($this->a, '/manage/messaging/whatsapp'), [
                'access_token' => 'meta-access-token',
                'app_secret' => 'meta-app-secret',
                'phone_number_id' => '1234567890',
                'template_name' => 'academy_update',
                'template_language' => 'ar',
            ])->assertSessionHas('status', 'messaging-connected');
        $account = $this->inTenant($this->a, fn () => IntegrationAccount::query()->sole());
        $url = $account->messagingWebhookUrl();

        // Meta's handshake: only the right verify token is echoed back.
        $token = $account->credentials_enc['verify_token'];
        $this->get($url.'?hub.mode=subscribe&hub.verify_token=wrong&hub.challenge=42')->assertForbidden();
        $this->get($url.'?hub.mode=subscribe&hub.verify_token='.$token.'&hub.challenge=42')->assertOk()->assertSeeText('42');

        $this->student('01001234567', whatsapp: true);
        $this->notify([$this->latestStudent], 'results_released', ['title' => "Quiz\n\n  one"]);

        Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), '/1234567890/messages')
            && $r['to'] === '201001234567'
            && $r['type'] === 'template'
            && $r['template']['name'] === 'academy_update'
            && $r['template']['language']['code'] === 'ar'
            && count($r['template']['components'][0]['parameters']) === 3
            && ! str_contains($r['template']['components'][0]['parameters'][1]['text'], "\n")
            && $r->hasHeader('Authorization', 'Bearer meta-access-token'));
        $this->assertSame('wamid.ABC', $this->delivery()->provider_message_id);

        $body = json_encode(['entry' => [['changes' => [['value' => ['statuses' => [
            ['id' => 'wamid.ABC', 'status' => 'failed', 'errors' => [['title' => 'Re-engagement message']]],
        ]]]]]]]);
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'wrong')], $body)->assertStatus(401);
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE_256' => 'sha256='.hash_hmac('sha256', $body, 'meta-app-secret')], $body)->assertOk();
        $this->assertSame('failed', $this->delivery()->status);
        $this->assertSame('WhatsApp: Re-engagement message', $this->delivery()->error);

        $this->assertSame('-', WhatsAppCloud::param("  \n "));
    }

    public function test_a_permanent_provider_error_marks_the_message_failed(): void
    {
        $this->connectTwilio($this->ownerOf($this->a));
        $this->twilioError = [400, 'Invalid To number'];
        $this->student('01001234567', sms: true);
        $this->notify([$this->latestStudent], 'results_released', ['title' => 'Quiz']);

        $this->assertSame('failed', $this->delivery()->status);
        $this->assertSame('Twilio: Invalid To number', $this->delivery()->error);
    }

    public function test_a_member_without_a_phone_is_skipped(): void
    {
        $this->connectTwilio($this->ownerOf($this->a));
        $this->student('01001234567', sms: true);
        $this->latestStudent->forceFill(['phone' => null])->save();
        $this->notify([$this->latestStudent], 'results_released', ['title' => 'Quiz']);

        $this->assertSame('skipped', $this->delivery()->status);
    }

    private User $latestStudent;

    private function connectTwilio(User $owner): TestResponse
    {
        return $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()])
            ->put($this->host($this->a, '/manage/messaging/twilio'), [
                'account_sid' => 'AC'.str_repeat('0a', 16),
                'auth_token' => 'twilio-auth-token',
                'messaging_service_sid' => 'MG'.str_repeat('b', 32),
            ])->assertRedirect();
    }

    /** @param list<string> $muted */
    private function student(string $phone, bool $sms = false, bool $whatsapp = false, array $muted = []): User
    {
        $user = User::factory()->create(['phone' => PhoneNumbers::normalize($phone)]);
        $this->member($this->a, 'student', $user);
        $this->inTenant($this->a, function () use ($user, $sms, $whatsapp, $muted) {
            DB::table('notification_preferences')->insert([
                'id' => (string) Str::uuid7(),
                'tenant_id' => $this->a->id,
                'membership_id' => $this->membershipOf($this->a, $user)->id,
                'email_muted_types' => json_encode($muted),
                'sms_opted_in_at' => $sms ? now() : null,
                'whatsapp_opted_in_at' => $whatsapp ? now() : null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return $this->latestStudent = $user;
    }

    /** @param list<User> $users */
    private function notify(array $users, string $type, array $data): void
    {
        $this->inTenant($this->a, fn () => app(Notifier::class)->send(
            array_map(fn (User $u) => $this->membershipOf($this->a, $u)->id, $users),
            $type,
            $data,
            '/learn',
            email: false,
        ));
    }

    private function delivery(): MessageDelivery
    {
        return $this->inTenant($this->a, fn () => MessageDelivery::query()->sole());
    }
}
