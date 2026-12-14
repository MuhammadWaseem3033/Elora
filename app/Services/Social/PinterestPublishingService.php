<?php

namespace App\Services\Social;

use App\Exceptions\PinterestApiException;
use App\Models\Article;
use App\Models\Design;
use App\Models\SocialBoard;
use App\Models\SocialPost;
use App\Models\SocialPostTarget;
use App\Models\SocialPublishingLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Models\SocialAccount;
use RuntimeException;
use Throwable;

class PinterestPublishingService
{
    public function __construct(
        protected PinterestService $pinterest,
        protected PinterestTokenRefreshService $tokenService,
        protected PinterestPublishingSafetyService $safetyService,
        protected PinterestContentEligibilityService $eligibilityService
    ) {}

    protected function isCurrentAttempt(
        SocialPostTarget $target,
        SocialPublishingLog $log
    ): bool {
        return $target->isProcessing()
            && blank($target->external_post_id)
            && blank($target->published_at)
            && ($target->metadata['publish_outcome'] ?? null)
            !== 'confirmed'
            && (int) $log->social_post_target_id === (int) $target->id
            && (int) $log->attempt_number === (int) $target->attempts
            && $log->platform === 'pinterest'
            && $log->action === 'publish'
            && $log->status === 'processing';
    }

    /**
     * Publish a scheduled Pinterest target.
     */
    public function publish(int $targetId): void
    {
        if (!config('social.pinterest.publishing_enabled', false)) {
            return;
        }
        $startedAt = microtime(true);

        $claimed = $this->claimTarget($targetId);

        if (!$claimed) {
            return;
        }

        [$target, $log] = $claimed;

        $requestStarted = false;

        try {

            $target->load([
                'socialPost.source',
                'socialPost.media',
                'socialAccount',
            ]);

            $post = $target->socialPost;

            if (!$post || !$post->is_automated) {
                throw new RuntimeException(
                    'Invalid automatic social post.'
                );
            }

            $this->validateSource($post);

            $this->validateBoard($target);

            $account = $target->socialAccount;

            if (!$account || !$account->isAuthorized()) {
                throw new RuntimeException(
                    'Pinterest account is unauthorized.'
                );
            }

            $media = $post->media
                ->where('platform', 'pinterest')
                ->where('media_type', 'image')
                ->where('is_primary', true)
                ->first();

            if (!$media) {
                throw new RuntimeException(
                    'Pinterest primary image is missing.'
                );
            }

            $disk = Storage::disk($media->disk);

            if (!$disk->exists($media->file_path)) {
                throw new RuntimeException(
                    'Pinterest image file does not exist.'
                );
            }

            $imageUrl = $disk->url(
                $media->file_path
            );

            $payload = [
                'board_id' => $target->board_id,

                'title' => $target->effective_title,

                'description' =>
                $target->effective_description,

                'destination_url' =>
                $target->effective_destination_url,

                'image_url' => $imageUrl,

                'alt_text' => $media->alt_text,
            ];

            $this->validatePayload($payload);

            $accessToken = $this->tokenService
                ->getValidAccessToken($account);

            // Recheck publication and board availability

            DB::transaction(function () use (
                $target,
                $log,
                $payload
            ) {
                if (!config('social.pinterest.publishing_enabled', false)) {
                    throw new RuntimeException(
                        'Pinterest publishing is disabled.'
                    );
                }

                $current = SocialPostTarget::query()
                    ->lockForUpdate()
                    ->findOrFail($target->id);

                $currentLog = SocialPublishingLog::query()
                    ->lockForUpdate()
                    ->findOrFail($log->id);

                if (
                    !$this->isCurrentAttempt($current, $currentLog)
                    || ($current->metadata['publish_outcome'] ?? null)
                    !== 'not_sent'
                    || $current->platform !== 'pinterest'
                    || $current->social_account_id != $target->social_account_id
                    || $current->board_id !== $payload['board_id']
                ) {
                    throw new RuntimeException(
                        'Pinterest publishing attempt is no longer valid.'
                    );
                }

                $post = $current->socialPost()->firstOrFail();

                $post->load('source');

                $this->validateSource($post);

                $this->validateBoard($current);

                $account = $current->socialAccount()->first();

                if (!$account || !$account->isAuthorized()) {
                    throw new RuntimeException(
                        'Pinterest account is unauthorized.'
                    );
                }

                $metadata = $current->metadata ?? [];

                $metadata['publish_outcome'] = 'unknown';

                $metadata['api_request_started_at'] =
                    now()->toIso8601String();

                $current->update([
                    'metadata' => $metadata,
                ]);

                $currentLog->update([
                    'request_method' => 'POST',
                    'request_endpoint' => '/v5/pins',
                    'request_payload' => $payload,
                ]);
            });

            $requestStarted = true;

            // Never automatically retry this API request.

            $result = $this->pinterest->createPin(
                $accessToken,
                $payload
            );

            $this->markPublished(
                $target->id,
                $log->id,
                $result,
                $startedAt
            );
        } catch (PinterestApiException $exception) {

            $unknown = $requestStarted
                && $exception->requiresReconciliation();

            $this->markFailed(
                targetId: $target->id,
                logId: $log->id,
                message: $exception->getMessage(),
                errorCode: $unknown
                    ? 'OUTCOME_UNKNOWN'
                    : 'PINTEREST_API_ERROR',
                startedAt: $startedAt,
                outcomeUnknown: $unknown,
                httpStatus: $exception->httpStatus ?: null
            );
        } catch (Throwable $exception) {

            $this->markFailed(
                targetId: $target->id,
                logId: $log->id,
                message: $requestStarted
                    ? 'Pinterest publishing outcome requires reconciliation.'
                    : 'Pinterest publishing preparation failed.',
                errorCode: $requestStarted
                    ? 'OUTCOME_UNKNOWN'
                    : 'PREPARATION_FAILED',
                startedAt: $startedAt,
                outcomeUnknown: $requestStarted
            );
        }
    }

    /**
     * Atomically claim a due publishing target.
     */

    protected function claimTarget(int $targetId): ?array
    {
        $accountId = SocialPostTarget::query()
            ->whereKey($targetId)
            ->where('platform', 'pinterest')
            ->value('social_account_id');

        if (!$accountId) {
            return null;
        }

        return DB::transaction(function () use (
            $targetId,
            $accountId
        ) {

            // Serialize publishing for the same account.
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

            // Prevent duplicate or uncertain publications.
            if (
                filled($target->external_post_id)
                || ($target->metadata['publish_outcome'] ?? null)
                === 'unknown'
            ) {
                return null;
            }

            if (
                !$target->isDueForPublishing()
                && !$target->canRetry()
            ) {
                return null;
            }

            $post = $target->socialPost()
                ->lockForUpdate()
                ->first();

            if (!$post || !$post->is_automated) {
                return null;
            }

            $target->setRelation('socialPost', $post);

            if (!$this->eligibilityService->targetIsEligible($target)) {
                return null;
            }

            // Enforce actual publishing safety.
            if (!$this->safetyService->canPublish($account->id)) {
                return null;
            }

            $metadata = $target->metadata ?? [];

            unset($metadata['api_request_started_at']);

            $metadata['publish_outcome'] = 'not_sent';

            $target->update([
                'status' => 'processing',

                'processing_at' => now(),

                'last_attempt_at' => now(),

                'attempts' => $target->attempts + 1,

                'next_retry_at' => null,

                'error_code' => null,

                'last_error' => null,

                'metadata' => $metadata,
            ]);

            $log = SocialPublishingLog::create([
                'social_post_target_id' => $target->id,

                'platform' => 'pinterest',

                'action' => 'publish',

                'status' => 'processing',

                'attempt_number' => $target->attempts,

                'started_at' => now(),
            ]);

            return [$target, $log];
        }, 3);
    }


    /**
     * Verify original website content is still published.
     */
    protected function validateSource(SocialPost $post): void
    {
        if (!$this->eligibilityService->postIsEligible($post)) {
            throw new RuntimeException(
                'Website source is not eligible for Pinterest publishing.'
            );
        }
    }

    /**
     * Verify Pinterest board availability.
     */
    protected function validateBoard(
        SocialPostTarget $target
    ): void {

        $board = SocialBoard::query()
            ->where('social_account_id', $target->social_account_id)
            ->where('platform', 'pinterest')
            ->where('board_id', $target->board_id)
            ->where('is_active', true)
            ->where('privacy', 'PUBLIC')
            ->first();

        if (!$board) {
            throw new RuntimeException(
                'Pinterest board is unavailable.'
            );
        }
    }

    /**
     * Validate publishing content before sending.
     */
    protected function validatePayload(array $payload): void
    {
        validator($payload, [
            'board_id' => [
                'required',
                'string',
                'regex:/^\d+$/D',
            ],

            'title' => [
                'required',
                'string',
                'max:100',
            ],

            'description' => [
                'required',
                'string',
                'max:500',
            ],

            'destination_url' => [
                'required',
                'url:https',
                'max:2048',
            ],

            'image_url' => [
                'required',
                'url:https',
                'max:2048',
            ],

            'alt_text' => [
                'nullable',
                'string',
                'max:500',
            ],
        ])->validate();
    }

    /**
     * Save a confirmed successful Pinterest response.
     */
    protected function markPublished(
        int $targetId,
        int $logId,
        array $result,
        float $startedAt
    ): void {

        DB::transaction(function () use (
            $targetId,
            $logId,
            $result,
            $startedAt
        ) {

            $target = SocialPostTarget::query()
                ->lockForUpdate()
                ->findOrFail($targetId);

            $log = SocialPublishingLog::query()
                ->lockForUpdate()
                ->findOrFail($logId);

            if (!$this->isCurrentAttempt($target, $log)) {
                // Preserve late successful responses for reconciliation.
                $metadata = $log->metadata ?? [];

                $metadata['late_success_response'] = [
                    'pin_id' => $result['pin_id'],
                    'pin_url' => $result['pin_url'],
                    'received_at' => now()->toIso8601String(),
                ];

                $log->update([
                    'metadata' => $metadata,
                ]);

                return;
            }
            $metadata = $target->metadata ?? [];

            $metadata['publish_outcome'] = 'confirmed';

            $target->update([
                'status' => 'published',

                'external_post_id' => $result['pin_id'],

                'external_post_url' => $result['pin_url'],

                'published_at' => now(),

                'processing_at' => null,

                'next_retry_at' => null,

                'error_code' => null,

                'last_error' => null,

                'metadata' => $metadata,
            ]);

            $log->update([
                'status' => 'success',

                'http_status_code' =>
                $result['http_status'] ?? null,

                'response_payload' => [
                    'pin_id' => $result['pin_id'],
                    'pin_url' => $result['pin_url'],
                    'board_id' => $result['board_id'] ?? null,
                ],

                'execution_time_ms' =>
                $this->elapsedMilliseconds($startedAt),

                'completed_at' => now(),
            ]);

            $this->syncPostStatus(
                $target->social_post_id
            );
        });
    }

    /**
     * Record failure without unsafe automatic retry.
     */
    protected function markFailed(
        int $targetId,
        int $logId,
        string $message,
        string $errorCode,
        float $startedAt,
        bool $outcomeUnknown = false,
        ?int $httpStatus = null
    ): void {

        DB::transaction(function () use (
            $targetId,
            $logId,
            $message,
            $errorCode,
            $startedAt,
            $outcomeUnknown,
            $httpStatus
        ) {

            $target = SocialPostTarget::query()
                ->lockForUpdate()
                ->findOrFail($targetId);

            $log = SocialPublishingLog::query()
                ->lockForUpdate()
                ->findOrFail($logId);

            if (!$this->isCurrentAttempt($target, $log)) {
                return;
            }

            $metadata = $target->metadata ?? [];

            $metadata['publish_outcome'] = $outcomeUnknown
                ? 'unknown'
                : 'failed';

            $target->update([
                'status' => 'failed',

                'processing_at' => null,

                'next_retry_at' => null,

                'error_code' => $errorCode,

                'last_error' => $message,

                'metadata' => $metadata,
            ]);

            $log->update([
                'status' => 'failed',

                'http_status_code' => $httpStatus,

                'error_code' => $errorCode,

                'error_message' => $message,

                'execution_time_ms' =>
                $this->elapsedMilliseconds($startedAt),

                'completed_at' => now(),

                'metadata' => [
                    'outcome_unknown' => $outcomeUnknown,
                ],
            ]);

            $this->syncPostStatus(
                $target->social_post_id
            );
        });
    }

    /**
     * Synchronize parent social post status.
     */
    protected function syncPostStatus(int $postId): void
    {
        $post = SocialPost::query()
            ->lockForUpdate()
            ->findOrFail($postId);

        $targets = $post->targets()->get();

        if ($targets->isEmpty()) {
            return;
        }

        if (
            $targets->every(
                fn($target) => $target->isPublished()
            )
        ) {
            $post->update([
                'status' => 'published',
                'published_at' => $post->published_at ?? now(),
                'last_error' => null,
            ]);

            return;
        }

        if (
            $targets->every(
                fn($target) => $target->isFailed()
            )
        ) {
            $post->update([
                'status' => 'failed',
                'last_error' => $targets->first()->last_error,
            ]);
        }
    }

    protected function elapsedMilliseconds(
        float $startedAt
    ): int {

        return max(
            0,
            (int) round(
                (microtime(true) - $startedAt) * 1000
            )
        );
    }
}
