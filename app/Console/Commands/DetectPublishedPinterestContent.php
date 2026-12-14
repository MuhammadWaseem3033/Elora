<?php

namespace App\Console\Commands;

use App\Models\Article;
use App\Models\Design;
use App\Models\SocialPost;
use App\Observers\SocialContentObserver;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class DetectPublishedPinterestContent extends Command
{
    protected $signature = 'social:pinterest-detect
                            {--dry-run : Detect eligible content without creating posts}';

    protected $description =
        'Detect newly published website content for Pinterest automation';

    public function handle(
        SocialContentObserver $observer
    ): int {
        $dryRun = (bool) $this->option('dry-run');

        if (
            !$dryRun
            && !config(
                'social.pinterest.automatic_scheduling',
                false
            )
        ) {
            $this->info(
                'Automatic Pinterest scheduling is disabled.'
            );

            return self::SUCCESS;
        }

        $activationAt = config(
            'social.pinterest.activation_at'
        );

        if (blank($activationAt)) {
            $this->info(
                'Pinterest activation date is not configured.'
            );

            return self::SUCCESS;
        }

        try {
            $activation = CarbonImmutable::parse(
                $activationAt,
                config(
                    'social.pinterest.timezone',
                    'Asia/Karachi'
                )
            )->setTimezone(
                config('app.timezone', 'UTC')
            );

        } catch (Throwable $exception) {
            $this->error(
                'Invalid Pinterest activation date.'
            );

            return self::FAILURE;
        }

        if ($activation->gt(now())) {
            $this->info(
                'Pinterest activation date has not arrived.'
            );

            return self::SUCCESS;
        }

        $lock = Cache::lock(
            'pinterest-content-detection',
            600
        );

        if (!$lock->get()) {
            $this->info(
                'Pinterest content detection is already running.'
            );

            return self::SUCCESS;
        }

        $eligible = 0;
        $processed = 0;
        $skipped = 0;

        try {
            foreach ([Design::class, Article::class] as $model) {

                $instance = new $model;

                $sourceType = $instance->getMorphClass();

                $table = $instance->getTable();

                $existingPosts = SocialPost::query()
                    ->select('source_id')
                    ->where('source_type', $sourceType)
                    ->where('is_automated', true)
                    ->whereNotNull('source_id')
                    ->whereHas('targets', function ($query) {
                        $query->where('platform', 'pinterest');
                    });

                $model::query()
                    ->where('status', 'published')
                    ->whereNotNull('published_at')
                    ->where('published_at', '>=', $activation)
                    ->where('published_at', '<=', now())
                    ->where(function ($query) use (
                        $existingPosts,
                        $sourceType,
                        $table
                    ) {
                        $query->whereNotIn('id', $existingPosts)
                            ->orWhereExists(
                                SocialPost::query()
                                    ->selectRaw('1')
                                    ->where('source_type', $sourceType)
                                    ->whereColumn(
                                        'social_posts.source_id',
                                        $table . '.id'
                                    )
                                    ->where('is_automated', true)
                                    ->whereHas('targets', function ($query) {
                                        $query->where('platform', 'pinterest')
                                            ->where('status', 'draft');
                                    })
                                    ->toBase()
                            );
                    })
                    ->chunkById(50, function ($sources) use (
                        $observer,
                        $dryRun,
                        &$eligible,
                        &$processed,
                        &$skipped
                    ) {
                        foreach ($sources as $source) {

                            if (blank($source->featured_image)) {
                                $skipped++;

                                continue;
                            }

                            $eligible++;

                            if ($dryRun) {
                                $this->line(
                                    'Eligible: '
                                    . class_basename($source)
                                    . ' #' . $source->id
                                );

                                continue;
                            }

                            $observer->saved($source);

                            $processed++;
                        }
                    });
            }

            $this->info(
                "Eligible content: {$eligible}"
            );

            $this->info(
                "Processed candidates: {$processed}"
            );

            $this->info(
                "Skipped content: {$skipped}"
            );

            if ($dryRun) {
                $this->info(
                    'Dry run: no social posts were created.'
                );
            }

            return self::SUCCESS;

        } finally {
            $lock->release();
        }
    }
}
