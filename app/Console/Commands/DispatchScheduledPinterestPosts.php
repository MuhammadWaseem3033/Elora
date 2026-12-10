<?php

namespace App\Console\Commands;

use App\Jobs\Social\PublishPinterestPost;
use App\Models\SocialPostTarget;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DispatchScheduledPinterestPosts extends Command
{
    protected $signature = 'social:pinterest-dispatch
                            {--dry-run : Check due posts without dispatching}';

    protected $description =
    'Dispatch scheduled Pinterest posts for publishing';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if (
            !$dryRun
            && !config('social.pinterest.publishing_enabled', false)
        ) {
            $this->info('Pinterest publishing is disabled.');

            return self::SUCCESS;
        }

        $lock = Cache::lock(
            'pinterest-scheduled-dispatch',
            120
        );

        if (!$lock->get()) {
            $this->info('Pinterest dispatch is already running.');

            return self::SUCCESS;
        }

        try {
            $limit = max(
                1,
                (int) config(
                    'social.pinterest.dispatch_limit',
                    12
                )
            );

            $targets = SocialPostTarget::query()
                ->where('platform', 'pinterest')
                ->whereHas('socialPost', function ($query) {
                    $query->where('is_automated', true);
                })
                ->dueForPublishing()
                ->orderBy('scheduled_at')
                ->orderBy('id')
                ->limit($limit)
                ->get();

            $dispatched = 0;

            foreach ($targets as $target) {

                if (
                    ($target->metadata['publish_outcome'] ?? null)
                    === 'unknown'
                ) {
                    continue;
                }

                if ($dryRun) {
                    $this->line(
                        "Eligible target: {$target->id}"
                    );

                    $dispatched++;

                    continue;
                }

                PublishPinterestPost::dispatch(
                    $target->id
                );

                $dispatched++;
            }

            $this->info(
                $dryRun
                    ? "Eligible targets: {$dispatched}"
                    : "Dispatched targets: {$dispatched}"
            );

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
