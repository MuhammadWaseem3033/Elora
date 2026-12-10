<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SocialAccount extends Model
{
    protected $fillable = [
        'platform',
        'account_id',
        'account_name',
        'username',
        'profile_image',
        'profile_url',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'refresh_token_expires_at',
        'scopes',
        'is_active',
        'status',
        'connected_at',
        'last_synced_at',
        'metadata',
        'last_error',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'refresh_token_expires_at' => 'datetime',
            'connected_at' => 'datetime',
            'last_synced_at' => 'datetime',
            'scopes' => 'array',
            'metadata' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function targets(): HasMany
    {
        return $this->hasMany(SocialPostTarget::class);
    }

    public function isTokenExpired(): bool
    {
        return $this->token_expires_at !== null
            && $this->token_expires_at->isPast();
    }

    public function isConnected(): bool
    {
        return $this->is_active
            && $this->status === 'connected'
            && filled($this->access_token)
            && !$this->isTokenExpired();
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeConnected($query)
    {
        return $query->where('status', 'connected');
    }

    public function scopePlatform($query, string $platform)
    {
        return $query->where('platform', $platform);
    }

    /**
     * Boards belonging to this social account.
     */
    public function boards(): HasMany
    {
        return $this->hasMany(SocialBoard::class);
    }

    /**
     * Check whether the account is enabled and authorized.
     */
    public function isAuthorized(): bool
    {
        return $this->is_active
            && $this->status === 'connected';
    }

    /**
     * Check whether the refresh token has expired.
     */
    public function isRefreshTokenExpired(): bool
    {
        return $this->refresh_token_expires_at !== null
            && $this->refresh_token_expires_at->isPast();
    }

    /**
     * Check whether automatic refresh is possible.
     */
    public function canRefreshToken(): bool
    {
        return $this->platform === 'pinterest'
            && $this->isAuthorized()
            && filled($this->refresh_token)
            && !$this->isRefreshTokenExpired();
    }

    /**
     * Determine whether the access token needs refreshing.
     */
    public function needsTokenRefresh(
        int $bufferMinutes = 1440
    ): bool {

        if (blank($this->access_token)) {
            return true;
        }

        if ($this->token_expires_at === null) {
            return true;
        }

        return $this->token_expires_at->lte(
            now()->addMinutes(
                max(0, $bufferMinutes)
            )
        );
    }
}
