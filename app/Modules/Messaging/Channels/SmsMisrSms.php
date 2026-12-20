<?php

namespace App\Modules\Messaging\Channels;

use App\Modules\Live\Models\IntegrationAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * SMS through the academy's own SMS Misr account (Egypt).
 *
 * Credentials: username, password. Settings: sender (the approved sender
 * name or token SMS Misr gave the account), environment (1 live, 2 test).
 *
 * POST {smsmisr_url}/SMS/ and /Balance/ with the values in the query
 * string; the JSON reply has a code (1901 sent, 6000 balance read; 1902
 * and 1903 bad account or no credit) and SMSID. Taken from the request
 * format of a public client library, not from SMS Misr's own documents,
 * and not yet tried against a real account. No delivery receipts.
 */
class SmsMisrSms implements MessagingChannel
{
    private const int SENT = 1901;

    private const int BALANCE_READ = 6000;

    /** Codes that will not change on a retry: account, sender or number problems. */
    private const array PERMANENT = [1902, 1903, 1904, 1905, 1906, 1907, 1908, 1909, 1910];

    public function channel(): string
    {
        return 'sms';
    }

    public function verify(IntegrationAccount $account): string
    {
        $data = $this->call('Balance/', $this->auth($account));
        if (($data['code'] ?? null) !== self::BALANCE_READ) {
            throw $this->refused($data);
        }

        return (string) (($account->settings ?? [])['sender'] ?? 'SMS Misr');
    }

    public function send(IntegrationAccount $account, OutgoingMessage $message): string
    {
        $sender = (string) (($account->settings ?? [])['sender'] ?? '');
        if ($sender === '') {
            throw new ChannelException(__('No SMS sender is set.'), permanent: true);
        }

        $data = $this->call('SMS/', $this->auth($account) + [
            'sender' => $sender,
            // 1 English (GSM text), 2 Arabic.
            'language' => SmsText::isGsm($message->text) ? 1 : 2,
            'mobile' => ltrim($message->to, '+'),
            'message' => $message->text,
        ]);

        if (($data['code'] ?? null) !== self::SENT) {
            throw $this->refused($data);
        }

        $id = $data['smsid'] ?? null;

        return is_scalar($id) && (string) $id !== '' ? (string) $id : 'smsmisr-'.bin2hex(random_bytes(8));
    }

    public function validWebhook(IntegrationAccount $account, Request $request): bool
    {
        return false;
    }

    public function statuses(Request $request): array
    {
        return [];
    }

    /** @return array<string, int|string> */
    private function auth(IntegrationAccount $account): array
    {
        return [
            'environment' => (int) (($account->settings ?? [])['environment'] ?? 1),
            'username' => (string) ($account->credentials_enc['username'] ?? ''),
            'password' => (string) ($account->credentials_enc['password'] ?? ''),
        ];
    }

    /**
     * @param  array<string, int|string>  $query
     * @return array<string, mixed> keys in lower case (the service capitalises them)
     */
    private function call(string $path, array $query): array
    {
        try {
            $response = Http::baseUrl(rtrim((string) config('m3een.messaging.smsmisr_url'), '/').'/')
                ->acceptJson()
                ->timeout(15)
                ->withQueryParameters($query)
                ->post($path);
        } catch (ConnectionException) {
            throw new ChannelException(__('SMS Misr could not be reached.'));
        }

        if ($response->serverError() || $response->status() === 429) {
            throw new ChannelException('SMS Misr: HTTP '.$response->status());
        }

        $json = $response->json();
        $data = array_change_key_case(is_array($json) ? $json : [], CASE_LOWER);
        if (isset($data['code']) && is_numeric($data['code'])) {
            $data['code'] = (int) $data['code'];
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    private function refused(array $data): ChannelException
    {
        $code = $data['code'] ?? null;

        return new ChannelException(
            'SMS Misr: '.match ($code) {
                1902 => __('the username or password is wrong.'),
                1903 => __('the account has no credit left.'),
                null => __('the reply could not be read.'),
                default => __('error :code', ['code' => is_scalar($code) ? (string) $code : '?']),
            },
            permanent: in_array($code, self::PERMANENT, true),
        );
    }
}
