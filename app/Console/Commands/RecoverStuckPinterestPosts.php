<?php

namespace App\Console\Commands;

use App\Models\SocialAccount;
use App\Models\SocialPostTarget;
use App\Models\SocialPublishingLog;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RecoverStuckPinterestPosts extends Command
{
    protected $signature = 'social:pinterest-recover
                            {--dry-run : Check stuck targets without updating them}';

    protected $description =
    'Safely recover stuck Pinterest publishing targets';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $timeout = max(
            10,
            (int) config(
                'social.pinterest.processing_timeout_minutes',
                10
            )
        );

        $cutoff = now()->subMinutes($timeout);

        $lock = Cache::lock(
            'pinterest-stuck-recovery',
            300
        );

        if (!$lock->get()) {
            $this->info('Pinterest recovery is already running.');

            return self::SUCCESS;
        }

        $recovered = 0;
        $unknown = 0;

        try {
            SocialPostTarget::query()
                ->where('platform', 'pinterest')
                ->where('status', 'processing')
                ->whereNotNull('processing_at')
                ->where('processing_at', '<=', $cutoff)
                ->chunkById(100, function ($targets) use (
                    $dryRun,
                    $cutoff,
                    &$recovered,
                    &$unknown
                ) {
                    foreach ($targets as $candidate) {

                        $result = DB::transaction(function () use (
                            $candidate,
                            $cutoff,
                            $dryRun
                        ) {
                            $account = SocialAccount::query()
                                ->lockForUpdate()
                                ->find($candidate->social_account_id);

                            if (!$account) {
                                return null;
                            }

                            $target = SocialPostTarget::query()
                                ->lockForUpdate()
                                ->find($candidate->id);

                            if (
                                !$target
                                || $target->platform !== 'pinterest'
                                || $target->social_account_id != $account->id
                                || !$target->isProcessing()
                                || filled($target->external_post_id)
                                || filled($target->published_at)
                                || ($target->metadata['publish_outcome'] ?? null) === 'confirmed'
                                || !$target->processing_at
                                || $target->processing_at->gt($cutoff)
                            ) {
                                return null;
                            }

                            $metadata = $target->metadata ?? [];

                            $outcomeUnknown =
                                ($metadata['publish_outcome'] ?? null)
                                !== 'not_sent'
                                || filled(
                                    $metadata['api_request_started_at'] ?? null
                                );

                            $errorCode = $outcomeUnknown
                                ? 'OUTCOME_UNKNOWN'
                                : 'PROCESSING_TIMEOUT';

                            $message = $outcomeUnknown
                                ? 'Publishing outcome requires reconciliation.'
                                : 'Publishing worker stopped before sending the API request.';

                            if ($dryRun) {
                                return $errorCode;
                            }

                            $metadata['publish_outcome'] =
                                $outcomeUnknown ? 'unknown' : 'failed';

                            $metadata['recovered_at'] =
                                now()->toIso8601String();

                            $target->update([
                                'status' => 'failed',
                                'processing_at' => null,
                                'next_retry_at' => null,
                                'error_code' => $errorCode,
                                'last_error' => $message,
                                'metadata' => $metadata,
                            ]);


                            SocialPublishingLog::query()
                                ->where(
                                    'social_post_target_id',
                                    $target->id
                                )
                                ->where('platform', 'pinterest')
                                ->where('action', 'publish')
                                ->where('attempt_number', $target->attempts)
                                ->where('status', 'processing')
                                ->update([
                                    'status' => 'failed',
                                    'error_code' => $errorCode,
                                    'error_message' => $message,
                                    'completed_at' => now(),
                                ]);



                            $post = $target->socialPost()
                                ->lockForUpdate()
                                ->first();

                            if (
                                $post
                                && $post->targets()->exists()
                                && !$post->targets()
                                    ->where('status', '!=', 'failed')
                                    ->exists()
                            ) {
                                $post->update([
                                    'status' => 'failed',
                                    'last_error' => $message,
                                ]);
                            }

                            return $errorCode;
                        }, 3);

                        if ($result === null) {
                            continue;
                        }

                        if ($result === 'OUTCOME_UNKNOWN') {
                            $unknown++;
                        } else {
                            $recovered++;
                        }

                        $this->line(
                            "Target {$candidate->id}: {$result}"
                        );
                    }
                });

            $this->info(
                "Safe failures: {$recovered}"
            );

            $this->info(
                "Unknown outcomes: {$unknown}"
            );

            if ($dryRun) {
                $this->info('Dry run: no records were modified.');
            }

            return self::SUCCESS;
        } finally {
            $lock->release();
        }
    }
}
