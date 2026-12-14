<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Courses\Models\Course;
use App\Modules\Identity\Models\Membership;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Platform\Services\AcademyScope;
use App\Modules\Support\Models\SupportAccessGrant;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Services\SupportAccess;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Safe support access, staff side (platform.academy_data.access).
 *
 * Staff ask the academy for access with a reason and a number of hours.
 * While the academy's grant is in force, staff can open a read-only view
 * of its members, courses, orders, gateway connections and audit log. No
 * page here changes academy data, every page opened is written to the
 * academy's own audit log, and when the grant ends or is revoked the next
 * request is refused.
 */
class SupportViewerController extends Controller
{
    public const array SECTIONS = ['members', 'courses', 'orders', 'gateways', 'audit'];

    public function __construct(private readonly AcademyScope $academies) {}

    public function request(Request $request, string $tenantId, SupportAccess $access): RedirectResponse
    {
        $this->authorizeAccess();
        $data = $request->validate([
            'reason' => ['required', 'string', 'min:10', 'max:500'],
            'hours' => ['required', 'integer', 'min:1', 'max:168'],
            'ticket' => ['nullable', 'string', 'max:20'],
        ]);

        $this->academies->run($tenantId, function () use ($access, $data, $request) {
            $ticket = isset($data['ticket']) ? SupportTicket::query()->where('number', $data['ticket'])->first() : null;
            $access->request($request->user(), $data['reason'], (int) $data['hours'], $ticket);
        });

        return back()->with('status', 'support-access-requested');
    }

    public function withdraw(string $tenantId, string $grant, SupportAccess $access): RedirectResponse
    {
        $this->authorizeAccess();

        $this->academies->run($tenantId, function () use ($access, $grant) {
            $found = SupportAccessGrant::query()->where('requested_by', auth()->id())->findOrFail($grant);
            $access->withdraw($found);
        });

        return back();
    }

    public function show(Request $request, string $tenantId, string $section, SupportAccess $access): Response
    {
        $this->authorizeAccess();
        abort_unless(in_array($section, self::SECTIONS, true), 404);

        $props = $this->academies->run($tenantId, function (Tenant $tenant) use ($access, $section, $request) {
            // The academy's permission is checked on every request, so a
            // revoked or expired grant stops the very next page.
            $grant = $access->inForce();
            abort_if($grant === null, 403, __('This academy has not given M3een support access, or the access has ended.'));
            $access->recordView($grant, $section, $request->user());

            return [
                'academy' => ['id' => $tenant->id, 'name' => $tenant->name, 'slug' => $tenant->slug, 'type' => $tenant->type],
                'grant' => ['expires_at' => $grant->expires_at?->toIso8601String(), 'reason' => $grant->reason],
                'rows' => $this->section($section),
            ];
        });

        return Inertia::render('admin/academies/support-view', [...$props, 'section' => $section, 'sections' => self::SECTIONS]);
    }

    /** @return list<array<string, mixed>> */
    private function section(string $section): array
    {
        return array_values(match ($section) {
            'members' => Membership::query()->with(['user:id,name,email', 'roleAssignments.role:id,key'])->orderBy('joined_at')->limit(500)->get()
                ->map(fn (Membership $m) => [
                    'name' => $m->user?->name,
                    'email' => $m->user?->email,
                    'status' => $m->status,
                    'roles' => $m->roleKeys(),
                    'joined_at' => $m->joined_at?->toIso8601String(),
                ])->all(),
            'courses' => Course::query()->withCount('enrollments')->orderByDesc('created_at')->limit(500)->get()
                ->map(fn (Course $c) => [
                    'title' => $c->title,
                    'status' => $c->status,
                    'price' => $c->price_minor,
                    'currency' => $c->currency,
                    'enrollments' => (int) $c->getAttribute('enrollments_count'),
                ])->all(),
            'orders' => Order::query()->latest()->limit(200)->get()
                ->map(fn (Order $o) => [
                    'number' => $o->number,
                    'status' => $o->status,
                    'total' => $o->total_minor,
                    'currency' => $o->currency,
                    'provider' => $o->provider,
                    'created_at' => $o->created_at->toIso8601String(),
                    'paid_at' => $o->paid_at?->toIso8601String(),
                ])->all(),
            // Never the credentials: only which gateway, its state and last error.
            'gateways' => GatewayAccount::query()->orderBy('provider')->get()
                ->map(fn (GatewayAccount $a) => [
                    'provider' => $a->provider,
                    'mode' => $a->mode,
                    'status' => $a->status,
                    'enabled' => $a->is_enabled,
                    'last_error' => $a->last_error,
                    'verified_at' => $a->verified_at?->toIso8601String(),
                ])->all(),
            'audit' => AuditLog::query()->latest('created_at')->limit(200)->get()
                ->map(fn (AuditLog $l) => [
                    'action' => $l->action,
                    'entity' => $l->entity_type,
                    'actor' => $l->actor_user_id,
                    'at' => $l->created_at->toIso8601String(),
                ])->all(),
            default => abort(404),
        });
    }

    private function authorizeAccess(): void
    {
        abort_unless(Gate::allows('platform.academy_data.access'), 403);
    }
}
