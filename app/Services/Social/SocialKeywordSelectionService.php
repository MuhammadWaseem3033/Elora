<?php

namespace App\Services\Social;

use App\Models\Article;
use App\Models\Design;
use App\Models\SocialBoard;
use App\Models\SocialKeyword;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class SocialKeywordSelectionService
{
    /**
     * Select relevant SEO keywords for a source.
     */
    public function selectKeywords(
        Design|Article $source,
        SocialBoard $board,
        int $limit = 5
    ): Collection {

        $title = $this->normalizeText(
            $source->title
        );

        $description = $this->normalizeText(
            $source instanceof Design
                ? $source->short_description
                : $source->excerpt
        );

        $keywords = $board->seoKeywords()->get();

        return $keywords
            ->map(function (SocialKeyword $keyword) use (
                $title,
                $description
            ) {

                return [
                    'keyword' => $keyword,

                    'relevance' =>
                    $this->calculateRelevance(
                        $keyword,
                        $title,
                        $description
                    ),
                ];
            })
            ->filter(
                fn(array $item): bool =>
                $item['relevance'] > 0
            )
            ->sort(function (array $a, array $b): int {

                $first = $a['keyword'];
                $second = $b['keyword'];

                return ($b['relevance'] <=> $a['relevance'])

                    ?: ($second->search_volume
                        <=> $first->search_volume)

                    ?: ($second->trend_score
                        <=> $first->trend_score)

                    ?: ($second->growth_percentage
                        <=> $first->growth_percentage)

                    ?: ($second->priority
                        <=> $first->priority)

                    ?: ($first->id <=> $second->id);
            })
            ->map(
                fn(array $item) => $item['keyword']
            )
            ->unique(
                fn(SocialKeyword $keyword): string =>
                $this->normalizeText($keyword->keyword)
            )
            ->take(max(0, $limit))
            ->values();
    }

    /**
     * Calculate SEO keyword relevance.
     */
    protected function calculateRelevance(
        SocialKeyword $keyword,
        string $title,
        string $description
    ): int {

        $term = $this->normalizeText(
            $keyword->keyword
        );

        if ($term === '') {
            return 0;
        }

        $wordCount = count(
            explode(' ', $term)
        );

        $weight = min($wordCount, 4);

        $titleMatch = $this->containsKeyword(
            $title,
            $term
        );

        $descriptionMatch = $this->containsKeyword(
            $description,
            $term
        );

        if (!$titleMatch && !$descriptionMatch) {
            return 0;
        }

        $score = 0;

        if ($titleMatch) {
            $score += 100 * $weight;
        }

        if ($descriptionMatch) {
            $score += 20 * $weight;
        }

        return $score;
    }

    /**
     * Return selected keywords as plain strings.
     */
    public function getKeywordStrings(
        Design|Article $source,
        SocialBoard $board,
        int $limit = 5
    ): array {

        return $this->selectKeywords(
            $source,
            $board,
            $limit
        )
            ->pluck('keyword')
            ->all();
    }

    /**
     * Return the highest-ranked relevant keyword.
     */
    public function getPrimaryKeyword(
        Design|Article $source,
        SocialBoard $board
    ): ?SocialKeyword {

        return $this->selectKeywords(
            $source,
            $board,
            1
        )->first();
    }

    /**
     * Normalize text for matching.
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

        return $keyword !== ''
            && str_contains(
                ' ' . $text . ' ',
                ' ' . $keyword . ' '
            );
    }
}
