<?php

namespace App\Services\Social;

use App\Models\Article;
use App\Models\Design;
use App\Models\SocialBoard;
use Illuminate\Database\Eloquent\Collection;

class SocialBoardSelectionService
{
    /**
     * Get eligible boards for a design or article.
     */
    public function getEligibleBoards(
        Design|Article $source,
        string $platform = 'pinterest'
    ): Collection {

        $category = match (true) {
            $source instanceof Design => $source->category,
            $source instanceof Article => $source->blogCategory,
        };

        if (!$category || !$category->is_active) {
            return new Collection();
        }

        $mappings = $category->socialBoardMappings()
            ->active()
            ->byPriority()
            ->whereHas('socialBoard', function ($query) use ($platform) {
                $query
                    ->where('platform', $platform)
                    ->where('is_active', true)
                    ->where('privacy', 'PUBLIC');
            })
            ->with('socialBoard.socialAccount')
            ->get();

        $boards = $mappings
            ->filter(fn($mapping): bool => $mapping->canPublish())
            ->map(fn($mapping) => $mapping->socialBoard)
            ->unique('id')
            ->values();

        return new Collection($boards->all());
    }

    /**
     * Select the highest-priority eligible board.
     */
    public function selectBoard(
        Design|Article $source,
        string $platform = 'pinterest'
    ): ?SocialBoard {

        return $this->getEligibleBoards(
            $source,
            $platform
        )->first();
    }

    /**
     * Check whether a source has an eligible board.
     */
    public function hasEligibleBoard(
        Design|Article $source,
        string $platform = 'pinterest'
    ): bool {

        return $this->selectBoard(
            $source,
            $platform
        ) !== null;
    }
}
