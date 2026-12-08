<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SocialPublishingLog extends Model
{
    protected $fillable = [
        'social_post_target_id',
        'platform',
        'action',
        'status',
        'attempt_number',
        'request_method',
        'request_endpoint',
        'request_payload',
        'response_payload',
        'http_status_code',
        'error_code',
        'error_message',
        'execution_time_ms',
        'started_at',
        'completed_at',
        'metadata',
    ];

    protected $attributes = [
        'action' => 'publish',
        'status' => 'processing',
        'attempt_number' => 1,
    ];

    protected function casts(): array
    {
        return [
            'request_payload' => 'array',
            'response_payload' => 'array',
            'metadata' => 'array',
            'attempt_number' => 'integer',
            'http_status_code' => 'integer',
            'execution_time_ms' => 'integer',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    // Relationships

    public function socialPostTarget(): BelongsTo
    {
        return $this->belongsTo(SocialPostTarget::class);
    }

    // Query Scopes

    public function scopePlatform($query, string $platform)
    {
        return $query->where('platform', $platform);
    }

    public function scopeSuccessful($query)
    {
        return $query->where('status', 'success');
    }

    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    public function scopeProcessing($query)
    {
        return $query->where('status', 'processing');
    }

    public function scopeAction($query, string $action)
    {
        return $query->where('action', $action);
    }

    public function scopeRecent($query, int $days = 7)
    {
        return $query->where(
            'created_at',
            '>=',
            now()->subDays($days)
        );
    }

    // Status Helpers

    public function isSuccessful(): bool
    {
        return $this->status === 'success';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function isProcessing(): bool
    {
        return $this->status === 'processing';
    }

    // Accessors

    public function getExecutionTimeSecondsAttribute(): ?float
    {
        if ($this->execution_time_ms === null) {
            return null;
        }

        return round($this->execution_time_ms / 1000, 3);
    }
}
