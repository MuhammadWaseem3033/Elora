<?php

namespace App\Console\Commands;

use App\Models\SocialAccount;
use App\Services\Social\PinterestTokenRefreshService;
use Illuminate\Console\Command;
use Throwable;

class RefreshPinterestTokens extends Command
{
    protected $signature = 'social:pinterest-refresh-tokens
                            {--dry-run : Check accounts without refreshing tokens}';

    protected $description =
        'Automatically refresh expiring Pinterest access tokens';

    public function handle(
        PinterestTokenRefreshService $refreshService
    ): int {

        $dryRun = (bool) $this->option('dry-run');

        $checked = 0;
        $refreshed = 0;
        $skipped = 0;
        $deferred = 0;
        $failed = 0;

        $this->info('Checking Pinterest accounts...');

        if ($dryRun) {
            $this->warn('DRY RUN: No tokens will be refreshed.');
        }

        SocialAccount::query()
            ->where('platform', 'pinterest')
            ->where('is_active', true)
            ->where('status', 'connected')
            ->chunkById(100, function ($accounts) use (
                $refreshService,
                $dryRun,
                &$checked,
                &$refreshed,
                &$skipped,
                &$deferred,
                &$failed
            ) {

                foreach ($accounts as $account) {

                    $checked++;

                    try {

                        $metadata = $account->metadata ?? [];

                        if (
                            ($metadata['token_refresh_status'] ?? null)
                            === 'outcome_unknown'
                        ) {
                            $failed++;

                            $this->warn(
                                "Account #{$account->id}: Reauthorization required."
                            );

                            continue;
                        }

                        if (!$account->needsTokenRefresh()) {
                            $skipped++;

                            $this->line(
                                "Account #{$account->id}: Token is valid."
                            );

                            continue;
                        }

                        if (!$account->canRefreshToken()) {
                            $failed++;

                            $this->warn(
                                "Account #{$account->id}: Refresh token unavailable or expired."
                            );

                            continue;
                        }

                        if (
                            (int) ($metadata['token_refresh_retry_at'] ?? 0)
                            > now()->timestamp
                        ) {
                            $deferred++;

                            $this->line(
                                "Account #{$account->id}: Refresh cooldown active."
                            );

                            continue;
                        }

                        if ($dryRun) {
                            $skipped++;

                            $this->info(
                                "Account #{$account->id}: Refresh required."
                            );

                            continue;
                        }

                        $previousExpiry =
                            $account->token_expires_at?->timestamp;

                        $result = $refreshService
                            ->refreshIfNeeded($account);

                        $newExpiry =
                            $result->token_expires_at?->timestamp;

                        if (
                            ($result->metadata['token_refresh_status'] ?? null)
                                === 'successful'
                            && $newExpiry !== null
                            && $newExpiry !== $previousExpiry
                        ) {
                            $refreshed++;

                            $this->info(
                                "Account #{$account->id}: Token refreshed."
                            );
                        } elseif (
                            !$result->needsTokenRefresh()
                        ) {
                            $skipped++;

                            $this->line(
                                "Account #{$account->id}: Token is valid."
                            );
                        } else {
                            $deferred++;

                            $this->warn(
                                "Account #{$account->id}: Refresh deferred."
                            );
                        }

                    } catch (Throwable $exception) {

                        $failed++;

                        $this->error(
                            "Account #{$account->id}: Token refresh failed."
                        );
                    }
                }
            });

        $this->newLine();

        $this->table(
            ['Metric', 'Total'],
            [
                ['Accounts checked', $checked],
                ['Tokens refreshed', $refreshed],
                ['Skipped', $skipped],
                ['Deferred', $deferred],
                ['Failed', $failed],
            ]
        );

        return $failed > 0
            ? self::FAILURE
            : self::SUCCESS;
    }
}