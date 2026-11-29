<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('project_settings', function (Blueprint $table) {
            $table->unsignedBigInteger('dana_program_hamp')->nullable()->after('default_upah_hok');
            $table->decimal('persen_alokasi_hok', 5, 2)->default(25.00)->after('dana_program_hamp');
            $table->unsignedBigInteger('pagu_dana_hok_manual')->nullable()->after('persen_alokasi_hok');
            $table->string('hok_mode', 30)->default('per_hari')->after('pagu_dana_hok_manual');
        });
    }

    public function down(): void
    {
        Schema::table('project_settings', function (Blueprint $table) {
            $table->dropColumn([
                'dana_program_hamp',
                'persen_alokasi_hok',
                'pagu_dana_hok_manual',
                'hok_mode',
            ]);
        });
    }
};
