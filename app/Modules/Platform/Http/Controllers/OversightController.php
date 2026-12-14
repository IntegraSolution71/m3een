<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Models\PlatformStaff;
use App\Modules\Platform\Services\PlatformDirectory;
use App\Modules\Platform\Services\PlatformSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Oversight on admin.m3een.io: the platform audit log, security
 * monitoring, and platform configuration.
 */
class OversightController extends Controller
{
    public function __construct(private readonly PlatformDirectory $directory) {}

    /** Platform events: staff actions, academy creation, sign-ins on app and admin. */
    public function audit(Request $request): Response
    {
        $this->authorizeAudit();
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'action' => ['nullable', 'string', 'max:64', 'regex:/^[a-z_.]+$/'],
        ]);
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from'])->startOfDay() : CarbonImmutable::now()->subDays(30)->startOfDay();
        $to = (isset($data['to']) ? CarbonImmutable::parse($data['to']) : CarbonImmutable::now())->addDay()->startOfDay();

        return Inertia::render('admin/audit', [
            'filters' => ['from' => $from->toDateString(), 'to' => $to->subDay()->toDateString(), 'action' => $data['action'] ?? null],
            'events' => array_map(fn ($e) => [
                'id' => $e->id,
                'actor' => $e->actor_name,
                'action' => $e->action,
                'entity' => $e->entity_type,
                'entityId' => $e->entity_id,
                'before' => $e->before === null ? null : json_decode($e->before, true),
                'after' => $e->after === null ? null : json_decode($e->after, true),
                'ip' => $e->ip,
                'at' => $e->created_at,
            ], $this->directory->auditEvents($from, $to, $data['action'] ?? null, 300)),
        ]);
    }

    /**
     * Security monitoring: failed sign-ins and lockouts by address over the
     * last day, staff without two-factor sign-in, and support access in force.
     */
    public function security(): Response
    {
        $this->authorizeAudit();
        $since = CarbonImmutable::now()->subDay();

        $staff = PlatformStaff::query()->get();
        $users = User::query()->whereIn('id', $staff->pluck('user_id'))->get()->keyBy('id');

        return Inertia::render('admin/security', [
            'since' => $since->toIso8601String(),
            'failures' => array_map(fn ($r) => [
                'ip' => $r->ip,
                'failures' => (int) $r->failures,
                'lockouts' => (int) $r->lockouts,
                'accounts' => (int) $r->accounts,
                'academies' => (int) $r->academies,
                'lastAt' => $r->last_at,
            ], $this->directory->authFailures($since)),
            'staff' => $staff->map(fn (PlatformStaff $s) => [
                'name' => $users->get($s->user_id)?->name,
                'email' => $users->get($s->user_id)?->email,
                'role' => $s->role,
                'mfa' => $users->get($s->user_id)?->two_factor_confirmed_at !== null,
            ])->values(),
            'grants' => array_values(array_map(fn ($g) => [
                'academyId' => $g->tenant_id,
                'academy' => $g->academy,
                'status' => $g->status,
                'reason' => $g->reason,
                'hours' => (int) $g->hours,
                'expiresAt' => $g->expires_at,
                'createdAt' => $g->created_at,
            ], array_filter($this->directory->supportGrants(), fn ($g) => $g->status === 'requested'
                || ($g->status === 'active' && $g->expires_at !== null && CarbonImmutable::parse($g->expires_at)->isFuture())))),
            'staffEvents' => array_map(fn ($e) => [
                'actor' => $e->actor_name,
                'action' => $e->action,
                'at' => $e->created_at,
                'ip' => $e->ip,
            ], array_values(array_filter(
                $this->directory->auditEvents($since->subDays(6), CarbonImmutable::now()->addMinute(), 'auth.', 300),
                fn ($e) => in_array($e->action, ['auth.mfa_disabled', 'auth.password_reset', 'auth.lockout'], true),
            ))),
        ]);
    }

    public function settings(PlatformSettings $settings): Response
    {
        abort_unless(Gate::allows('platform.configure'), 403);

        return Inertia::render('admin/settings', ['settings' => $settings->all()]);
    }

    public function updateSettings(Request $request, PlatformSettings $settings): RedirectResponse
    {
        abort_unless(Gate::allows('platform.configure'), 403);
        $data = $request->validate([
            'signups_open' => ['required', 'boolean'],
            'signup_types' => ['nullable', 'array'],
            'signup_types.*' => ['string', Rule::in(['individual', 'institution'])],
            'support_email' => ['required', 'email', 'max:255'],
            'banner' => ['nullable', 'array'],
            'banner.ar' => ['nullable', 'string', 'max:300'],
            'banner.en' => ['nullable', 'string', 'max:300'],
            'support_access_max_hours' => ['required', 'integer', 'min:1', 'max:168'],
            'public_pricing' => ['sometimes', 'boolean'],
        ]);

        $banner = array_filter($data['banner'] ?? [], fn ($v) => is_string($v) && trim($v) !== '');
        $data['banner'] = $banner === [] ? null : $banner;
        $data['signup_types'] = array_values(array_unique($data['signup_types'] ?? []));
        $data['support_access_max_hours'] = (int) $data['support_access_max_hours'];
        if (array_key_exists('public_pricing', $data)) {
            $data['public_pricing'] = (bool) $data['public_pricing'];
        }

        $settings->save($data, $request->user()->id);

        return back()->with('status', 'settings-saved');
    }

    private function authorizeAudit(): void
    {
        abort_unless(Gate::any(['platform.audit.view', 'platform.audit.manage']), 403);
    }
}
