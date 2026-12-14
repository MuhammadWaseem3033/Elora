<?php

namespace App\Console\Commands;

use App\Jobs\Social\PublishPinterestPost;
use App\Models\SocialPostTarget;
use App\Services\Social\PinterestPublishingSafetyService;
use App\Services\Social\PinterestContentEligibilityService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class DispatchScheduledPinterestPosts extends Command
{
    protected $signature = 'social:pinterest-dispatch
                            {--dry-run : Check due posts without dispatching}';

    protected $description =
    'Dispatch scheduled Pinterest posts for publishing';

    public function handle(
        PinterestPublishingSafetyService $safetyService,
        PinterestContentEligibilityService $eligibilityService
    ): int {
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
                ->whereHas('socialAccount', function ($query) {
                    $query->where('is_active', true)
                        ->where('status', 'connected');
                })
                ->where(function ($query) {
                    $query->whereNull('metadata->publish_outcome')
                        ->orWhere(
                            'metadata->publish_outcome',
                            '!=',
                            'unknown'
                        );
                })
                ->with('socialPost.source')
                ->orderBy('scheduled_at')
                ->orderBy('id')
                ->lazy(100);

            $dispatched = 0;
            $skipped = 0;
            $checkedAccounts = [];

            foreach ($targets as $target) {
                if (!$eligibilityService->targetIsEligible($target)) {

                    if ($dryRun) {
                        $this->line(
                            "Ineligible target: {$target->id}"
                        );
                    }

                    continue;
                }

                if ($dispatched >= $limit) {
                    break;
                }

                $accountId = $target->social_account_id;

                // Only one candidate per account per run.
                if (isset($checkedAccounts[$accountId])) {
                    continue;
                }

                $checkedAccounts[$accountId] = true;

                // Advisory check before queue dispatch.
                // Final safety is enforced inside claimTarget().
                $reason = $safetyService->blockedReason(
                    $accountId
                );

                if ($reason !== null) {
                    $skipped++;

                    if ($dryRun) {
                        $this->line(
                            "Skipped target: {$target->id} - {$reason}"
                        );
                    }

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
                    : "Dispatch candidates: {$dispatched}"
            );

            $this->info(
                "Blocked accounts: {$skipped}"
            );

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
