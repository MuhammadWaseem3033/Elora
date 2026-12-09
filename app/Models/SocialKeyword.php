<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialKeyword extends Model
{
    protected $fillable = [
        'social_board_id',
        'keyword',
        'keyword_type',
        'country',
        'language',
        'search_volume',
        'trend_score',
        'growth_percentage',
        'competition',
        'season',
        'priority',
        'use_for_matching',
        'use_for_seo',
        'is_active',
        'data_source',
        'source_url',
        'last_researched_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'search_volume' => 'integer',
            'trend_score' => 'integer',
            'growth_percentage' => 'decimal:2',
            'priority' => 'integer',
            'use_for_matching' => 'boolean',
            'use_for_seo' => 'boolean',
            'is_active' => 'boolean',
            'last_researched_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * Associated social board.
     */
    public function socialBoard(): BelongsTo
    {
        return $this->belongsTo(SocialBoard::class);
    }

    /**
     * Active keywords only.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Keywords used for board matching.
     */
    public function scopeForMatching(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where('use_for_matching', true);
    }

    /**
     * Keywords used for Pinterest SEO.
     */
    public function scopeForSeo(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where('use_for_seo', true);
    }

    /**
     * Filter keywords by target country.
     */
    public function scopeForCountry(
        Builder $query,
        string $country = 'GLOBAL'
    ): Builder {
        return $query->whereIn(
            'country',
            array_unique(['GLOBAL', strtoupper($country)])
        );
    }

    /**
     * Filter keywords by language.
     */
    public function scopeForLanguage(
        Builder $query,
        string $language = 'en'
    ): Builder {
        return $query->where(
            'language',
            strtolower($language)
        );
    }

    /**
     * Filter keywords with known search volume.
     */
    public function scopeWithSearchVolume(
        Builder $query
    ): Builder {
        return $query->whereNotNull('search_volume');
    }

    /**
     * Sort keywords by search volume.
     */
    public function scopeBySearchVolume(
        Builder $query
    ): Builder {
        return $query
            ->orderByDesc('search_volume')
            ->orderByDesc('priority')
            ->orderBy('id');
    }

    /**
     * Sort keywords by configured priority.
     */
    public function scopeByPriority(
        Builder $query
    ): Builder {
        return $query
            ->orderByDesc('priority')
            ->orderByDesc('search_volume')
            ->orderBy('id');
    }

    /**
     * Check whether keyword research needs updating.
     */
    public function needsResearchUpdate(
        int $days = 30
    ): bool {
        return !$this->last_researched_at
            || $this->last_researched_at->lt(
                now()->subDays($days)
            );
    }
}