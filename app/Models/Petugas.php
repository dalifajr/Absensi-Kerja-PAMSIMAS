<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Petugas extends Model
{
    protected $table = 'petugas';

    protected $fillable = [
        'nama',
        'jabatan',
        'no_hp',
        'upah_hok_khusus',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'upah_hok_khusus' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function absensiKegiatan(): BelongsToMany
    {
        return $this->belongsToMany(AbsensiKegiatan::class, 'absensi_petugas')
            ->withPivot(['upah_hok_snapshot', 'pakai_tarif_default'])
            ->withTimestamps();
    }

    public function catatanKehadiran(): HasMany
    {
        return $this->hasMany(AbsensiPetugas::class, 'petugas_id');
    }

    public function usesDefaultTarif(): bool
    {
        return $this->upah_hok_khusus === null;
    }

    public function effectiveUpahHok(?ProjectSetting $setting = null): int
    {
        if ($this->upah_hok_khusus !== null) {
            return (int) $this->upah_hok_khusus;
        }

        $setting ??= ProjectSetting::current();

        return (int) $setting->default_upah_hok;
    }
}
