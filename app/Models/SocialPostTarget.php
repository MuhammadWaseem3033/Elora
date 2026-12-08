<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialPostTarget extends Model
{
    protected $fillable = [
        'social_post_id',
        'social_account_id',
        'platform',
        'board_id',
        'board_name',
        'title',
        'description',
        'destination_url',
        'hashtags',
        'status',
        'scheduled_at',
        'published_at',
        'processing_at',
        'external_post_id',
        'external_post_url',
        'attempts',
        'max_attempts',
        'last_attempt_at',
        'next_retry_at',
        'idempotency_key',
        'error_code',
        'last_error',
        'metadata',
    ];

    protected $attributes = [
        'status' => 'draft',
        'attempts' => 0,
        'max_attempts' => 3,
    ];

    protected function casts(): array
    {
        return [
            'hashtags' => 'array',
            'metadata' => 'array',
            'attempts' => 'integer',
            'max_attempts' => 'integer',
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
            'processing_at' => 'datetime',
            'last_attempt_at' => 'datetime',
            'next_retry_at' => 'datetime',
        ];
    }

    // Model Events

    protected static function booted(): void
    {
        static::creating(function (SocialPostTarget $target) {
            $target->idempotency_key = hash(
                'sha256',
                json_encode([
                    (string) $target->social_post_id,
                    (string) $target->social_account_id,
                    strtolower($target->platform),
                    (string) ($target->board_id ?? ''),
                ], JSON_THROW_ON_ERROR)
            );
        });
    }

    // Relationships

    public function socialPost(): BelongsTo
    {
        return $this->belongsTo(SocialPost::class);
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    // Query Scopes

    public function scopePlatform($query, string $platform)
    {
        return $query->where('platform', $platform);
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    public function scopeScheduled($query)
    {
        return $query->where('status', 'scheduled');
    }

    public function scopeProcessing($query)
    {
        return $query->where('status', 'processing');
    }

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    public function scopeDueForPublishing($query)
    {
        return $query->where('status', 'scheduled')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->whereNull('external_post_id')
            ->whereColumn('attempts', '<', 'max_attempts');
    }

    public function scopeReadyForRetry($query)
    {
        return $query->where('status', 'failed')
            ->whereNotNull('next_retry_at')
            ->where('next_retry_at', '<=', now())
            ->whereNull('external_post_id')
            ->whereColumn('attempts', '<', 'max_attempts');
    }

    // Status Helpers

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    public function isScheduled(): bool
    {
        return $this->status === 'scheduled';
    }

    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    public function isPublished(): bool
    {
        return $this->status === 'published';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function canRetry(): bool
    {
        return $this->isFailed()
            && blank($this->external_post_id)
            && $this->attempts < $this->max_attempts
            && $this->next_retry_at !== null
            && $this->next_retry_at->lte(now());
    }

    public function isDueForPublishing(): bool
    {
        return $this->isScheduled()
            && $this->scheduled_at !== null
            && $this->scheduled_at->lte(now())
            && blank($this->external_post_id)
            && $this->attempts < $this->max_attempts;
    }

    // Content Accessors

    public function getEffectiveTitleAttribute(): ?string
    {
        return $this->title ?? $this->socialPost?->title;
    }

    public function getEffectiveDescriptionAttribute(): ?string
    {
        return $this->description
            ?? $this->socialPost?->description;
    }

    public function getEffectiveDestinationUrlAttribute(): ?string
    {
        return $this->destination_url
            ?? $this->socialPost?->destination_url;
    }

    public function getEffectiveHashtagsAttribute(): array
    {
        return $this->hashtags
            ?? $this->socialPost?->hashtags
            ?? [];
    }

    public function logs(): HasMany
    {
        return $this->hasMany(SocialPublishingLog::class)
            ->latest('id');
    }
}
