<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Services\Social\PinterestService;
use App\Filament\Resources\SocialAccounts\SocialAccountResource;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class PinterestAuthController extends Controller
{
    /**
     * Redirect admin to Pinterest authorization.
     */
    public function redirect(
        Request $request,
        PinterestService $pinterest
    ) {
        $state = Str::random(64);

        $request->session()->put('pinterest_oauth', [
            'state' => $state,
            'user_id' => $request->user()->id,
            'expires_at' => now()->addMinutes(10)->timestamp,
        ]);

        return redirect()->away(
            $pinterest->getAuthorizationUrl($state)
        );
    }

    /**
     * Handle Pinterest OAuth callback.
     */
    public function callback(
        Request $request,
        PinterestService $pinterest
    ) {
        $oauth = $request->session()->pull('pinterest_oauth');

        $state = $request->query('state');

        // Validate OAuth state.

        if (
            !is_array($oauth) ||
            !is_string($state) ||
            !is_string($oauth['state'] ?? null) ||
            !hash_equals($oauth['state'], $state) ||
            ($oauth['user_id'] ?? null) !== $request->user()->id ||
            ($oauth['expires_at'] ?? 0) < now()->timestamp
        ) {
            return $this->connectionFailed(
                'Invalid or expired Pinterest authorization session.'
            );
        }

        // Handle denied authorization.

        if ($request->filled('error')) {
            return $this->connectionFailed(
                'Pinterest authorization was cancelled or denied.'
            );
        }

        $code = $request->query('code');

        if (!is_string($code) || blank($code)) {
            return $this->connectionFailed(
                'Pinterest authorization code is missing.'
            );
        }

        try {

            // Exchange authorization code for tokens.

            $requestedAt = now();

            $tokens = $pinterest->exchangeCodeForToken($code);

            // Fetch Pinterest account information.

            $account = $pinterest->getUserAccount(
                $tokens['access_token']
            );

            $username = $account['username'] ?? null;

            if (!is_string($username) || blank($username)) {
                return $this->connectionFailed(
                    'Unable to identify the Pinterest account.'
                );
            }

            $accountId = (string) ($account['id'] ?? $username);

            // Normalize returned permissions.

            $scopes = $tokens['scope'] ?? null;

            if (is_string($scopes)) {
                $scopes = preg_split(
                    '/[\s,]+/',
                    $scopes,
                    -1,
                    PREG_SPLIT_NO_EMPTY
                );
            }

            // Find or initialize the Pinterest account.

            $socialAccount = SocialAccount::firstOrCreate(
                [
                    'platform' => 'pinterest',
                    'account_id' => $accountId,
                ],
                [
                    'account_name' => $account['business_name']
                        ?? $username,

                    'is_active' => false,

                    'status' => 'disconnected',
                ]
            );

            // Coordinate database updates with token refresh.

            Cache::lock(
                'pinterest-token-refresh:' . $socialAccount->id,
                120
            )->block(10, function () use (
                $socialAccount,
                $account,
                $username,
                $tokens,
                $scopes,
                $requestedAt
            ) {

                // Reload latest account information.

                $socialAccount->refresh();

                $metadata = $socialAccount->metadata ?? [];

                $previousRefreshUnknown =
                    ($metadata['token_refresh_status'] ?? null)
                    === 'outcome_unknown';

                $metadata['account_type'] =
                    $account['account_type'] ?? null;

                $metadata['website_url'] =
                    $account['website_url'] ?? null;

                $metadata['token_refresh_status'] =
                    'reauthorized';

                $metadata['reauthorized_at'] =
                    now()->toIso8601String();

                unset(
                    $metadata['token_refresh_retry_at'],
                    $metadata['token_refresh_attempted_at']
                );

                // Prepare updated account information.

                $updates = [

                    'account_name' => $account['business_name']
                        ?? $username,

                    'username' => $username,

                    'profile_image' => $account['profile_image']
                        ?? null,

                    'profile_url' => 'https://www.pinterest.com/'
                        . rawurlencode($username) . '/',

                    'access_token' => $tokens['access_token'],

                    'token_expires_at' =>
                    is_numeric($tokens['expires_in'] ?? null)
                        && (int) $tokens['expires_in'] > 0
                        ? $requestedAt->copy()->addSeconds(
                            (int) $tokens['expires_in']
                        )
                        : null,

                    'is_active' => true,

                    'status' => 'connected',

                    'connected_at' => now(),

                    'last_synced_at' => now(),

                    'last_error' => null,

                    'metadata' => $metadata,
                ];

                // Preserve existing scopes if not returned.

                if (is_array($scopes)) {
                    $updates['scopes'] = array_values($scopes);
                }

                // Handle refresh token rotation.

                $hasNewRefreshToken =
                    is_string($tokens['refresh_token'] ?? null)
                    && filled($tokens['refresh_token']);

                if ($hasNewRefreshToken) {

                    $updates['refresh_token'] =
                        $tokens['refresh_token'];

                    if (
                        $tokens['refresh_token']
                        !== $socialAccount->refresh_token
                    ) {
                        $updates['refresh_token_expires_at'] = null;
                    }
                } elseif ($previousRefreshUnknown) {

                    // Do not reuse a potentially invalidated token.

                    $updates['refresh_token'] = null;

                    $updates['refresh_token_expires_at'] = null;

                    $updates['last_error'] =
                        'Pinterest did not return a new refresh token. Automatic refresh requires reauthorization.';
                }

                // Store refresh token expiry when provided.

                if (
                    $hasNewRefreshToken &&
                    is_numeric(
                        $tokens['refresh_token_expires_in'] ?? null
                    ) &&
                    (int) $tokens['refresh_token_expires_in'] > 0
                ) {
                    $updates['refresh_token_expires_at'] =
                        $requestedAt->copy()->addSeconds(
                            (int) $tokens['refresh_token_expires_in']
                        );
                }

                // Save account and encrypted tokens.

                $socialAccount->update($updates);
            });

            $socialAccount->refresh();

            if (!$socialAccount->canRefreshToken()) {

                Notification::make()
                    ->title('Pinterest connected')
                    ->body(
                        'Pinterest is connected, but automatic token refresh is not available. Reauthorization may be required.'
                    )
                    ->warning()
                    ->send();
            } else {

                Notification::make()
                    ->title('Pinterest connected successfully')
                    ->body('Your Pinterest account is now connected.')
                    ->success()
                    ->send();
            }

            return redirect(
                SocialAccountResource::getUrl('index')
            );
        } catch (Throwable $exception) {

            // Avoid exposing tokens or sensitive API responses.

            return $this->connectionFailed(
                'Unable to connect Pinterest. Please try again.'
            );
        }
    }

    /**
     * Handle failed Pinterest connection.
     */
    protected function connectionFailed(string $message)
    {
        Notification::make()
            ->title('Pinterest connection failed')
            ->body($message)
            ->danger()
            ->send();

        return redirect(
            SocialAccountResource::getUrl('index')
        );
    }
}
