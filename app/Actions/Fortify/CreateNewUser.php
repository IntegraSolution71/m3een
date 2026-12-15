<?php

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Modules\Assessments\Services\PlacementService;
use App\Modules\Branding\Models\AcademySettings;
use App\Modules\Identity\Services\MembershipService;
use App\Modules\People\Models\StudentProfile;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    public function __construct(
        private readonly TenantContext $context,
        private readonly MembershipService $memberships,
    ) {}

    /**
     * Creates the person's M3een account. Signing up on an academy's own
     * site also makes them a student of that academy.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $grades = $this->context->check() ? AcademySettings::grades() : [];

        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
            'grade' => $grades === [] ? ['prohibited'] : ['required', 'string', Rule::in($grades)],
        ], [
            'email.unique' => __('You already have an M3een account with this e-mail. Log in with it instead.'),
        ])->validate();

        $user = User::create([
            'name' => $input['name'],
            'email' => $input['email'],
            'password' => $input['password'],
            'locale' => app()->getLocale(),
        ]);

        if ($this->context->check()) {
            $student = $this->memberships->joinAsStudent($user);

            if ($grades !== []) {
                StudentProfile::query()->updateOrCreate(['membership_id' => $student->id], ['grade' => $input['grade']]);
            }

            // A placement test taken before signing up becomes theirs.
            if (app()->bound('session') && session()->has(PlacementService::SESSION_KEY)) {
                $ids = array_values(array_filter((array) session()->get(PlacementService::SESSION_KEY), 'is_string'));
                app(PlacementService::class)->claim($ids, $student);
            }
        }

        return $user;
    }
}
