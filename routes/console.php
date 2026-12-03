<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Backup database setiap malam. Di Hostinger, daftarkan cron:
// * * * * * cd /path/ke/kasir && php artisan schedule:run >> /dev/null 2>&1
Schedule::command('db:backup')->dailyAt('23:30')->withoutOverlapping();
