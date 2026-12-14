<?php

namespace Tests\Feature\Academy;

use App\Models\User;
use App\Modules\Branding\Mail\TestEmail;
use App\Modules\Branding\Models\Page;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * The academy's public site and its editable pages, the sign-up address
 * check, the hand-off into setup, and the academy's email identity.
 */
class AcademySiteTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_a_new_academy_has_a_working_home_about_contact_and_courses_page(): void
    {
        $a = $this->academy('alpha');

        $this->get($this->host($a))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('site/page')
                ->where('slug', 'home')
                ->where('page.locale', 'ar')
                ->where('page.blocks.0.type', 'hero')
                ->where('page.blocks.0.heading', 'مرحبًا بك في Alpha Academy'));

        $this->get($this->host($a, '/about'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('slug', 'about'));
        $this->get($this->host($a, '/contact'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('slug', 'contact'));
        $this->get($this->host($a, '/courses'))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component('site/courses'));

        // The public pages exist only on academy hosts.
        $this->get($this->central('/about'))->assertNotFound();
    }

    public function test_the_owner_edits_a_page_and_unknown_fields_are_dropped(): void
    {
        $a = $this->academy('alpha');

        $this->actingAs($this->ownerOf($a))
            ->put($this->host($a, '/manage/pages/home/ar'), [
                'title' => 'الرئيسية',
                'status' => 'published',
                'blocks' => [
                    ['type' => 'hero', 'heading' => 'ابدأ اليوم', 'body' => 'نص', 'cta_label' => 'الدورات', 'cta_href' => '/courses', 'onclick' => 'alert(1)'],
                    ['type' => 'features', 'heading' => 'لماذا نحن', 'items' => ['أ', '', 'ب'], 'cta_href' => '/ignored'],
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->get($this->host($a))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('page.blocks', [
                ['type' => 'hero', 'heading' => 'ابدأ اليوم', 'body' => 'نص', 'cta_label' => 'الدورات', 'cta_href' => '/courses'],
                ['type' => 'features', 'heading' => 'لماذا نحن', 'items' => ['أ', 'ب']],
            ]));
    }

    public function test_links_that_could_run_script_or_leave_the_site_unsafely_are_refused(): void
    {
        $a = $this->academy('alpha');

        foreach (['javascript:alert(1)', '//evil.example', 'http://insecure.example', 'data:text/html,x', '/courses x'] as $href) {
            $this->actingAs($this->ownerOf($a))
                ->from($this->host($a, '/manage/pages/home/ar/edit'))
                ->put($this->host($a, '/manage/pages/home/ar'), [
                    'title' => 'x',
                    'status' => 'published',
                    'blocks' => [['type' => 'cta', 'heading' => 'x', 'cta_label' => 'go', 'cta_href' => $href]],
                ])
                ->assertSessionHasErrors('blocks.0.cta_href');
        }

        $this->actingAs($this->ownerOf($a))
            ->put($this->host($a, '/manage/pages/home/ar'), [
                'title' => 'x', 'status' => 'published',
                'blocks' => [['type' => 'cta', 'cta_label' => 'go', 'cta_href' => 'https://wa.me/201000000000']],
            ])
            ->assertSessionHasNoErrors();
    }

    public function test_a_draft_page_is_hidden_but_the_home_page_cannot_be_a_draft(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $this->actingAs($owner)->put($this->host($a, '/manage/pages/about/ar'), ['title' => 'من نحن', 'status' => 'draft', 'blocks' => []]);
        $this->actingAs($owner)->put($this->host($a, '/manage/pages/home/ar'), ['title' => 'الرئيسية', 'status' => 'draft', 'blocks' => []]);

        $this->app['auth']->forgetGuards();
        $this->get($this->host($a, '/about'))->assertNotFound();
        $this->get($this->host($a))->assertOk();
    }

    public function test_an_english_version_is_served_to_english_visitors_and_arabic_is_the_fallback(): void
    {
        $a = $this->academy('alpha');

        $this->actingAs($this->ownerOf($a))
            ->get($this->host($a, '/manage/pages/about/en'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('exists', false)->where('page.title', 'من نحن'));

        $this->actingAs($this->ownerOf($a))->put($this->host($a, '/manage/pages/about/en'), [
            'title' => 'About us', 'status' => 'published', 'blocks' => [['type' => 'text', 'heading' => 'Who we are', 'body' => 'Teachers.']],
        ])->assertSessionHasNoErrors();

        $this->app['auth']->forgetGuards();
        $this->withSession(['locale' => 'en'])->get($this->host($a, '/about'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('page.locale', 'en')->where('page.title', 'About us'));
        $this->withSession(['locale' => 'en'])->get($this->host($a, '/contact'))
            ->assertInertia(fn (AssertableInertia $page) => $page->where('page.locale', 'ar'));
    }

    public function test_page_editing_needs_the_settings_permission(): void
    {
        $a = $this->academy('alpha');
        $teacher = $this->member($a, 'teacher');

        $this->actingAs($teacher)->get($this->host($a, '/manage/pages'))->assertForbidden();
        $this->actingAs($teacher)->put($this->host($a, '/manage/pages/home/ar'), ['title' => 'x', 'status' => 'published', 'blocks' => []])->assertForbidden();
        $this->assertSame(3, $this->inTenant($a, fn () => Page::query()->count()));
    }

    public function test_sign_up_checks_whether_an_address_is_free(): void
    {
        $this->academy('taken');
        $user = User::factory()->create();

        $check = fn (string $slug) => $this->actingAs($user)->getJson($this->central('/academies/slug-available?slug='.urlencode($slug)))->assertOk()->json();

        $this->assertSame(['slug' => 'fresh-name', 'valid' => true, 'available' => true], $check('fresh-name'));
        $this->assertFalse($check('taken')['available']);
        $this->assertFalse($check('admin')['valid'], 'Reserved');
        $this->assertFalse($check('-bad')['valid']);

        // Not offered on academy hosts.
        $a = $this->academy('alpha');
        $this->actingAs($user)->getJson($this->host($a, '/academies/slug-available?slug=x'))->assertNotFound();
    }

    public function test_the_hand_off_link_can_open_a_page_inside_the_academy_but_never_another_site(): void
    {
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $link = fn (string $next) => URL::temporarySignedRoute('academy.handoff', now()->addMinute(), [
            'tenant' => $a->id, 'user' => $owner->id, 'nonce' => Str::random(40), 'next' => $next,
        ], absolute: false);

        $this->get($this->host($a, $link('/manage/branding?welcome=1')))->assertRedirect('/manage/branding?welcome=1');

        $this->app['auth']->forgetGuards();
        $this->flushSession();
        $this->get($this->host($a, $link('//evil.example/phish')))->assertRedirect(route('dashboard'));
    }

    public function test_academy_mail_carries_the_academy_name_and_reply_to(): void
    {
        Mail::fake();
        config(['m3een.mail.from_address' => 'no-reply@m3een.test']);
        $a = $this->academy('alpha');
        $owner = $this->ownerOf($a);

        $this->actingAs($owner)->put($this->host($a, '/manage/email'), [
            'email_from_name' => 'فريق ألفا',
            'email_reply_to' => 'team@alpha.example',
        ])->assertSessionHasNoErrors();

        $this->actingAs($owner)->post($this->host($a, '/manage/email/test'))->assertSessionHas('status', 'email-test-sent');

        Mail::assertSent(TestEmail::class, function (TestEmail $mail) use ($owner) {
            return $mail->hasTo($owner->email)
                && $mail->hasFrom('no-reply@m3een.test', 'فريق ألفا')
                && $mail->hasReplyTo('team@alpha.example')
                && str_contains($mail->render(), 'Alpha Academy');
        });
    }

    public function test_the_sender_name_cannot_inject_mail_headers(): void
    {
        $a = $this->academy('alpha');

        foreach (["Alpha\r\nBcc: victim@example.com", 'Alpha <evil@example.com>'] as $name) {
            $this->actingAs($this->ownerOf($a))
                ->from($this->host($a, '/manage/email'))
                ->put($this->host($a, '/manage/email'), ['email_from_name' => $name])
                ->assertSessionHasErrors('email_from_name');
        }
    }

    public function test_the_email_settings_are_visible_to_admins_and_changeable_only_by_the_owner(): void
    {
        $a = $this->academy('alpha');
        $admin = $this->member($a, 'academy_admin');
        $teacher = $this->member($a, 'teacher');

        $this->actingAs($admin)->get($this->host($a, '/manage/email'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page->where('canManage', false));
        $this->actingAs($admin)->put($this->host($a, '/manage/email'), ['email_from_name' => 'x'])->assertForbidden();
        $this->actingAs($teacher)->get($this->host($a, '/manage/email'))->assertForbidden();
    }
}
