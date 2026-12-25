<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Tutup otomatis seluruh sesi pekerjaan yang masih 'Sedang Berjalan' setiap akhir hari pukul 23:59 WIB
Schedule::command('hamp:close-expired-sessions --include-today')
    ->dailyAt('23:59')
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();

// Sapuan pengaman tiap jam untuk sesi hari sebelumnya (antisipasi bila VPS sempat reboot tepat pukul 23:59)
Schedule::command('hamp:close-expired-sessions')
    ->hourly()
    ->timezone('Asia/Jakarta')
    ->withoutOverlapping();
