<?php

namespace Tests\Feature\Isolation;

use App\Modules\Integrations\Models\WebhookDelivery;
use App\Modules\Integrations\Models\WebhookEndpoint;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Marketing\Models\Coupon;
use App\Modules\Marketing\Models\MarketingLink;
use App\Modules\Messaging\Channels\TwilioSms;
use App\Modules\Messaging\Models\MessageDelivery;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Tenant isolation for every phase 8 table: page views, coupons and their
 * redemptions, tracking links, SMS/WhatsApp deliveries, and outgoing
 * webhooks. Row-level security hides other academies' rows, composite keys
 * refuse cross-academy references, every address answers 404 for another
 * academy's ids, and one academy's secrets cannot act for another.
 */
class GrowthIsolationTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private const array TABLES = [
        'page_views_daily', 'coupons', 'coupon_redemptions', 'marketing_links',
        'message_deliveries', 'webhook_endpoints', 'webhook_deliveries',
    ];

    private Tenant $a;

    private Tenant $b;

    /** @var array<string, string> */
    private array $bIds;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->a = $this->onPlan($this->academy('alpha'), 'business');
        $this->b = $this->onPlan($this->academy('bravo'), 'business');
        $this->bIds = $this->seedB();
    }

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

    public function test_every_address_answers_404_for_another_academys_ids(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->actingAs($owner)->withSession(['auth.password_confirmed_at' => time()]);
        $coupon = ['code' => 'X1X', 'kind' => 'percent', 'value' => 10, 'applies_to' => 'all'];

        $this->put($this->host($this->a, '/manage/marketing/coupons/'.$this->bIds['coupon']), $coupon)->assertNotFound();
        $this->put($this->host($this->a, '/manage/marketing/coupons/'.$this->bIds['coupon'].'/active'), ['is_active' => false])->assertNotFound();
        $this->delete($this->host($this->a, '/manage/marketing/coupons/'.$this->bIds['coupon']))->assertNotFound();
        $this->put($this->host($this->a, '/manage/marketing/links/'.$this->bIds['link']), ['name' => 'x', 'slug' => 'xx', 'target' => 'home'])->assertNotFound();
        $this->delete($this->host($this->a, '/manage/marketing/links/'.$this->bIds['link']))->assertNotFound();
        $this->put($this->host($this->a, '/manage/webhooks/'.$this->bIds['endpoint']), ['url' => 'https://example.com', 'events' => ['order.paid']])->assertNotFound();
        $this->put($this->host($this->a, '/manage/webhooks/'.$this->bIds['endpoint'].'/active'), ['is_active' => true])->assertNotFound();
        $this->post($this->host($this->a, '/manage/webhooks/'.$this->bIds['endpoint'].'/rotate'))->assertNotFound();
        $this->post($this->host($this->a, '/manage/webhooks/'.$this->bIds['endpoint'].'/test'))->assertNotFound();
        $this->post($this->host($this->a, '/manage/webhooks/deliveries/'.$this->bIds['webhook_delivery'].'/redeliver'))->assertNotFound();
        $this->delete($this->host($this->a, '/manage/webhooks/'.$this->bIds['endpoint']))->assertNotFound();

        // B's things are untouched.
        $this->assertTrue($this->inTenant($this->b, fn () => Coupon::query()->findOrFail($this->bIds['coupon'])->is_active));
        $this->assertSame(1, $this->inTenant($this->b, fn () => WebhookEndpoint::query()->count()));

        // A's pages show none of B's data.
        $this->get($this->host($this->a, '/manage/marketing'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('coupons', [])->where('links', []));
        $this->get($this->host($this->a, '/manage/webhooks'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('endpoints', [])->where('deliveries', []));
        $this->get($this->host($this->a, '/manage/messaging'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('twilio', null)->where('recent', []));
        $this->get($this->host($this->a, '/manage/analytics'))->assertOk()
            ->assertInertia(fn ($p) => $p->where('totals.visits', 0));
    }

    public function test_another_academys_coupon_code_and_link_slug_mean_nothing_here(): void
    {
        $course = $this->course($this->a, ['slug' => 'algebra', 'price_minor' => 50000, 'currency' => 'EGP']);
        $student = $this->member($this->a, 'student');

        $this->actingAs($student)->post($this->host($this->a, '/courses/algebra/buy'), ['coupon' => 'BRAVO100'])
            ->assertSessionHasErrors('coupon');
        $this->get($this->host($this->a, '/go/bravo-link'))->assertRedirect('/')->assertCookieMissing(MarketingLink::COOKIE);
        $this->assertSame(0, $this->inTenant($this->b, fn () => MarketingLink::query()->sole()->clicks));
        $this->assertNotNull($course);
    }

    public function test_composite_keys_refuse_cross_academy_references(): void
    {
        $memberA = $this->membershipOf($this->a, $this->ownerOf($this->a))->id;

        $attempts = [
            'coupon_redemptions → coupons' => fn () => DB::table('coupon_redemptions')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $this->a->id, 'coupon_id' => $this->bIds['coupon'],
                'membership_id' => $memberA, 'discount_minor' => 1, 'currency' => 'EGP',
            ]),
            'message_deliveries → integration_accounts' => fn () => DB::table('message_deliveries')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $this->a->id, 'membership_id' => $memberA, 'channel' => 'sms',
                'integration_account_id' => $this->bIds['account'], 'to_hint' => '…', 'created_at' => now(), 'updated_at' => now(),
            ]),
            'webhook_deliveries → webhook_endpoints' => fn () => DB::table('webhook_deliveries')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $this->a->id, 'endpoint_id' => $this->bIds['endpoint'],
                'event' => 'ping', 'payload' => '{}', 'created_at' => now(), 'updated_at' => now(),
            ]),
        ];

        foreach ($attempts as $name => $insert) {
            try {
                $this->inTenant($this->a, fn () => DB::transaction($insert));
                $this->fail("{$name}: a cross-academy reference was accepted.");
            } catch (QueryException $e) {
                $this->assertStringContainsString('foreign key', $e->getMessage(), $name);
            }
        }
    }

    public function test_one_academys_twilio_token_cannot_sign_for_another_academys_account(): void
    {
        $accountA = $this->inTenant($this->a, fn () => IntegrationAccount::query()->create([
            'provider' => 'twilio', 'status' => 'active',
            'credentials_enc' => ['account_sid' => 'AC'.str_repeat('1', 32), 'auth_token' => 'token-of-a'],
            'settings' => ['sender' => 'Alpha'],
        ]));

        // Signed with A's token, sent to B's account address: refused.
        $urlB = rtrim((string) config('app.url'), '/').'/webhooks/messaging/twilio/'.$this->bIds['account'];
        $params = ['MessageSid' => 'SMbravo', 'MessageStatus' => 'failed'];
        $this->post($urlB, $params, ['X-Twilio-Signature' => TwilioSms::signature('token-of-a', $urlB, $params)])->assertStatus(401);

        // Sent to A's address: accepted, but B's message with that id is not A's to change.
        $urlA = $accountA->messagingWebhookUrl();
        $this->post($urlA, $params, ['X-Twilio-Signature' => TwilioSms::signature('token-of-a', $urlA, $params)])->assertOk();
        $this->assertSame('sent', $this->inTenant($this->b, fn () => MessageDelivery::query()->sole()->status));

        // The provider in the address must match the account's own.
        $this->post(str_replace('/twilio/', '/whatsapp/', $urlA), $params)->assertStatus(401);
    }

    /** @return array<string, string> */
    private function seedB(): array
    {
        $course = $this->course($this->b, ['slug' => 'bravo-course'], 1);
        $owner = $this->ownerOf($this->b);

        return $this->inTenant($this->b, function () use ($course, $owner) {
            $member = $this->membershipOf($this->b, $owner);
            $coupon = Coupon::query()->create(['code' => 'BRAVO100', 'kind' => 'percent', 'value' => 100, 'applies_to' => 'all']);
            $link = MarketingLink::query()->create(['slug' => 'bravo-link', 'name' => 'B link', 'target' => 'home']);
            DB::table('coupon_redemptions')->insert([
                'id' => (string) Str::uuid7(), 'tenant_id' => $this->b->id, 'coupon_id' => $coupon->id,
                'membership_id' => $member->id, 'discount_minor' => 100, 'currency' => 'EGP',
            ]);
            DB::table('page_views_daily')->insert(['tenant_id' => $this->b->id, 'subject' => 'course', 'subject_id' => $course->id, 'day' => now()->toDateString(), 'views' => 7]);

            $account = IntegrationAccount::query()->create([
                'provider' => 'twilio', 'status' => 'active',
                'credentials_enc' => ['account_sid' => 'AC'.str_repeat('2', 32), 'auth_token' => 'token-of-b'],
                'settings' => ['sender' => 'Bravo'],
            ]);
            MessageDelivery::query()->create([
                'membership_id' => $member->id, 'channel' => 'sms', 'integration_account_id' => $account->id,
                'to_hint' => '…67', 'status' => 'sent', 'provider_message_id' => 'SMbravo',
            ]);

            $endpoint = WebhookEndpoint::query()->create(['url' => 'https://hooks.bravo.example/x', 'events' => ['order.paid'], 'secret_enc' => 'whsec_b']);
            $delivery = WebhookDelivery::query()->create([
                'endpoint_id' => $endpoint->id, 'event' => 'ping', 'payload' => ['data' => []], 'status' => 'delivered',
            ]);

            return [
                'coupon' => $coupon->id, 'link' => $link->id, 'account' => $account->id,
                'endpoint' => $endpoint->id, 'webhook_delivery' => $delivery->id,
            ];
        });
    }
}
