<?php

namespace Tests\Feature\Academy;

use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Branding\Models\Page;
use App\Modules\Branding\Services\PageBlocks;
use App\Modules\People\Models\TeacherProfile;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesCourses;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Ready-made website templates (Classic, Bold, Minimal, School, Creator):
 * the owner picks one under Branding, every public page follows it, content
 * is never lost, and one academy's choice never reaches another.
 */
class SiteTemplatesTest extends TestCase
{
    use CreatesCourses, CreatesTenants, RefreshDatabase;

    private function template(Tenant $tenant): string
    {
        return $this->inTenant($tenant, fn () => AcademySettings::query()->sole()->site_template);
    }

    public function test_a_new_academy_uses_the_classic_template_and_pages_receive_it(): void
    {
        $a = $this->academy('alpha');

        $this->assertSame('classic', $this->template($a));
        $this->get($this->host($a))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
            ->where('brand.template', 'classic'));
    }

    public function test_the_owner_switches_template_and_every_public_page_and_sign_in_follow_it(): void
    {
        $a = $this->academy('alpha');
        $course = $this->course($a);

        $this->actingAs($this->ownerOf($a))
            ->get($this->host($a, '/manage/branding'))
            ->assertInertia(fn (AssertableInertia $p) => $p
                ->where('settings.site_template', 'classic')
                ->where('templates', fn ($list) => collect($list)->pluck('key')->all() === ['classic', 'bold', 'minimal', 'school']));

        $this->put($this->host($a, '/manage/branding/template'), ['template' => 'bold'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status', 'template-saved');
        $this->app['auth']->forgetGuards();

        $this->assertSame('bold', $this->template($a));
        foreach (['/', '/courses', '/courses/'.$course->slug, '/teachers', '/about', '/login', '/register'] as $path) {
            $this->get($this->host($a, $path))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
                ->where('brand.template', 'bold'));
        }
    }

    public function test_templates_not_made_for_the_academy_type_are_refused(): void
    {
        $school = $this->academy('alpha');
        $teacher = $this->academy('bravo', Tenant::TYPE_INDIVIDUAL);

        $this->actingAs($this->ownerOf($school))
            ->put($this->host($school, '/manage/branding/template'), ['template' => 'creator'])
            ->assertSessionHasErrors('template');
        $this->actingAs($this->ownerOf($teacher))
            ->put($this->host($teacher, '/manage/branding/template'), ['template' => 'school'])
            ->assertSessionHasErrors('template');
        $this->actingAs($this->ownerOf($teacher))
            ->put($this->host($teacher, '/manage/branding/template'), ['template' => 'nope'])
            ->assertSessionHasErrors('template');

        $this->actingAs($this->ownerOf($teacher))
            ->put($this->host($teacher, '/manage/branding/template'), ['template' => 'creator'])
            ->assertSessionHasNoErrors();

        $this->assertSame('classic', $this->template($school));
        $this->assertSame('creator', $this->template($teacher));
    }

    public function test_switching_keeps_colours_and_fonts_unless_the_owner_takes_the_templates_style(): void
    {
        $a = $this->academy('alpha');
        $this->inTenant($a, fn () => AcademySettings::query()->sole()->update(['primary_color' => '#123456']));

        $this->actingAs($this->ownerOf($a))->put($this->host($a, '/manage/branding/template'), ['template' => 'school']);
        $this->assertSame('#123456', $this->inTenant($a, fn () => AcademySettings::query()->sole()->primary_color));

        $this->actingAs($this->ownerOf($a))->put($this->host($a, '/manage/branding/template'), ['template' => 'school', 'apply_style' => true]);
        $settings = $this->inTenant($a, fn () => AcademySettings::query()->sole());
        $style = config('m3een.site_templates.school.style');
        $this->assertSame($style['primary_color'], $settings->primary_color);
        $this->assertSame($style['secondary_color'], $settings->secondary_color);
        $this->assertSame($style['accent_color'], $settings->accent_color);
        $this->assertSame($style['heading_font'], $settings->heading_font);
    }

    public function test_arranging_the_homepage_reorders_every_language_without_losing_a_section(): void
    {
        $a = $this->academy('alpha');
        $before = $this->inTenant($a, fn () => Page::query()->where('slug', 'home')->get()->mapWithKeys(fn (Page $p) => [$p->locale => $p->blocks])->all());
        $this->assertNotEmpty($before);

        $this->actingAs($this->ownerOf($a))
            ->put($this->host($a, '/manage/branding/template'), ['template' => 'bold', 'arrange_home' => true])
            ->assertSessionHasNoErrors();

        $order = config('m3een.site_templates.bold.order');
        foreach ($this->inTenant($a, fn () => Page::query()->where('slug', 'home')->get()) as $page) {
            $old = $before[$page->locale];
            $this->assertCount(count($old), $page->blocks);
            // Same sections, same content: only the order differs.
            $this->assertEqualsCanonicalizing(
                array_map('json_encode', $old),
                array_map('json_encode', $page->blocks),
            );
            $ranks = array_map(fn (array $b) => array_search($b['type'], $order, true), $page->blocks);
            $named = array_values(array_filter($ranks, fn ($r) => $r !== false));
            $sorted = $named;
            sort($sorted);
            $this->assertSame($sorted, $named);
            $this->assertSame('hero', $page->blocks[0]['type']);
            $this->assertSame('stats', $page->blocks[1]['type']);
        }
    }

    public function test_arrange_keeps_unknown_types_and_repeats_in_their_order_at_the_end(): void
    {
        $blocks = [
            ['type' => 'text', 'heading' => 'A'],
            ['type' => 'courses', 'heading' => '1'],
            ['type' => 'hero'],
            ['type' => 'courses', 'heading' => '2'],
            ['type' => 'contact'],
        ];

        $arranged = PageBlocks::arrange($blocks, ['hero', 'courses']);

        $this->assertSame(
            ['hero', 'courses', 'courses', 'text', 'contact'],
            array_column($arranged, 'type'),
        );
        $this->assertSame(['1', '2'], array_column(array_slice($arranged, 1, 2), 'heading'));
    }

    public function test_only_settings_managers_of_this_academy_can_change_the_template(): void
    {
        $a = $this->academy('alpha');
        $b = $this->academy('bravo');

        foreach ([$this->member($a, 'teacher'), $this->member($a, 'student'), $this->ownerOf($b)] as $user) {
            $this->actingAs($user)
                ->put($this->host($a, '/manage/branding/template'), ['template' => 'minimal'])
                ->assertForbidden();
        }

        // The owner of bravo changing their own template leaves alpha alone.
        $this->actingAs($this->ownerOf($b))
            ->put($this->host($b, '/manage/branding/template'), ['template' => 'minimal', 'arrange_home' => true, 'apply_style' => true])
            ->assertSessionHasNoErrors();
        $this->app['auth']->forgetGuards();

        $this->assertSame('classic', $this->template($a));
        $this->get($this->host($a))->assertInertia(fn (AssertableInertia $p) => $p->where('brand.template', 'classic'));
        $this->get($this->host($b))->assertInertia(fn (AssertableInertia $p) => $p->where('brand.template', 'minimal'));
    }

    public function test_the_creator_hero_shows_the_lead_teacher_and_the_school_hero_shows_figures(): void
    {
        $teacher = $this->academy('bravo', Tenant::TYPE_INDIVIDUAL);
        $owner = $this->membershipOf($teacher, $this->ownerOf($teacher));
        $this->inTenant($teacher, fn () => TeacherProfile::query()->create(['membership_id' => $owner->id, 'is_public' => true, 'headline' => 'Maths teacher']));
        $this->inTenant($teacher, fn () => AcademySettings::query()->sole()->update(['site_template' => 'creator']));

        $this->get($this->host($teacher))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('page.blocks.0.type', 'hero')
            ->where('sectionData.0.lead.headline', 'Maths teacher')
            ->where('sectionData.0.lead.name', $this->ownerOf($teacher)->name));

        $school = $this->academy('alpha');
        $this->course($school);
        $this->inTenant($school, fn () => AcademySettings::query()->sole()->update(['site_template' => 'school']));

        $this->get($this->host($school))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('page.blocks.0.type', 'hero')
            ->where('sectionData.0.stats.courses', 1));

        // Classic needs no hero data.
        $this->inTenant($school, fn () => AcademySettings::query()->sole()->update(['site_template' => 'classic']));
        $this->get($this->host($school))->assertInertia(fn (AssertableInertia $p) => $p
            ->where('sectionData.0', null));
    }

    public function test_the_database_refuses_an_unknown_template(): void
    {
        $a = $this->academy('alpha');

        $this->expectException(QueryException::class);
        $this->inTenant($a, fn () => AcademySettings::query()->sole()->update(['site_template' => 'fancy']));
    }
}
