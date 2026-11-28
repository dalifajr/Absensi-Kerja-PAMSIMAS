<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('foto_kegiatan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('absensi_kegiatan_id')
                ->constrained('absensi_kegiatan')
                ->cascadeOnDelete();
            $table->string('file_path');
            $table->string('original_name')->nullable();
            $table->unsignedInteger('ukuran_kb')->default(0);
            $table->boolean('has_watermark')->default(true);
            $table->timestamps();

            $table->index('absensi_kegiatan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('foto_kegiatan');
    }
};
