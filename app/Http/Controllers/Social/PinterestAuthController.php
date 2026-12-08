<?php

namespace App\Http\Controllers\Social;

use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Services\Social\PinterestService;
use App\Filament\Resources\SocialAccounts\SocialAccountResource;
use Filament\Notifications\Notification;
use Illuminate\Http\Request;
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
            !hash_equals($oauth['state'], $state) ||
            $oauth['user_id'] !== $request->user()->id ||
            $oauth['expires_at'] < now()->timestamp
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

            $tokens = $pinterest->exchangeCodeForToken($code);

            // Fetch Pinterest account information.

            $account = $pinterest->getUserAccount(
                $tokens['access_token']
            );

            $username = $account['username'] ?? null;

            if (blank($username)) {
                return $this->connectionFailed(
                    'Unable to identify the Pinterest account.'
                );
            }

            $accountId = (string) ($account['id'] ?? $username);

            $scopes = $tokens['scope'] ?? [];

            if (is_string($scopes)) {
                $scopes = preg_split(
                    '/[\s,]+/',
                    $scopes,
                    -1,
                    PREG_SPLIT_NO_EMPTY
                );
            }

            // Store connected social account.

            SocialAccount::updateOrCreate(
                [
                    'platform' => 'pinterest',
                    'account_id' => $accountId,
                ],
                [
                    'account_name' => $account['business_name']
                        ?? $username,

                    'username' => $username,

                    'profile_image' => $account['profile_image']
                        ?? null,

                    'profile_url' => 'https://www.pinterest.com/'
                        . rawurlencode($username) . '/',

                    'access_token' => $tokens['access_token'],

                    'refresh_token' => $tokens['refresh_token']
                        ?? null,

                    'token_expires_at' => isset($tokens['expires_in'])
                        ? now()->addSeconds((int) $tokens['expires_in'])
                        : null,

                    'refresh_token_expires_at' =>
                        isset($tokens['refresh_token_expires_in'])
                            ? now()->addSeconds(
                                (int) $tokens['refresh_token_expires_in']
                            )
                            : null,

                    'scopes' => $scopes,

                    'is_active' => true,

                    'status' => 'connected',

                    'connected_at' => now(),

                    'last_synced_at' => now(),

                    'last_error' => null,

                    'metadata' => [
                        'account_type' => $account['account_type']
                            ?? null,

                        'website_url' => $account['website_url']
                            ?? null,
                    ],
                ]
            );

            Notification::make()
                ->title('Pinterest connected successfully')
                ->body('Your Pinterest account is now connected.')
                ->success()
                ->send();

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
