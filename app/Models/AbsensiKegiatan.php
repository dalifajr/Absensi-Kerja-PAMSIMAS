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
        'penerima_bantuan_id',
        'lokasi_titik',
        'latitude',
        'longitude',
        'panjang_pipa_meter',
        'detail_kegiatan',
        'status_sr_hasil',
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
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'panjang_pipa_meter' => 'decimal:2',
        ];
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

    public function jenisLabel(): string
    {
        return $this->isSr() ? 'Pemasangan SR' : 'Pemasangan Jalur Pipa';
    }
}
