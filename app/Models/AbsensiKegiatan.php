<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Cache;

class AbsensiKegiatan extends Model
{
    public const JENIS_SR = 'sr';
    public const JENIS_PIPA = 'pipa';

    public const SESI_BERJALAN = 'berjalan';
    public const SESI_SELESAI = 'selesai_hari_ini';

    public const TAHAP_SR_GALIAN_PASANG = 'Penggalian dan pemasangan SR';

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
        self::TAHAP_SR_GALIAN_PASANG,
        'Pengecoran',
        'Serah Terima',
    ];

    /**
     * Pemetaan nama tahap SR lama (sebelum simplifikasi 6 -> 5 tahap) ke nama tahap gabungan terbaru.
     *
     * @var array<string, string>
     */
    public const LEGACY_TAHAP_SR_MAP = [
        'Penggalian pipa SR' => self::TAHAP_SR_GALIAN_PASANG,
        'Pemasangan rangkaian SR' => self::TAHAP_SR_GALIAN_PASANG,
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

    /**
     * Daftar tahap prasyarat SR yang wajib lengkap sebelum tahap Serah Terima terbuka.
     *
     * @return array<int, string>
     */
    public static function srPrereqStages(): array
    {
        return array_values(array_filter(
            self::TAHAP_SR,
            fn (string $stage) => $stage !== 'Serah Terima'
        ));
    }

    /**
     * Normalisasi nama tahap (otomatis petakan nama tahap SR lama ke tahap gabungan terbaru).
     */
    public static function normalizeStageName(?string $stage, string $jenis = self::JENIS_SR): ?string
    {
        if (! is_string($stage)) {
            return null;
        }
        $clean = trim($stage);
        if ($clean === '') {
            return null;
        }
        if ($jenis === self::JENIS_SR && isset(self::LEGACY_TAHAP_SR_MAP[$clean])) {
            return self::LEGACY_TAHAP_SR_MAP[$clean];
        }

        return $clean;
    }

    /**
     * Tutup otomatis sesi pekerjaan berstatus 'berjalan' yang telah melewati batas akhir hari (23:59).
     *
     * @param  bool  $includeToday  True saat dipanggil tepat pukul 23:59 (menutup seluruh sesi hari ini juga).
     * @param  bool  $onlyCreatedBeforeToday  True untuk fallback lazy agar sesi backdate yang baru dibuat hari ini tetap bisa dilanjutkan sementara.
     */
    public static function autoCloseExpiredSessions(bool $includeToday = false, bool $onlyCreatedBeforeToday = false): int
    {
        $now = now();
        $today = $now->toDateString();
        $startOfToday = $now->copy()->startOfDay();

        $query = self::query()
            ->where('status_sesi', self::SESI_BERJALAN);

        if ($includeToday) {
            $query->whereDate('tanggal', '<=', $today);
        } else {
            $query->whereDate('tanggal', '<', $today);
            if ($onlyCreatedBeforeToday) {
                $query->where('updated_at', '<', $startOfToday);
            }
        }

        $sessions = $query->get(['id', 'tanggal', 'status_sesi', 'selesai_at']);
        if ($sessions->isEmpty()) {
            return 0;
        }

        $closed = 0;
        foreach ($sessions as $sesi) {
            $sesiDate = $sesi->tanggal ? $sesi->tanggal->toDateString() : $today;
            $closedAt = $sesiDate === $today
                ? $now->copy()
                : Carbon::parse($sesiDate)->setTime(23, 59, 0);

            $sesi->update([
                'status_sesi' => self::SESI_SELESAI,
                'selesai_at' => $sesi->selesai_at ?? $closedAt,
            ]);
            $closed++;
        }

        return $closed;
    }

    /**
     * Fallback ringan (di-throttle via cache 5 menit) agar sesi yang lupa ditutup kemarin otomatis tertutup saat hari berganti.
     */
    public static function autoCloseExpiredSessionsThrottled(): int
    {
        $cacheKey = 'hamp:auto_close_stale:' . now()->toDateString();
        if (Cache::has($cacheKey)) {
            return 0;
        }

        $closed = self::autoCloseExpiredSessions(false, true);
        Cache::put($cacheKey, true, 300);

        return $closed;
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
            foreach ($this->tahapan_pekerjaan as $st) {
                $norm = self::normalizeStageName(is_string($st) ? $st : null, $this->jenis_pekerjaan);
                if ($norm !== null) {
                    $raw[] = $norm;
                }
            }
        }
        if (is_string($this->tahap_pekerjaan) && $this->tahap_pekerjaan !== '') {
            $norm = self::normalizeStageName($this->tahap_pekerjaan, $this->jenis_pekerjaan);
            if ($norm !== null) {
                $raw[] = $norm;
            }
        }
        if ($this->relationLoaded('fotoKegiatan')) {
            foreach ($this->fotoKegiatan as $foto) {
                $norm = self::normalizeStageName($foto->tahap_pekerjaan, $this->jenis_pekerjaan);
                if ($norm !== null) {
                    $raw[] = $norm;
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
            ->map(fn ($v) => self::normalizeStageName(is_string($v) ? $v : null, $this->jenis_pekerjaan))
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
