<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('absensi_kegiatan', function (Blueprint $table) {
            $table->string('status_sesi', 30)->default('selesai_hari_ini')->after('status_sr_hasil');
            $table->timestamp('selesai_at')->nullable()->after('status_sesi');
            $table->string('recorded_by', 100)->nullable()->after('selesai_at');

            $table->index(['tanggal', 'status_sesi']);
        });
    }

    public function down(): void
    {
        Schema::table('absensi_kegiatan', function (Blueprint $table) {
            $table->dropIndex(['tanggal', 'status_sesi']);
            $table->dropColumn(['status_sesi', 'selesai_at', 'recorded_by']);
        });
    }
};
