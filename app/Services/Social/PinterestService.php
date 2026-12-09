<?php

namespace App\Services\Social;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class PinterestService
{
    protected string $appId;

    protected string $appSecret;

    protected string $redirectUri;

    protected string $apiUrl;

    protected string $authorizationUrl;

    protected array $scopes;

    public function __construct()
    {
        $this->appId = (string) config('services.pinterest.app_id');

        $this->appSecret = (string) config('services.pinterest.app_secret');

        $this->redirectUri = (string) config('services.pinterest.redirect_uri');

        $this->apiUrl = rtrim(
            config('services.pinterest.api_url'),
            '/'
        );

        $this->authorizationUrl = config(
            'services.pinterest.authorization_url'
        );

        $this->scopes = config(
            'services.pinterest.scopes',
            []
        );
    }

    /**
     * Generate Pinterest OAuth authorization URL.
     */
    public function getAuthorizationUrl(string $state): string
    {
        if (
            blank($this->appId) ||
            blank($this->appSecret) ||
            blank($this->redirectUri)
        ) {
            throw new RuntimeException(
                'Pinterest API credentials are not configured.'
            );
        }

        $query = http_build_query([
            'client_id' => $this->appId,
            'redirect_uri' => $this->redirectUri,
            'response_type' => 'code',
            'scope' => implode(',', $this->scopes),
            'state' => $state,
        ], '', '&', PHP_QUERY_RFC3986);

        return $this->authorizationUrl . '?' . $query;
    }

    /**
     * Exchange authorization code for access token.
     */
    public function exchangeCodeForToken(string $code): array
    {
        $response = Http::asForm()
            ->acceptJson()
            ->withBasicAuth(
                $this->appId,
                $this->appSecret
            )
            ->connectTimeout(10)
            ->timeout(30)
            ->post($this->apiUrl . '/oauth/token', [
                'grant_type' => 'authorization_code',
                'code' => $code,
                'redirect_uri' => $this->redirectUri,
            ]);

        if (
            $response->failed() ||
            blank($response->json('access_token'))
        ) {
            throw new RuntimeException(
                'Pinterest token exchange failed. HTTP: '
                    . $response->status()
            );
        }

        return $response->json();
    }

    /**
     * Fetch connected Pinterest account information.
     */
    public function getUserAccount(string $accessToken): array
    {
        $response = Http::withToken($accessToken)
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout(30)
            ->get($this->apiUrl . '/user_account');

        if ($response->failed()) {
            throw new RuntimeException(
                'Unable to fetch Pinterest account. HTTP: '
                    . $response->status()
            );
        }

        return $response->json();
    }

    /**
     * Fetch all Pinterest boards with pagination.
     */
    public function getBoards(string $accessToken): array
    {
        if (blank($accessToken)) {
            throw new RuntimeException(
                'Pinterest access token is missing.'
            );
        }

        $boards = [];
        $bookmark = null;
        $seenBookmarks = [];

        do {
            $query = [
                'page_size' => 100,
            ];

            if (filled($bookmark)) {
                $query['bookmark'] = $bookmark;
            }

            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout(30)
                ->get($this->apiUrl . '/boards', $query);

            if ($response->failed()) {
                throw new RuntimeException(
                    'Unable to fetch Pinterest boards. HTTP: '
                        . $response->status()
                );
            }

            $data = $response->json();

            if (!is_array($data) || !is_array($data['items'] ?? null)) {
                throw new RuntimeException(
                    'Invalid Pinterest boards response.'
                );
            }

            foreach ($data['items'] as $board) {
                if (blank($board['id'] ?? null)) {
                    continue;
                }

                $boards[(string) $board['id']] = $board;
            }

            $bookmark = $data['bookmark'] ?? null;

            if (filled($bookmark)) {
                if (in_array($bookmark, $seenBookmarks, true)) {
                    throw new RuntimeException(
                        'Pinterest boards pagination loop detected.'
                    );
                }

                $seenBookmarks[] = $bookmark;
            }
        } while (filled($bookmark));

        return array_values($boards);
    }
}
