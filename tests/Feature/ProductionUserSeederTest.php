<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\ProductionUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ProductionUserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_membuat_akun_kasir_produksi(): void
    {
        $this->seed(ProductionUserSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', [
            'email' => 'kasir@kasir.cic',
            'name' => 'Kasir',
        ]);

        $user = User::where('email', 'kasir@kasir.cic')->firstOrFail();

        $this->assertTrue(Hash::check('CIC2026', $user->password));
    }

    public function test_seeder_diulang_tidak_menggandakan_akun(): void
    {
        $this->seed(ProductionUserSeeder::class);
        $this->seed(ProductionUserSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseMissing('users', ['email' => 'kasir@kasir.test']);
    }

    public function test_akun_lama_diganti_tanpa_duplikat(): void
    {
        User::factory()->create([
            'name' => 'Kasir',
            'email' => 'kasir@kasir.test',
        ]);

        $this->seed(ProductionUserSeeder::class);

        $this->assertDatabaseCount('users', 1);
        $this->assertDatabaseHas('users', ['email' => 'kasir@kasir.cic']);
        $this->assertDatabaseMissing('users', ['email' => 'kasir@kasir.test']);
    }
}
