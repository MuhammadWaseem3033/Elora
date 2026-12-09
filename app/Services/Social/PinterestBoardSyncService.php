<?php

namespace App\Services\Social;

use App\Models\SocialAccount;
use App\Models\SocialBoard;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class PinterestBoardSyncService
{
    public function __construct(
        protected PinterestService $pinterestService
    ) {}

    /**
     * Synchronize Pinterest boards with the local database.
     */
    public function sync(SocialAccount $account): array
    {
        if ($account->platform !== 'pinterest') {
            throw new RuntimeException(
                'Invalid Pinterest account.'
            );
        }

        if (!$account->isConnected()) {
            throw new RuntimeException(
                'Pinterest account is disconnected or token has expired.'
            );
        }

        $boards = $this->pinterestService->getBoards(
            $account->access_token
        );

        $syncedAt = now();

        return DB::transaction(function () use (
            $account,
            $boards,
            $syncedAt
        ) {
            $created = 0;
            $updated = 0;
            $skipped = 0;
            $syncedBoardIds = [];

            foreach ($boards as $board) {

                $boardId = (string) ($board['id'] ?? '');
                $name = $board['name'] ?? null;

                if (blank($boardId) || blank($name)) {
                    $skipped++;
                    continue;
                }

                $socialBoard = SocialBoard::updateOrCreate(
                    [
                        'social_account_id' => $account->id,
                        'board_id' => $boardId,
                    ],
                    [
                        'platform' => 'pinterest',

                        'name' => $name,

                        'description' =>
                            $board['description'] ?? null,

                        'privacy' => isset($board['privacy'])
                            ? strtoupper($board['privacy'])
                            : null,

                        'cover_image' =>
                            data_get(
                                $board,
                                'media.image_cover_url'
                            ),

                        'pin_count' =>
                            (int) ($board['pin_count'] ?? 0),

                        'follower_count' =>
                            (int) ($board['follower_count'] ?? 0),

                        'last_synced_at' => $syncedAt,

                        'metadata' => [
                            'owner_username' =>
                                data_get($board, 'owner.username'),

                            'created_at' =>
                                $board['created_at'] ?? null,

                            'collaborator_count' =>
                                $board['collaborator_count'] ?? null,
                        ],
                    ]
                );

                if ($socialBoard->wasRecentlyCreated) {
                    $created++;
                } else {
                    $updated++;
                }

                $syncedBoardIds[] = $boardId;
            }

            // Identify boards missing from the latest API response.
            $missingBoards = $account->boards()
                ->whereNotIn('board_id', $syncedBoardIds)
                ->count();

            $account->update([
                'last_synced_at' => $syncedAt,
                'last_error' => null,
            ]);

            return [
                'total' => count($boards),
                'created' => $created,
                'updated' => $updated,
                'skipped' => $skipped,
                'missing' => $missingBoards,
            ];
        });
    }
}