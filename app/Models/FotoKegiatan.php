<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class FotoKegiatan extends Model
{
    protected $table = 'foto_kegiatan';

    protected $fillable = [
        'absensi_kegiatan_id',
        'tahap_pekerjaan',
        'file_path',
        'original_name',
        'ukuran_kb',
        'has_watermark',
    ];

    protected function casts(): array
    {
        return [
            'ukuran_kb' => 'integer',
            'has_watermark' => 'boolean',
        ];
    }

    public function kegiatan(): BelongsTo
    {
        return $this->belongsTo(AbsensiKegiatan::class, 'absensi_kegiatan_id');
    }

    public function url(): string
    {
        return route('media.show', ['path' => $this->file_path]);
    }
}
