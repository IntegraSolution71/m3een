<?php

namespace App\Modules\Live\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Live\Zoom\ZoomClient;
use App\Modules\Live\Zoom\ZoomException;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The academy's own Zoom account (settings.manage): a Server-to-Server
 * OAuth app made in the academy's Zoom Marketplace account. Secrets are
 * write-only: the page shows whether they are set, never their values.
 */
class IntegrationController extends Controller
{
    public function edit(): Response
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $account = IntegrationAccount::zoom();

        return Inertia::render('manage/integrations', [
            'zoom' => $account === null ? null : [
                'id' => $account->id,
                'status' => $account->status,
                'account_id' => $account->credentials_enc['account_id'] ?? null,
                'client_id' => $account->credentials_enc['client_id'] ?? null,
                'has_webhook_secret' => $account->webhook_secret_enc !== null,
                'external_account_email' => $account->external_account_email,
                'last_error' => $account->last_error,
                'verified_at' => $account->verified_at?->toIso8601String(),
                'webhook_url' => $account->webhookUrl(),
            ],
        ]);
    }

    public function update(Request $request, TenantContext $context, ZoomClient $zoom): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $account = IntegrationAccount::zoom();

        $data = $request->validate([
            'account_id' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'client_id' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            // Left empty when editing: keep the stored one.
            'client_secret' => [$account === null ? 'required' : 'nullable', 'string', 'max:200'],
            'webhook_secret' => ['nullable', 'string', 'max:200'],
        ]);

        $account ??= new IntegrationAccount(['provider' => 'zoom']);
        $account->fill([
            'credentials_enc' => [
                'account_id' => $data['account_id'],
                'client_id' => $data['client_id'],
                'client_secret' => ($data['client_secret'] ?? null) ?: ($account->credentials_enc['client_secret'] ?? ''),
            ],
            'connected_by' => $context->membershipFor($request->user()->id)?->id,
        ]);

        if (($data['webhook_secret'] ?? null) !== null && $data['webhook_secret'] !== '') {
            $account->webhook_secret_enc = $data['webhook_secret'];
        }

        $account->save();
        $this->verify($account, $zoom);

        return back()->with('status', $account->isActive() ? 'zoom-connected' : 'zoom-failed');
    }

    public function check(ZoomClient $zoom): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $account = IntegrationAccount::zoom() ?? abort(404);
        $this->verify($account, $zoom);

        return back()->with('status', $account->isActive() ? 'zoom-connected' : 'zoom-failed');
    }

    public function destroy(): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        IntegrationAccount::zoom()?->delete();

        return back()->with('status', 'zoom-disconnected');
    }

    private function verify(IntegrationAccount $account, ZoomClient $zoom): void
    {
        try {
            $me = $zoom->verify($account);
            $account->forceFill([
                'status' => 'active',
                'external_account_email' => $me['email'],
                'last_error' => null,
                'verified_at' => now(),
            ])->save();
        } catch (ZoomException $e) {
            $account->forceFill([
                'status' => 'failed',
                'last_error' => mb_substr($e->getMessage(), 0, 500),
            ])->save();
        }
    }
}
