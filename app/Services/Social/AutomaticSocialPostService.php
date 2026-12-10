<?php

namespace App\Services\Social;

use App\Models\Article;
use App\Models\Design;
use App\Models\SocialPost;
use App\Models\SocialPostMedia;
use App\Models\SocialPostTarget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class AutomaticSocialPostService
{
    protected const PLATFORM = 'pinterest';

    protected const GENERATOR_VERSION = '1.0';

    public function __construct(
        protected SocialBoardSelectionService $boardService,
        protected PinterestSeoContentService $seoService,
        protected PinterestImageService $imageService
    ) {}

    /**
     * Prepare an automatic Pinterest social post.
     */
    public function create(
        Design|Article $source
    ): ?SocialPost {

        if (!$source->exists) {
            throw new RuntimeException(
                'Social post source must exist.'
            );
        }

        $lockKey = 'automatic-social-post:'
            . hash('sha256', implode('|', [
                self::PLATFORM,
                $source->getMorphClass(),
                $source->getKey(),
            ]));

        return Cache::lock($lockKey, 300)
            ->block(10, function () use ($source) {

                $source = $source->fresh();

                if (!$source || !$this->isPublished($source)) {
                    return null;
                }

                // Prevent duplicate automatic posts.
                $existingPost = $this->findExistingPost($source);

                if ($existingPost) {
                    return $existingPost;
                }

                if (blank($source->featured_image)) {
                    throw new RuntimeException(
                        'Source featured image is missing.'
                    );
                }

                // Select the most relevant Pinterest board.
                $board = $this->boardService->selectBoard(
                    $source,
                    self::PLATFORM
                );

                if (!$board) {
                    return null;
                }

                // Generate Pinterest SEO content.
                $seo = $this->seoService->generate(
                    $source,
                    $board
                );

                if (
                    blank($seo['title'])
                    || blank($seo['description'])
                    || blank($seo['destination_url'])
                ) {
                    throw new RuntimeException(
                        'Generated Pinterest SEO content is incomplete.'
                    );
                }

                // Prepare the Pinterest-specific image.
                $media = $this->imageService->prepare(
                    $source->featured_image,
                    $seo['alt_text']
                );

                // Save all database records atomically.
                return DB::transaction(function () use (
                    $source,
                    $board,
                    $seo,
                    $media
                ) {

                    $currentSource = $source->newQuery()
                        ->whereKey($source->getKey())
                        ->lockForUpdate()
                        ->first();

                    if (
                        !$currentSource
                        || !$this->isPublished($currentSource)
                    ) {
                        return null;
                    }

                    // Avoid saving stale generated content.
                    if (
                        $this->sourceFingerprint($source)
                        !== $this->sourceFingerprint($currentSource)
                    ) {
                        throw new RuntimeException(
                            'Source changed during social post preparation.'
                        );
                    }

                    // Final duplicate prevention check.
                    $existingPost = $this->findExistingPost(
                        $currentSource
                    );

                    if ($existingPost) {
                        return $existingPost;
                    }

                    // Create the parent social post.
                    $post = SocialPost::create([

                        'source_type' =>
                        $currentSource->getMorphClass(),

                        'source_id' =>
                        $currentSource->getKey(),

                        'title' => $seo['title'],

                        'description' => $seo['description'],

                        'destination_url' =>
                        $seo['destination_url'],

                        'keywords' => $seo['keywords'],

                        'hashtags' => $seo['hashtags'],

                        'post_type' => 'image',

                        'status' => 'draft',

                        'is_automated' => true,

                        'scheduled_at' => null,

                        'published_at' => null,

                        'created_by' => null,

                        'last_error' => null,

                        'metadata' => [

                            'generator' =>
                            'automatic_social_post_service',

                            'generator_version' =>
                            self::GENERATOR_VERSION,

                            'platform' => self::PLATFORM,

                            'source_type' =>
                            $currentSource->getMorphClass(),

                            'source_id' =>
                            $currentSource->getKey(),

                            'source_title' =>
                            $currentSource->title,

                            'source_published_at' =>
                            $currentSource->published_at
                                ?->toIso8601String(),

                            'source_fingerprint' =>
                            $this->sourceFingerprint(
                                $currentSource
                            ),

                            'seo' => $seo['metadata'],

                            'generated_at' =>
                            now()->toIso8601String(),
                        ],
                    ]);

                    // Create the generated Pinterest media.
                    SocialPostMedia::create(
                        array_merge($media, [
                            'social_post_id' => $post->id,
                        ])
                    );

                    // Create the Pinterest publishing target.
                    SocialPostTarget::create([

                        'social_post_id' => $post->id,

                        'social_account_id' =>
                        $board->social_account_id,

                        'platform' => self::PLATFORM,

                        'board_id' => $board->board_id,

                        'board_name' => $board->name,

                        'title' => $seo['title'],

                        'description' => $seo['description'],

                        'destination_url' =>
                        $seo['destination_url'],

                        'hashtags' => $seo['hashtags'],

                        'status' => 'draft',

                        'scheduled_at' => null,

                        'published_at' => null,

                        'attempts' => 0,

                        'max_attempts' => 3,

                        'last_error' => null,

                        'metadata' => [

                            'automatic' => true,

                            'social_board_id' => $board->id,

                            'primary_keyword' =>
                            $seo['primary_keyword'],

                            'keyword_count' =>
                            count($seo['keywords']),

                            'generator_version' =>
                            self::GENERATOR_VERSION,

                            'generated_at' =>
                            now()->toIso8601String(),
                        ],
                    ]);

                    return $post->load([
                        'media',
                        'targets',
                    ]);
                });
            });
    }

    /**
     * Check whether website content is published.
     */
    protected function isPublished(
        Design|Article $source
    ): bool {

        return $source->status === 'published'
            && $source->published_at !== null
            && $source->published_at->lte(now());
    }

    /**
     * Find an existing automatic Pinterest post.
     */
    protected function findExistingPost(
        Design|Article $source
    ): ?SocialPost {

        return SocialPost::query()
            ->where(
                'source_type',
                $source->getMorphClass()
            )
            ->where(
                'source_id',
                $source->getKey()
            )
            ->where('is_automated', true)
            ->whereHas(
                'targets',
                fn($query) => $query->where(
                    'platform',
                    self::PLATFORM
                )
            )
            ->oldest('id')
            ->first()
            ?->load([
                'media',
                'targets',
            ]);
    }

    /**
     * Detect source changes during preparation.
     */
    protected function sourceFingerprint(
        Design|Article $source
    ): string {

        return hash('sha256', json_encode([

            'title' => $source->title,

            'slug' => $source->slug,

            'description' => $source instanceof Design
                ? $source->short_description
                : $source->excerpt,

            'category_id' => $source instanceof Design
                ? $source->category_id
                : $source->blog_category_id,

            'featured_image' => $source->featured_image,

            'status' => $source->status,

            'published_at' =>
            $source->published_at?->toIso8601String(),

            'updated_at' =>
            $source->updated_at?->toIso8601String(),

        ], JSON_THROW_ON_ERROR));
    }
}
