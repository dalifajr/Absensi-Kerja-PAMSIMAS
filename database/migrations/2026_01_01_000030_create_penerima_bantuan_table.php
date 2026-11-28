<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penerima_bantuan', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('no_urut_pdf')->nullable();
            $table->string('id_cpm', 30)->nullable();
            $table->string('nama');
            $table->string('desa')->default('Tanjung Makmur');
            $table->string('kecamatan')->default('Sinar Peninjauan');
            $table->string('lokasi_titik')->nullable();
            $table->string('status', 20)->default('belum'); // belum | progres | selesai
            $table->date('tanggal_selesai')->nullable();
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->index('nama');
            $table->index('status');
            $table->index('id_cpm');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('penerima_bantuan');
    }
};
