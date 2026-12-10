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
use RuntimeException;
use Throwable;

class PinterestPublishingService
{
    public function __construct(
        protected PinterestService $pinterest,
        protected PinterestTokenRefreshService $tokenService
    ) {}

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
            // immediately before the external API request.

            $target->refresh();

            $post = $target->socialPost()->firstOrFail();

            $post->load('source');

            $this->validateSource($post);

            $this->validateBoard($target);

            if (
                !$target->isProcessing()
                || filled($target->external_post_id)
            ) {
                throw new RuntimeException(
                    'Pinterest target is no longer publishable.'
                );
            }

            // Persist an unknown-outcome marker BEFORE
            // sending the external API request.

            DB::transaction(function () use (
                $target,
                $log,
                $payload
            ) {

                $current = SocialPostTarget::query()
                    ->lockForUpdate()
                    ->findOrFail($target->id);

                if (
                    !$current->isProcessing()
                    || filled($current->external_post_id)
                ) {
                    throw new RuntimeException(
                        'Pinterest target state has changed.'
                    );
                }

                $metadata = $current->metadata ?? [];

                $metadata['publish_outcome'] = 'unknown';

                $metadata['api_request_started_at'] =
                    now()->toIso8601String();

                $current->update([
                    'metadata' => $metadata,
                ]);

                $log->update([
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
        return DB::transaction(function () use ($targetId) {

            $target = SocialPostTarget::query()
                ->lockForUpdate()
                ->find($targetId);

            if (!$target || $target->platform !== 'pinterest') {
                return null;
            }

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

            $metadata = $target->metadata ?? [];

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
        });
    }

    /**
     * Verify original website content is still published.
     */
    protected function validateSource(SocialPost $post): void
    {
        $source = $post->source;

        if (
            !($source instanceof Design)
            && !($source instanceof Article)
        ) {
            throw new RuntimeException(
                'Website source is missing.'
            );
        }

        if (
            $source->status !== 'published'
            || !$source->published_at
            || $source->published_at->gt(now())
        ) {
            throw new RuntimeException(
                'Website source is not published.'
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

            SocialPublishingLog::findOrFail($logId)
                ->update([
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

            if ($target->isPublished()) {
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

            SocialPublishingLog::findOrFail($logId)
                ->update([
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
