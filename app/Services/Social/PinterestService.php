<?php

namespace App\Services\Social;

use App\Exceptions\PinterestApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Validator;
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
    /**
     * Create an organic Pinterest image Pin.
     */
    public function createPin(
        string $accessToken,
        array $data
    ): array {

        if (blank($accessToken)) {
            throw new RuntimeException(
                'Pinterest access token is missing.'
            );
        }

        $data = $this->validatePinData($data);

        $payload = [
            'board_id' => $data['board_id'],

            'title' => $data['title'],

            'description' => $data['description'],

            'link' => $data['destination_url'],

            'alt_text' => $data['alt_text'] ?? '',

            'media_source' => [
                'source_type' => 'image_url',
                'url' => $data['image_url'],
            ],
        ];

        try {

            $response = Http::withToken($accessToken)
                ->asJson()
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout(60)
                ->withOptions([
                    'allow_redirects' => false,
                ])
                ->post(
                    $this->apiUrl . '/pins',
                    $payload
                );
        } catch (ConnectionException $exception) {

            // Pinterest may have created the Pin even
            // when the response was not received.
            throw new PinterestApiException(
                message: 'Pinterest create Pin connection failed. Publishing outcome is unknown.',
                outcomeUnknown: true,
            );
        }

        $pin = $this->handlePinResponse(
            $response,
            'create',
            true
        );

        return [
            'pin_id' => (string) $pin['id'],

            'pin_url' => $this->generatePinUrl(
                (string) $pin['id']
            ),

            'board_id' => $pin['board_id']
                ?? $data['board_id'],

            'http_status' => $response->status(),

            'data' => $pin,
        ];
    }

    /**
     * Fetch an existing Pinterest Pin.
     */
    public function getPin(
        string $accessToken,
        string $pinId
    ): array {

        if (blank($accessToken)) {
            throw new RuntimeException(
                'Pinterest access token is missing.'
            );
        }

        if (!preg_match('/^\d+$/D', $pinId)) {
            throw new RuntimeException(
                'Invalid Pinterest Pin ID.'
            );
        }

        try {

            $response = Http::withToken($accessToken)
                ->acceptJson()
                ->connectTimeout(10)
                ->timeout(30)
                ->withOptions([
                    'allow_redirects' => false,
                ])
                ->get(
                    $this->apiUrl . '/pins/' . $pinId
                );
        } catch (ConnectionException $exception) {

            throw new PinterestApiException(
                message: 'Unable to connect to Pinterest while fetching Pin.',
            );
        }

        $pin = $this->handlePinResponse(
            $response,
            'fetch'
        );

        return [
            'pin_id' => (string) $pin['id'],

            'pin_url' => $this->generatePinUrl(
                (string) $pin['id']
            ),

            'board_id' => $pin['board_id'] ?? null,

            'http_status' => $response->status(),

            'data' => $pin,
        ];
    }

    /**
     * Validate Pinterest image Pin data.
     */
    protected function validatePinData(
        array $data
    ): array {

        return Validator::make($data, [

            'board_id' => [
                'required',
                'string',
                'regex:/^\d+$/D',
            ],

            'title' => [
                'required',
                'string',
                'max:100',
            ],

            'description' => [
                'required',
                'string',
                'max:500',
            ],

            'destination_url' => [
                'required',
                'string',
                'url:https',
                'max:2048',
            ],

            'image_url' => [
                'required',
                'string',
                'url:https',
                'max:2048',
            ],

            'alt_text' => [
                'nullable',
                'string',
                'max:500',
            ],

        ])->validate();
    }

    /**
     * Handle Pinterest Pin API responses.
     */
    protected function handlePinResponse(
        Response $response,
        string $operation,
        bool $isWrite = false
    ): array {

        $status = $response->status();

        if (!$response->successful()) {

            $errorCode = $response->json('code');

            if (!is_scalar($errorCode)) {
                $errorCode = null;
            }

            $outcomeUnknown = $isWrite && (
                $status >= 500
                || $status === 408
                || ($status >= 300 && $status < 400)
            );

            $message = match ($status) {

                400 => 'Pinterest rejected the request data.',

                401 => 'Pinterest authentication failed.',

                403 => 'Pinterest permission denied.',

                404 => 'Pinterest resource not found.',

                408 => 'Pinterest request timed out.',

                429 => 'Pinterest API rate limit exceeded.',

                default => 'Pinterest API request failed.',
            };

            throw new PinterestApiException(

                message: $message
                    . ' Operation: ' . $operation
                    . '. HTTP: ' . $status,

                httpStatus: $status,

                apiErrorCode: $errorCode !== null
                    ? (string) $errorCode
                    : null,

                retryAfter: $response->header(
                    'Retry-After'
                ) ?: null,

                outcomeUnknown: $outcomeUnknown,
            );
        }

        $data = $response->json();

        if (
            !is_array($data)
            || !is_string($data['id'] ?? null)
            || !preg_match('/^\d+$/D', $data['id'])
        ) {

            throw new PinterestApiException(

                message: 'Invalid Pinterest Pin response.',

                httpStatus: $status,

                outcomeUnknown: $isWrite,
            );
        }

        return $data;
    }

    /**
     * Generate the public Pinterest Pin URL.
     */
    protected function generatePinUrl(
        string $pinId
    ): string {

        return 'https://www.pinterest.com/pin/'
            . $pinId
            . '/';
    }

    /**
     * Refresh Pinterest OAuth access token.
     */
    public function refreshAccessToken(
        string $refreshToken
    ): array {

        if (blank($refreshToken)) {
            throw new RuntimeException(
                'Pinterest refresh token is missing.'
            );
        }

        if (
            blank($this->appId) ||
            blank($this->appSecret)
        ) {
            throw new RuntimeException(
                'Pinterest API credentials are not configured.'
            );
        }

        try {

            $response = Http::asForm()
                ->acceptJson()
                ->withBasicAuth(
                    $this->appId,
                    $this->appSecret
                )
                ->connectTimeout(10)
                ->timeout(30)
                ->withOptions([
                    'allow_redirects' => false,
                ])
                ->post(
                    $this->apiUrl . '/oauth/token',
                    [
                        'grant_type' => 'refresh_token',

                        'refresh_token' => $refreshToken,
                    ]
                );
        } catch (ConnectionException $exception) {

            throw new PinterestApiException(
                message: 'Pinterest token refresh connection failed.',
                outcomeUnknown: true,
            );
        }

        if (!$response->successful()) {

            $errorCode = $response->json('code');

            $status = $response->status();

            throw new PinterestApiException(

                message: 'Pinterest token refresh failed. HTTP: '
                    . $status,

                httpStatus: $status,

                apiErrorCode: is_scalar($errorCode)
                    ? (string) $errorCode
                    : null,

                retryAfter: $response->header(
                    'Retry-After'
                ) ?: null,

                outcomeUnknown: $status >= 500
                    || $status === 408
                    || ($status >= 300 && $status < 400),
            );
        }

        $tokens = $response->json();

        if (
            !is_array($tokens)
            || !is_string($tokens['access_token'] ?? null)
            || blank($tokens['access_token'])
            || !is_numeric($tokens['expires_in'] ?? null)
            || (int) $tokens['expires_in'] <= 0
        ) {
            throw new PinterestApiException(

                message: 'Invalid Pinterest token refresh response.',

                httpStatus: $response->status(),

                outcomeUnknown: true,
            );
        }

        return $tokens;
    }
}
