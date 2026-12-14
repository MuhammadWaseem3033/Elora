<?php

namespace Tests\Feature\Social;

use App\Models\Category;
use App\Models\Design;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use App\Services\Social\PinterestSchedulingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class PinterestSchedulingServiceTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as protected refreshTestingDatabase;
    }

    protected SocialAccount $account;

    protected Category $category;

    protected PinterestSchedulingService $service;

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

            'social.pinterest.automatic_scheduling' => true,

            'social.pinterest.publishing_enabled' => false,

            'social.pinterest.activation_at' =>
            '2026-01-01T00:00:00+05:00',

            'social.pinterest.daily_limit' => 12,

            'social.pinterest.interval_minutes' => 120,

            'social.pinterest.timezone' => 'Asia/Karachi',
        ]);

        Http::preventStrayRequests();

        $this->service = app(
            PinterestSchedulingService::class
        );

        $this->account = SocialAccount::create([
            'platform' => 'pinterest',
            'account_id' => '123456789',
            'account_name' => 'Elora Test',
            'username' => 'elora_test',
            'access_token' => 'test-access-token',
            'refresh_token' => 'test-refresh-token',
            'token_expires_at' => now()->addDays(30),
            'status' => 'connected',
            'is_active' => true,
            'connected_at' => now(),
        ]);

        $this->category = Category::create([
            'name' => 'Outfit Ideas',
            'slug' => 'outfit-ideas',
            'description' => 'Fashion inspiration.',
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }


    protected function createTarget(
        int $number = 1,
        string $sourceStatus = 'published'
    ): SocialPostTarget {

        $design = Design::create([
            'category_id' => $this->category->id,
            'title' => 'Elegant Outfit ' . $number,
            'slug' => 'elegant-outfit-' . $number,
            'short_description' => 'Elegant outfit ideas.',
            'description' => '<p>Fashion inspiration.</p>',
            'featured_image' => 'images/designs/test.jpg',
            'designer' => 'Elora Test',
            'collection_name' => 'Test Collection',
            'status' => $sourceStatus,
            'is_featured' => false,
            'published_at' => $sourceStatus === 'published'
                ? now()->subHour()
                : null,
            'sort_order' => 1,
        ]);

        $post = SocialPost::create([
            'source_type' => $design->getMorphClass(),
            'source_id' => $design->id,
            'title' => $design->title,
            'description' => $design->short_description,
            'destination_url' =>
            'https://elora.test/design/' . $design->slug,
            'post_type' => 'image',
            'status' => 'draft',
            'is_automated' => true,
        ]);

        return $post->targets()->create([
            'social_account_id' => $this->account->id,
            'platform' => 'pinterest',
            'board_id' => '987654321',
            'board_name' => 'Outfit Ideas',
            'status' => 'draft',
            'attempts' => 0,
            'max_attempts' => 3,
        ]);
    }

    public function test_published_content_is_scheduled(): void
    {
        $target = $this->createTarget();

        $result = $this->service->schedule($target->id);

        $this->assertNotNull($result);

        $this->assertSame('scheduled', $result->status);

        $this->assertTrue(
            $result->scheduled_at->isFuture()
        );

        $this->assertSame(
            'scheduled',
            $result->socialPost->status
        );
    }

    public function test_scheduled_targets_have_two_hour_gap(): void
    {
        $first = $this->service->schedule(
            $this->createTarget(1)->id
        );

        $second = $this->service->schedule(
            $this->createTarget(2)->id
        );

        $this->assertNotNull($first);

        $this->assertNotNull($second);

        $this->assertGreaterThanOrEqual(
            120,
            $first->scheduled_at->diffInMinutes(
                $second->scheduled_at
            )
        );
    }

    public function test_target_is_not_scheduled_twice(): void
    {
        $target = $this->createTarget();

        $first = $this->service->schedule($target->id);

        $second = $this->service->schedule($target->id);

        $this->assertNotNull($first);

        $this->assertNotNull($second);

        $this->assertEquals(
            $first->scheduled_at,
            $second->scheduled_at
        );

        $this->assertDatabaseCount(
            'social_post_targets',
            1
        );
    }

    public function test_unpublished_source_is_not_scheduled(): void
    {
        $target = $this->createTarget(1, 'draft');

        $result = $this->service->schedule($target->id);

        $this->assertNull($result);

        $this->assertSame(
            'draft',
            $target->fresh()->status
        );
    }

    public function test_disabled_account_is_not_scheduled(): void
    {
        $target = $this->createTarget();

        $this->account->update([
            'is_active' => false,
        ]);

        $this->assertNull(
            $this->service->schedule($target->id)
        );
    }

    public function test_disabled_scheduling_switch_blocks_scheduling(): void
    {
        config([
            'social.pinterest.automatic_scheduling' => false,
        ]);

        $target = $this->createTarget();

        $this->assertNull(
            $this->service->schedule($target->id)
        );

        $this->assertSame(
            'draft',
            $target->fresh()->status
        );
    }

    public function test_daily_limit_moves_target_to_next_day(): void
    {
        config([
            'social.pinterest.daily_limit' => 1,
        ]);

        $this->travelTo(
            \Carbon\Carbon::parse(
                '2026-12-10 08:00:00',
                'Asia/Karachi'
            )
        );

        $first = $this->service->schedule(
            $this->createTarget(1)->id
        );

        $second = $this->service->schedule(
            $this->createTarget(2)->id
        );

        $this->assertNotNull($first);

        $this->assertNotNull($second);

        $this->assertSame(
            '2026-12-10',
            $first->scheduled_at
                ->copy()
                ->setTimezone('Asia/Karachi')
                ->toDateString()
        );

        $this->assertSame(
            '2026-12-11',
            $second->scheduled_at
                ->copy()
                ->setTimezone('Asia/Karachi')
                ->toDateString()
        );
    }

    public function test_scheduling_does_not_send_api_request(): void
    {
        Http::fake();

        $target = $this->createTarget();

        $this->service->schedule($target->id);

        Http::assertNothingSent();
    }
}
