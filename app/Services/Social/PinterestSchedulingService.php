<?php

namespace App\Services\Social;

use App\Models\Article;
use App\Models\Design;
use App\Models\SocialAccount;
use App\Models\SocialPostTarget;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PinterestSchedulingService
{
    public function schedule(int $targetId): ?SocialPostTarget
    {
        if (!config('social.pinterest.automatic_scheduling', false)) {
            return null;
        }

        $accountId = SocialPostTarget::query()
            ->whereKey($targetId)
            ->where('platform', 'pinterest')
            ->value('social_account_id');

        if (!$accountId) {
            return null;
        }

        return DB::transaction(function () use ($targetId, $accountId) {

            // Serialize scheduling for the same Pinterest account.
            $account = SocialAccount::query()
                ->lockForUpdate()
                ->find($accountId);

            if (!$account || !$account->isAuthorized()) {
                return null;
            }

            $target = SocialPostTarget::query()
                ->lockForUpdate()
                ->find($targetId);

            if (
                !$target
                || $target->platform !== 'pinterest'
                || $target->social_account_id != $accountId
            ) {
                return null;
            }

            if (!$target->isDraft()) {
                return $target;
            }

            if (filled($target->external_post_id)) {
                return null;
            }

            if (($target->metadata['publish_outcome'] ?? null) === 'unknown') {
                return null;
            }

            $post = $target->socialPost()
                ->lockForUpdate()
                ->first();

            if (!$post || !$post->is_automated) {
                return null;
            }

            $source = $post->source;

            if (
                !($source instanceof Design)
                && !($source instanceof Article)
            ) {
                return null;
            }

            if (
                $source->status !== 'published'
                || !$source->published_at
                || $source->published_at->gt(now())
            ) {
                return null;
            }

            $scheduledAt = $this->nextAvailableSlot(
                $account->id
            );

            $target->update([
                'status' => 'scheduled',
                'scheduled_at' => $scheduledAt,
                'next_retry_at' => null,
                'last_error' => null,
                'error_code' => null,
            ]);

            $post->update([
                'status' => 'scheduled',
                'scheduled_at' => $scheduledAt,
                'last_error' => null,
            ]);

            return $target->fresh();
        }, 3);
    }

    protected function nextAvailableSlot(
        int $accountId
    ): CarbonImmutable {
        $timezone = config(
            'social.pinterest.timezone',
            'Asia/Karachi'
        );

        $interval = (int) config(
            'social.pinterest.interval_minutes',
            120
        );

        $dailyLimit = (int) config(
            'social.pinterest.daily_limit',
            12
        );

        if ($interval < 1 || $dailyLimit < 1) {
            throw new RuntimeException(
                'Invalid Pinterest scheduling configuration.'
            );
        }

        $candidate = CarbonImmutable::now($timezone)
            ->addMinute()
            ->startOfMinute();

        $databaseTimezone = config('app.timezone', 'UTC');

        $query = SocialPostTarget::query()
            ->where('social_account_id', $accountId)
            ->where('platform', 'pinterest');

        // Reserve slots already scheduled or attempted.
        $latest = (clone $query)
            ->whereIn('status', [
                'scheduled',
                'processing',
                'published',
                'failed',
            ])
            ->whereNotNull('scheduled_at')
            ->max('scheduled_at');

        if ($latest) {
            $next = CarbonImmutable::parse(
                $latest,
                $databaseTimezone
            )->setTimezone($timezone)
                ->addMinutes($interval);

            if ($next->gt($candidate)) {
                $candidate = $next;
            }
        }

        // Also respect the most recent publishing attempt.
        $lastAttempt = (clone $query)
            ->max('last_attempt_at');

        if ($lastAttempt) {
            $next = CarbonImmutable::parse(
                $lastAttempt,
                $databaseTimezone
            )->setTimezone($timezone)
                ->addMinutes($interval);

            if ($next->gt($candidate)) {
                $candidate = $next;
            }
        }

        for ($day = 0; $day < 365; $day++) {

            $start = $candidate->startOfDay()
                ->setTimezone($databaseTimezone);

            $end = $candidate->startOfDay()
                ->addDay()
                ->setTimezone($databaseTimezone);

            $count = (clone $query)
                ->whereIn('status', [
                    'scheduled',
                    'processing',
                    'published',
                    'failed',
                ])
                ->where('scheduled_at', '>=', $start)
                ->where('scheduled_at', '<', $end)
                ->count();

            if ($count < $dailyLimit) {
                return $candidate->setTimezone(
                    $databaseTimezone
                );
            }

            $candidate = $candidate
                ->addDay()
                ->startOfDay();
        }

        throw new RuntimeException(
            'No Pinterest scheduling slot is available.'
        );
    }
}
