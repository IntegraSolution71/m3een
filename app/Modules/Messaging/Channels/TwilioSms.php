<?php

namespace App\Modules\Messaging\Channels;

use App\Modules\Live\Models\IntegrationAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * SMS through the academy's own Twilio account.
 *
 * Credentials: account_sid, auth_token. Settings: sender (an approved
 * alphanumeric sender id or a Twilio number) or messaging_service_sid.
 * Delivery statuses come back to the account's own status callback,
 * signed with X-Twilio-Signature (HMAC-SHA1 of the URL and the sorted
 * form fields, keyed with the auth token).
 */
class TwilioSms implements MessagingChannel
{
    public function channel(): string
    {
        return 'sms';
    }

    public function verify(IntegrationAccount $account): string
    {
        $response = $this->call(fn () => $this->http($account)->get($this->accountPath($account).'.json'));
        $settings = $account->settings ?? [];

        return (string) ($settings['messaging_service_sid'] ?? $settings['sender'] ?? $response->json('friendly_name', 'Twilio'));
    }

    public function send(IntegrationAccount $account, OutgoingMessage $message): string
    {
        $settings = $account->settings ?? [];
        $form = ['To' => $message->to, 'Body' => $message->text];

        if (! empty($settings['messaging_service_sid'])) {
            $form['MessagingServiceSid'] = $settings['messaging_service_sid'];
        } elseif (! empty($settings['sender'])) {
            $form['From'] = $settings['sender'];
        } else {
            throw new ChannelException(__('No SMS sender is set.'), permanent: true);
        }

        if ($message->statusCallbackUrl !== null) {
            $form['StatusCallback'] = $message->statusCallbackUrl;
        }

        $response = $this->call(fn () => $this->http($account)->asForm()->post($this->accountPath($account).'/Messages.json', $form));
        $sid = $response->json('sid');

        if (! is_string($sid) || $sid === '') {
            throw new ChannelException(__('Twilio did not return a message id.'));
        }

        return $sid;
    }

    public function validWebhook(IntegrationAccount $account, Request $request): bool
    {
        $token = (string) ($account->credentials_enc['auth_token'] ?? '');
        $signature = (string) $request->header('X-Twilio-Signature', '');

        if ($token === '' || $signature === '') {
            return false;
        }

        return hash_equals(self::signature($token, $account->messagingWebhookUrl(), $request->post()), $signature);
    }

    /** @param array<string, mixed> $params */
    public static function signature(string $token, string $url, array $params): string
    {
        ksort($params, SORT_STRING);
        $data = $url;
        foreach ($params as $key => $value) {
            $data .= $key.(is_array($value) ? implode('', $value) : (string) $value);
        }

        return base64_encode(hash_hmac('sha1', $data, $token, true));
    }

    public function statuses(Request $request): array
    {
        $id = $request->post('MessageSid');
        if (! is_string($id) || $id === '') {
            return [];
        }

        $status = match ((string) $request->post('MessageStatus')) {
            'delivered' => 'delivered',
            'read' => 'read',
            'failed', 'undelivered', 'canceled' => 'failed',
            default => 'sent',
        };
        $code = $request->post('ErrorCode');

        return [$id => [$status, $status === 'failed' ? 'Twilio error '.(is_scalar($code) ? (string) $code : '?') : null]];
    }

    private function accountPath(IntegrationAccount $account): string
    {
        return '/2010-04-01/Accounts/'.rawurlencode((string) ($account->credentials_enc['account_sid'] ?? ''));
    }

    private function http(IntegrationAccount $account): PendingRequest
    {
        return Http::baseUrl((string) config('m3een.messaging.twilio_url'))
            ->withBasicAuth((string) ($account->credentials_enc['account_sid'] ?? ''), (string) ($account->credentials_enc['auth_token'] ?? ''))
            ->acceptJson()
            ->timeout(15);
    }

    /** @param callable(): Response $request */
    private function call(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            throw new ChannelException(__('Twilio could not be reached.'));
        }

        if ($response->failed()) {
            $detail = $response->json('message');
            throw new ChannelException(
                'Twilio: '.(is_string($detail) ? mb_substr($detail, 0, 200) : 'HTTP '.$response->status()),
                permanent: $response->clientError() && $response->status() !== 429,
            );
        }

        return $response;
    }
}
