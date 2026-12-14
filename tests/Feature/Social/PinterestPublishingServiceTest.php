<?php

namespace Tests\Feature\Social;

use App\Jobs\Social\PublishPinterestPost;
use App\Models\Category;
use App\Models\Design;
use App\Models\SocialAccount;
use App\Models\SocialBoard;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use App\Models\SocialPublishingLog;
use App\Services\Social\PinterestPublishingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class PinterestPublishingServiceTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as protected refreshTestingDatabase;
    }

    protected PinterestPublishingService $service;

    protected SocialAccount $account;

    protected SocialBoard $board;

    protected Design $design;

    protected SocialPost $post;

    protected SocialPostTarget $target;

    protected string $apiUrl =
    'https://api.pinterest.test/v5';

    /**
     * Protect the actual application database.
     */
    public function refreshDatabase()
    {
        if (
            !app()->environment('testing')
            || config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || filled(config('database.connections.sqlite.url'))
        ) {
            throw new RuntimeException(
                'Tests require an isolated SQLite memory database.'
            );
        }

        $this->refreshTestingDatabase();
    }

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'cache.default' => 'array',

            'services.pinterest.api_url' => $this->apiUrl,

            'services.pinterest.app_id' => 'test-app-id',

            'services.pinterest.app_secret' => 'test-app-secret',

            'social.pinterest.publishing_enabled' => true,

            'social.pinterest.activation_at'
            => now()
                ->subDays(2)
                ->toIso8601String(),

            'social.pinterest.automatic_scheduling' => false,

            'social.pinterest.daily_limit' => 12,

            'social.pinterest.interval_minutes' => 120,

            'social.pinterest.timezone' => 'Asia/Karachi',
            'filesystems.disks.public_uploads.url' =>
            'https://elora.test',
        ]);

        Http::preventStrayRequests();

        Storage::fake('public_uploads', [
            'url' => 'https://elora.test',
            'visibility' => 'public',
        ]);

        $this->service = app(
            PinterestPublishingService::class
        );

        $this->createPublishingEnvironment();
    }

    /**
     * Prepare isolated publishing records.
     */
    protected function createPublishingEnvironment(): void
    {
        $this->account = SocialAccount::create([
            'platform' => 'pinterest',
            'account_id' => '123456789',
            'account_name' => 'Elora Test Account',
            'username' => 'elora_test',
            'access_token' => 'test-access-token',
            'refresh_token' => 'test-refresh-token',
            'token_expires_at' => now()->addDays(30),
            'refresh_token_expires_at' => now()->addDays(60),
            'scopes' => [
                'pins:read',
                'pins:write',
                'boards:read',
            ],
            'status' => 'connected',
            'is_active' => true,
            'connected_at' => now(),
        ]);

        $this->board = SocialBoard::create([
            'social_account_id' => $this->account->id,
            'platform' => 'pinterest',
            'board_id' => '987654321',
            'name' => 'Outfit Ideas',
            'privacy' => 'PUBLIC',
            'is_active' => true,
        ]);

        $category = Category::create([
            'name' => 'Outfit Ideas',
            'slug' => 'outfit-ideas',
            'description' => 'Fashion outfit inspiration.',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->design = Design::create([
            'category_id' => $category->id,
            'title' => 'Elegant Outfit Ideas',
            'slug' => 'elegant-outfit-ideas',
            'short_description' => 'Elegant everyday outfit ideas.',
            'description' => '<p>Fashion inspiration.</p>',
            'featured_image' => 'images/designs/test.jpg',
            'designer' => 'Elora Test',
            'collection_name' => 'Test Collection',
            'status' => 'published',
            'is_featured' => false,
            'published_at' => now()->subHour(),
            'sort_order' => 1,
        ]);

        $this->post = SocialPost::create([
            'source_type' => $this->design->getMorphClass(),
            'source_id' => $this->design->id,
            'title' => 'Elegant Outfit Ideas',
            'description' => 'Discover elegant everyday outfit ideas.',
            'destination_url' =>
            'https://elora.test/design/elegant-outfit-ideas',
            'keywords' => ['outfit ideas'],
            'hashtags' => [],
            'post_type' => 'image',
            'status' => 'scheduled',
            'is_automated' => true,
            'scheduled_at' => now()->subMinute(),
        ]);

        $manager = new \Intervention\Image\ImageManager(
            new \Intervention\Image\Drivers\Gd\Driver()
        );

        $image = $manager->create(1000, 1500);

        $image->fill('#B89B78');

        $imagePath = 'images/social-posts/pinterest/test.jpg';

        Storage::disk('public_uploads')->put(
            $imagePath,
            (string) $image->toJpeg(95)
        );

        $this->post->media()->create([
            'media_type' => 'image',
            'platform' => 'pinterest',
            'disk' => 'public_uploads',
            'file_path' => $imagePath,
            'mime_type' => 'image/jpeg',
            'alt_text' => 'Elegant fashion outfit.',
            'width' => 1000,
            'height' => 1500,
            'file_size' => Storage::disk('public_uploads')
                ->size($imagePath),
            'sort_order' => 0,
            'is_primary' => true,
        ]);

        $this->target = $this->post->targets()->create([
            'social_account_id' => $this->account->id,
            'platform' => 'pinterest',
            'board_id' => $this->board->board_id,
            'board_name' => $this->board->name,
            'title' => $this->post->title,
            'description' => $this->post->description,
            'destination_url' => $this->post->destination_url,
            'hashtags' => [],
            'status' => 'scheduled',
            'scheduled_at' => now()->subMinute(),
            'attempts' => 0,
            'max_attempts' => 3,
        ]);
    }

    /**
     * Mock a successful Pinterest API response.
     */
    protected function fakeSuccessfulPin(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::response([
                'id' => '112233445566',
                'board_id' => $this->board->board_id,
                'title' => $this->post->title,
            ], 201),
        ]);
    }

    public function test_scheduled_target_is_published(): void
    {
        $this->fakeSuccessfulPin();

        $this->service->publish($this->target->id);

        $target = $this->target->fresh();

        $this->assertSame('published', $target->status);

        $this->assertSame(
            '112233445566',
            $target->external_post_id
        );

        $this->assertSame(
            'https://www.pinterest.com/pin/112233445566/',
            $target->external_post_url
        );

        $this->assertNotNull($target->published_at);

        $this->assertNull($target->processing_at);

        $this->assertEquals(1, $target->attempts);

        $this->assertSame(
            'confirmed',
            $target->metadata['publish_outcome']
        );

        Http::assertSentCount(1);
    }

    public function test_correct_pinterest_payload_is_sent(): void
    {
        $this->fakeSuccessfulPin();

        $this->service->publish($this->target->id);

        Http::assertSent(function ($request) {
            return $request->url() === $this->apiUrl . '/pins'

                && $request->method() === 'POST'

                && $request->hasHeader(
                    'Authorization',
                    'Bearer test-access-token'
                )

                && $request['board_id'] ===
                $this->board->board_id

                && $request['title'] ===
                $this->post->title

                && $request['link'] ===
                $this->post->destination_url

                && $request['media_source']['source_type']
                === 'image_url'

                && $request['media_source']['url']
                === 'https://elora.test/images/social-posts/pinterest/test.jpg';
        });
    }

    public function test_parent_social_post_is_published(): void
    {
        $this->fakeSuccessfulPin();

        $this->service->publish($this->target->id);

        $post = $this->post->fresh();

        $this->assertSame('published', $post->status);

        $this->assertNotNull($post->published_at);

        $this->assertNull($post->last_error);
    }

    public function test_published_target_is_not_published_twice(): void
    {
        $this->fakeSuccessfulPin();

        $this->service->publish($this->target->id);

        $this->service->publish($this->target->id);

        Http::assertSentCount(1);

        $this->assertDatabaseCount(
            'social_publishing_logs',
            1
        );

        $this->assertEquals(
            1,
            $this->target->fresh()->attempts
        );
    }

    public function test_draft_target_is_not_published(): void
    {
        Http::fake();

        $this->target->update([
            'status' => 'draft',
            'scheduled_at' => null,
        ]);

        $this->service->publish($this->target->id);

        Http::assertNothingSent();

        $this->assertSame(
            'draft',
            $this->target->fresh()->status
        );

        $this->assertDatabaseCount(
            'social_publishing_logs',
            0
        );
    }

    public function test_future_target_is_not_published(): void
    {
        Http::fake();

        $this->target->update([
            'scheduled_at' => now()->addHour(),
        ]);

        $this->service->publish($this->target->id);

        Http::assertNothingSent();

        $this->assertSame(
            'scheduled',
            $this->target->fresh()->status
        );
    }


    public function test_unpublished_source_is_rejected(): void
    {
        Http::fake();

        $this->design->update([
            'status' => 'draft',
            'published_at' => null,
        ]);

        $this->service->publish($this->target->id);

        Http::assertNothingSent();

        $target = $this->target->fresh();

        $this->assertSame('cancelled', $target->status);

        $this->assertNull($target->scheduled_at);

        $this->assertNull($target->external_post_id);

        $this->assertNull($target->next_retry_at);

        $this->assertEquals(0, $target->attempts);

        $this->assertDatabaseCount(
            'social_publishing_logs',
            0
        );

        $this->assertSame(
            'cancelled',
            $this->post->fresh()->status
        );
    }


    public function test_missing_image_is_rejected(): void
    {
        Http::fake();

        Storage::disk('public_uploads')->delete(
            'images/social-posts/pinterest/test.jpg'
        );

        $this->service->publish($this->target->id);

        Http::assertNothingSent();

        $this->assertSame(
            'failed',
            $this->target->fresh()->status
        );
    }

    public function test_inactive_board_is_rejected(): void
    {
        Http::fake();

        $this->board->update([
            'is_active' => false,
        ]);

        $this->service->publish($this->target->id);

        Http::assertNothingSent();

        $this->assertSame(
            'failed',
            $this->target->fresh()->status
        );
    }


    public function test_disabled_account_is_rejected(): void
    {
        Http::fake();

        $this->account->update([
            'is_active' => false,
        ]);

        $this->service->publish($this->target->id);

        Http::assertNothingSent();

        $target = $this->target->fresh();

        $this->assertSame('scheduled', $target->status);

        $this->assertEquals(0, $target->attempts);

        $this->assertNull($target->external_post_id);

        $this->assertNull($target->processing_at);

        $this->assertDatabaseCount(
            'social_publishing_logs',
            0
        );
    }


    public function test_expired_token_is_refreshed_before_publishing(): void
    {
        $this->account->update([
            'token_expires_at' => now()->subHour(),
        ]);

        Http::fake([
            $this->apiUrl . '/oauth/token' => Http::response([
                'access_token' => 'refreshed-access-token',
                'refresh_token' => 'refreshed-refresh-token',
                'expires_in' => 2592000,
                'token_type' => 'bearer',
            ], 200),

            $this->apiUrl . '/pins' => Http::response([
                'id' => '112233445566',
                'board_id' => $this->board->board_id,
            ], 201),
        ]);

        $this->service->publish($this->target->id);

        $this->assertSame(
            'published',
            $this->target->fresh()->status
        );

        $this->assertSame(
            'refreshed-access-token',
            $this->account->fresh()->access_token
        );

        Http::assertSentCount(2);

        Http::assertSent(function ($request) {
            return $request->url() === $this->apiUrl . '/pins'

                && $request->hasHeader(
                    'Authorization',
                    'Bearer refreshed-access-token'
                );
        });
    }

    public function test_authentication_error_is_recorded(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::response([
                'code' => 2,
                'message' => 'Authentication failed.',
            ], 401),
        ]);

        $this->service->publish($this->target->id);

        $target = $this->target->fresh();

        $this->assertSame('failed', $target->status);

        $this->assertSame(
            'PINTEREST_API_ERROR',
            $target->error_code
        );

        $this->assertNull($target->next_retry_at);

        $this->assertDatabaseHas(
            'social_publishing_logs',
            [
                'social_post_target_id' => $target->id,
                'status' => 'failed',
                'http_status_code' => 401,
            ]
        );

        Http::assertSentCount(1);
    }

    public function test_permission_error_is_recorded(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::response([
                'code' => 4,
                'message' => 'Permission denied.',
            ], 403),
        ]);

        $this->service->publish($this->target->id);

        $this->assertSame(
            'failed',
            $this->target->fresh()->status
        );

        $this->assertDatabaseHas(
            'social_publishing_logs',
            [
                'social_post_target_id' => $this->target->id,
                'status' => 'failed',
                'http_status_code' => 403,
            ]
        );

        Http::assertSentCount(1);
    }

    public function test_rate_limit_does_not_trigger_immediate_retry(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::response([
                'message' => 'Rate limit exceeded.',
            ], 429, [
                'Retry-After' => '120',
            ]),
        ]);

        $this->service->publish($this->target->id);

        $this->service->publish($this->target->id);

        $target = $this->target->fresh();

        $this->assertSame('failed', $target->status);

        $this->assertNull($target->next_retry_at);

        $this->assertDatabaseHas(
            'social_publishing_logs',
            [
                'social_post_target_id' => $target->id,
                'http_status_code' => 429,
                'status' => 'failed',
            ]
        );

        Http::assertSentCount(1);
    }

    public function test_server_error_blocks_unsafe_retry(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::response([
                'message' => 'Internal server error.',
            ], 500),
        ]);

        $this->service->publish($this->target->id);

        $target = $this->target->fresh();

        $this->assertSame('failed', $target->status);

        $this->assertSame(
            'OUTCOME_UNKNOWN',
            $target->error_code
        );

        $this->assertSame(
            'unknown',
            $target->metadata['publish_outcome']
        );

        $this->assertNull($target->next_retry_at);

        // Simulate an accidental retry schedule.

        $target->update([
            'next_retry_at' => now()->subMinute(),
        ]);

        $this->service->publish($target->id);

        Http::assertSentCount(1);
    }

    public function test_connection_failure_blocks_unsafe_retry(): void
    {
        $requests = 0;

        Http::fake([
            $this->apiUrl . '/pins' => function () use (&$requests) {
                $requests++;

                throw new \Illuminate\Http\Client\ConnectionException(
                    'Simulated connection failure.'
                );
            },
        ]);

        $this->service->publish($this->target->id);

        $target = $this->target->fresh();

        $this->assertSame(
            'OUTCOME_UNKNOWN',
            $target->error_code
        );

        $this->assertSame(
            'unknown',
            $target->metadata['publish_outcome']
        );

        $target->update([
            'next_retry_at' => now()->subMinute(),
        ]);

        $this->service->publish($target->id);

        $this->assertSame(1, $requests);
    }

    public function test_successful_response_without_pin_id_is_unknown(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => Http::response([
                'title' => 'Invalid response',
            ], 201),
        ]);

        $this->service->publish($this->target->id);

        $target = $this->target->fresh();

        $this->assertSame('failed', $target->status);

        $this->assertSame(
            'OUTCOME_UNKNOWN',
            $target->error_code
        );

        $this->assertNull($target->external_post_id);

        $this->assertNull($target->next_retry_at);
    }

    public function test_processing_target_is_not_claimed_again(): void
    {
        Http::fake();

        $this->target->update([
            'status' => 'processing',
            'processing_at' => now(),
            'attempts' => 1,
        ]);

        $this->service->publish($this->target->id);

        Http::assertNothingSent();

        $this->assertSame(
            'processing',
            $this->target->fresh()->status
        );
    }

    public function test_successful_publishing_log_is_created(): void
    {
        $this->fakeSuccessfulPin();

        $this->service->publish($this->target->id);

        $log = SocialPublishingLog::query()
            ->where('social_post_target_id', $this->target->id)
            ->firstOrFail();

        $this->assertSame('success', $log->status);

        $this->assertSame('publish', $log->action);

        $this->assertSame('POST', $log->request_method);

        $this->assertEquals(201, $log->http_status_code);

        $this->assertEquals(1, $log->attempt_number);

        $this->assertNotNull($log->started_at);

        $this->assertNotNull($log->completed_at);

        $this->assertNotNull($log->execution_time_ms);

        $this->assertSame(
            '112233445566',
            $log->response_payload['pin_id']
        );

        $this->assertStringNotContainsString(
            'test-access-token',
            json_encode($log->toArray(), JSON_THROW_ON_ERROR)
        );
    }

    public function test_background_job_configuration(): void
    {
        $job = new PublishPinterestPost(
            $this->target->id
        );

        $this->assertSame(
            'social-publishing',
            $job->queue
        );

        $this->assertEquals(1, $job->tries);

        $this->assertEquals(150, $job->timeout);

        $this->assertTrue($job->failOnTimeout);

        $this->assertTrue($job->afterCommit);

        $this->assertEquals(
            $this->target->id,
            $job->targetId
        );
    }

    public function test_background_job_can_be_dispatched(): void
    {
        Queue::fake();

        PublishPinterestPost::dispatch(
            $this->target->id
        );

        Queue::assertPushedOn(
            'social-publishing',
            PublishPinterestPost::class,
            fn($job) => $job->targetId === $this->target->id
        );
    }

    public function test_background_job_executes_publishing_service(): void
    {
        $this->fakeSuccessfulPin();

        $job = new PublishPinterestPost(
            $this->target->id
        );

        $job->handle($this->service);

        $this->assertSame(
            'published',
            $this->target->fresh()->status
        );

        Http::assertSentCount(1);
    }

    public function test_missing_activation_date_blocks_publishing(): void
    {
        config([
            'social.pinterest.activation_at' => null,
        ]);

        $this->fakeSuccessfulPin();

        $this->service->publish($this->target->id);

        Http::assertNothingSent();

        $this->assertSame(
            'scheduled',
            $this->target->fresh()->status
        );

        $this->assertEquals(
            0,
            $this->target->fresh()->attempts
        );

        $this->assertDatabaseCount(
            'social_publishing_logs',
            0
        );
    }

    public function test_future_activation_date_blocks_publishing(): void
    {
        config([
            'social.pinterest.activation_at' =>
            now()->addDay()->toIso8601String(),
        ]);

        $this->fakeSuccessfulPin();

        $this->service->publish($this->target->id);

        Http::assertNothingSent();

        $this->assertEquals(
            0,
            $this->target->fresh()->attempts
        );
    }

    public function test_old_website_content_is_not_published(): void
    {
        config([
            'social.pinterest.activation_at' =>
            now()->subMinutes(30)->toIso8601String(),
        ]);

        $this->fakeSuccessfulPin();

        $this->service->publish($this->target->id);

        Http::assertNothingSent();

        $this->assertSame(
            'scheduled',
            $this->target->fresh()->status
        );

        $this->assertEquals(
            0,
            $this->target->fresh()->attempts
        );

        $this->assertDatabaseCount(
            'social_publishing_logs',
            0
        );
    }

    public function test_disabled_publishing_switch_blocks_api_request(): void
    {
        config([
            'social.pinterest.publishing_enabled' => false,
        ]);

        $this->fakeSuccessfulPin();

        $this->service->publish($this->target->id);

        Http::assertNothingSent();

        $this->assertEquals(
            0,
            $this->target->fresh()->attempts
        );

        $this->assertDatabaseCount(
            'social_publishing_logs',
            0
        );
    }

    public function test_stuck_worker_before_api_request_is_recovered(): void
    {
        $this->target->update([
            'status' => 'processing',
            'processing_at' => now()->subMinutes(30),
            'attempts' => 1,
            'metadata' => [
                'publish_outcome' => 'not_sent',
            ],
        ]);

        $this->artisan('social:pinterest-recover')
            ->assertExitCode(0);

        $target = $this->target->fresh();

        $this->assertSame('failed', $target->status);

        $this->assertSame(
            'PROCESSING_TIMEOUT',
            $target->error_code
        );

        $this->assertNull($target->processing_at);

        $this->assertNull($target->next_retry_at);

        $this->assertNull($target->external_post_id);
    }

    public function test_stuck_worker_after_api_request_requires_reconciliation(): void
    {
        $this->target->update([
            'status' => 'processing',
            'processing_at' => now()->subMinutes(30),
            'attempts' => 1,
            'metadata' => [
                'publish_outcome' => 'unknown',
                'api_request_started_at' =>
                now()->subMinutes(29)->toIso8601String(),
            ],
        ]);

        $this->artisan('social:pinterest-recover')
            ->assertExitCode(0);

        $target = $this->target->fresh();

        $this->assertSame('failed', $target->status);

        $this->assertSame(
            'OUTCOME_UNKNOWN',
            $target->error_code
        );

        $this->assertSame(
            'unknown',
            $target->metadata['publish_outcome']
        );

        $this->assertNull($target->next_retry_at);

        $this->fakeSuccessfulPin();

        $target->update([
            'next_retry_at' => now()->subMinute(),
        ]);

        $this->service->publish($target->id);

        Http::assertNothingSent();

        $this->assertEquals(
            1,
            $target->fresh()->attempts
        );
    }

    public function test_active_worker_is_not_recovered(): void
    {
        $this->target->update([
            'status' => 'processing',
            'processing_at' => now(),
            'attempts' => 1,
            'metadata' => [
                'publish_outcome' => 'not_sent',
            ],
        ]);

        $this->artisan('social:pinterest-recover')
            ->assertExitCode(0);

        $this->assertSame(
            'processing',
            $this->target->fresh()->status
        );

        $this->assertNotNull(
            $this->target->fresh()->processing_at
        );
    }

    public function test_late_success_response_is_preserved_after_recovery(): void
    {
        Http::fake([
            $this->apiUrl . '/pins' => function () {

                $this->target->fresh()->update([
                    'processing_at' => now()->subMinutes(30),
                ]);

                $this->artisan('social:pinterest-recover')
                    ->assertExitCode(0);

                return Http::response([
                    'id' => '112233445566',
                    'board_id' => $this->board->board_id,
                ], 201);
            },
        ]);

        $this->service->publish($this->target->id);

        $target = $this->target->fresh();

        $this->assertSame('failed', $target->status);

        $this->assertSame(
            'OUTCOME_UNKNOWN',
            $target->error_code
        );

        $this->assertNull($target->external_post_id);

        $log = SocialPublishingLog::query()
            ->where('social_post_target_id', $target->id)
            ->firstOrFail();

        $this->assertSame('failed', $log->status);

        $this->assertSame(
            '112233445566',
            $log->metadata['late_success_response']['pin_id']
        );

        $this->service->publish($target->id);

        Http::assertSentCount(1);

        $this->assertEquals(
            1,
            $target->fresh()->attempts
        );
    }
}
