<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PenerimaBantuan extends Model
{
    public const STATUS_BELUM = 'belum';
    public const STATUS_PROGRES = 'progres';
    public const STATUS_SELESAI = 'selesai';

    protected $table = 'penerima_bantuan';

    protected $fillable = [
        'no_urut_pdf',
        'id_cpm',
        'nama',
        'desa',
        'kecamatan',
        'lokasi_titik',
        'status',
        'tanggal_selesai',
        'catatan',
    ];

    protected function casts(): array
    {
        return [
            'no_urut_pdf' => 'integer',
            'tanggal_selesai' => 'date',
        ];
    }

    public function absensiKegiatan(): HasMany
    {
        return $this->hasMany(AbsensiKegiatan::class, 'penerima_bantuan_id')
            ->orderByDesc('tanggal')
            ->orderByDesc('id');
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        return $query->where(function (Builder $q) use ($term) {
            $q->where('nama', 'like', "%{$term}%")
                ->orWhere('id_cpm', 'like', "%{$term}%")
                ->orWhere('lokasi_titik', 'like', "%{$term}%")
                ->orWhere('desa', 'like', "%{$term}%")
                ->orWhere('no_urut_pdf', 'like', "%{$term}%");
        });
    }

    public function maskedIdCpm(): string
    {
        $id = trim((string) $this->id_cpm);

        if ($id === '') {
            return '-';
        }

        $len = strlen($id);

        if ($len <= 8) {
            return str_repeat('*', max(0, $len - 3)) . substr($id, -3);
        }

        return substr($id, 0, 6) . str_repeat('*', $len - 10) . substr($id, -4);
    }

    public function fullLokasi(): string
    {
        $parts = array_filter([
            $this->lokasi_titik,
            $this->desa ? 'Desa ' . $this->desa : null,
            $this->kecamatan ? 'Kec. ' . $this->kecamatan : null,
        ]);

        return implode(', ', $parts);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_SELESAI => 'Selesai',
            self::STATUS_PROGRES => 'Progres',
            default => 'Belum',
        };
    }
}
