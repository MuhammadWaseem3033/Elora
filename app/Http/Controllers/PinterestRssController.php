<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\Category;
use App\Models\Design;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Services\Social\PinterestImageService;
use Throwable;
use XMLWriter;

class PinterestRssController extends Controller
{
    public function __construct(
        private readonly PinterestImageService $imageService
    ) {}

    public function show(string $slug)
    {
        abort_unless(
            config('pinterest_rss.enabled'),
            404
        );

        $category = Category::query()
            ->where('slug', $slug)
            ->where('is_active', true)
            ->firstOrFail();

        $activationAt = $this->activationAt();

        abort_if($activationAt === null, 503);

        $now = now();

        // Published designs from the selected category.
        $designs = Design::query()
            ->where('category_id', $category->id)
            ->where('status', 'published')
            ->whereBetween('published_at', [
                $activationAt,
                $now,
            ])
            ->whereNotNull('featured_image')
            ->latest('published_at')
            ->get();

        // Published articles linked to eligible designs.
        $articles = Article::query()
            ->where('status', 'published')
            ->whereBetween('published_at', [
                $activationAt,
                $now,
            ])
            ->whereNotNull('featured_image')
            ->whereHas('blogCategory', function (Builder $query) {
                $query->where('is_active', true);
            })
            ->whereHas('designs', function (Builder $query) use ($category, $now) {
                $this->eligibleRelatedDesigns($query, $now);

                $query->where('category_id', $category->id);
            })
            ->with([
                'designs' => function ($query) use ($now) {
                    $this->eligibleRelatedDesigns($query, $now);

                    $query->orderBy('designs.id');
                },
            ])
            ->latest('published_at')
            ->get()
            ->filter(function (Article $article) use ($category) {
                // Assign an article to only one category.
                $primaryDesign = $article->designs->first();

                return $primaryDesign
                    && (int) $primaryDesign->category_id
                    === (int) $category->id;
            });

        $items = $designs
            ->map(fn(Design $design) => $this->makeItem($design))
            ->concat(
                $articles->map(
                    fn(Article $article) => $this->makeItem($article)
                )
            )
            ->filter()
            ->sortByDesc('timestamp')
            ->values();

        $xml = new XMLWriter();

        $xml->openMemory();
        $xml->startDocument('1.0', 'UTF-8');

        $xml->startElement('rss');
        $xml->writeAttribute('version', '2.0');
        $xml->writeAttribute(
            'xmlns:media',
            'http://search.yahoo.com/mrss/'
        );

        $xml->startElement('channel');

        $xml->writeElement(
            'title',
            'ÉLORA Fashion Trends - ' . $category->name
        );

        $xml->writeElement(
            'link',
            $this->canonicalUrl(
                route('category.show', $category->slug, false)
            )
        );

        $xml->writeElement(
            'description',
            'Original fashion designs and styling inspiration from ÉLORA Fashion Trends.'
        );

        $xml->writeElement('language', 'en');

        foreach ($items as $item) {
            $xml->startElement('item');

            $xml->writeElement('title', $item['title']);
            $xml->writeElement('link', $item['link']);
            $xml->writeElement('description', $item['description']);

            $xml->startElement('guid');
            $xml->writeAttribute('isPermaLink', 'false');
            $xml->text($item['guid']);
            $xml->endElement();

            $xml->writeElement('pubDate', $item['published_at']);

            $xml->startElement('media:content');
            $xml->writeAttribute('url', $item['image']);
            $xml->writeAttribute('medium', 'image');
            $xml->writeAttribute('type', $item['mime']);
            $xml->endElement();

            $xml->endElement();
        }

        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();

        return response($xml->outputMemory(), 200)
            ->header(
                'Content-Type',
                'application/rss+xml; charset=UTF-8'
            )
            ->header('Cache-Control', 'no-cache');
    }

    private function eligibleRelatedDesigns($query, $now): void
    {
        $query
            ->where('designs.status', 'published')
            ->whereNotNull('designs.published_at')
            ->where('designs.published_at', '<=', $now)
            ->whereHas('category', function (Builder $categoryQuery) {
                $categoryQuery->where('is_active', true);
            });
    }


    private function makeItem(Design|Article $content): ?array
    {
        $imagePath = ltrim(
            trim((string) $content->featured_image),
            '/'
        );

        if ($imagePath === '') {
            return null;
        }

        $isDesign = $content instanceof Design;

        $type = $isDesign ? 'design' : 'article';

        $routeName = $isDesign
            ? 'design.show'
            : 'journal.show';

        // Prepare Pinterest-compatible image.
        try {
            $altText = $this->cleanText($content->title);

            $upgradeAt = $this->imageUpgradeAt();

            $media = null;

            // Preserve existing legacy RSS images.

            if (
                $upgradeAt === null ||
                $content->published_at->lt($upgradeAt)
            ) {
                $media = $this->imageService->reuseLegacy(
                    $imagePath,
                    $altText
                );
            }

            // Generate an optimized image for new content.

            $media ??= $this->imageService->prepare(
                $imagePath,
                $altText
            );

            $imageUrl = Storage::disk($media['disk'])
                ->url($media['file_path']);
        } catch (Throwable $exception) {

            logger()->warning(
                'Pinterest RSS image preparation failed.',
                [
                    'content_type' => $type,
                    'content_id' => $content->id,
                    'image' => $imagePath,
                    'error' => $exception->getMessage(),
                ]
            );

            return null;
        }

        $description = $content->meta_description
            ?: ($isDesign
                ? $content->short_description
                : $content->excerpt)
            ?: $content->title;

        return [
            'title' => Str::limit(
                $this->cleanText(
                    $content->meta_title ?: $content->title
                ),
                100,
                ''
            ),

            'description' => Str::limit(
                $this->cleanText($description),
                500,
                ''
            ),

            'link' => $this->canonicalUrl(
                route($routeName, $content->slug, false)
            ),

            'image' => $imageUrl,

            'mime' => $media['mime_type'],

            'guid' => 'elora-' . $type . '-' . $content->id,

            'published_at' => $content->published_at
                ->toRfc2822String(),

            'timestamp' => $content->published_at->timestamp,
        ];
    }


    private function canonicalUrl(string $path): string
    {
        return rtrim(config('app.url'), '/')
            . '/'
            . ltrim($path, '/');
    }

    private function cleanText(?string $value): string
    {
        $value = html_entity_decode(
            strip_tags((string) $value),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        $value = preg_replace(
            '/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u',
            '',
            $value
        ) ?? '';

        return Str::squish($value);
    }

    private function activationAt(): ?CarbonImmutable
    {
        $value = config('pinterest_rss.activation_at');

        if (blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse(
                $value,
                config('pinterest_rss.timezone')
            )->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }
    }

    private function imageUpgradeAt(): ?CarbonImmutable
    {
        $value = config('pinterest_rss.image_upgrade_at');

        if (blank($value)) {
            return null;
        }

        try {
            return CarbonImmutable::parse(
                $value,
                config('pinterest_rss.timezone')
            )->setTimezone(config('app.timezone'));
        } catch (Throwable $exception) {
            logger()->warning(
                'Invalid Pinterest RSS image upgrade date.'
            );

            return null;
        }
    }
}
