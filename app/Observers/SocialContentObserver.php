<?php

namespace App\Observers;

use App\Models\Article;
use App\Models\Design;
use App\Models\SocialPost;
use App\Services\Social\AutomaticSocialPostService;
use App\Services\Social\PinterestSchedulingService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

class SocialContentObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(Design|Article $source): void
    {
        try {
            $current = $source->fresh();

            if (!$current) {
                $this->cancelPendingPosts($source);

                return;
            }

            // Cancel pending posts even when automation is disabled.
            if (
                $current->status !== 'published'
                || !$current->published_at
                || $current->published_at->gt(now())
            ) {
                $this->cancelPendingPosts($current);

                return;
            }

            if (!config(
                'social.pinterest.automatic_scheduling',
                false
            )) {
                return;
            }
            // Prevent unwanted scheduling of old content.
            if (!$this->isEligibleForAutomation($current)) {
                return;
            }

            $post = app(
                AutomaticSocialPostService::class
            )->create($current);

            if (!$post) {
                return;
            }

            $scheduler = app(
                PinterestSchedulingService::class
            );

            foreach (
                $post->targets()
                    ->where('platform', 'pinterest')
                    ->where('status', 'draft')
                    ->get() as $target
            ) {
                $scheduler->schedule($target->id);
            }
        } catch (Throwable $exception) {
            Log::error(
                'Automatic Pinterest scheduling failed.',
                [
                    'source_type' => $source->getMorphClass(),
                    'source_id' => $source->getKey(),
                    'exception_type' => get_class($exception),
                ]
            );
        }
    }

    /**
     * Cancel pending Pins when website content is deleted.
     */
    public function deleted(Design|Article $source): void
    {
        try {
            $this->cancelPendingPosts($source);
        } catch (Throwable $exception) {
            Log::error(
                'Pinterest cancellation failed.',
                [
                    'source_type' => $source->getMorphClass(),
                    'source_id' => $source->getKey(),
                    'exception_type' => get_class($exception),
                ]
            );
        }
    }

    /**
     * Only allow content published after activation.
     */
    protected function isEligibleForAutomation(
        Design|Article $source
    ): bool {
        $activationAt = config(
            'social.pinterest.activation_at'
        );

        if (blank($activationAt)) {
            return false;
        }

        $activation = CarbonImmutable::parse(
            $activationAt,
            config('social.pinterest.timezone', 'Asia/Karachi')
        );

        if ($activation->gt(now())) {
            return false;
        }

        return $source->published_at !== null
            && $source->published_at->gte($activation);
    }

    /**
     * Cancel pending automatic Pinterest targets.
     */
    protected function cancelPendingPosts(
        Design|Article $source
    ): void {
        SocialPost::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->getKey())
            ->where('is_automated', true)
            ->whereHas('targets', function ($query) {
                $query->where('platform', 'pinterest');
            })
            ->eachById(function (SocialPost $post) {

                $post->targets()
                    ->where('platform', 'pinterest')
                    ->whereIn('status', ['draft', 'scheduled'])
                    ->whereNull('external_post_id')
                    ->where(function ($query) {
                        $query->whereNull('metadata->publish_outcome')
                            ->orWhere(
                                'metadata->publish_outcome',
                                '!=',
                                'unknown'
                            );
                    })
                    ->update([
                        'status' => 'cancelled',
                        'scheduled_at' => null,
                        'next_retry_at' => null,
                    ]);

                if (
                    $post->targets()->exists()
                    && !$post->targets()
                        ->where('status', '!=', 'cancelled')
                        ->exists()
                ) {
                    $post->update([
                        'status' => 'cancelled',
                        'scheduled_at' => null,
                    ]);
                }
            });
    }
}
