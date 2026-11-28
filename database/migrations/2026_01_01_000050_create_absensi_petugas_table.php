<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absensi_petugas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('absensi_kegiatan_id')
                ->constrained('absensi_kegiatan')
                ->cascadeOnDelete();
            $table->foreignId('petugas_id')
                ->constrained('petugas')
                ->cascadeOnDelete();
            $table->unsignedBigInteger('upah_hok_snapshot')->default(0);
            $table->boolean('pakai_tarif_default')->default(true);
            $table->timestamps();

            $table->unique(['absensi_kegiatan_id', 'petugas_id']);
            $table->index('petugas_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absensi_petugas');
    }
};
