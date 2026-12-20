<?php

namespace App\Modules\Messaging\Channels;

use App\Modules\Live\Models\IntegrationAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * SMS through the academy's own CEQUENS account (Egypt and the region).
 *
 * Credentials: api_token (Bearer). Settings: sender (the sender name
 * CEQUENS approved for the account).
 *
 * POST {cequens_url}/sms/v1/messages with JSON senderName, messageText,
 * messageType (text|unicode) and recipients; the reply carries messageId.
 * Taken from CEQUENS' public API reference; not yet tried against a real
 * account. CEQUENS has no documented call that only checks a token, so
 * verify() checks the saved values only and the test message is the real
 * check. Delivery receipts (dlrUrl) are not requested: their signing is
 * not documented, so messages stay "sent".
 */
class CequensSms implements MessagingChannel
{
    public function channel(): string
    {
        return 'sms';
    }

    public function verify(IntegrationAccount $account): string
    {
        $sender = (string) (($account->settings ?? [])['sender'] ?? '');
        if (($account->credentials_enc['api_token'] ?? '') === '' || $sender === '') {
            throw new ChannelException(__('Add the API token and the sender name.'), permanent: true);
        }

        return $sender;
    }

    public function send(IntegrationAccount $account, OutgoingMessage $message): string
    {
        $sender = $this->verify($account);

        try {
            $response = Http::baseUrl((string) config('m3een.messaging.cequens_url'))
                ->withToken((string) $account->credentials_enc['api_token'])
                ->acceptJson()
                ->timeout(15)
                ->post('/sms/v1/messages', [
                    'senderName' => $sender,
                    'messageText' => $message->text,
                    'messageType' => SmsText::isGsm($message->text) ? 'text' : 'unicode',
                    // CEQUENS takes international numbers without the +.
                    'recipients' => ltrim($message->to, '+'),
                ]);
        } catch (ConnectionException) {
            throw new ChannelException(__('CEQUENS could not be reached.'));
        }

        $this->failIfRefused($response);
        $id = $response->json('messageId') ?? $response->json('data.SentSMSIDs.0.SMSId');

        if (! is_scalar($id) || (string) $id === '') {
            throw new ChannelException(__('CEQUENS did not return a message id.'));
        }

        return (string) $id;
    }

    public function validWebhook(IntegrationAccount $account, Request $request): bool
    {
        return false;
    }

    public function statuses(Request $request): array
    {
        return [];
    }

    private function failIfRefused(Response $response): void
    {
        if ($response->successful()) {
            return;
        }

        // CEQUENS errors look like {"replyCode":-1,"replyMessage":"...",
        // "error":{"status":401,"description":"..."}} (seen 2026-12-20).
        $detail = $response->json('replyMessage') ?? $response->json('error.description')
            ?? $response->json('message') ?? $response->json('error.message');
        throw new ChannelException(
            'CEQUENS: '.(is_string($detail) ? mb_substr($detail, 0, 200) : 'HTTP '.$response->status()),
            permanent: $response->clientError() && $response->status() !== 429,
        );
    }
}
