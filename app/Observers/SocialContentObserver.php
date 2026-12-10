<?php

namespace App\Observers;

use App\Models\Article;
use App\Models\Design;
use App\Models\SocialPost;
use App\Services\Social\AutomaticSocialPostService;
use App\Services\Social\PinterestSchedulingService;
use Illuminate\Contracts\Events\ShouldHandleEventsAfterCommit;
use Illuminate\Support\Facades\Log;
use Throwable;

class SocialContentObserver implements ShouldHandleEventsAfterCommit
{
    public function saved(Design|Article $source): void
    {
        if (!config('social.pinterest.automatic_scheduling', false)) {
            return;
        }

        try {
            $source = $source->fresh();

            if (!$source) {
                return;
            }

            if (
                $source->status !== 'published'
                || !$source->published_at
                || $source->published_at->gt(now())
            ) {
                $this->cancelPendingPosts($source);

                return;
            }

            $post = app(
                AutomaticSocialPostService::class
            )->create($source);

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
            Log::error('Automatic Pinterest scheduling failed.', [
                'source_type' => $source?->getMorphClass(),
                'source_id' => $source?->id,
                'exception_type' => get_class($exception),
            ]);
        }
    }

    protected function cancelPendingPosts(
        Design|Article $source
    ): void {
        SocialPost::query()
            ->where('source_type', $source->getMorphClass())
            ->where('source_id', $source->id)
            ->where('is_automated', true)
            ->eachById(function (SocialPost $post) {

                $post->targets()
                    ->where('platform', 'pinterest')
                    ->whereIn('status', ['draft', 'scheduled'])
                    ->whereNull('external_post_id')
                    ->update([
                        'status' => 'cancelled',
                        'scheduled_at' => null,
                        'next_retry_at' => null,
                    ]);

                if (
                    !$post->targets()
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
