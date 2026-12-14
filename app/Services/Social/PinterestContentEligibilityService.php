<?php

namespace App\Services\Social;

use App\Models\Article;
use App\Models\Design;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use Carbon\CarbonImmutable;
use Throwable;

class PinterestContentEligibilityService
{
    public function activationAt(): ?CarbonImmutable
    {
        $value = config(
            'social.pinterest.activation_at'
        );

        if (blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse(
                $value,
                config(
                    'social.pinterest.timezone',
                    'Asia/Karachi'
                )
            )->setTimezone(
                config('app.timezone', 'UTC')
            );

        } catch (Throwable $exception) {
            return null;
        }
    }

    public function sourceIsEligible(
        Design|Article|null $source
    ): bool {
        $activation = $this->activationAt();

        if (
            !$activation
            || $activation->gt(now())
            || !$source
            || !$source->exists
        ) {
            return false;
        }

        return $source->status === 'published'
            && $source->published_at !== null
            && $source->published_at->lte(now())
            && $source->published_at->gte($activation);
    }

    public function postIsEligible(
        SocialPost $post
    ): bool {
        if (!$post->is_automated) {
            return false;
        }

        $activation = $this->activationAt();

        if (
            !$activation
            || !$post->created_at
            || $post->created_at->lt($activation)
        ) {
            return false;
        }

        $source = $post->source;

        if (
            !($source instanceof Design)
            && !($source instanceof Article)
        ) {
            return false;
        }

        return $this->sourceIsEligible($source);
    }

    public function targetIsEligible(
        SocialPostTarget $target
    ): bool {
        if ($target->platform !== 'pinterest') {
            return false;
        }

        if (
            filled($target->external_post_id)
            || filled($target->published_at)
            || $target->isPublished()
        ) {
            return false;
        }

        $outcome = $target->metadata['publish_outcome']
            ?? null;

        if (in_array(
            $outcome,
            ['unknown', 'confirmed'],
            true
        )) {
            return false;
        }

        if ($target->attempts >= $target->max_attempts) {
            return false;
        }

        $post = $target->socialPost;

        return $post !== null
            && $this->postIsEligible($post);
    }

    public function canRescheduleCancelledTarget(
        SocialPostTarget $target
    ): bool {
        if ($target->status !== 'cancelled') {
            return false;
        }

        if (!$this->targetIsEligible($target)) {
            return false;
        }

        if (
            $target->attempts !== 0
            || filled($target->last_attempt_at)
            || filled($target->processing_at)
            || filled(
                $target->metadata['api_request_started_at']
                    ?? null
            )
        ) {
            return false;
        }

        $outcome = $target->metadata['publish_outcome']
            ?? null;

        if (!in_array(
            $outcome,
            [null, 'not_sent'],
            true
        )) {
            return false;
        }

        return !$target->logs()->exists();
    }
}
