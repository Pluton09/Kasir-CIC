<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Akun kasir untuk server produksi (misalnya Hostinger).
 *
 * Seeder ini sengaja tidak dipanggil otomatis oleh DatabaseSeeder agar akun
 * produksi hanya dibuat saat diminta. Jalankan sekali setelah migrasi:
 *
 *     php artisan db:seed --class=ProductionUserSeeder --force
 *
 * Aman diulang: akun dicari lewat email baru atau email lama
 * (kasir@kasir.test), lalu diperbarui tanpa membuat duplikat.
 */
class ProductionUserSeeder extends Seeder
{
    public function run(): void
    {
        $email = 'kasir@kasir.cic';
        $password = 'CIC2026';

        // Dukung database lama yang masih memakai akun contoh kasir@kasir.test.
        $user = User::query()
            ->whereIn('email', [$email, 'kasir@kasir.test'])
            ->orderByRaw('CASE WHEN email = ? THEN 0 ELSE 1 END', [$email])
            ->first();

        if ($user !== null) {
            $user->update([
                'email' => $email,
                'name' => 'Kasir',
                'password' => Hash::make($password),
            ]);

            return;
        }

        User::create([
            'name' => 'Kasir',
            'email' => $email,
            'password' => Hash::make($password),
        ]);
    }
}
