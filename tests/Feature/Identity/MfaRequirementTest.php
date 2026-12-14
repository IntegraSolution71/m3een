<?php

namespace Tests\Feature\Identity;

use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesTenants;
use Tests\Concerns\RefreshDatabase;
use Tests\TestCase;

/**
 * Architecture doc, Security: MFA required for Super Admin and academy owners.
 */
class MfaRequirementTest extends TestCase
{
    use CreatesTenants, RefreshDatabase;

    public function test_an_owner_without_two_factor_is_sent_to_set_it_up(): void
    {
        $owner = User::factory()->create();
        $a = $this->academy('alpha', owner: $owner);

        $this->actingAs($owner)
            ->get($this->host($a, '/dashboard'))
            ->assertRedirect(route('security.edit'));

        $this->withToken($this->apiToken($a, $owner))
            ->getJson($this->host($a, '/api/v1/me'))
            ->assertForbidden();
    }

    public function test_owner_two_factor_can_be_made_optional(): void
    {
        config(['m3een.mfa.owners' => false]);
        $owner = User::factory()->create();
        $a = $this->academy('alpha', owner: $owner);

        $this->actingAs($owner)->get($this->host($a, '/dashboard'))->assertOk();
    }

    public function test_an_owner_with_two_factor_gets_in(): void
    {
        $a = $this->academy('alpha');

        $this->actingAs($this->ownerOf($a))->get($this->host($a, '/dashboard'))->assertOk();
    }

    public function test_students_and_teachers_are_not_forced_to_use_two_factor(): void
    {
        $a = $this->academy('alpha');

        foreach (['student', 'teacher'] as $role) {
            $this->actingAs($this->member($a, $role))->get($this->host($a, '/dashboard'))->assertOk();
        }
    }

    public function test_the_admin_site_requires_bedaya_staff_with_two_factor(): void
    {
        $stranger = User::factory()->withTwoFactor()->create();
        $staffWithout = $this->committedUser(withTwoFactor: false);
        $staffWith = $this->committedUser(withTwoFactor: true);

        Artisan::call('m3een:staff', ['email' => $staffWithout->email, 'role' => 'support']);
        Artisan::call('m3een:staff', ['email' => $staffWith->email, 'role' => 'super_admin']);

        $this->actingAs($stranger)->get($this->admin('/dashboard'))->assertForbidden();
        $this->actingAs($staffWithout)->get($this->admin('/dashboard'))->assertRedirect(route('security.edit'));
        $this->actingAs($staffWith)->get($this->admin('/dashboard'))->assertOk();

        // Staff rights do not reach into academies.
        $a = $this->academy('alpha');
        $this->actingAs($staffWith)->get($this->host($a, '/dashboard'))->assertForbidden();
    }

    public function test_nobody_can_sign_up_on_the_admin_site(): void
    {
        $this->get($this->admin('/register'))->assertNotFound();
        $this->post($this->admin('/register'), [
            'name' => 'x', 'email' => 'x@example.com', 'password' => 'password', 'password_confirmation' => 'password',
        ])->assertNotFound();
    }

    public function test_the_application_role_cannot_grant_staff_rights(): void
    {
        $user = User::factory()->create();

        $this->expectExceptionMessage('permission denied');

        DB::table('platform_staff')->insert(['user_id' => $user->id, 'role' => 'super_admin']);
    }

    /**
     * Staff rights are granted by `php artisan m3een:staff` on the migrator
     * connection. That connection cannot see this test's uncommitted rows,
     * so these users are committed through it and removed afterwards.
     */
    private function committedUser(bool $withTwoFactor): User
    {
        $factory = $withTwoFactor ? User::factory()->withTwoFactor() : User::factory();
        $user = $factory->make();
        $user->id = $user->newUniqueId();

        DB::connection('migrator')->table('users')->insert([
            ...$user->getAttributes(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->beforeApplicationDestroyed(function () use ($user) {
            DB::connection('migrator')->table('platform_staff')->where('user_id', $user->id)->delete();
            DB::connection('migrator')->table('users')->where('id', $user->id)->delete();
            DB::connection('migrator')->disconnect();
        });

        return $user;
    }
}
