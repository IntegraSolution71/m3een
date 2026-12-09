<?php

namespace App\Modules\Live\Zoom;

use App\Modules\Live\Models\IntegrationAccount;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Calls Zoom's REST API with the academy's own Server-to-Server OAuth app
 * (account id, client id, client secret). Meetings are created on that
 * account's owner ("users/me"), so the academy's Zoom licence and
 * recording settings apply, not Bedaya's.
 *
 * Tokens last one hour and have no refresh token; one is cached per
 * integration account for 55 minutes.
 */
class ZoomClient
{
    private const string TOKEN_URL = 'https://zoom.us/oauth/token';

    private const string API = 'https://api.zoom.us/v2';

    /**
     * Gets a token, which proves the credentials, and reads the account
     * owner's email when the app is allowed to.
     *
     * @return array{email: string|null}
     *
     * @throws ZoomException
     */
    public function verify(IntegrationAccount $account): array
    {
        Cache::forget($this->cacheKey($account));
        $this->token($account);

        // The account's email is shown when the app may read users; an
        // app without that scope still works for meetings.
        try {
            $me = $this->call($account, fn (PendingRequest $http) => $http->get(self::API.'/users/me'));
        } catch (ZoomException $e) {
            if ($e->status === 400 || $e->status === 403) {
                return ['email' => null];
            }

            throw $e;
        }

        return ['email' => is_string($me['email'] ?? null) ? $me['email'] : null];
    }

    /**
     * @return array{id: string, join_url: string, password: string|null}
     *
     * @throws ZoomException
     */
    public function createMeeting(IntegrationAccount $account, string $topic, CarbonInterface $startsAt, int $minutes, ?string $agenda = null): array
    {
        $meeting = $this->call($account, fn (PendingRequest $http) => $http->post(self::API.'/users/me/meetings', [
            'topic' => mb_substr($topic, 0, 200),
            'type' => 2,
            'start_time' => $startsAt->utc()->format('Y-m-d\TH:i:s\Z'),
            'duration' => $minutes,
            'timezone' => 'UTC',
            'agenda' => $agenda === null ? null : mb_substr($agenda, 0, 2000),
            'settings' => [
                'join_before_host' => false,
                'waiting_room' => true,
                'mute_upon_entry' => true,
                'auto_recording' => 'cloud',
            ],
        ]));

        if (! isset($meeting['id'], $meeting['join_url'])) {
            throw new ZoomException(__('Zoom did not return a meeting.'));
        }

        return [
            'id' => (string) $meeting['id'],
            'join_url' => (string) $meeting['join_url'],
            'password' => isset($meeting['password']) ? (string) $meeting['password'] : null,
        ];
    }

    /** @throws ZoomException */
    public function updateMeeting(IntegrationAccount $account, string $meetingId, string $topic, CarbonInterface $startsAt, int $minutes): void
    {
        $this->call($account, fn (PendingRequest $http) => $http->patch(self::API.'/meetings/'.rawurlencode($meetingId), [
            'topic' => mb_substr($topic, 0, 200),
            'start_time' => $startsAt->utc()->format('Y-m-d\TH:i:s\Z'),
            'duration' => $minutes,
            'timezone' => 'UTC',
        ]));
    }

    /** Deleting a meeting that is already gone counts as done. */
    public function deleteMeeting(IntegrationAccount $account, string $meetingId): void
    {
        try {
            $this->call($account, fn (PendingRequest $http) => $http->delete(self::API.'/meetings/'.rawurlencode($meetingId)));
        } catch (ZoomException $e) {
            if ($e->status !== 404) {
                throw $e;
            }
        }
    }

    /**
     * A fresh host link; Zoom's start links expire, so it is never stored.
     *
     * @throws ZoomException
     */
    public function startUrl(IntegrationAccount $account, string $meetingId): string
    {
        $meeting = $this->call($account, fn (PendingRequest $http) => $http->get(self::API.'/meetings/'.rawurlencode($meetingId)));

        return is_string($meeting['start_url'] ?? null) ? $meeting['start_url'] : throw new ZoomException(__('Zoom did not return a start link.'));
    }

    /**
     * @param  callable(PendingRequest): Response  $request
     * @return array<string, mixed>
     *
     * @throws ZoomException
     */
    private function call(IntegrationAccount $account, callable $request): array
    {
        $response = $request(Http::withToken($this->token($account))->acceptJson()->timeout(15));

        if ($response->status() === 401) {
            // A revoked or rotated secret: try once with a new token.
            Cache::forget($this->cacheKey($account));
            $response = $request(Http::withToken($this->token($account))->acceptJson()->timeout(15));
        }

        if ($response->failed()) {
            throw new ZoomException(
                (string) ($response->json('message') ?? __('Zoom answered with an error (:status).', ['status' => $response->status()])),
                $response->status(),
            );
        }

        return (array) ($response->json() ?? []);
    }

    /** @throws ZoomException */
    private function token(IntegrationAccount $account): string
    {
        return Cache::remember($this->cacheKey($account), now()->addMinutes(55), function () use ($account) {
            $credentials = $account->credentials_enc;

            try {
                $response = Http::asForm()
                    ->withBasicAuth($credentials['client_id'], $credentials['client_secret'])
                    ->timeout(15)
                    ->post(self::TOKEN_URL, [
                        'grant_type' => 'account_credentials',
                        'account_id' => $credentials['account_id'],
                    ])
                    ->throw();
            } catch (RequestException $e) {
                throw new ZoomException(
                    (string) ($e->response->json('reason') ?? $e->response->json('error') ?? __('Zoom refused the credentials.')),
                    $e->response->status(),
                );
            }

            return (string) ($response->json('access_token') ?? throw new ZoomException(__('Zoom refused the credentials.')));
        });
    }

    private function cacheKey(IntegrationAccount $account): string
    {
        // The key changes when the credentials change.
        return 'zoom-token:'.$account->id.':'.md5((string) json_encode($account->credentials_enc));
    }
}
