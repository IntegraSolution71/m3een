<?php

namespace Tests\Feature;

use App\Models\User;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

class LocalizationTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_arabic_and_right_to_left_by_default(): void
    {
        $this->get($this->central('/login'))
            ->assertOk()
            ->assertSee('<html lang="ar" dir="rtl"', false)
            ->assertHeader('Content-Language', 'ar')
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('locale', 'ar')
                ->where('dir', 'rtl')
                ->where('translations.Log in', 'تسجيل الدخول'));
    }

    public function test_switching_to_english(): void
    {
        $this->post($this->central('/locale'), ['locale' => 'en'])->assertRedirect();

        $this->get($this->central('/login'))
            ->assertSee('<html lang="en" dir="ltr"', false)
            ->assertInertia(fn (AssertableInertia $page) => $page->where('dir', 'ltr'));
    }

    public function test_the_choice_is_saved_on_the_account(): void
    {
        $user = User::factory()->create(['locale' => 'ar']);

        $this->actingAs($user)->post($this->central('/locale'), ['locale' => 'en']);

        $this->assertSame('en', $user->fresh()->locale);
    }

    public function test_an_academy_can_default_to_english(): void
    {
        $a = $this->academy('alpha');
        $this->inTenant($a, fn () => $a->update(['default_locale' => 'en']));

        $this->get($this->host($a, '/login'))->assertSee('<html lang="en" dir="ltr"', false);
    }

    public function test_validation_messages_are_in_arabic(): void
    {
        $this->post($this->central('/login'), ['email' => '', 'password' => ''])
            ->assertSessionHasErrors(['email' => 'حقل البريد الإلكتروني مطلوب.']);
    }

    public function test_unsupported_languages_are_refused(): void
    {
        $this->post($this->central('/locale'), ['locale' => 'fr'])->assertSessionHasErrors('locale');
    }
}
