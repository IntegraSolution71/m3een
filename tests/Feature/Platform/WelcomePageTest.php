<?php

namespace Tests\Feature\Platform;

use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Platform\Models\PlatformSetting;
use App\Modules\Platform\Services\PlatformSettings;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The M3een website on app.m3een.io: plans from the catalogue (prices only
 * when staff publish them) and a showcase of academies that opted in.
 */
class WelcomePageTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    public function test_plans_are_listed_without_draft_prices_until_staff_publish_them(): void
    {
        $this->get($this->central())->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->component('welcome')
            ->where('showPrices', false)
            ->where('plans.0.code', 'basic')
            ->where('plans.0.prices', [])
            ->where('plans.3.custom', true)
            ->where('plans.0.limits.max_active_students', 300));

        PlatformSetting::query()->create(['key' => 'public_pricing', 'value' => true]);
        $this->app->forgetInstance(PlatformSettings::class);

        $this->get($this->central())->assertInertia(fn (AssertableInertia $p) => $p
            ->where('showPrices', true)
            ->where('plans.0.prices.0.currency', 'EGP')
            ->where('plans.3.prices', []));
    }

    public function test_only_academies_that_opted_in_and_are_usable_are_showcased(): void
    {
        $shown = $this->academy('alpha');
        $this->course($shown);
        $hidden = $this->academy('bravo');
        $suspended = $this->academy('charlie');
        $this->inTenant($shown, fn () => AcademySettings::query()->sole()->update(['show_in_showcase' => true, 'tagline' => 'Learn well']));
        $this->inTenant($suspended, fn () => AcademySettings::query()->sole()->update(['show_in_showcase' => true]));
        $this->inTenant($suspended, fn () => Tenant::query()->whereKey($suspended->id)->update(['status' => 'suspended']));

        $this->get($this->central())->assertInertia(fn (AssertableInertia $p) => $p
            ->has('showcase', 1)
            ->where('showcase.0.name', $shown->name)
            ->where('showcase.0.tagline', 'Learn well')
            ->where('showcase.0.courses', 1)
            ->where('showcase.0.url', fn (string $url) => str_contains($url, '://alpha.'))
            ->missing('showcase.0.slug'));

        $this->assertNotNull($hidden);
    }

    public function test_an_academy_host_still_serves_the_academy_homepage(): void
    {
        $a = $this->academy('alpha');
        $this->get($this->host($a))->assertInertia(fn (AssertableInertia $p) => $p->component('site/page'));
    }
}
