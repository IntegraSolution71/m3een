<?php

namespace App\Modules\Messaging\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Live\Models\IntegrationAccount;
use App\Modules\Messaging\Channels\ChannelException;
use App\Modules\Messaging\Channels\ChannelRegistry;
use App\Modules\Messaging\Channels\OutgoingMessage;
use App\Modules\Messaging\Models\MessageDelivery;
use App\Modules\Messaging\Services\PhoneNumbers;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * /manage/messaging (settings.manage): the academy's own SMS account (one
 * of Twilio, CEQUENS or SMS Misr) and WhatsApp Cloud API account, a test
 * message, and the delivery log.
 *
 * Secrets are write-only: the page shows whether they are set, never their
 * values. The WhatsApp verify token is made here and shown, since it must
 * be pasted into the academy's Meta app.
 */
class MessagingController extends Controller
{
    /** The write-only secret of each provider. */
    private const array SECRETS = ['twilio' => 'auth_token', 'cequens' => 'api_token', 'smsmisr' => 'password', 'whatsapp' => 'access_token'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly ChannelRegistry $registry,
    ) {}

    public function index(): Response
    {
        abort_unless(Gate::allows('settings.manage'), 403);

        $show = function (string $provider) {
            $a = IntegrationAccount::forProvider($provider);

            return $a === null ? null : [
                'id' => $a->id,
                'status' => $a->status,
                'is_enabled' => $a->is_enabled,
                'label' => $a->external_account_email,
                'last_error' => $a->last_error,
                'verified_at' => $a->verified_at?->toIso8601String(),
                'webhook_url' => $a->messagingWebhookUrl(),
                'settings' => $a->settings,
                'account_sid' => $provider === 'twilio' ? ($a->credentials_enc['account_sid'] ?? null) : null,
                'username' => $provider === 'smsmisr' ? ($a->credentials_enc['username'] ?? null) : null,
                'verify_token' => $provider === 'whatsapp' ? ($a->credentials_enc['verify_token'] ?? null) : null,
                'has_secret' => ! empty($a->credentials_enc[self::SECRETS[$provider]] ?? null),
                'has_app_secret' => $provider === 'whatsapp' && ! empty($a->credentials_enc['app_secret']),
            ];
        };

        return Inertia::render('manage/messaging', [
            'twilio' => $show('twilio'),
            'cequens' => $show('cequens'),
            'smsmisr' => $show('smsmisr'),
            'whatsapp' => $show('whatsapp'),
            'counts' => MessageDelivery::query()->where('created_at', '>=', now()->subDays(30))
                ->selectRaw('channel, status, count(*) AS n')->groupBy('channel', 'status')->toBase()->get()
                ->map(fn ($r) => ['channel' => $r->channel, 'status' => $r->status, 'count' => (int) $r->n]),
            'recent' => MessageDelivery::query()
                ->leftJoin('memberships as m', fn ($j) => $j->on('m.id', '=', 'message_deliveries.membership_id')->on('m.tenant_id', '=', 'message_deliveries.tenant_id'))
                ->leftJoin('users as u', 'u.id', '=', 'm.user_id')
                ->latest('message_deliveries.created_at')
                ->limit(50)
                ->get(['message_deliveries.*', 'u.name as member_name'])
                ->map(fn ($d) => [
                    'id' => $d->id,
                    'channel' => $d->channel,
                    'member' => $d->getAttribute('member_name'),
                    'to' => $d->to_hint,
                    'status' => $d->status,
                    'error' => $d->error,
                    'not_before' => $d->not_before?->toIso8601String(),
                    'created_at' => $d->created_at->toIso8601String(),
                ]),
        ]);
    }

    public function update(Request $request, string $provider): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $account = IntegrationAccount::forProvider($provider);

        // One SMS provider at a time, so a member never gets the same text twice.
        if ($account === null && ChannelRegistry::PROVIDERS[$provider] === 'sms') {
            $other = IntegrationAccount::query()->whereIn('provider', ChannelRegistry::SMS_PROVIDERS)->value('provider');
            if ($other !== null) {
                throw ValidationException::withMessages(['provider' => __('Disconnect the SMS provider you use now first.')]);
            }
        }

        if ($provider === 'cequens') {
            $data = $request->validate([
                'api_token' => [$account === null ? 'required' : 'nullable', 'string', 'max:2000'],
                'sender' => ['required', 'string', 'max:11', 'regex:/^[A-Za-z0-9 .\-]{1,11}$/'],
            ]);
            $credentials = ['api_token' => ($data['api_token'] ?? null) ?: ($account->credentials_enc['api_token'] ?? '')];
            $settings = ['sender' => $data['sender']];
        } elseif ($provider === 'smsmisr') {
            $data = $request->validate([
                'username' => ['required', 'string', 'max:100'],
                'password' => [$account === null ? 'required' : 'nullable', 'string', 'max:200'],
                'sender' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9 .\-]{1,100}$/'],
                'environment' => ['required', 'integer', 'in:1,2'],
            ]);
            $credentials = [
                'username' => $data['username'],
                'password' => ($data['password'] ?? null) ?: ($account->credentials_enc['password'] ?? ''),
            ];
            $settings = ['sender' => $data['sender'], 'environment' => (int) $data['environment']];
        } elseif ($provider === 'twilio') {
            $data = $request->validate([
                'account_sid' => ['required', 'string', 'regex:/^AC[0-9a-f]{32}$/'],
                'auth_token' => [$account === null ? 'required' : 'nullable', 'string', 'max:100'],
                'sender' => ['nullable', 'required_without:messaging_service_sid', 'string', 'max:16', 'regex:/^(\+[1-9][0-9]{7,14}|[A-Za-z0-9 ]{1,11})$/'],
                'messaging_service_sid' => ['nullable', 'string', 'regex:/^MG[0-9a-f]{32}$/'],
            ]);
            $credentials = [
                'account_sid' => $data['account_sid'],
                'auth_token' => ($data['auth_token'] ?? null) ?: ($account->credentials_enc['auth_token'] ?? ''),
            ];
            $settings = ['sender' => $data['sender'] ?? null, 'messaging_service_sid' => $data['messaging_service_sid'] ?? null];
        } else {
            $data = $request->validate([
                'access_token' => [$account === null ? 'required' : 'nullable', 'string', 'max:1000'],
                'app_secret' => [$account === null ? 'required' : 'nullable', 'string', 'max:200'],
                'phone_number_id' => ['required', 'string', 'regex:/^[0-9]{5,30}$/'],
                'template_name' => ['required', 'string', 'max:512', 'regex:/^[a-z0-9_]+$/'],
                'template_language' => ['required', 'string', 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/'],
            ]);
            $credentials = [
                'access_token' => ($data['access_token'] ?? null) ?: ($account->credentials_enc['access_token'] ?? ''),
                'app_secret' => ($data['app_secret'] ?? null) ?: ($account->credentials_enc['app_secret'] ?? ''),
                'verify_token' => $account->credentials_enc['verify_token'] ?? Str::random(40),
            ];
            $settings = [
                'phone_number_id' => $data['phone_number_id'],
                'template_name' => $data['template_name'],
                'template_language' => $data['template_language'],
            ];
        }

        $account ??= new IntegrationAccount(['provider' => $provider]);
        $account->fill([
            'credentials_enc' => $credentials,
            'settings' => $settings,
            'connected_by' => $this->context->membershipFor($request->user()->id)?->id,
        ])->save();

        $this->verify($account);

        return back()->with('status', $account->isActive() ? 'messaging-connected' : 'messaging-failed');
    }

    public function check(string $provider): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $account = IntegrationAccount::forProvider($provider) ?? abort(404);
        $this->verify($account);

        return back()->with('status', $account->isActive() ? 'messaging-connected' : 'messaging-failed');
    }

    public function enabled(Request $request, string $provider): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $data = $request->validate(['is_enabled' => ['required', 'boolean']]);
        (IntegrationAccount::forProvider($provider) ?? abort(404))->update(['is_enabled' => $data['is_enabled']]);

        return back()->with('status', 'messaging-updated');
    }

    /** A test message to the person's own mobile number. */
    public function test(Request $request, string $provider): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        $account = IntegrationAccount::forProvider($provider) ?? abort(404);
        $phone = PhoneNumbers::normalize($request->user()->phone);
        if ($phone === null) {
            throw ValidationException::withMessages(['test' => __('Add your mobile number in your notification settings first.')]);
        }

        $tenant = $this->context->require();
        try {
            $this->registry->forProvider($provider)->send($account, new OutgoingMessage(
                to: $phone,
                text: $tenant->name.': '.__('This is a test message from M3een.'),
                params: [$tenant->name, __('This is a test message from M3een.'), $tenant->url()],
                locale: app()->getLocale(),
            ));
        } catch (ChannelException $e) {
            throw ValidationException::withMessages(['test' => $e->getMessage()]);
        }

        return back()->with('status', 'messaging-test-sent');
    }

    public function destroy(string $provider): RedirectResponse
    {
        abort_unless(Gate::allows('settings.manage'), 403);
        IntegrationAccount::forProvider($provider)?->delete();

        return back()->with('status', 'messaging-disconnected');
    }

    private function verify(IntegrationAccount $account): void
    {
        try {
            $label = $this->registry->forProvider($account->provider)->verify($account);
            $account->forceFill(['status' => 'active', 'external_account_email' => mb_substr($label, 0, 255), 'last_error' => null, 'verified_at' => now()])->save();
        } catch (ChannelException $e) {
            $account->forceFill(['status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 500)])->save();
        }
    }
}
