<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AbsensiPetugas extends Model
{
    protected $table = 'absensi_petugas';

    protected $fillable = [
        'absensi_kegiatan_id',
        'petugas_id',
        'upah_hok_snapshot',
        'pakai_tarif_default',
    ];

    protected function casts(): array
    {
        return [
            'upah_hok_snapshot' => 'integer',
            'pakai_tarif_default' => 'boolean',
        ];
    }

    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(AbsensiKegiatan::class, 'absensi_kegiatan_id');
    }

    public function petugas(): BelongsTo
    {
        return $this->belongsTo(Petugas::class, 'petugas_id');
    }
}
