<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class SocialBoardMapping extends Model
{
    protected $fillable = [
        'social_board_id',
        'mappable_type',
        'mappable_id',
        'priority',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'priority' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function socialBoard(): BelongsTo
    {
        return $this->belongsTo(SocialBoard::class);
    }

    public function mappable(): MorphTo
    {
        return $this->morphTo();
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeByPriority(Builder $query): Builder
    {
        return $query
            ->orderByDesc('priority')
            ->orderBy('id');
    }

    public function canPublish(): bool
    {
        return $this->is_active
            && ($this->socialBoard?->canPublish() ?? false);
    }
}