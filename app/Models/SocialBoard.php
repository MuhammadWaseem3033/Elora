<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialBoard extends Model
{
    protected $fillable = [
        'social_account_id',
        'platform',
        'board_id',
        'name',
        'description',
        'board_url',
        'cover_image',
        'privacy',
        'pin_count',
        'follower_count',
        'is_active',
        'last_synced_at',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'pin_count' => 'integer',
            'follower_count' => 'integer',
            'is_active' => 'boolean',
            'last_synced_at' => 'datetime',
            'metadata' => 'array',
        ];
    }

    /**
     * Connected social account.
     */
    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(SocialBoardMapping::class);
    }

    /**
     * Get active boards.
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Filter boards by platform.
     */
    public function scopePlatform(
        Builder $query,
        string $platform
    ): Builder {
        return $query->where('platform', $platform);
    }

    /**
     * Get public Pinterest boards.
     */
    public function scopePublic(Builder $query): Builder
    {
        return $query->where('privacy', 'PUBLIC');
    }

    /**
     * Check whether the board is public.
     */
    public function isPublic(): bool
    {
        return strtoupper($this->privacy ?? '') === 'PUBLIC';
    }

    /**
     * Check whether the board is eligible for publishing.
     */
    public function canPublish(): bool
    {
        return $this->is_active
            && $this->isPublic()
            && filled($this->board_id)
            && ($this->socialAccount?->isConnected() ?? false);
    }
}
