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

    /**
     * Daftar tahap SR unik yang sudah tercatat pada penerima manfaat ini.
     * Banyak foto atau input berulang pada tahap sama tetap dihitung 1 tahap unik.
     *
     * @return array<int, string>
     */
    public function completedSrTahap(): array
    {
        $validStages = AbsensiKegiatan::TAHAP_SR;

        if ($this->relationLoaded('absensiKegiatan')) {
            $recorded = $this->absensiKegiatan
                ->pluck('tahap_pekerjaan')
                ->filter(fn ($t) => is_string($t) && in_array($t, $validStages, true))
                ->unique()
                ->values()
                ->all();
        } else {
            $recorded = $this->absensiKegiatan()
                ->whereNotNull('tahap_pekerjaan')
                ->whereIn('tahap_pekerjaan', $validStages)
                ->distinct()
                ->pluck('tahap_pekerjaan')
                ->all();
        }

        // Urutkan sesuai urutan baku TAHAP_SR
        return array_values(array_filter(
            $validStages,
            fn (string $stage) => in_array($stage, $recorded, true)
        ));
    }

    /**
     * Ringkasan persentase progress 6 tahap SR untuk penerima manfaat ini.
     *
     * @return array{completed: array<int, string>, completed_count: int, total: int, percent: int}
     */
    public function srProgress(): array
    {
        $total = count(AbsensiKegiatan::TAHAP_SR);
        $completed = $this->completedSrTahap();
        $count = count($completed);

        return [
            'completed' => $completed,
            'completed_count' => $count,
            'total' => $total,
            'percent' => $total > 0 ? (int) round(($count / $total) * 100) : 0,
        ];
    }
}
