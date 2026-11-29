<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('absensi_kegiatan', function (Blueprint $table) {
            $table->json('tahapan_pekerjaan')->nullable()->after('tahap_pekerjaan');
        });

        Schema::table('foto_kegiatan', function (Blueprint $table) {
            $table->string('tahap_pekerjaan', 100)->nullable()->after('absensi_kegiatan_id');
            $table->index(['absensi_kegiatan_id', 'tahap_pekerjaan'], 'idx_foto_absensi_tahap');
        });
    }

    public function down(): void
    {
        Schema::table('foto_kegiatan', function (Blueprint $table) {
            $table->dropIndex('idx_foto_absensi_tahap');
            $table->dropColumn('tahap_pekerjaan');
        });

        Schema::table('absensi_kegiatan', function (Blueprint $table) {
            $table->dropColumn('tahapan_pekerjaan');
        });
    }
};
