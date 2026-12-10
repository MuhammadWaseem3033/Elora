<?php

namespace Tests\Feature\Social;

use App\Models\Article;
use App\Models\BlogCategory;
use App\Models\Category;
use App\Models\Design;
use App\Models\SocialAccount;
use App\Models\SocialBoard;
use App\Models\SocialPost;
use App\Models\SocialPostMedia;
use App\Models\SocialPostTarget;
use App\Services\Social\AutomaticSocialPostService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use RuntimeException;
use Tests\TestCase;

class AutomaticSocialPostServiceTest extends TestCase
{
    use RefreshDatabase {
        refreshDatabase as protected refreshTestingDatabase;
    }

    protected AutomaticSocialPostService $service;

    protected SocialBoard $board;

    protected Category $category;

    protected BlogCategory $blogCategory;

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
        ]);

        Http::preventStrayRequests();

        Storage::fake('public_uploads');

        $this->service = app(
            AutomaticSocialPostService::class
        );

        $this->createPinterestEnvironment();
    }

    /**
     * Create an isolated Pinterest testing environment.
     */
    protected function createPinterestEnvironment(): void
    {
        $account = SocialAccount::create([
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
            'social_account_id' => $account->id,
            'platform' => 'pinterest',
            'board_id' => '987654321',
            'name' => 'Outfit Ideas',
            'privacy' => 'PUBLIC',
            'is_active' => true,
            'pin_count' => 0,
            'follower_count' => 0,
        ]);

        $this->category = Category::create([
            'name' => 'Outfit Ideas',
            'slug' => 'outfit-ideas',
            'description' => 'Fashion outfit inspiration.',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->blogCategory = BlogCategory::create([
            'name' => 'Styling Tips',
            'slug' => 'styling-tips',
            'description' => 'Fashion styling guides.',
            'is_active' => true,
            'sort_order' => 1,
        ]);

        $this->category
            ->socialBoardMappings()
            ->create([
                'social_board_id' => $this->board->id,
                'priority' => 100,
                'is_active' => true,
            ]);

        $this->blogCategory
            ->socialBoardMappings()
            ->create([
                'social_board_id' => $this->board->id,
                'priority' => 100,
                'is_active' => true,
            ]);

        \App\Models\SocialKeyword::create([
            'social_board_id' => $this->board->id,
            'keyword' => 'outfit ideas',
            'keyword_type' => 'primary',
            'country' => 'GLOBAL',
            'language' => 'en',
            'season' => 'evergreen',
            'priority' => 100,
            'use_for_matching' => true,
            'use_for_seo' => true,
            'is_active' => true,
        ]);
    }

    /**
     * Create an isolated source image.
     */
    protected function createImage(
        string $path
    ): string {

        $manager = new ImageManager(new Driver());

        $image = $manager->create(1080, 1920);

        $image->fill('#B89B78');

        Storage::disk('public_uploads')->put(
            $path,
            (string) $image->toJpeg(95)
        );

        return $path;
    }

    /**
     * Create a test fashion design.
     */
    protected function createDesign(
        array $attributes = []
    ): Design {

        return Design::create(array_merge([
            'category_id' => $this->category->id,
            'title' => 'Elegant Outfit Ideas',
            'slug' => 'elegant-outfit-ideas',
            'short_description' =>
            'Discover elegant outfit ideas for everyday styling.',
            'description' =>
            '<p>Elegant fashion outfit inspiration.</p>',
            'featured_image' => $this->createImage(
                'images/designs/test-design.jpg'
            ),
            'designer' => 'Elora Test',
            'collection_name' => 'Test Collection',
            'status' => 'published',
            'is_featured' => false,
            'published_at' => now()->subMinute(),
            'sort_order' => 1,
        ], $attributes));
    }

    /**
     * Create a test Journal article.
     */
    protected function createArticle(
        array $attributes = []
    ): Article {

        return Article::create(array_merge([
            'blog_category_id' => $this->blogCategory->id,
            'title' => 'Best Outfit Ideas for Everyday Style',
            'slug' => 'best-outfit-ideas-everyday-style',
            'excerpt' =>
            'Discover outfit ideas and practical styling tips.',
            'content' =>
            '<p>Explore elegant everyday outfit ideas.</p>',
            'featured_image' => $this->createImage(
                'images/articles/test-article.jpg'
            ),
            'author' => 'Elora Test',
            'status' => 'published',
            'is_featured' => false,
            'published_at' => now()->subMinute(),
            'sort_order' => 1,
        ], $attributes));
    }

    public function test_published_design_creates_social_post(): void
    {
        $design = $this->createDesign();

        $post = $this->service->create($design);

        $this->assertNotNull($post);

        $this->assertSame(
            $design->getMorphClass(),
            $post->source_type
        );

        $this->assertEquals(
            $design->id,
            $post->source_id
        );

        $this->assertTrue($post->is_automated);

        $this->assertSame('draft', $post->status);

        $this->assertContains(
            'outfit ideas',
            $post->keywords
        );

        $this->assertCount(1, $post->media);

        $this->assertCount(1, $post->targets);

        $this->assertDatabaseCount('social_posts', 1);

        $this->assertDatabaseCount('social_post_media', 1);

        $this->assertDatabaseCount('social_post_targets', 1);
    }

    public function test_published_article_creates_social_post(): void
    {
        $article = $this->createArticle();

        $post = $this->service->create($article);

        $this->assertNotNull($post);

        $this->assertSame(
            $article->getMorphClass(),
            $post->source_type
        );

        $this->assertEquals(
            $article->id,
            $post->source_id
        );

        $this->assertTrue($post->is_automated);

        $this->assertSame('draft', $post->status);

        $this->assertCount(1, $post->media);

        $this->assertCount(1, $post->targets);
    }

    public function test_pinterest_media_is_created_correctly(): void
    {
        $design = $this->createDesign();

        $post = $this->service->create($design);

        $this->assertNotNull($post);

        $media = $post->media->first();

        $this->assertSame('pinterest', $media->platform);

        $this->assertSame('image', $media->media_type);

        $this->assertEquals(1000, $media->width);

        $this->assertEquals(1500, $media->height);

        $this->assertSame('image/jpeg', $media->mime_type);

        $this->assertTrue($media->is_primary);

        $this->assertNotEmpty($media->alt_text);

        Storage::disk('public_uploads')
            ->assertExists($media->file_path);
    }

    public function test_pinterest_target_is_created_correctly(): void
    {
        $design = $this->createDesign();

        $post = $this->service->create($design);

        $this->assertNotNull($post);

        $target = $post->targets->first();

        $this->assertSame('pinterest', $target->platform);

        $this->assertEquals(
            $this->board->social_account_id,
            $target->social_account_id
        );

        $this->assertEquals(
            $this->board->board_id,
            $target->board_id
        );

        $this->assertSame('draft', $target->status);

        $this->assertEquals(0, $target->attempts);

        $this->assertEquals(3, $target->max_attempts);

        $this->assertNotEmpty($target->idempotency_key);

        $this->assertNull($target->external_post_id);

        $this->assertNull($target->scheduled_at);

        $this->assertNull($target->published_at);
    }

    public function test_duplicate_post_is_not_created(): void
    {
        $design = $this->createDesign();

        $first = $this->service->create($design);

        $second = $this->service->create($design);

        $this->assertNotNull($first);

        $this->assertNotNull($second);

        $this->assertEquals($first->id, $second->id);

        $this->assertDatabaseCount('social_posts', 1);

        $this->assertDatabaseCount('social_post_media', 1);

        $this->assertDatabaseCount('social_post_targets', 1);
    }

    public function test_editing_published_source_does_not_create_duplicate(): void
    {
        $design = $this->createDesign();

        $first = $this->service->create($design);

        $this->assertNotNull($first);

        $design->update([
            'title' => 'Updated Elegant Outfit Ideas',
        ]);

        $second = $this->service->create($design);

        $this->assertNotNull($second);

        $this->assertEquals($first->id, $second->id);

        $this->assertDatabaseCount('social_posts', 1);

        $this->assertDatabaseCount('social_post_media', 1);

        $this->assertDatabaseCount('social_post_targets', 1);
    }

    public function test_draft_design_is_rejected(): void
    {
        $design = $this->createDesign([
            'status' => 'draft',
            'published_at' => null,
        ]);

        $this->assertNull(
            $this->service->create($design)
        );

        $this->assertDatabaseCount('social_posts', 0);
    }

    public function test_draft_article_is_rejected(): void
    {
        $article = $this->createArticle([
            'status' => 'draft',
            'published_at' => null,
        ]);

        $this->assertNull(
            $this->service->create($article)
        );

        $this->assertDatabaseCount('social_posts', 0);
    }

    public function test_future_publication_is_rejected(): void
    {
        $design = $this->createDesign([
            'published_at' => now()->addDay(),
        ]);

        $this->assertNull(
            $this->service->create($design)
        );

        $this->assertDatabaseCount('social_posts', 0);
    }

    public function test_missing_board_is_handled_safely(): void
    {
        $design = $this->createDesign();

        $this->board->update([
            'is_active' => false,
        ]);

        $this->assertNull(
            $this->service->create($design)
        );

        $this->assertDatabaseCount('social_posts', 0);

        $this->assertDatabaseCount('social_post_media', 0);

        $this->assertDatabaseCount('social_post_targets', 0);
    }

    public function test_irrelevant_board_is_not_selected(): void
    {
        $design = $this->createDesign([
            'title' => 'Luxury Pearl Necklace',
            'short_description' => 'Elegant pearl jewelry.',
        ]);

        $this->assertNull(
            $this->service->create($design)
        );

        $this->assertDatabaseCount('social_posts', 0);
    }

    public function test_missing_source_image_does_not_create_records(): void
    {
        $design = $this->createDesign([
            'featured_image' => 'images/designs/missing.jpg',
        ]);

        try {
            $this->service->create($design);

            $this->fail(
                'Expected missing image exception.'
            );
        } catch (RuntimeException $exception) {

            $this->assertStringContainsString(
                'Pinterest source image',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('social_posts', 0);

        $this->assertDatabaseCount('social_post_media', 0);

        $this->assertDatabaseCount('social_post_targets', 0);
    }

    public function test_database_transaction_rolls_back_on_target_failure(): void
    {
        $design = $this->createDesign();

        SocialPostTarget::creating(
            function (): void {
                throw new RuntimeException(
                    'Simulated target creation failure.'
                );
            }
        );

        try {
            $this->service->create($design);

            $this->fail(
                'Expected target creation failure.'
            );
        } catch (RuntimeException $exception) {

            $this->assertSame(
                'Simulated target creation failure.',
                $exception->getMessage()
            );
        }

        $this->assertDatabaseCount('social_posts', 0);

        $this->assertDatabaseCount('social_post_media', 0);

        $this->assertDatabaseCount('social_post_targets', 0);
    }

    public function test_no_pinterest_api_request_is_sent(): void
    {
        Http::fake();

        $design = $this->createDesign();

        $post = $this->service->create($design);

        $this->assertNotNull($post);

        Http::assertNothingSent();
    }
}
