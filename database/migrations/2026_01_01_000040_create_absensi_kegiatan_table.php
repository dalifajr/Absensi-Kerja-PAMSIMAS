<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('absensi_kegiatan', function (Blueprint $table) {
            $table->id();
            $table->string('idempotency_key', 64)->unique();
            $table->date('tanggal');
            $table->string('jenis_pekerjaan', 20); // sr | pipa
            $table->foreignId('penerima_bantuan_id')
                ->nullable()
                ->constrained('penerima_bantuan')
                ->nullOnDelete();
            $table->string('lokasi_titik')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->decimal('panjang_pipa_meter', 10, 2)->nullable();
            $table->text('detail_kegiatan');
            $table->string('status_sr_hasil', 20)->nullable(); // progres | selesai
            $table->timestamps();

            $table->index(['tanggal', 'jenis_pekerjaan']);
            $table->index('penerima_bantuan_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('absensi_kegiatan');
    }
};
