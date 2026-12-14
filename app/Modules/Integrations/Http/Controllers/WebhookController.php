<?php

namespace App\Modules\Integrations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Billing\Services\Entitlements;
use App\Modules\Integrations\Models\WebhookDelivery;
use App\Modules\Integrations\Models\WebhookEndpoint;
use App\Modules\Integrations\Services\SafeUrl;
use App\Modules\Integrations\Services\Webhooks;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /manage/webhooks (settings.manage): the academy's own endpoints for
 * signed events, with their recent deliveries. Adding or changing an
 * endpoint needs API access on the plan; switching one off or removing it
 * always works. A new or rotated signing secret is shown once.
 */
class WebhookController extends Controller
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly Webhooks $webhooks,
        private readonly SafeUrl $safe,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless(Gate::allows('settings.manage'), 403);

        return Inertia::render('manage/webhooks', [
            'enabled' => app(Entitlements::class)->allows('api_access'),
            'events' => config('m3een.webhooks.events'),
            'endpoints' => WebhookEndpoint::query()->latest()->get()->map(fn (WebhookEndpoint $e) => [
                'id' => $e->id,
                'url' => $e->url,
                'description' => $e->description,
                'events' => $e->events,
                'is_active' => $e->is_active,
                'failures_in_row' => $e->failures_in_row,
                'disabled_at' => $e->disabled_at?->toIso8601String(),
            ]),
            'deliveries' => WebhookDelivery::query()->latest()->limit(50)->get()->map(fn (WebhookDelivery $d) => [
                'id' => $d->id,
                'endpoint_id' => $d->endpoint_id,
                'event' => $d->event,
                'status' => $d->status,
                'attempts' => $d->attempts,
                'response_code' => $d->response_code,
                'last_error' => $d->last_error,
                'next_attempt_at' => $d->next_attempt_at?->toIso8601String(),
                'created_at' => $d->created_at->toIso8601String(),
            ]),
            // Shown once, right after it is made.
            'newSecret' => $request->session()->get('webhook_secret'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        app(Entitlements::class)->ensureFeature('api_access');
        $data = $this->validated($request);

        if (WebhookEndpoint::query()->count() >= (int) config('m3een.webhooks.max_endpoints', 5)) {
            throw ValidationException::withMessages(['url' => __('An academy can have up to :count endpoints.', ['count' => config('m3een.webhooks.max_endpoints', 5)])]);
        }

        $secret = Webhooks::newSecret();
        WebhookEndpoint::query()->create([
            ...$data,
            'secret_enc' => $secret,
            'created_by' => $this->context->membershipFor($request->user()->id)?->id,
        ]);

        return back()->with('status', 'webhook-created')->with('webhook_secret', $secret);
    }

    public function update(Request $request, string $endpoint): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $model = WebhookEndpoint::query()->findOrFail($endpoint);
        app(Entitlements::class)->ensureFeature('api_access');

        $model->update([...$this->validated($request), 'failures_in_row' => 0, 'disabled_at' => null]);

        return back()->with('status', 'webhook-updated');
    }

    public function active(Request $request, string $endpoint): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $data = $request->validate(['is_active' => ['required', 'boolean']]);
        $model = WebhookEndpoint::query()->findOrFail($endpoint);

        if ($data['is_active']) {
            app(Entitlements::class)->ensureFeature('api_access');
        }
        $model->update(['is_active' => $data['is_active'], 'failures_in_row' => 0, 'disabled_at' => null]);

        return back()->with('status', 'webhook-updated');
    }

    public function rotate(string $endpoint): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $model = WebhookEndpoint::query()->findOrFail($endpoint);
        $secret = Webhooks::newSecret();
        $model->update(['secret_enc' => $secret]);

        return back()->with('status', 'webhook-rotated')->with('webhook_secret', $secret);
    }

    public function test(string $endpoint): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        app(Entitlements::class)->ensureFeature('api_access');
        $model = WebhookEndpoint::query()->findOrFail($endpoint);
        $this->webhooks->queue($model, 'ping', ['message' => 'Hello from M3een']);

        return back()->with('status', 'webhook-test-queued');
    }

    public function redeliver(string $delivery): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        app(Entitlements::class)->ensureFeature('api_access');
        $old = WebhookDelivery::query()->findOrFail($delivery);
        $endpoint = WebhookEndpoint::query()->findOrFail($old->endpoint_id);
        $this->webhooks->queue($endpoint, $old->event, (array) ($old->payload['data'] ?? []));

        return back()->with('status', 'webhook-test-queued');
    }

    public function destroy(string $endpoint): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        WebhookEndpoint::query()->findOrFail($endpoint)->delete();

        return back()->with('status', 'webhook-deleted');
    }

    /** @return array{url: string, description: string|null, events: list<string>} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'url' => ['required', 'string', 'max:500', 'url:https'],
            'description' => ['nullable', 'string', 'max:200'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['string', Rule::in((array) config('m3een.webhooks.events'))],
        ]);

        $problem = $this->safe->check($data['url']);
        if ($problem !== null) {
            throw ValidationException::withMessages(['url' => $problem]);
        }

        return ['url' => $data['url'], 'description' => $data['description'] ?? null, 'events' => array_values(array_unique($data['events']))];
    }
}
