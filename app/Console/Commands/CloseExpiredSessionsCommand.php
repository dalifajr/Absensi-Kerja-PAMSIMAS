<?php

namespace App\Console\Commands;

use App\Models\AbsensiKegiatan;
use Illuminate\Console\Command;

class CloseExpiredSessionsCommand extends Command
{
    protected $signature = 'hamp:close-expired-sessions
        {--include-today : Tutup juga sesi hari ini (dipakai pada penutupan otomatis akhir hari pukul 23:59)}';

    protected $description = 'Tutup otomatis sesi pekerjaan berstatus Sedang Berjalan yang melewati batas akhir hari (23:59 WIB).';

    public function handle(): int
    {
        $includeToday = (bool) $this->option('include-today');
        $closed = AbsensiKegiatan::autoCloseExpiredSessions($includeToday, false);

        $scopeText = $includeToday ? 'hari ini dan sebelumnya' : 'hari sebelumnya';
        $this->info("Penutupan otomatis sesi ({$scopeText}) selesai: {$closed} sesi ditandai Selesai Hari Ini.");

        return self::SUCCESS;
    }
}
