<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('absensi_kegiatan', function (Blueprint $table) {
            $table->string('tahap_pekerjaan', 100)->nullable()->after('jenis_pekerjaan');
            $table->index(['penerima_bantuan_id', 'tahap_pekerjaan'], 'idx_absensi_penerima_tahap');
        });
    }

    public function down(): void
    {
        Schema::table('absensi_kegiatan', function (Blueprint $table) {
            $table->dropIndex('idx_absensi_penerima_tahap');
            $table->dropColumn('tahap_pekerjaan');
        });
    }
};
