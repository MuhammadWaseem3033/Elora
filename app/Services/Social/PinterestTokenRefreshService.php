<?php

namespace App\Services\Social;

use App\Exceptions\PinterestApiException;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Throwable;

class PinterestTokenRefreshService
{
    public function __construct(
        protected PinterestService $pinterest
    ) {}

    /**
     * Get a valid access token for Pinterest API requests.
     */
    public function getValidAccessToken(
        SocialAccount $account
    ): string {

        $account = $this->refreshIfNeeded($account);

        if (!$account->isConnected()) {
            throw new RuntimeException(
                'Pinterest account does not have a valid access token.'
            );
        }

        return $account->access_token;
    }

    /**
     * Refresh the access token when required.
     */
    public function refreshIfNeeded(
        SocialAccount $account,
        int $bufferMinutes = 1440
    ): SocialAccount {

        if (!$account->exists || $account->platform !== 'pinterest') {
            throw new RuntimeException(
                'Invalid Pinterest social account.'
            );
        }

        return Cache::lock(
            'pinterest-token-refresh:' . $account->id,
            120
        )->block(10, function () use ($account, $bufferMinutes) {

            // Reload the account after acquiring the lock.
            $account = SocialAccount::findOrFail($account->id);

            if (!$account->isAuthorized()) {
                throw new RuntimeException(
                    'Pinterest account is disabled or unauthorized.'
                );
            }

            if (!$account->needsTokenRefresh($bufferMinutes)) {
                return $account;
            }

            if (!$account->canRefreshToken()) {

                $account->update([
                    'last_error' =>
                    'Pinterest refresh token is missing or expired. Reauthorization required.',
                ]);

                // Continue using the current token if still valid.
                if ($account->isConnected()) {
                    return $account;
                }

                throw new RuntimeException(
                    'Pinterest account requires reauthorization.'
                );
            }

            return $this->performRefresh($account);
        });
    }

    /**
     * Request and securely store refreshed tokens.
     */
    protected function performRefresh(
        SocialAccount $account
    ): SocialAccount {

        $metadata = $account->metadata ?? [];

        if (
            ($metadata['token_refresh_status'] ?? null)
            === 'outcome_unknown'
        ) {
            throw new RuntimeException(
                'Previous Pinterest token refresh outcome is unknown. Reauthorization required.'
            );
        }

        // Respect an existing refresh cooldown.
        $retryAt = (int) (
            $metadata['token_refresh_retry_at'] ?? 0
        );

        if ($retryAt > now()->timestamp) {

            if ($account->isConnected()) {
                return $account;
            }

            throw new RuntimeException(
                'Pinterest token refresh is temporarily deferred.'
            );
        }

        // Persist the attempt before making the API request.
        $metadata['token_refresh_status'] = 'outcome_unknown';

        $metadata['token_refresh_attempted_at'] =
            now()->toIso8601String();

        $account->update([
            'metadata' => $metadata,
        ]);

        $requestedAt = now();

        try {

            $tokens = $this->pinterest->refreshAccessToken(
                $account->refresh_token
            );

            $updates = [
                'access_token' => $tokens['access_token'],

                'token_expires_at' => $requestedAt->copy()
                    ->addSeconds((int) $tokens['expires_in']),

                'last_error' => null,
            ];

            // Handle refresh token rotation.
            if (
                is_string($tokens['refresh_token'] ?? null)
                && filled($tokens['refresh_token'])
            ) {
                $updates['refresh_token'] =
                    $tokens['refresh_token'];

                // A rotated token may have a different expiry.
                if ($tokens['refresh_token'] !== $account->refresh_token) {
                    $updates['refresh_token_expires_at'] = null;
                }
            }

            if (
                is_numeric($tokens['refresh_token_expires_in'] ?? null)
                && (int) $tokens['refresh_token_expires_in'] > 0
            ) {
                $updates['refresh_token_expires_at'] =
                    $requestedAt->copy()->addSeconds(
                        (int) $tokens['refresh_token_expires_in']
                    );
            }

            // Update scopes only when returned by Pinterest.
            if (isset($tokens['scope'])) {

                $scopes = $tokens['scope'];

                if (is_string($scopes)) {

                    $scopes = preg_split(
                        '/[\s,]+/',
                        $scopes,
                        -1,
                        PREG_SPLIT_NO_EMPTY
                    );
                }

                if (is_array($scopes)) {
                    $updates['scopes'] = array_values($scopes);
                }
            }

            $metadata['token_refresh_status'] = 'successful';

            $metadata['token_refreshed_at'] =
                now()->toIso8601String();

            unset($metadata['token_refresh_retry_at']);

            $updates['metadata'] = $metadata;

            $account->update($updates);

            return $account->refresh();
        } catch (PinterestApiException $exception) {

            $metadata['token_refresh_status'] =
                $exception->requiresReconciliation()
                ? 'outcome_unknown'
                : 'failed';

            $delay = 900;

            if ($exception->isRateLimited()) {

                $retryAfter = $exception->retryAfter;

                if (is_string($retryAfter) && ctype_digit($retryAfter)) {

                    $delay = max(60, (int) $retryAfter);
                } elseif (filled($retryAfter)) {

                    $timestamp = strtotime($retryAfter);

                    if ($timestamp !== false) {
                        $delay = max(
                            60,
                            $timestamp - now()->timestamp
                        );
                    }
                }
            }

            $metadata['token_refresh_retry_at'] =
                now()->addSeconds($delay)->timestamp;

            $account->update([
                'metadata' => $metadata,

                'last_error' => $exception->getMessage(),
            ]);

            if (
                !$exception->requiresReconciliation()
                && $account->isConnected()
            ) {
                return $account;
            }

            throw $exception;
        } catch (Throwable $exception) {

            // Do not expose tokens or sensitive response data.
            throw new RuntimeException(
                'Pinterest token refresh could not be safely completed.'
            );
        }
    }
}
