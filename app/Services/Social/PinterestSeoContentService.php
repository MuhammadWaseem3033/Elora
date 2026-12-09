<?php

namespace App\Services\Social;

use App\Models\Article;
use App\Models\Design;
use App\Models\SocialBoard;
use Illuminate\Support\Str;

class PinterestSeoContentService
{
    protected const BRAND_NAME = 'ÉLORA Fashion Trends';

    protected const TITLE_LIMIT = 100;

    protected const DESCRIPTION_LIMIT = 500;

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

        $keywords = $this->keywordService
            ->getKeywordStrings(
                $source,
                $board,
                5
            );

        $primaryKeyword = $keywords[0] ?? null;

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

            'alt_text' => $this->limitText(
                $this->cleanText($source->title),
                500
            ),

            'metadata' => [
                'seo_generated' => true,
                'generator_version' => '1.0',
                'board_name' => $board->name,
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
     * Generate an SEO-friendly description.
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

        // Include a relevant keyword only when needed.
        if (
            filled($primaryKeyword)
            && !$this->containsKeyword(
                $description,
                $primaryKeyword
            )
        ) {
            $description .= ' Explore '
                . $primaryKeyword
                . ' inspiration.';
        }

        $cta = $source instanceof Design
            ? 'Explore the full fashion design at '
            : 'Read the complete fashion guide at ';

        $cta .= self::BRAND_NAME . '.';

        $availableLength = self::DESCRIPTION_LIMIT
            - Str::length($cta)
            - 1;

        $description = $this->limitText(
            $description,
            $availableLength
        );

        return trim(
            $description . ' ' . $cta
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

        return $keyword !== ''
            && str_contains(
                ' ' . $text . ' ',
                ' ' . $keyword . ' '
            );
    }

    /**
     * Limit text without cutting words unnecessarily.
     */
    protected function limitText(
        string $text,
        int $limit
    ): string {

        if ($limit <= 0) {
            return '';
        }

        if (Str::length($text) <= $limit) {
            return $text;
        }

        return Str::limit(
            $text,
            $limit,
            '…',
            preserveWords: true
        );
    }
}