<?php

namespace App\Services\Social;

use App\Models\SocialPostTarget;
use Carbon\CarbonImmutable;
use RuntimeException;

class PinterestPublishingSafetyService
{
    /**
     * Check whether an account can publish another Pin.
     *
     * Must be called while holding the account database lock.
     */
    public function canPublish(int $accountId): bool
    {
        return $this->blockedReason($accountId) === null;
    }

    public function blockedReason(int $accountId): ?string
    {
        $timezone = config(
            'social.pinterest.timezone',
            'Asia/Karachi'
        );

        $databaseTimezone = config(
            'app.timezone',
            'UTC'
        );

        $dailyLimit = (int) config(
            'social.pinterest.daily_limit',
            12
        );

        $interval = (int) config(
            'social.pinterest.interval_minutes',
            120
        );

        if ($dailyLimit < 1 || $interval < 1) {
            throw new RuntimeException(
                'Invalid Pinterest publishing safety configuration.'
            );
        }

        $now = CarbonImmutable::now($timezone);

        $query = SocialPostTarget::query()
            ->where('platform', 'pinterest')
            ->where('social_account_id', $accountId);

        // Prevent simultaneous publishing.
        if (
            (clone $query)
            ->where('status', 'processing')
            ->exists()
        ) {
            return 'ACCOUNT_ALREADY_PROCESSING';
        }

        // Block publishing until uncertain API outcomes
        // have been safely reconciled.
        if (
            (clone $query)
            ->where('metadata->publish_outcome', 'unknown')
            ->exists()
        ) {
            return 'UNRESOLVED_PUBLISHING_OUTCOME';
        }

        // Pakistan calendar-day boundaries.
        $startOfDay = $now->startOfDay()
            ->setTimezone($databaseTimezone);

        $endOfDay = $now->startOfDay()
            ->addDay()
            ->setTimezone($databaseTimezone);

        // Count actual successful publications.
        $publishedToday = (clone $query)
            ->where('status', 'published')
            ->whereNotNull('external_post_id')
            ->where('published_at', '>=', $startOfDay)
            ->where('published_at', '<', $endOfDay)
            ->count();

        if ($publishedToday >= $dailyLimit) {
            return 'DAILY_LIMIT_REACHED';
        }

        // Enforce spacing from actual publication.
        $lastPublished = (clone $query)
            ->where('status', 'published')
            ->max('published_at');

        if (
            $lastPublished
            && $this->isWithinInterval(
                $lastPublished,
                $now,
                $databaseTimezone,
                $interval
            )
        ) {
            return 'PUBLISHING_INTERVAL_NOT_REACHED';
        }

        // Also respect the most recent publishing attempt.
        $lastAttempt = (clone $query)
            ->max('last_attempt_at');

        if (
            $lastAttempt
            && $this->isWithinInterval(
                $lastAttempt,
                $now,
                $databaseTimezone,
                $interval
            )
        ) {
            return 'ATTEMPT_INTERVAL_NOT_REACHED';
        }

        return null;
    }

    protected function isWithinInterval(
        string $timestamp,
        CarbonImmutable $now,
        string $databaseTimezone,
        int $interval
    ): bool {
        $nextAllowedAt = CarbonImmutable::parse(
            $timestamp,
            $databaseTimezone
        )->addMinutes($interval);

        return $now->lt($nextAllowedAt);
    }
}
