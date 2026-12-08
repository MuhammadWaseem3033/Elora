<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class SocialPostMedia extends Model
{
    protected $table = 'social_post_media';

    protected $fillable = [
        'social_post_id',
        'media_type',
        'platform',
        'disk',
        'file_path',
        'mime_type',
        'alt_text',
        'width',
        'height',
        'file_size',
        'duration',
        'sort_order',
        'is_primary',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'file_size' => 'integer',
            'duration' => 'decimal:2',
            'sort_order' => 'integer',
            'is_primary' => 'boolean',
            'metadata' => 'array',
        ];
    }

    // Relationships

    public function socialPost(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }

    // Query Scopes

    public function scopeImages($query)
    {
        return $query->where('media_type', 'image');
    }

    public function scopeVideos($query)
    {
        return $query->where('media_type', 'video');
    }

    public function scopePrimary($query)
    {
        return $query->where('is_primary', true);
    }

    public function scopeForPlatform($query, string $platform)
    {
        return $query->where(function ($query) use ($platform) {
            $query->where('platform', $platform)
                ->orWhereNull('platform');
        });
    }

    // Accessors

    public function getUrlAttribute(): ?string
    {
        if (blank($this->file_path)) {
            return null;
        }

        return Storage::disk($this->disk)->url($this->file_path);
    }

    public function getAspectRatioAttribute(): ?float
    {
        if (!$this->width || !$this->height) {
            return null;
        }

        return round($this->width / $this->height, 4);
    }

    // Helper Methods

    public function isImage(): bool
    {
        return $this->media_type === 'image';
    }

    public function isVideo(): bool
    {
        return $this->media_type === 'video';
    }

    public function fileExists(): bool
    {
        return filled($this->file_path)
            && Storage::disk($this->disk)->exists($this->file_path);
    }
}
