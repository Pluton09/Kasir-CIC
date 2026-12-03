<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_ganti_password_memerlukan_login(): void
    {
        $this->get('/akun/password')->assertRedirect(route('login'));
    }

    public function test_halaman_ganti_password_dapat_dibuka(): void
    {
        $user = User::factory()->create([
            'name' => 'Kasir',
            'email' => 'kasir@kasir.cic',
        ]);

        $this->actingAs($user)->get('/akun/password')
            ->assertOk()
            ->assertSee('Ganti Password')
            ->assertSee('kasir@kasir.cic');
    }

    public function test_password_dapat_diganti(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CIC2026'),
        ]);

        $this->actingAs($user)->put('/akun/password', [
            'current_password' => 'CIC2026',
            'password' => 'RahasiaBaru123',
            'password_confirmation' => 'RahasiaBaru123',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertTrue(Hash::check('RahasiaBaru123', $user->refresh()->password));
    }

    public function test_password_saat_ini_salah_ditolak(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CIC2026'),
        ]);

        $this->actingAs($user)->put('/akun/password', [
            'current_password' => 'salah',
            'password' => 'RahasiaBaru123',
            'password_confirmation' => 'RahasiaBaru123',
        ])->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('CIC2026', $user->refresh()->password));
    }

    public function test_konfirmasi_password_harus_cocok(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CIC2026'),
        ]);

        $this->actingAs($user)->put('/akun/password', [
            'current_password' => 'CIC2026',
            'password' => 'RahasiaBaru123',
            'password_confirmation' => 'Beda123456',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('CIC2026', $user->refresh()->password));
    }

    public function test_password_baru_minimal_delapan_karakter(): void
    {
        $user = User::factory()->create([
            'password' => Hash::make('CIC2026'),
        ]);

        $this->actingAs($user)->put('/akun/password', [
            'current_password' => 'CIC2026',
            'password' => 'pendek',
            'password_confirmation' => 'pendek',
        ])->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('CIC2026', $user->refresh()->password));
    }
}
