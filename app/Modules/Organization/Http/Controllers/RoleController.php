<?php

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Authorization\Authorizer;
use App\Modules\Identity\Models\MembershipRole;
use App\Modules\Identity\Models\Role;
use App\Modules\Identity\Models\RolePermission;
use App\Modules\Organization\Models\Invitation;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /manage/roles on an academy's host (roles.manage, the owner by default):
 * what each role may do, and where (scope). An academy can add its own
 * roles. The owner role cannot be changed, and a few permissions stay with
 * the owner only (see LOCKED).
 */
class RoleController extends Controller
{
    /** Permissions no role other than the owner can hold. */
    public const array LOCKED = ['roles.manage', 'support_access.approve', 'subscription.manage', 'gateways.manage'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly Authorizer $authorizer,
    ) {}

    public function index(Request $request): Response
    {
        $this->authorizeRoles($request);
        $locale = app()->getLocale();

        return Inertia::render('manage/roles', [
            'roles' => Role::query()->with('permissions')->withCount('assignments')->orderBy('created_at')->get()
                ->map(fn (Role $r) => [
                    'id' => $r->id,
                    'key' => $r->key,
                    'name' => $r->name,
                    'label' => $r->label($locale),
                    'system' => $r->is_system,
                    'editable' => $r->key !== 'owner',
                    'people' => (int) $r->getAttribute('assignments_count'),
                    'permissions' => $r->permissions->pluck('scope', 'permission_key'),
                ]),
            'catalog' => collect(self::catalog())
                ->filter(fn ($p) => $p[0] === 'academy')
                ->map(fn ($p, $key) => ['key' => $key, 'module' => $p[1], 'label' => $locale === 'ar' ? $p[3] : $p[2], 'locked' => in_array($key, self::LOCKED, true)])
                ->values(),
            'scopes' => RolePermission::SCOPES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->authorizeRoles($request);
        $data = $request->validate([
            'key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{2,40}$/', Rule::unique('roles', 'key')->where('tenant_id', $this->context->id()), Rule::notIn(array_keys(config('m3een.roles.academy')))],
            'name' => ['required', 'array'],
            'name.ar' => ['nullable', 'string', 'max:80', 'required_without:name.en'],
            'name.en' => ['nullable', 'string', 'max:80', 'required_without:name.ar'],
            'copy_from' => ['nullable', 'string', Rule::exists('roles', 'key')->where('tenant_id', $this->context->id())],
        ]);

        DB::transaction(function () use ($data) {
            $role = Role::query()->create([
                'key' => $data['key'],
                'name' => array_filter($data['name'], fn ($v) => is_string($v) && $v !== ''),
                'is_system' => false,
            ]);

            if (! empty($data['copy_from']) && $data['copy_from'] !== 'owner') {
                $source = Role::query()->where('key', $data['copy_from'])->firstOrFail();
                foreach ($source->permissions()->get() as $grant) {
                    if (! in_array($grant->permission_key, self::LOCKED, true)) {
                        RolePermission::query()->create(['role_id' => $role->id, 'permission_key' => $grant->permission_key, 'scope' => $grant->scope]);
                    }
                }
            }
        });

        return back()->with('status', 'role-saved');
    }

    /** Replaces what a role may do: permission key => scope (missing = not allowed). */
    public function update(Request $request, string $role): RedirectResponse
    {
        $this->authorizeRoles($request);
        $found = Role::query()->findOrFail($role);
        abort_if($found->key === 'owner', 403, __('The owner role cannot be changed.'));

        $academyKeys = collect(self::catalog())->filter(fn ($p) => $p[0] === 'academy')->keys()->all();
        $data = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', Rule::in(RolePermission::SCOPES)],
            // The name is optional here; when sent, one language is enough.
            ...($request->has('name') ? [
                'name' => ['array'],
                'name.ar' => ['nullable', 'string', 'max:80', 'required_without:name.en'],
                'name.en' => ['nullable', 'string', 'max:80', 'required_without:name.ar'],
            ] : []),
        ]);

        foreach (array_keys($data['permissions']) as $key) {
            if (! in_array($key, $academyKeys, true)) {
                throw ValidationException::withMessages(['permissions' => __('Unknown permission: :key', ['key' => $key])]);
            }
            if (in_array($key, self::LOCKED, true)) {
                throw ValidationException::withMessages(['permissions' => __('Only the owner can hold :key.', ['key' => $key])]);
            }
        }

        DB::transaction(function () use ($found, $data) {
            if (isset($data['name'])) {
                $found->update(['name' => array_filter($data['name'], fn ($v) => is_string($v) && $v !== '')]);
            }

            $current = $found->permissions()->get()->keyBy('permission_key');
            foreach ($current as $key => $grant) {
                if (! array_key_exists($key, $data['permissions'])) {
                    $grant->delete();
                }
            }
            foreach ($data['permissions'] as $key => $scope) {
                $existing = $current->get($key);
                if ($existing === null) {
                    RolePermission::query()->create(['role_id' => $found->id, 'permission_key' => $key, 'scope' => $scope]);
                } elseif ($existing->scope !== $scope) {
                    $existing->update(['scope' => $scope]);
                }
            }
        });

        $this->authorizer->flush();

        return back()->with('status', 'role-saved');
    }

    public function destroy(Request $request, string $role): RedirectResponse
    {
        $this->authorizeRoles($request);
        $found = Role::query()->findOrFail($role);
        abort_if($found->is_system, 403, __('Built-in roles cannot be removed.'));

        if (MembershipRole::query()->where('role_id', $found->id)->exists() || Invitation::query()->where('role_id', $found->id)->whereNull('accepted_at')->whereNull('revoked_at')->exists()) {
            throw ValidationException::withMessages(['role' => __('Remove this role from everyone who has it first.')]);
        }

        $found->delete();

        return back()->with('status', 'role-removed');
    }

    private function authorizeRoles(Request $request): void
    {
        abort_unless($this->authorizer->allowsEverywhere($this->context->membershipFor($request->user()->id), 'roles.manage'), 403);
    }

    /**
     * The permission catalogue: key => [realm, module, English, Arabic].
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: string}>
     */
    private static function catalog(): array
    {
        return config('m3een.permissions');
    }
}
