<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\AuditLogger;
use App\Modules\Billing\Models\Subscription;
use App\Modules\Billing\Services\BillingAdmin;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Platform\Services\AcademyScope;
use App\Modules\Platform\Services\PlatformDirectory;
use App\Modules\Support\Models\SupportAccessGrant;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Services\SupportAccess;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantDomain;
use App\Modules\Tenancy\Services\TenantProvisioner;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * admin.m3een.io/academies: every academy (individual teachers and
 * institutions), its state, owner, counts, domains, plan and support.
 *
 * The list is metadata and counts only. Opening one academy reads its
 * domains, subscription, usage, tickets and support grants inside its own
 * scope; its courses, students and orders are never read here (see the
 * support viewer, which needs the academy's permission).
 */
class AcademyDirectoryController extends Controller
{
    public function __construct(
        private readonly PlatformDirectory $directory,
        private readonly AcademyScope $academies,
    ) {}

    public function index(): Response
    {
        return Inertia::render('admin/academies/index', [
            'academies' => array_map(fn ($r) => $this->row($r), $this->directory->academies()),
            'canCreate' => Gate::allows('platform.tenants.manage'),
        ]);
    }

    public function show(Request $request, string $tenantId, SupportAccess $access): Response
    {
        $row = $this->directory->academy($tenantId) ?? abort(404);

        $details = $this->academies->run($tenantId, fn () => [
            'domains' => TenantDomain::query()->orderByDesc('is_primary')->orderBy('host')->get()
                ->map(fn (TenantDomain $d) => [
                    ...$d->only(['id', 'host', 'kind', 'dns_status', 'cert_status', 'is_primary', 'last_error']),
                    'verified_at' => $d->verified_at?->toIso8601String(),
                ]),
            'subscription' => ($s = Subscription::current()) === null ? null : [
                'plan' => $s->plan->code,
                'status' => $s->status,
                'kind' => $s->kind,
                'locked' => $s->isLocked(),
                'lock_reason' => $s->lock_reason,
                'current_period_end' => $s->current_period_end?->toIso8601String(),
                'trial_ends_at' => $s->trial_ends_at?->toIso8601String(),
            ],
            'usage' => Gate::allows('platform.usage.view') ? app(Entitlements::class)->summary() : null,
            'tickets' => Gate::allows('platform.tickets.manage')
                ? SupportTicket::query()->latest('last_message_at')->limit(10)->get(['id', 'number', 'subject', 'status', 'priority', 'last_message_at'])
                : [],
            'grants' => SupportAccessGrant::query()->latest()->limit(10)->get()->map(fn (SupportAccessGrant $g) => [
                'id' => $g->id,
                'reason' => $g->reason,
                'hours' => $g->hours,
                'status' => $g->displayStatus(),
                'expires_at' => $g->expires_at?->toIso8601String(),
                'created_at' => $g->created_at->toIso8601String(),
                'mine' => $g->requested_by === $request->user()->id,
            ]),
            'inForce' => $access->inForce()?->expires_at?->toIso8601String(),
            'pending' => $access->pending()?->id,
            'maxHours' => $access->maxHours(),
        ]);

        return Inertia::render('admin/academies/show', [
            'academy' => $this->row($row),
            ...$details,
            'can' => [
                'manage' => Gate::allows('platform.tenants.manage'),
                'access' => Gate::allows('platform.academy_data.access'),
                'billing' => Gate::any(['platform.billing.view', 'platform.billing.manage', 'platform.overrides.manage']),
                'domains' => Gate::allows('platform.domains.manage'),
            ],
        ]);
    }

    /**
     * Creates an academy for a customer who already has an M3een account,
     * with them as the owner (for sales-led and enterprise onboarding).
     */
    public function store(Request $request, TenantProvisioner $provisioner, AuditLogger $audit): RedirectResponse
    {
        abort_unless(Gate::allows('platform.tenants.manage'), 403);
        $data = $request->validate([
            'owner_email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:120'],
            'slug' => ['required', 'string', 'min:3', 'max:63', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/', Rule::notIn(config('m3een.reserved_slugs'))],
            'type' => ['required', Rule::in([Tenant::TYPE_INDIVIDUAL, Tenant::TYPE_INSTITUTION])],
            'default_locale' => ['required', Rule::in(config('m3een.locales'))],
        ]);

        $owner = User::query()->whereRaw('lower(email) = ?', [mb_strtolower($data['owner_email'])])->first()
            ?? throw ValidationException::withMessages(['owner_email' => __('No M3een account uses this e-mail. Ask the customer to sign up first.')]);

        try {
            $tenant = $provisioner->provision($owner, [
                'name' => $data['name'],
                'slug' => $data['slug'],
                'type' => $data['type'],
                'default_locale' => $data['default_locale'],
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['slug' => __('This address is already taken.')]);
        }

        $audit->record('platform.academy_created', 'tenants', $tenant->id, after: ['slug' => $tenant->slug, 'type' => $tenant->type, 'owner' => $owner->id]);

        return to_route('admin.academies.show', $tenant->id);
    }

    /**
     * Suspends an academy (nobody can use it; nothing is deleted) or lifts
     * the suspension. Uses the subscription lock from phase 6.
     */
    public function status(Request $request, string $tenantId, BillingAdmin $admin): RedirectResponse
    {
        abort_unless(Gate::any(['platform.tenants.manage', 'platform.overrides.manage']), 403);
        $data = $request->validate([
            'suspended' => ['required', 'boolean'],
            'reason' => ['required_if:suspended,true', 'nullable', 'string', 'max:500'],
        ]);

        $this->academies->run($tenantId, function () use ($admin, $data, $request) {
            $subscription = Subscription::query()->firstOrFail();
            $data['suspended']
                ? $admin->lock($subscription, (string) $data['reason'], $request->user()->id)
                : ($subscription->isLocked() ? $admin->unlock($subscription, $request->user()->id) : null);
        });

        return back()->with('status', $data['suspended'] ? 'academy-suspended' : 'academy-reactivated');
    }

    /** @return array<string, mixed> */
    private function row(\stdClass $r): array
    {
        return [
            'id' => $r->tenant_id,
            'slug' => $r->slug,
            'name' => $r->name,
            'type' => $r->type,
            'status' => $r->status,
            'createdAt' => $r->created_at,
            'locale' => $r->default_locale,
            'plan' => $r->plan_code,
            'subscriptionStatus' => $r->subscription_status,
            'members' => (int) $r->members,
            'students' => (int) $r->students,
            'staff' => (int) $r->staff,
            'courses' => (int) $r->courses,
            'publishedCourses' => (int) $r->published_courses,
            'customDomains' => (int) $r->custom_domains,
            'openTickets' => (int) $r->open_tickets,
            'supportAccessUntil' => $r->support_access_until,
            'owner' => $r->owner_email === null ? null : ['name' => $r->owner_name, 'email' => $r->owner_email],
            'address' => $r->slug.'.'.config('m3een.root_domain'),
        ];
    }
}
