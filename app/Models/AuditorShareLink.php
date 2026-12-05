<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class AuditorShareLink extends Model
{
    protected $table = 'auditor_share_links';

    protected $fillable = [
        'token',
        'label',
        'include_excess_pipa',
        'created_by',
        'is_active',
        'expires_at',
        'access_count',
        'last_accessed_at',
    ];

    protected function casts(): array
    {
        return [
            'include_excess_pipa' => 'boolean',
            'is_active' => 'boolean',
            'expires_at' => 'datetime',
            'access_count' => 'integer',
            'last_accessed_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(function (Builder $q) {
                $q->whereNull('expires_at')
                    ->orWhere('expires_at', '>', now());
            });
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function isUsable(): bool
    {
        return $this->is_active && ! $this->isExpired();
    }

    public function shareUrl(): string
    {
        return route('auditor.report', ['token' => $this->token]);
    }
}
