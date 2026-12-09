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
     * Generic modifiers allowed in related SEO phrases.
     */
    protected const SEO_MODIFIERS = [
        'for',
        'women',
        'woman',
        'ideas',
        'idea',
        'inspiration',
        'inspo',
        'styling',
        'style',
        'styles',
        'fashion',
        'outfit',
        'outfits',
    ];

    /**
     * Select relevant keywords for a source.
     */
    public function selectKeywords(
        Design|Article $source,
        SocialBoard $board,
        int $limit = 5
    ): Collection {

        $limit = max(0, min($limit, 5));

        if ($limit === 0) {
            return collect();
        }

        $title = $this->normalizeText(
            $source->title
        );

        $description = $this->normalizeText(
            $source instanceof Design
                ? $source->short_description
                : $source->excerpt
        );

        $keywords = $board->keywords()
            ->active()
            ->forLanguage('en')
            ->forCountry('GLOBAL')
            ->where(function ($query) {
                $query
                    ->where('use_for_seo', true)
                    ->orWhere('use_for_matching', true);
            })
            ->get();

        return $keywords
            ->map(function (SocialKeyword $keyword) use (
                $title,
                $description
            ) {

                return [
                    'keyword' => $keyword,

                    'relevance' => $this->calculateRelevance(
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

                    ?: ((int) $second->use_for_seo
                        <=> (int) $first->use_for_seo)

                    ?: (($second->search_volume ?? -1)
                        <=> ($first->search_volume ?? -1))

                    ?: (($second->trend_score ?? -1)
                        <=> ($first->trend_score ?? -1))

                    ?: (($second->growth_percentage ?? -101)
                        <=> ($first->growth_percentage ?? -101))

                    ?: ($second->priority
                        <=> $first->priority)

                    ?: ($first->id <=> $second->id);
            })
            ->map(
                fn(array $item) => $item['keyword']
            )
            ->unique(
                fn(SocialKeyword $keyword): string =>
                $this->canonicalPhrase($keyword->keyword)
            )
            ->take($limit)
            ->values();
    }

    /**
     * Calculate keyword relevance.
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

        $score = 0;

        // Exact phrase matching.
        if ($titleMatch) {
            $score += 100 * $weight;
        }

        if ($descriptionMatch) {
            $score += 30 * $weight;
        }

        // Singular and plural matching.
        if ($score === 0) {

            $canonicalTerm = $this->canonicalPhrase($term);

            $canonicalTitle = $this->canonicalPhrase($title);

            $canonicalDescription = $this->canonicalPhrase(
                $description
            );

            if ($this->containsKeyword(
                $canonicalTitle,
                $canonicalTerm
            )) {
                $score += 85 * $weight;
            }

            if ($this->containsKeyword(
                $canonicalDescription,
                $canonicalTerm
            )) {
                $score += 25 * $weight;
            }
        }

        // Conservative long-tail matching.
        if ($score === 0 && $keyword->use_for_seo) {

            $score = $this->calculateRelatedRelevance(
                $term,
                $title,
                $description
            );
        }

        if ($score === 0) {
            return 0;
        }

        // Prefer SEO-enabled keywords.
        if ($keyword->use_for_seo) {
            $score += 20;
        }

        return $score;
    }

    /**
     * Calculate related long-tail keyword relevance.
     */
    protected function calculateRelatedRelevance(
        string $keyword,
        string $title,
        string $description
    ): int {

        $keywordTokens = $this->tokenize($keyword);

        $modifierTokens = array_map(
            fn(string $word): string => Str::singular($word),
            self::SEO_MODIFIERS
        );

        $requiredTokens = array_values(
            array_diff(
                $keywordTokens,
                $modifierTokens
            )
        );

        // Never match generic modifiers alone.
        if (empty($requiredTokens)) {
            return 0;
        }

        $titleTokens = $this->tokenize($title);

        $descriptionTokens = $this->tokenize(
            $description
        );

        $sourceTokens = array_unique(
            array_merge(
                $titleTokens,
                $descriptionTokens
            )
        );

        // All meaningful keyword terms must exist.
        if (!empty(array_diff(
            $requiredTokens,
            $sourceTokens
        ))) {
            return 0;
        }

        $weight = min(
            count($requiredTokens),
            4
        );

        // Prefer meaningful terms appearing in the title.
        if (empty(array_diff(
            $requiredTokens,
            $titleTokens
        ))) {
            return 60 * $weight;
        }

        return 25 * $weight;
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
     * Normalize singular and plural keyword variations.
     */
    protected function canonicalPhrase(
        ?string $text
    ): string {

        $text = $this->normalizeText($text);

        if ($text === '') {
            return '';
        }

        return implode(
            ' ',
            array_map(
                fn(string $word): string =>
                Str::singular($word),
                explode(' ', $text)
            )
        );
    }

    /**
     * Convert normalized text into unique tokens.
     */
    protected function tokenize(
        ?string $text
    ): array {

        $text = $this->canonicalPhrase($text);

        if ($text === '') {
            return [];
        }

        return array_values(
            array_unique(
                explode(' ', $text)
            )
        );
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
