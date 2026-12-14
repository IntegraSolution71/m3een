<?php

namespace App\Modules\Messaging\Channels;

use App\Modules\Live\Models\IntegrationAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp through the academy's own WhatsApp Cloud API (Meta) number.
 *
 * Credentials: access_token (a system user token), app_secret (signs the
 * webhooks), verify_token (made by M3een, for the webhook handshake).
 * Settings: phone_number_id, template_name, template_language.
 *
 * Business-initiated messages must use a template Meta has approved. The
 * academy's template must have three body variables, filled with the
 * academy's name, the notification title and its link.
 */
class WhatsAppCloud implements MessagingChannel
{
    public function channel(): string
    {
        return 'whatsapp';
    }

    public function verify(IntegrationAccount $account): string
    {
        $response = $this->call(fn () => $this->http($account)->get('/'.$this->phoneNumberId($account), [
            'fields' => 'display_phone_number,verified_name',
        ]));

        return trim($response->json('verified_name', '').' '.$response->json('display_phone_number', '')) ?: 'WhatsApp';
    }

    public function send(IntegrationAccount $account, OutgoingMessage $message): string
    {
        $settings = $account->settings ?? [];
        $template = (string) ($settings['template_name'] ?? '');
        if ($template === '') {
            throw new ChannelException(__('No WhatsApp template is set.'), permanent: true);
        }

        $response = $this->call(fn () => $this->http($account)->post('/'.$this->phoneNumberId($account).'/messages', [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => ltrim($message->to, '+'),
            'type' => 'template',
            'template' => [
                'name' => $template,
                'language' => ['code' => (string) ($settings['template_language'] ?? $message->locale)],
                'components' => [[
                    'type' => 'body',
                    'parameters' => array_map(fn (string $p) => ['type' => 'text', 'text' => self::param($p)], $message->params),
                ]],
            ],
        ]));

        $id = $response->json('messages.0.id');
        if (! is_string($id) || $id === '') {
            throw new ChannelException(__('WhatsApp did not return a message id.'));
        }

        return $id;
    }

    /** Template values may not hold new lines, tabs or long runs of spaces. */
    public static function param(string $value): string
    {
        $value = preg_replace('/\s+/u', ' ', $value) ?? '';

        return mb_substr(trim($value), 0, 900) ?: '-';
    }

    public function validWebhook(IntegrationAccount $account, Request $request): bool
    {
        $secret = (string) ($account->credentials_enc['app_secret'] ?? '');
        $header = (string) $request->header('X-Hub-Signature-256', '');

        if ($secret === '' || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $request->getContent(), $secret), substr($header, 7));
    }

    public function statuses(Request $request): array
    {
        $out = [];
        foreach ((array) $request->json('entry', []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                foreach ((array) ($change['value']['statuses'] ?? []) as $s) {
                    $id = $s['id'] ?? null;
                    if (! is_string($id) || $id === '') {
                        continue;
                    }
                    $status = match ((string) ($s['status'] ?? '')) {
                        'delivered' => 'delivered',
                        'read' => 'read',
                        'failed' => 'failed',
                        default => 'sent',
                    };
                    $error = $s['errors'][0]['title'] ?? $s['errors'][0]['message'] ?? null;
                    $out[$id] = [$status, $status === 'failed' ? mb_substr('WhatsApp: '.(is_string($error) ? $error : 'failed'), 0, 300) : null];
                }
            }
        }

        return $out;
    }

    private function phoneNumberId(IntegrationAccount $account): string
    {
        $id = (string) ($account->settings['phone_number_id'] ?? '');
        if (preg_match('/^[0-9]{5,30}$/', $id) !== 1) {
            throw new ChannelException(__('The WhatsApp phone number id is not set.'), permanent: true);
        }

        return $id;
    }

    private function http(IntegrationAccount $account): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('m3een.messaging.whatsapp_url'), '/').'/'.config('m3een.messaging.whatsapp_graph_version'))
            ->withToken((string) ($account->credentials_enc['access_token'] ?? ''))
            ->acceptJson()
            ->asJson()
            ->timeout(15);
    }

    /** @param callable(): Response $request */
    private function call(callable $request): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException) {
            throw new ChannelException(__('WhatsApp could not be reached.'));
        }

        if ($response->failed()) {
            $detail = $response->json('error.message');
            throw new ChannelException(
                'WhatsApp: '.(is_string($detail) ? mb_substr($detail, 0, 200) : 'HTTP '.$response->status()),
                permanent: $response->clientError() && $response->status() !== 429,
            );
        }

        return $response;
    }
}
