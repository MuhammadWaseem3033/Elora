<?php

namespace Tests\Feature\Social;

use App\Exceptions\PinterestApiException;
use App\Services\Social\PinterestService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class PinterestServiceTest extends TestCase
{
    protected string $apiUrl = 'https://api.pinterest.com/v5';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.pinterest.api_url' => $this->apiUrl,
        ]);

        Http::preventStrayRequests();
    }

    protected function pinData(): array
    {
        return [
            'board_id' => '123456789',

            'title' => 'Elegant Satin Midi Dress',

            'description' => 'Discover elegant satin midi dress styling at ÉLORA Fashion Trends.',

            'destination_url' => 'https://elorafashiontrends.com/design/elegant-satin-midi-dress',

            'image_url' => 'https://elorafashiontrends.com/images/designs/test-dress.webp',

            'alt_text' => 'Elegant satin midi dress with a flowing silhouette.',
        ];
    }

    public function test_pin_can_be_created_successfully(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::response([
                'id' => '987654321',
                'board_id' => '123456789',
                'title' => 'Elegant Satin Midi Dress',
            ], 201),
        ]);

        $result = app(PinterestService::class)
            ->createPin('fake-access-token', $this->pinData());

        $this->assertSame('987654321', $result['pin_id']);

        $this->assertSame(
            'https://www.pinterest.com/pin/987654321/',
            $result['pin_url']
        );

        $this->assertSame(201, $result['http_status']);

        Http::assertSent(function (Request $request) {

            return $request->method() === 'POST'
                && $request->url() === $this->apiUrl . '/pins'
                && $request->hasHeader(
                    'Authorization',
                    'Bearer fake-access-token'
                )
                && $request['board_id'] === '123456789'
                && $request['title'] === $this->pinData()['title']
                && $request['description'] === $this->pinData()['description']
                && $request['alt_text'] === $this->pinData()['alt_text']
                && $request['link'] === $this->pinData()['destination_url']
                && $request['media_source']['source_type'] === 'image_url'
                && $request['media_source']['url'] === $this->pinData()['image_url'];
        });

        Http::assertSentCount(1);
    }

    public function test_existing_pin_can_be_fetched(): void
    {
        Http::fake([
            $this->apiUrl . '/pins/987654321' => Http::response([
                'id' => '987654321',
                'board_id' => '123456789',
            ], 200),
        ]);

        $result = app(PinterestService::class)
            ->getPin('fake-access-token', '987654321');

        $this->assertSame('987654321', $result['pin_id']);

        $this->assertSame(200, $result['http_status']);

        Http::assertSent(function (Request $request) {

            return $request->method() === 'GET'
                && $request->url() === $this->apiUrl . '/pins/987654321';
        });

        Http::assertSentCount(1);
    }

    public function test_invalid_title_is_rejected_before_api_request(): void
    {
        Http::fake();

        $data = $this->pinData();

        $data['title'] = str_repeat('A', 101);

        try {

            app(PinterestService::class)
                ->createPin('fake-access-token', $data);

            $this->fail('Validation exception was not thrown.');

        } catch (ValidationException $exception) {

            $this->assertArrayHasKey(
                'title',
                $exception->errors()
            );
        }

        Http::assertNothingSent();
    }

    public function test_invalid_board_id_is_rejected(): void
    {
        Http::fake();

        $data = $this->pinData();

        $data['board_id'] = 'invalid-board';

        try {

            app(PinterestService::class)
                ->createPin('fake-access-token', $data);

            $this->fail('Validation exception was not thrown.');

        } catch (ValidationException $exception) {

            $this->assertArrayHasKey(
                'board_id',
                $exception->errors()
            );
        }

        Http::assertNothingSent();
    }

    public function test_authentication_error_is_handled(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::response([
                'code' => 2,
                'message' => 'Invalid access token',
            ], 401),
        ]);

        try {

            app(PinterestService::class)
                ->createPin('expired-token', $this->pinData());

            $this->fail('API exception was not thrown.');

        } catch (PinterestApiException $exception) {

            $this->assertSame(401, $exception->httpStatus);

            $this->assertTrue(
                $exception->isAuthenticationError()
            );

            $this->assertFalse(
                $exception->requiresReconciliation()
            );
        }

        Http::assertSentCount(1);
    }

    public function test_permission_error_is_handled(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::response([
                'code' => 4,
                'message' => 'Permission denied',
            ], 403),
        ]);

        try {

            app(PinterestService::class)
                ->createPin('fake-access-token', $this->pinData());

            $this->fail('API exception was not thrown.');

        } catch (PinterestApiException $exception) {

            $this->assertSame(403, $exception->httpStatus);

            $this->assertTrue(
                $exception->isPermissionError()
            );
        }

        Http::assertSentCount(1);
    }

    public function test_rate_limit_is_handled(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::response([
                'code' => 8,
                'message' => 'Rate limit exceeded',
            ], 429, [
                'Retry-After' => '60',
            ]),
        ]);

        try {

            app(PinterestService::class)
                ->createPin('fake-access-token', $this->pinData());

            $this->fail('API exception was not thrown.');

        } catch (PinterestApiException $exception) {

            $this->assertTrue(
                $exception->isRateLimited()
            );

            $this->assertSame(
                '60',
                $exception->retryAfter
            );
        }

        Http::assertSentCount(1);
    }

    public function test_server_error_requires_reconciliation(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::response([
                'message' => 'Internal server error',
            ], 500),
        ]);

        try {

            app(PinterestService::class)
                ->createPin('fake-access-token', $this->pinData());

            $this->fail('API exception was not thrown.');

        } catch (PinterestApiException $exception) {

            $this->assertTrue(
                $exception->isServerError()
            );

            $this->assertTrue(
                $exception->requiresReconciliation()
            );
        }

        Http::assertSentCount(1);
    }

    public function test_connection_failure_requires_reconciliation(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::failedConnection(),
        ]);

        try {

            app(PinterestService::class)
                ->createPin('fake-access-token', $this->pinData());

            $this->fail('API exception was not thrown.');

        } catch (PinterestApiException $exception) {

            $this->assertTrue(
                $exception->requiresReconciliation()
            );

            $this->assertSame(0, $exception->httpStatus);
        }
    }

    public function test_invalid_success_response_requires_reconciliation(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::response([
                'title' => 'Missing Pin ID',
            ], 201),
        ]);

        try {

            app(PinterestService::class)
                ->createPin('fake-access-token', $this->pinData());

            $this->fail('API exception was not thrown.');

        } catch (PinterestApiException $exception) {

            $this->assertTrue(
                $exception->requiresReconciliation()
            );
        }

        Http::assertSentCount(1);
    }
}