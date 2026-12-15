<?php

namespace App\Modules\Payments\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Payments\Gateways\GatewayException;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Gateways\ManualTransferGateway;
use App\Modules\Payments\Models\GatewayAccount;
use App\Modules\Payments\Models\Order;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The academy's own payment gateway accounts (gateways.manage; the
 * accountant can look with gateways.view). Secrets are write-only: the
 * page shows whether each one is set, never its value. Saving checks the
 * credentials with the gateway at once.
 */
class GatewayAccountController extends Controller
{
    public function __construct(private readonly GatewayRegistry $gateways) {}

    public function index(): Response
    {
        abort_unless(Gate::allows('gateways.manage') || Gate::allows('gateways.view'), 403);
        $accounts = GatewayAccount::query()->get()->keyBy('provider');

        return Inertia::render('manage/payments/gateways', [
            'canManage' => Gate::allows('gateways.manage'),
            'providers' => collect($this->gateways->providers())->map(function (string $provider) use ($accounts) {
                $gateway = $this->gateways->get($provider);
                /** @var GatewayAccount|null $account */
                $account = $accounts->get($provider);

                return [
                    'provider' => $provider,
                    'fields' => $gateway->credentialFields(),
                    'uses_webhook_secret' => $gateway->usesWebhookSecret(),
                    'account' => $account === null ? null : [
                        'id' => $account->id,
                        'mode' => $account->mode,
                        'status' => $account->status,
                        'is_enabled' => $account->is_enabled,
                        'label' => $account->label,
                        'last_error' => $account->last_error,
                        'verified_at' => $account->verified_at?->toIso8601String(),
                        'webhook_url' => $account->webhookUrl(),
                        'has_webhook_secret' => $account->webhook_secret_enc !== null,
                        'currencies' => $gateway->currencies($account),
                        // Public values are shown; secrets only say whether they are set.
                        'values' => collect($gateway->credentialFields())->mapWithKeys(fn (array $f) => [
                            $f['key'] => $f['secret'] ? null : ($account->credentials_enc[$f['key']] ?? null),
                        ]),
                        'secrets_set' => collect($gateway->credentialFields())->filter(fn (array $f) => $f['secret'])->mapWithKeys(fn (array $f) => [
                            $f['key'] => ($account->credentials_enc[$f['key']] ?? '') !== '',
                        ]),
                    ],
                ];
            })->values(),
        ]);
    }

    public function update(Request $request, string $provider, TenantContext $context): RedirectResponse
    {
        abort_unless(Gate::allows('gateways.manage'), 403);
        abort_unless($this->gateways->has($provider), 404);
        $gateway = $this->gateways->get($provider);
        $account = GatewayAccount::forProvider($provider);

        // Manual transfers have no test mode: every approved receipt is real money.
        $manual = $provider === ManualTransferGateway::PROVIDER;
        $rules = [
            'mode' => [$manual ? 'nullable' : 'required', 'in:test,live'],
            'label' => ['nullable', 'string', 'max:100'],
            'is_enabled' => ['boolean'],
            'webhook_secret' => ['nullable', 'string', 'max:300'],
        ];
        foreach ($gateway->credentialFields() as $field) {
            $keep = $field['secret'] && $account !== null && ($account->credentials_enc[$field['key']] ?? '') !== '';
            $rules['credentials.'.$field['key']] = [($field['required'] && ! $keep) ? 'required' : 'nullable', 'string', 'max:500'];
        }
        $data = $request->validate($rules);

        $credentials = [];
        foreach ($gateway->credentialFields() as $field) {
            $value = trim((string) ($data['credentials'][$field['key']] ?? ''));
            // An empty secret keeps the stored one.
            $credentials[$field['key']] = $value === '' && $field['secret'] ? (string) ($account?->credentials_enc[$field['key']] ?? '') : $value;
        }

        $account ??= new GatewayAccount(['provider' => $provider]);
        $account->fill([
            'mode' => $manual ? 'live' : $data['mode'],
            'label' => $data['label'] ?? null,
            'is_enabled' => (bool) ($data['is_enabled'] ?? true),
            'credentials_enc' => $credentials,
            'connected_by' => $context->membershipFor($request->user()->id)?->id,
        ]);

        if ($gateway->usesWebhookSecret() && ($data['webhook_secret'] ?? '') !== '') {
            $account->webhook_secret_enc = $data['webhook_secret'];
        }

        $account->save();
        $this->verify($account);

        return back()->with('status', $account->status === 'active' ? 'gateway-connected' : 'gateway-failed');
    }

    public function check(string $provider): RedirectResponse
    {
        abort_unless(Gate::allows('gateways.manage'), 403);
        $account = GatewayAccount::forProvider($provider) ?? abort(404);
        $this->verify($account);

        return back()->with('status', $account->status === 'active' ? 'gateway-connected' : 'gateway-failed');
    }

    /**
     * An account with orders is only switched off, so refunds and
     * reconciliation keep working for what was paid through it.
     */
    public function destroy(string $provider): RedirectResponse
    {
        abort_unless(Gate::allows('gateways.manage'), 403);
        $account = GatewayAccount::forProvider($provider) ?? abort(404);

        if (Order::query()->where('gateway_account_id', $account->id)->exists()) {
            $account->forceFill(['is_enabled' => false])->save();

            return back()->with('status', 'gateway-disabled');
        }

        $account->delete();

        return back()->with('status', 'gateway-removed');
    }

    private function verify(GatewayAccount $account): void
    {
        try {
            $this->gateways->get($account->provider)->verifyAccount($account);

            if ($this->gateways->get($account->provider)->usesWebhookSecret() && $account->webhook_secret_enc === null) {
                throw new GatewayException(__('Add the webhook signing secret, or payments will never be confirmed.'));
            }

            $account->forceFill(['status' => 'active', 'last_error' => null, 'verified_at' => now()])->save();
        } catch (GatewayException $e) {
            $account->forceFill(['status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
        }
    }
}
