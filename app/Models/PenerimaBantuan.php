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
     * Daftar tahap SR unik yang sudah tercatat pada penerima manfaat ini
     * (gabungan dari tahapan kegiatan & label tahap per-foto).
     * Banyak foto atau input berulang pada tahap sama tetap dihitung 1 tahap unik.
     *
     * @return array<int, string>
     */
    public function completedSrTahap(): array
    {
        $validStages = AbsensiKegiatan::TAHAP_SR;
        $recorded = [];

        $activities = $this->relationLoaded('absensiKegiatan')
            ? $this->absensiKegiatan
            : $this->absensiKegiatan()->with('fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan')->get();

        foreach ($activities as $k) {
            $normMain = AbsensiKegiatan::normalizeStageName($k->tahap_pekerjaan, AbsensiKegiatan::JENIS_SR);
            if ($normMain !== null && in_array($normMain, $validStages, true)) {
                $recorded[] = $normMain;
            }
            if (is_array($k->tahapan_pekerjaan)) {
                foreach ($k->tahapan_pekerjaan as $t) {
                    $normT = AbsensiKegiatan::normalizeStageName(is_string($t) ? $t : null, AbsensiKegiatan::JENIS_SR);
                    if ($normT !== null && in_array($normT, $validStages, true)) {
                        $recorded[] = $normT;
                    }
                }
            }
            if ($k->relationLoaded('fotoKegiatan')) {
                foreach ($k->fotoKegiatan as $foto) {
                    $normF = AbsensiKegiatan::normalizeStageName($foto->tahap_pekerjaan, AbsensiKegiatan::JENIS_SR);
                    if ($normF !== null && in_array($normF, $validStages, true)) {
                        $recorded[] = $normF;
                    }
                }
            }
        }

        $recorded = array_unique($recorded);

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

    /**
     * Sinkronkan status penerima manfaat secara otomatis dari riwayat tahapan:
     * - Belum ada kegiatan => 'belum'
     * - Sudah mencapai tahap 'Serah Terima' => 'selesai'
     * - Sudah ada kegiatan tapi belum 'Serah Terima' => 'progres'
     */
    public function syncStatusFromHistory(): void
    {
        $activities = $this->absensiKegiatan()
            ->with('fotoKegiatan:id,absensi_kegiatan_id,tahap_pekerjaan')
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->get();

        if ($activities->isEmpty()) {
            $this->update([
                'status' => self::STATUS_BELUM,
                'tanggal_selesai' => null,
            ]);
            return;
        }

        $serahTerimaDate = null;
        foreach ($activities as $k) {
            $stages = $k->allTahap();
            if (in_array('Serah Terima', $stages, true)) {
                $serahTerimaDate = $k->tanggal->toDateString();
                break;
            }
        }

        if ($serahTerimaDate !== null) {
            $this->update([
                'status' => self::STATUS_SELESAI,
                'tanggal_selesai' => $serahTerimaDate,
            ]);
        } else {
            $this->update([
                'status' => self::STATUS_PROGRES,
                'tanggal_selesai' => null,
            ]);
        }
    }
}
