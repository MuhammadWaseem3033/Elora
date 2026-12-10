<?php

namespace Tests\Feature\Social;

use App\Exceptions\PinterestApiException;
use App\Models\SocialAccount;
use App\Services\Social\PinterestService;
use App\Services\Social\PinterestTokenRefreshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PinterestTokenRefreshTest extends TestCase
{
    protected string $apiUrl = 'https://api.pinterest.com/v5';

    use RefreshDatabase {
        refreshDatabase as protected refreshTestingDatabase;
    }

    public function refreshDatabase(): void
    {
        if (
            !app()->environment('testing') ||
            config('database.default') !== 'sqlite' ||
            config('database.connections.sqlite.database') !== ':memory:' ||
            filled(config('database.connections.sqlite.url'))
        ) {
            throw new \RuntimeException(
                'Unsafe testing database configuration.'
            );
        }

        $this->refreshTestingDatabase();
    }



    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.pinterest.api_url' => $this->apiUrl,
            'services.pinterest.app_id' => 'test-app-id',
            'services.pinterest.app_secret' => 'test-app-secret',
            'cache.default' => 'array',
        ]);

        Http::preventStrayRequests();
    }

    protected function createAccount(
        array $attributes = []
    ): SocialAccount {

        return SocialAccount::create(array_merge([
            'platform' => 'pinterest',
            'account_id' => 'test-pinterest-account',
            'account_name' => 'Test Pinterest Account',
            'access_token' => 'old-access-token',
            'refresh_token' => 'old-refresh-token',
            'token_expires_at' => now()->addHours(2),
            'refresh_token_expires_at' => now()->addDays(60),
            'scopes' => ['pins:read', 'pins:write'],
            'is_active' => true,
            'status' => 'connected',
            'connected_at' => now(),
        ], $attributes));
    }

    public function test_valid_token_does_not_refresh(): void
    {
        Http::fake();

        $account = $this->createAccount([
            'token_expires_at' => now()->addDays(10),
        ]);

        $token = app(PinterestTokenRefreshService::class)
            ->getValidAccessToken($account);

        $this->assertSame('old-access-token', $token);

        Http::assertNothingSent();
    }

    public function test_refresh_api_sends_correct_request(): void
    {
        Http::fake([
            $this->apiUrl . '/oauth/token' => Http::response([
                'access_token' => 'new-access-token',
                'expires_in' => 2592000,
            ], 200),
        ]);

        $tokens = app(PinterestService::class)
            ->refreshAccessToken('old-refresh-token');

        $this->assertSame(
            'new-access-token',
            $tokens['access_token']
        );

        Http::assertSent(function (Request $request) {

            return $request->method() === 'POST'
                && $request->url() === $this->apiUrl . '/oauth/token'
                && $request['grant_type'] === 'refresh_token'
                && $request['refresh_token'] === 'old-refresh-token'
                && $request->hasHeader(
                    'Authorization',
                    'Basic ' . base64_encode(
                        'test-app-id:test-app-secret'
                    )
                );
        });

        Http::assertSentCount(1);
    }

    public function test_expiring_token_is_refreshed(): void
    {
        Http::fake([
            $this->apiUrl . '/oauth/token' => Http::response([
                'access_token' => 'new-access-token',
                'refresh_token' => 'new-refresh-token',
                'expires_in' => 2592000,
                'refresh_token_expires_in' => 5184000,
            ], 200),
        ]);

        $account = $this->createAccount();

        $result = app(PinterestTokenRefreshService::class)
            ->refreshIfNeeded($account);

        $this->assertSame(
            'new-access-token',
            $result->access_token
        );

        $this->assertSame(
            'new-refresh-token',
            $result->refresh_token
        );

        $this->assertTrue(
            $result->token_expires_at->gt(now()->addDays(29))
        );

        $this->assertSame(
            'successful',
            $result->metadata['token_refresh_status']
        );

        Http::assertSentCount(1);
    }

    public function test_existing_refresh_token_is_preserved(): void
    {
        Http::fake([
            $this->apiUrl . '/oauth/token' => Http::response([
                'access_token' => 'new-access-token',
                'expires_in' => 2592000,
            ], 200),
        ]);

        $account = $this->createAccount();

        $result = app(PinterestTokenRefreshService::class)
            ->refreshIfNeeded($account);

        $this->assertSame(
            'old-refresh-token',
            $result->refresh_token
        );

        $this->assertSame(
            ['pins:read', 'pins:write'],
            $result->scopes
        );
    }

    public function test_expired_access_token_is_refreshed(): void
    {
        Http::fake([
            $this->apiUrl . '/oauth/token' => Http::response([
                'access_token' => 'new-access-token',
                'expires_in' => 2592000,
            ], 200),
        ]);

        $account = $this->createAccount([
            'token_expires_at' => now()->subHour(),
        ]);

        $token = app(PinterestTokenRefreshService::class)
            ->getValidAccessToken($account);

        $this->assertSame('new-access-token', $token);

        Http::assertSentCount(1);
    }

    public function test_disabled_account_cannot_refresh(): void
    {
        Http::fake();

        $account = $this->createAccount([
            'is_active' => false,
        ]);

        try {

            app(PinterestTokenRefreshService::class)
                ->refreshIfNeeded($account);

            $this->fail('Disabled account was accepted.');
        } catch (\RuntimeException $exception) {

            $this->assertStringContainsString(
                'disabled',
                $exception->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_expired_refresh_token_blocks_refresh(): void
    {
        Http::fake();

        $account = $this->createAccount([
            'token_expires_at' => now()->subHour(),
            'refresh_token_expires_at' => now()->subDay(),
        ]);

        try {

            app(PinterestTokenRefreshService::class)
                ->refreshIfNeeded($account);

            $this->fail('Expired refresh token was accepted.');
        } catch (\RuntimeException $exception) {

            $this->assertStringContainsString(
                'reauthorization',
                $exception->getMessage()
            );
        }

        Http::assertNothingSent();
    }

    public function test_rate_limit_creates_refresh_cooldown(): void
    {
        Http::fake([
            $this->apiUrl . '/oauth/token' => Http::response([
                'code' => 8,
            ], 429, [
                'Retry-After' => '300',
            ]),
        ]);

        $account = $this->createAccount();

        $service = app(PinterestTokenRefreshService::class);

        $result = $service->refreshIfNeeded($account);

        $this->assertSame(
            'old-access-token',
            $result->access_token
        );

        $this->assertGreaterThan(
            now()->timestamp,
            $result->metadata['token_refresh_retry_at']
        );

        // A second attempt must respect the cooldown.

        $service->refreshIfNeeded($account);

        Http::assertSentCount(1);
    }

    public function test_connection_failure_blocks_unsafe_retry(): void
    {
        Http::fake([
            $this->apiUrl . '/oauth/token' =>
            Http::failedConnection(),
        ]);

        $account = $this->createAccount();

        $service = app(PinterestTokenRefreshService::class);

        try {

            $service->refreshIfNeeded($account);

            $this->fail('Connection exception was not thrown.');
        } catch (PinterestApiException $exception) {

            $this->assertTrue(
                $exception->requiresReconciliation()
            );
        }

        $account->refresh();

        $this->assertSame(
            'outcome_unknown',
            $account->metadata['token_refresh_status']
        );

        try {

            $service->refreshIfNeeded($account);

            $this->fail('Unsafe refresh retry was accepted.');
        } catch (\RuntimeException $exception) {

            $this->assertStringContainsString(
                'outcome is unknown',
                $exception->getMessage()
            );
        }
    }

    public function test_tokens_are_encrypted_in_database(): void
    {
        $account = $this->createAccount();

        $this->assertNotSame(
            'old-access-token',
            $account->getRawOriginal('access_token')
        );

        $this->assertNotSame(
            'old-refresh-token',
            $account->getRawOriginal('refresh_token')
        );

        $this->assertSame(
            'old-access-token',
            $account->access_token
        );

        $this->assertArrayNotHasKey(
            'access_token',
            $account->toArray()
        );

        $this->assertArrayNotHasKey(
            'refresh_token',
            $account->toArray()
        );
    }
}
