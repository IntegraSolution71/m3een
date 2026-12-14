<?php

namespace Tests\Feature\Marketing;

use App\Models\User;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Marketing\Models\MarketingLink;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesPayments;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Tracking links, first-party page views, and the academy's own Google
 * Analytics and Meta Pixel ids (phase 8).
 */
class TrackingTest extends TestCase
{
    use CreatesCourses, CreatesPayments, CreatesTenants, RefreshDatabase;

    private const string BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/131.0 Safari/537.36';

    private Tenant $a;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->a = $this->onPlan($this->academy('alpha'), 'basic');
    }

    public function test_a_tracking_link_counts_the_click_and_is_kept_on_the_order(): void
    {
        $this->fakePaymob();
        $this->gatewayAccount($this->a);
        $course = $this->course($this->a, ['slug' => 'algebra', 'price_minor' => 50000, 'currency' => 'EGP']);
        $owner = $this->ownerOf($this->a);

        $this->actingAs($owner)->post($this->host($this->a, '/manage/marketing/links'), [
            'name' => 'Facebook summer', 'slug' => 'FB-Summer', 'target' => 'course', 'course_id' => $course->id,
            'utm_source' => 'facebook', 'utm_campaign' => 'summer',
        ])->assertSessionHasNoErrors();
        $link = $this->inTenant($this->a, fn () => MarketingLink::query()->sole());
        $this->assertSame('fb-summer', $link->slug);

        $response = $this->get($this->host($this->a, '/go/fb-summer'));
        $response->assertRedirect('/courses/algebra?utm_source=facebook&utm_campaign=summer');
        $response->assertCookie(MarketingLink::COOKIE);
        $this->assertSame(1, $this->inTenant($this->a, fn () => $link->refresh()->clicks));

        $student = User::factory()->create();
        $this->withCookie(MarketingLink::COOKIE, $link->id)->actingAs($student)
            ->post($this->host($this->a, '/courses/algebra/buy'), [], ['X-Inertia' => 'true'])->assertStatus(409);
        $this->assertSame($link->id, $this->latestOrder($this->a)->marketing_link_id);
    }

    public function test_an_unknown_or_paused_link_goes_home_and_counts_nothing(): void
    {
        $link = $this->inTenant($this->a, fn () => MarketingLink::query()->create(['slug' => 'paused', 'name' => 'P', 'is_active' => false]));

        $this->get($this->host($this->a, '/go/paused'))->assertRedirect('/');
        $this->get($this->host($this->a, '/go/nothing-here'))->assertRedirect('/');
        $this->assertSame(0, $this->inTenant($this->a, fn () => $link->refresh()->clicks));
    }

    public function test_page_views_are_counted_per_day_without_robots_or_staff(): void
    {
        $course = $this->course($this->a, ['slug' => 'algebra']);

        $this->withHeader('User-Agent', self::BROWSER)->get($this->host($this->a, '/courses/algebra'))->assertOk();
        $this->withHeader('User-Agent', self::BROWSER)->get($this->host($this->a, '/courses/algebra'))->assertOk();
        $this->withHeader('User-Agent', self::BROWSER)->get($this->host($this->a, '/'))->assertOk();
        $this->withHeader('User-Agent', 'Googlebot/2.1')->get($this->host($this->a, '/courses/algebra'))->assertOk();
        $this->withHeader('User-Agent', self::BROWSER)->actingAs($this->ownerOf($this->a))->get($this->host($this->a, '/courses/algebra'))->assertOk();

        $rows = $this->inTenant($this->a, fn () => DB::table('page_views_daily')->orderBy('subject')->get(['subject', 'subject_id', 'views'])->map(fn ($r) => [$r->subject, $r->subject_id, $r->views])->all());
        $this->assertSame([['course', $course->id, 2], ['home', '00000000-0000-0000-0000-000000000000', 1]], $rows);
    }

    public function test_pixel_ids_reach_public_pages_only_and_only_on_a_plan_with_marketing_tools(): void
    {
        $owner = $this->ownerOf($this->a);
        $this->course($this->a, ['slug' => 'algebra']);

        $this->actingAs($owner)->put($this->host($this->a, '/manage/marketing/tracking'), ['ga_measurement_id' => 'G-<script>', 'meta_pixel_id' => '12ab'])
            ->assertSessionHasErrors(['ga_measurement_id', 'meta_pixel_id']);
        $this->actingAs($owner)->put($this->host($this->a, '/manage/marketing/tracking'), ['ga_measurement_id' => 'G-ABC123XYZ', 'meta_pixel_id' => '1234567890'])
            ->assertSessionHasNoErrors();

        $this->get($this->host($this->a, '/courses/algebra'))
            ->assertInertia(fn ($p) => $p->where('tracking.ga', 'G-ABC123XYZ')->where('tracking.pixel', '1234567890'));
        // Never on management or learning pages.
        $this->actingAs($owner)->get($this->host($this->a, '/manage/marketing'))->assertInertia(fn ($p) => $p->where('tracking', null));

        // Without marketing tools on the plan, nothing is loaded.
        $b = $this->academy('beta');
        $this->inTenant($b, fn () => AcademySettings::current()->forceFill(['ga_measurement_id' => 'G-ABC123XYZ'])->save());
        $this->get($this->host($b, '/'))->assertInertia(fn ($p) => $p->where('tracking', null));
    }
}
