<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AbsensiKegiatan extends Model
{
    public const JENIS_SR = 'sr';
    public const JENIS_PIPA = 'pipa';

    public const SESI_BERJALAN = 'berjalan';
    public const SESI_SELESAI = 'selesai_hari_ini';

    /** @var array<int, string> */
    public const TAHAP_PIPA = [
        'Foto sebelum di gali',
        'Setelah galian dan pemasangan pipa',
        'Penimbunan pipa',
    ];

    /** @var array<int, string> */
    public const TAHAP_SR = [
        'Titik nol',
        'Pemasangan klem seadel',
        'Penggalian pipa SR',
        'Pemasangan rangkaian SR',
        'Pengecoran',
        'Serah Terima',
    ];

    protected $table = 'absensi_kegiatan';

    protected $fillable = [
        'idempotency_key',
        'tanggal',
        'jenis_pekerjaan',
        'tahap_pekerjaan',
        'tahapan_pekerjaan',
        'penerima_bantuan_id',
        'lokasi_titik',
        'latitude',
        'longitude',
        'panjang_pipa_meter',
        'detail_kegiatan',
        'status_sr_hasil',
        'status_sesi',
        'selesai_at',
        'recorded_by',
    ];

    /**
     * @return array<int, string>
     */
    public static function tahapOptions(string $jenis): array
    {
        return $jenis === self::JENIS_SR ? self::TAHAP_SR : self::TAHAP_PIPA;
    }

    protected function casts(): array
    {
        return [
            'tanggal' => 'date',
            'tahapan_pekerjaan' => 'array',
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'panjang_pipa_meter' => 'decimal:2',
            'selesai_at' => 'datetime',
        ];
    }

    /**
     * Daftar seluruh tahap unik yang tercatat pada kegiatan ini (multi-foto maupun tahap utama).
     *
     * @return array<int, string>
     */
    public function allTahap(): array
    {
        $valid = self::tahapOptions($this->jenis_pekerjaan);
        $raw = [];

        if (is_array($this->tahapan_pekerjaan)) {
            $raw = array_merge($raw, $this->tahapan_pekerjaan);
        }
        if (is_string($this->tahap_pekerjaan) && $this->tahap_pekerjaan !== '') {
            $raw[] = $this->tahap_pekerjaan;
        }
        if ($this->relationLoaded('fotoKegiatan')) {
            foreach ($this->fotoKegiatan as $foto) {
                if (is_string($foto->tahap_pekerjaan) && $foto->tahap_pekerjaan !== '') {
                    $raw[] = $foto->tahap_pekerjaan;
                }
            }
        }

        $unique = array_values(array_unique(array_filter($raw, fn ($v) => is_string($v) && in_array($v, $valid, true))));

        return array_values(array_filter($valid, fn ($s) => in_array($s, $unique, true)));
    }

    /**
     * Sinkronkan kolom tahap_pekerjaan, tahapan_pekerjaan, dan status_sr_hasil dari seluruh foto yang tersisa.
     * Dipakai saat Resume (tambah foto), Edit Log Admin, maupun Hapus Foto.
     */
    public function syncTahapanFromPhotos(): void
    {
        $valid = self::tahapOptions($this->jenis_pekerjaan);
        $photoStages = $this->fotoKegiatan()
            ->pluck('tahap_pekerjaan')
            ->filter(fn ($v) => is_string($v) && in_array($v, $valid, true))
            ->unique()
            ->values()
            ->all();

        $ordered = array_values(array_filter($valid, fn (string $s) => in_array($s, $photoStages, true)));

        $this->update([
            'tahap_pekerjaan' => $ordered[0] ?? null,
            'tahapan_pekerjaan' => $ordered,
            'status_sr_hasil' => $this->isSr()
                ? (in_array('Serah Terima', $ordered, true) ? PenerimaBantuan::STATUS_SELESAI : PenerimaBantuan::STATUS_PROGRES)
                : null,
        ]);
    }

    public function penerimaBantuan(): BelongsTo
    {
        return $this->belongsTo(PenerimaBantuan::class, 'penerima_bantuan_id');
    }

    public function petugas(): BelongsToMany
    {
        return $this->belongsToMany(Petugas::class, 'absensi_petugas')
            ->withPivot(['upah_hok_snapshot', 'pakai_tarif_default'])
            ->withTimestamps();
    }

    public function absensiPetugas(): HasMany
    {
        return $this->hasMany(AbsensiPetugas::class, 'absensi_kegiatan_id');
    }

    public function fotoKegiatan(): HasMany
    {
        return $this->hasMany(FotoKegiatan::class, 'absensi_kegiatan_id')->orderBy('id');
    }

    public function isSr(): bool
    {
        return $this->jenis_pekerjaan === self::JENIS_SR;
    }

    public function isPipa(): bool
    {
        return $this->jenis_pekerjaan === self::JENIS_PIPA;
    }

    public function isBerjalan(): bool
    {
        return ($this->status_sesi ?? self::SESI_SELESAI) === self::SESI_BERJALAN;
    }

    public function isSelesaiHariIni(): bool
    {
        return ! $this->isBerjalan();
    }

    public function isToday(): bool
    {
        return $this->tanggal && $this->tanggal->toDateString() === now()->toDateString();
    }

    public function sesiLabel(): string
    {
        return $this->isBerjalan() ? 'Sedang Berjalan' : 'Selesai Hari Ini';
    }

    public function jenisLabel(): string
    {
        return $this->isSr() ? 'Pemasangan SR' : 'Pemasangan Jalur Pipa';
    }
}
