<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Throwable;

class ProjectSetting extends Model
{
    protected $fillable = [
        'nama_proyek',
        'desa_default',
        'kecamatan_default',
        'target_sr',
        'target_pipa_meter',
        'tanggal_mulai',
        'target_selesai',
        'default_upah_hok',
        'petugas_pin_encrypted',
        'pin_version',
        'pin_updated_at',
    ];

    protected function casts(): array
    {
        return [
            'target_sr' => 'integer',
            'target_pipa_meter' => 'decimal:2',
            'tanggal_mulai' => 'date',
            'target_selesai' => 'date',
            'default_upah_hok' => 'integer',
            'pin_version' => 'integer',
            'pin_updated_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        $setting = static::query()->orderBy('id')->first();

        if ($setting) {
            return $setting;
        }

        return static::query()->create([
            'nama_proyek' => 'HAMP PAMSIMAS 2026 - Desa Tanjung Makmur',
            'desa_default' => 'Tanjung Makmur',
            'kecamatan_default' => 'Sinar Peninjauan',
            'target_sr' => null,
            'target_pipa_meter' => 1000,
            'tanggal_mulai' => now()->toDateString(),
            'target_selesai' => now()->addMonths(3)->toDateString(),
            'default_upah_hok' => 100000,
            'petugas_pin_encrypted' => Crypt::encryptString('2026'),
            'pin_version' => 1,
            'pin_updated_at' => now(),
        ]);
    }

    public function getPetugasPin(): string
    {
        try {
            return Crypt::decryptString($this->petugas_pin_encrypted);
        } catch (Throwable) {
            return '2026';
        }
    }

    public function verifyPin(string $pin): bool
    {
        return hash_equals($this->getPetugasPin(), trim($pin));
    }

    public function rotatePin(string $newPin): void
    {
        $this->petugas_pin_encrypted = Crypt::encryptString($newPin);
        $this->pin_version = ((int) $this->pin_version) + 1;
        $this->pin_updated_at = now();
        $this->save();
    }

    public function effectiveTargetSr(?int $totalPenerimaCount = null): int
    {
        if ($this->target_sr !== null && $this->target_sr > 0) {
            return (int) $this->target_sr;
        }

        return $totalPenerimaCount ?? PenerimaBantuan::query()->count();
    }
}
