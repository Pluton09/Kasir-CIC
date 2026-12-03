<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class UserSeeder extends Seeder
{
    /**
     * Akun kasir contoh untuk development lokal.
     *
     * Di server produksi, jalankan ProductionUserSeeder secara eksplisit:
     *
     *     php artisan db:seed --class=ProductionUserSeeder --force
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        $this->call(ProductionUserSeeder::class);
    }
}
