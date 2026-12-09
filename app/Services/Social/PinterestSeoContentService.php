<?php

namespace App\Services\Social;

use App\Models\Article;
use App\Models\Design;
use App\Models\SocialBoard;
use App\Models\SocialKeyword;
use Illuminate\Support\Str;

class PinterestSeoContentService
{
    protected const BRAND_NAME = 'ÉLORA Fashion Trends';

    protected const GENERATOR_VERSION = '2.0';

    protected const TITLE_LIMIT = 100;

    protected const DESCRIPTION_LIMIT = 500;

    protected const ALT_TEXT_LIMIT = 500;

    protected const KEYWORD_LIMIT = 5;

    public function __construct(
        protected SocialKeywordSelectionService $keywordService
    ) {}

    /**
     * Generate SEO content for a Pinterest Pin.
     */
    public function generate(
        Design|Article $source,
        SocialBoard $board
    ): array {

        $selectedKeywords = $this->keywordService
            ->selectKeywords(
                $source,
                $board,
                self::KEYWORD_LIMIT
            );

        $keywords = $selectedKeywords
            ->pluck('keyword')
            ->values()
            ->all();

        $primaryKeyword = $keywords[0] ?? null;

        $keywordResearch = $selectedKeywords
            ->map(function (SocialKeyword $keyword): array {

                return [
                    'keyword' => $keyword->keyword,

                    'keyword_type' => $keyword->keyword_type,

                    'search_volume' => $keyword->search_volume,

                    'trend_score' => $keyword->trend_score,

                    'growth_percentage' => $keyword->growth_percentage,

                    'competition' => $keyword->competition,

                    'country' => $keyword->country,

                    'language' => $keyword->language,

                    'data_source' => $keyword->data_source,

                    'source_url' => $keyword->source_url,

                    'last_researched_at' =>
                    $keyword->last_researched_at?->toIso8601String(),

                    'has_research_metrics' =>
                    $keyword->search_volume !== null
                        || $keyword->trend_score !== null
                        || $keyword->growth_percentage !== null
                        || $keyword->competition !== null,

                    'selection_type' => $keyword->use_for_seo
                        ? 'seo'
                        : 'matching_fallback',
                ];
            })
            ->values()
            ->all();

        $altText = $this->generateAltText($source);

        return [

            'title' => $this->generateTitle(
                $source
            ),

            'description' => $this->generateDescription(
                $source,
                $primaryKeyword
            ),

            'destination_url' =>
            $this->generateDestinationUrl($source),

            'keywords' => $keywords,

            'primary_keyword' => $primaryKeyword,

            'hashtags' => [],

            'alt_text' => $altText['text'],

            'metadata' => [

                'seo_generated' => true,

                'generator_version' =>
                self::GENERATOR_VERSION,

                'board_name' => $board->name,

                'board_id' => $board->board_id,

                'keyword_count' => count($keywords),

                'primary_keyword' => $primaryKeyword,

                'keyword_research' => $keywordResearch,

                'keywords_with_search_volume' =>
                $selectedKeywords
                    ->filter(
                        fn(SocialKeyword $keyword): bool =>
                        $keyword->search_volume !== null
                    )
                    ->count(),

                'research_status' => $selectedKeywords->isEmpty()
                    ? 'no_keywords'
                    : 'verification_required',

                'alt_text_source' => $altText['source'],

                'generated_at' => now()->toIso8601String(),
            ],

        ];
    }

    /**
     * Generate a Pinterest-friendly title.
     */
    protected function generateTitle(
        Design|Article $source
    ): string {

        $title = $this->cleanText(
            $source->title
        );

        return $this->limitText(
            $title,
            self::TITLE_LIMIT
        );
    }

    /**
     * Generate a natural SEO-friendly description.
     */
    protected function generateDescription(
        Design|Article $source,
        ?string $primaryKeyword = null
    ): string {

        $title = $this->cleanText(
            $source->title
        );

        $description = $this->cleanText(
            $source instanceof Design
                ? $source->short_description
                : $source->excerpt
        );

        if ($description === '') {
            $description = $title;
        }

        $keyword = $this->cleanText(
            $primaryKeyword
        );

        $cta = $source instanceof Design
            ? 'Discover the full design at '
            : 'Read the full styling guide at ';

        $cta .= self::BRAND_NAME . '.';

        // Avoid adding a keyword that already appears
        // in the title or description.
        $keywordSentence = '';

        if (
            $keyword !== ''
            && !$this->containsKeyword($title, $keyword)
            && !$this->containsKeyword($description, $keyword)
        ) {

            $keywordSentence = ' Find more '
                . $keyword
                . ' inspiration.';
        }

        // Reserve space for the CTA.
        $availableLength = self::DESCRIPTION_LIMIT
            - mb_strlen($cta, 'UTF-8')
            - 1;

        // Only include the additional keyword sentence
        // when sufficient space is available.
        if (
            $keywordSentence !== ''
            && mb_strlen(
                $description . $keywordSentence,
                'UTF-8'
            ) <= $availableLength
        ) {
            $description .= $keywordSentence;
        }

        $description = $this->limitText(
            $description,
            $availableLength
        );

        $description = rtrim($description);

        if (
            $description !== ''
            && !preg_match('/[.!?…]$/u', $description)
        ) {

            $description = $this->limitText(
                $description,
                $availableLength - 1
            );

            if (!preg_match('/[.!?…]$/u', $description)) {
                $description .= '.';
            }
        }

        return $this->limitText(
            trim($description . ' ' . $cta),
            self::DESCRIPTION_LIMIT
        );
    }

    /**
     * Generate the original website destination URL.
     */
    protected function generateDestinationUrl(
        Design|Article $source
    ): string {

        return match (true) {

            $source instanceof Design =>
            route(
                'design.show',
                ['slug' => $source->slug]
            ),

            $source instanceof Article =>
            route(
                'journal.show',
                ['slug' => $source->slug]
            ),
        };
    }

    /**
     * Generate descriptive image alt text.
     */
    protected function generateAltText(
        Design|Article $source
    ): array {

        $attributes = $source->getAttributes();

        $fields = [
            'featured_image_alt_text',
            'image_alt_text',
            'featured_image_alt',
            'alt_text',
        ];

        foreach ($fields as $field) {

            $altText = $this->cleanText(
                $attributes[$field] ?? null
            );

            if ($altText !== '') {

                return [
                    'text' => $this->limitText(
                        $altText,
                        self::ALT_TEXT_LIMIT
                    ),

                    'source' => $field,
                ];
            }
        }

        // Use the source description as a fallback
        // for fashion design images.
        if ($source instanceof Design) {

            $description = $this->cleanText(
                $source->short_description
            );

            if ($description !== '') {

                return [
                    'text' => $this->limitText(
                        $description,
                        self::ALT_TEXT_LIMIT
                    ),

                    'source' => 'design_description_fallback',
                ];
            }
        }

        // Do not invent visual details for article images.
        return [
            'text' => $this->limitText(
                $this->cleanText($source->title),
                self::ALT_TEXT_LIMIT
            ),

            'source' => 'title_fallback',
        ];
    }

    /**
     * Remove HTML and unnecessary whitespace.
     */
    protected function cleanText(
        ?string $text
    ): string {

        $text = html_entity_decode(
            $text ?? '',
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        // Preserve word separation between HTML elements.
        $text = preg_replace(
            '/<[^>]+>/u',
            ' ',
            $text
        ) ?? '';

        $text = strip_tags($text);

        $text = preg_replace(
            '/\s+/u',
            ' ',
            $text
        ) ?? '';

        return trim($text);
    }

    /**
     * Normalize text for complete keyword matching.
     */
    protected function normalizeText(
        string $text
    ): string {

        $text = Str::lower($text);

        $text = preg_replace(
            '/[^\p{L}\p{N}]+/u',
            ' ',
            $text
        ) ?? '';

        return trim($text);
    }

    /**
     * Check whether a keyword already exists.
     */
    protected function containsKeyword(
        string $text,
        string $keyword
    ): bool {

        $text = $this->normalizeText($text);

        $keyword = $this->normalizeText($keyword);

        if ($keyword === '') {
            return false;
        }

        if (str_contains(
            ' ' . $text . ' ',
            ' ' . $keyword . ' '
        )) {
            return true;
        }

        // Also check singular and plural variations.
        $canonicalText = $this->canonicalPhrase($text);

        $canonicalKeyword = $this->canonicalPhrase($keyword);

        return $canonicalKeyword !== ''
            && str_contains(
                ' ' . $canonicalText . ' ',
                ' ' . $canonicalKeyword . ' '
            );
    }

    /**
     * Normalize singular and plural variations.
     */
    protected function canonicalPhrase(
        string $text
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
     * Strict Unicode-safe character limit.
     */
    protected function limitText(
        string $text,
        int $limit
    ): string {

        $text = trim($text);

        if ($limit <= 0) {
            return '';
        }

        if (mb_strlen($text, 'UTF-8') <= $limit) {
            return $text;
        }

        if ($limit === 1) {
            return '…';
        }

        // Reserve one character for the ellipsis.
        $truncated = mb_substr(
            $text,
            0,
            $limit - 1,
            'UTF-8'
        );

        $nextCharacter = mb_substr(
            $text,
            $limit - 1,
            1,
            'UTF-8'
        );

        // Avoid cutting a word when possible.
        if (
            !preg_match('/\s$/u', $truncated)
            && !preg_match('/\s/u', $nextCharacter)
        ) {

            $lastSpace = mb_strrpos(
                $truncated,
                ' ',
                0,
                'UTF-8'
            );

            if ($lastSpace !== false && $lastSpace > 0) {

                $truncated = mb_substr(
                    $truncated,
                    0,
                    $lastSpace,
                    'UTF-8'
                );
            }
        }

        return rtrim($truncated) . '…';
    }
}
