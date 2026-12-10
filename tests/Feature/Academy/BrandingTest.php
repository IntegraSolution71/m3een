<?php

namespace Tests\Feature\Academy;

use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Branding\Models\Page;
use App\Modules\Branding\Services\Theme;
use App\Modules\Files\Models\StoredFile;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * White-label branding: identity, colours, fonts, contact details, logo
 * and favicon files, and who may change them.
 */
class BrandingTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    private function valid(array $overrides = []): array
    {
        return [
            'name' => 'أكاديمية ألفا',
            'tagline' => 'تعلّم بثقة',
            'description' => null,
            'primary_color' => '#1d4ed8',
            'accent_color' => '#FACC15',
            'heading_font' => 'cairo',
            'body_font' => 'tajawal',
            'contact_email' => 'hello@alpha.example',
            'contact_phone' => '+20 100 000 0000',
            'contact_whatsapp' => '+201000000000',
            'contact_address' => 'القاهرة',
            'social_links' => ['facebook' => 'https://facebook.com/alpha', 'youtube' => ''],
            'show_m3een_footer' => false,
            ...$overrides,
        ];
    }

    public function test_a_new_academy_starts_with_default_branding(): void
    {
        $a = $this->academy('alpha');

        $settings = $this->inTenant($a, fn () => AcademySettings::query()->sole());

        $this->assertSame('#0F766E', $settings->primary_color);
        $this->assertSame('ibm-plex-sans-arabic', $settings->body_font);
        $this->assertTrue($settings->show_m3een_footer);
    }

    public function test_the_owner_updates_the_brand_and_every_page_on_the_academy_host_shows_it(): void
    {
        // Hiding "Powered by M3een" is a Professional plan feature.
        $a = $this->onPlan($this->academy('alpha'), 'professional');

        $this->actingAs($this->ownerOf($a))
            ->put($this->host($a, '/manage/branding'), $this->valid())
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'branding-saved');

        $settings = $this->inTenant($a, fn () => AcademySettings::query()->sole());
        $this->assertSame('#1D4ED8', $settings->primary_color, 'Colours are stored upper case.');
        $this->assertSame(['facebook' => 'https://facebook.com/alpha'], $settings->social_links);
        $this->assertSame('أكاديمية ألفا', $this->inTenant($a, fn () => Tenant::query()->findOrFail($a->id)->name));

        $this->get($this->host($a))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('site/page')
                ->where('brand.name', 'أكاديمية ألفا')
                ->where('brand.colors.primary', '#1D4ED8')
                ->where('brand.colors.primaryForeground', '#FFFFFF')
                ->where('brand.colors.accentForeground', '#000000')
                ->where('brand.fonts.heading', fn ($f) => str_starts_with($f, "'Cairo'"))
                ->where('brand.showM3eenFooter', false)
                ->where('brand.contact.whatsapp', '+201000000000'));

        // The login screen carries the academy brand too.
        $this->app['auth']->forgetGuards();
        $this->get($this->host($a, '/login'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('brand.name', 'أكاديمية ألفا'));
    }

    public function test_the_central_site_and_other_academies_do_not_get_the_brand(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        $this->actingAs($this->ownerOf($a))->put($this->host($a, '/manage/branding'), $this->valid());

        $this->get($this->central('/'))->assertInertia(fn (AssertableInertia $page) => $page->where('brand', null));
        $this->get($this->host($b))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('brand.name', 'Bravo Academy')
            ->where('brand.colors.primary', '#0F766E'));
    }

    public function test_unsafe_or_invalid_values_are_refused(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        foreach ([
            'primary_color' => ['red', '#12345', 'url(javascript:alert(1))', '#1234567'],
            'heading_font' => ['Comic Sans', "x'; } body { background: red"],
            'social_links' => [['facebook' => 'javascript:alert(1)'], ['facebook' => 'http://insecure.example'], ['myspace' => 'https://myspace.com/x']],
            'contact_phone' => ['call me'],
            'contact_email' => ['not-an-email'],
        ] as $field => $values) {
            foreach ($values as $value) {
                $this->actingAs($owner)
                    ->from($this->host($a, '/manage/branding'))
                    ->put($this->host($a, '/manage/branding'), $this->valid([$field => $value]))
                    ->assertSessionHasErrors();
            }
        }

        $this->assertSame('#0F766E', $this->inTenant($a, fn () => AcademySettings::query()->sole()->primary_color));
    }

    public function test_only_people_with_the_settings_permission_can_change_branding(): void
    {
        $a = $this->academy('alpha');
        $admin = $this->member($a, 'academy_admin');
        $teacher = $this->member($a, 'teacher');
        $student = $this->member($a, 'student');

        $this->actingAs($admin)->get($this->host($a, '/manage/branding'))->assertOk();

        foreach ([$teacher, $student] as $user) {
            $this->actingAs($user)->get($this->host($a, '/manage/branding'))->assertForbidden();
            $this->actingAs($user)->put($this->host($a, '/manage/branding'), $this->valid())->assertForbidden();
            $this->actingAs($user)->post($this->host($a, '/manage/branding/logo'), ['file' => UploadedFile::fake()->image('l.png')])->assertForbidden();
        }

        // A member of another academy is not a member here at all.
        $b = $this->academy('bravo');
        $this->actingAs($this->ownerOf($b))->put($this->host($a, '/manage/branding'), $this->valid())->assertForbidden();
    }

    public function test_the_logo_is_stored_under_the_academys_prefix_and_served_only_from_its_host(): void
    {
        Storage::fake('local');
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        $this->actingAs($this->ownerOf($a))
            ->post($this->host($a, '/manage/branding/logo'), ['file' => UploadedFile::fake()->image('logo.png', 400, 120)])
            ->assertSessionHasNoErrors();

        $file = $this->inTenant($a, fn () => AcademySettings::query()->sole()->logo);
        $this->assertStringStartsWith("tenants/{$a->id}/logo/", $file->storage_key);
        Storage::disk('local')->assertExists($file->storage_key);

        $this->app['auth']->forgetGuards();
        $this->get($this->host($a, "/brand-assets/{$file->id}"))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->get($this->host($b, "/brand-assets/{$file->id}"))->assertNotFound();

        $this->get($this->host($a))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('brand.logoUrl', "/brand-assets/{$file->id}"));
    }

    public function test_replacing_or_removing_the_logo_deletes_the_old_file(): void
    {
        Storage::fake('local');
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $this->actingAs($owner)->post($this->host($a, '/manage/branding/logo'), ['file' => UploadedFile::fake()->image('one.png', 100, 100)]);
        $first = $this->inTenant($a, fn () => AcademySettings::query()->sole()->logo);

        $this->actingAs($owner)->post($this->host($a, '/manage/branding/logo'), ['file' => UploadedFile::fake()->image('two.png', 100, 100)]);
        $second = $this->inTenant($a, fn () => AcademySettings::query()->sole()->logo);

        $this->assertNotSame($first->id, $second->id);
        Storage::disk('local')->assertMissing($first->storage_key);
        $this->assertSame(1, $this->inTenant($a, fn () => StoredFile::query()->count()));

        $this->actingAs($owner)->delete($this->host($a, '/manage/branding/logo'))->assertSessionHasNoErrors();
        Storage::disk('local')->assertMissing($second->storage_key);
        $this->assertNull($this->inTenant($a, fn () => AcademySettings::query()->sole()->logo_file_id));
    }

    public function test_svg_and_oversized_files_are_refused(): void
    {
        Storage::fake('local');
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $svg = UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->actingAs($owner)->from($this->host($a, '/manage/branding'))
            ->post($this->host($a, '/manage/branding/logo'), ['file' => $svg])
            ->assertSessionHasErrors('file');

        $this->actingAs($owner)->from($this->host($a, '/manage/branding'))
            ->post($this->host($a, '/manage/branding/favicon'), ['file' => UploadedFile::fake()->image('big.png')->size(5000)])
            ->assertSessionHasErrors('file');

        $this->assertSame(0, $this->inTenant($a, fn () => StoredFile::query()->count()));
    }

    public function test_a_file_row_cannot_point_outside_its_academys_prefix(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        $this->expectException(QueryException::class);

        $this->inTenant($a, fn () => StoredFile::query()->create([
            'disk' => 'local',
            'storage_key' => "tenants/{$b->id}/logo/stolen.png",
            'purpose' => 'logo',
            'mime' => 'image/png',
            'size_bytes' => 1,
        ]));
    }

    public function test_text_colour_is_chosen_for_contrast(): void
    {
        $this->assertSame('#FFFFFF', Theme::readableTextOn('#0F766E'));
        $this->assertSame('#000000', Theme::readableTextOn('#FACC15'));
        $this->assertSame('#000000', Theme::readableTextOn('#FFFFFF'));
        $this->assertGreaterThanOrEqual(4.5, Theme::contrast('#0F766E', Theme::readableTextOn('#0F766E')));
    }

    public function test_branding_rows_are_isolated_between_academies(): void
    {
        $a = $this->academy('alpha');
        $this->academy('bravo');

        $this->assertSame(1, $this->inTenant($a, fn () => AcademySettings::withoutTenantScope()->count()));
        $this->assertSame(3, $this->inTenant($a, fn () => Page::withoutTenantScope()->count()));
    }
}
