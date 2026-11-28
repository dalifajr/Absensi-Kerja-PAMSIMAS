<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('project_settings', function (Blueprint $table) {
            $table->id();
            $table->string('nama_proyek')->default('HAMP PAMSIMAS 2026 - Desa Tanjung Makmur');
            $table->string('desa_default')->default('Tanjung Makmur');
            $table->string('kecamatan_default')->default('Sinar Peninjauan');
            $table->unsignedInteger('target_sr')->nullable();
            $table->decimal('target_pipa_meter', 10, 2)->nullable();
            $table->date('tanggal_mulai')->nullable();
            $table->date('target_selesai')->nullable();
            $table->unsignedBigInteger('default_upah_hok')->default(100000);
            $table->text('petugas_pin_encrypted');
            $table->unsignedInteger('pin_version')->default(1);
            $table->timestamp('pin_updated_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_settings');
    }
};
