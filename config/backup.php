<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Binary mysqldump
    |--------------------------------------------------------------------------
    |
    | Di Hostinger, isi MYSQLDUMP_PATH dengan path absolut bila perintah
    | `mysqldump` tidak ditemukan dari cron. Contoh: /usr/bin/mysqldump.
    |
    */

    'mysqldump' => env('MYSQLDUMP_PATH', 'mysqldump'),

    /*
    |--------------------------------------------------------------------------
    | Masa simpan backup
    |--------------------------------------------------------------------------
    |
    | Berkas backup yang lebih lama dari jumlah hari ini akan dihapus otomatis
    | setiap kali perintah db:backup dijalankan.
    |
    */

    'keep_days' => (int) env('BACKUP_KEEP_DAYS', 14),

    /*
    |--------------------------------------------------------------------------
    | Batas waktu proses
    |--------------------------------------------------------------------------
    */

    'timeout' => (int) env('BACKUP_TIMEOUT', 300),

];
