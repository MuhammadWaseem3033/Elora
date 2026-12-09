<?php

namespace App\Services\Social;

use App\Models\Article;
use App\Models\Design;
use App\Models\SocialBoard;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class SocialBoardSelectionService
{
    /**
     * Normalize text for keyword matching.
     */
    protected function normalizeText(?string $text): string
    {
        $text = html_entity_decode(
            $text ?? '',
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        $text = strip_tags($text);

        $text = Str::lower($text);

        $text = preg_replace(
            '/[^\p{L}\p{N}]+/u',
            ' ',
            $text
        ) ?? '';

        return trim($text);
    }

    /**
     * Match complete words and phrases.
     */
    protected function containsKeyword(
        string $text,
        string $keyword
    ): bool {

        $keyword = $this->normalizeText($keyword);

        if ($keyword === '') {
            return false;
        }

        return str_contains(
            ' ' . $text . ' ',
            ' ' . $keyword . ' '
        );
    }

    /**
     * Calculate keyword-based relevance score.
     */
    public function calculateRelevanceScore(
        Design|Article $source,
        SocialBoard $board
    ): int {

        $keywords = $board->relationLoaded('matchingKeywords')
            ? $board->matchingKeywords
            : $board->matchingKeywords()->get();

        if ($keywords->isEmpty()) {
            return 0;
        }

        $title = $this->normalizeText(
            $source->title
        );

        $description = $this->normalizeText(
            $source instanceof Design
                ? $source->short_description
                : $source->excerpt
        );

        $titleScore = 0;
        $descriptionScore = 0;
        $keywordPriority = 0;

        foreach ($keywords as $keyword) {

            $term = $this->normalizeText(
                $keyword->keyword
            );

            if ($term === '') {
                continue;
            }

            $wordCount = count(
                explode(' ', $term)
            );

            $weight = min($wordCount, 4);

            if ($this->containsKeyword($title, $term)) {

                $score = 100 * $weight;

                $titleScore = max(
                    $titleScore,
                    $score
                );

                $keywordPriority = max(
                    $keywordPriority,
                    min(
                        10,
                        max(0, intdiv($keyword->priority, 100))
                    )
                );
            }

            if (
                $this->containsKeyword(
                    $description,
                    $term
                )
            ) {
                $descriptionScore = max(
                    $descriptionScore,
                    10 * $weight
                );
            }
        }

        // Never select a board using description alone.
        if ($titleScore === 0) {
            return 0;
        }

        return $titleScore
            + $descriptionScore
            + $keywordPriority;
    }

    /**
     * Get eligible boards ranked by relevance.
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
            ->whereHas(
                'socialBoard',
                function ($query) use ($platform) {

                    $query
                        ->where('platform', $platform)
                        ->where('is_active', true)
                        ->where('privacy', 'PUBLIC')
                        ->whereHas('matchingKeywords');
                }
            )
            ->with([
                'socialBoard.socialAccount',
                'socialBoard.matchingKeywords',
            ])
            ->get();

        $rankedBoards = $mappings
            ->filter(
                fn($mapping): bool =>
                $mapping->canPublish()
            )
            ->map(function ($mapping) use ($source) {

                $board = $mapping->socialBoard;

                return [
                    'board' => $board,

                    'relevance' =>
                    $this->calculateRelevanceScore(
                        $source,
                        $board
                    ),

                    'priority' => $mapping->priority,
                ];
            })
            ->filter(
                fn(array $item): bool =>
                $item['relevance'] > 0
            )
            ->sort(function (array $a, array $b): int {

                return ($b['relevance'] <=> $a['relevance'])
                    ?: ($b['priority'] <=> $a['priority'])
                    ?: ($a['board']->id <=> $b['board']->id);
            })
            ->map(fn(array $item) => $item['board'])
            ->unique('id')
            ->values();

        return new Collection(
            $rankedBoards->all()
        );
    }

    /**
     * Select the most relevant eligible board.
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
     * Check whether a source has a relevant board.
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
