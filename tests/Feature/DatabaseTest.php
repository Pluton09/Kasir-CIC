<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_test_menggunakan_database_kasir_testing(): void
    {
        $this->assertSame('kasir_testing', DB::connection()->getDatabaseName());
    }

    public function test_zona_waktu_aplikasi_wib(): void
    {
        $this->assertSame('Asia/Jakarta', config('app.timezone'));
    }

    public function test_seeder_membuat_tenant_kategori_dan_menu_asli(): void
    {
        $this->seed();

        $this->assertDatabaseCount('tenants', 5);
        $this->assertDatabaseCount('categories', 18);
        $this->assertDatabaseCount('menus', 359);

        $this->assertDatabaseHas('tenants', ['name' => 'Kedai Mamapin', 'is_active' => true]);
        $this->assertDatabaseHas('tenants', ['name' => 'Berkah Jaya', 'is_active' => true]);
        $this->assertDatabaseHas('tenants', ['name' => 'Tangkringan Salara', 'is_active' => true]);
        $this->assertDatabaseHas('tenants', ['name' => 'Warung Nasi Anugrah', 'is_active' => true]);
        $this->assertDatabaseHas('tenants', [
            'name' => 'Dapur Riung CIC',
            'is_active' => true,
            'is_own_business' => true,
            'sort_order' => 0,
        ]);

        $mamapin = Tenant::where('name', 'Kedai Mamapin')->firstOrFail();
        $berkah = Tenant::where('name', 'Berkah Jaya')->firstOrFail();
        $salara = Tenant::where('name', 'Tangkringan Salara')->firstOrFail();
        $anugrah = Tenant::where('name', 'Warung Nasi Anugrah')->firstOrFail();
        $dapur = Tenant::where('name', 'Dapur Riung CIC')->firstOrFail();

        $this->assertSame(39, $mamapin->menus()->where('menus.is_active', true)->count());
        $this->assertSame(40, $berkah->menus()->where('menus.is_active', true)->count());
        $this->assertSame(67, $salara->menus()->where('menus.is_active', true)->count());
        $this->assertSame(37, $anugrah->menus()->where('menus.is_active', true)->count());
        $this->assertSame(5, $dapur->categories()->count());
        $this->assertSame(176, $dapur->menus()->where('menus.is_active', true)->count());

        $this->assertFalse($mamapin->is_own_business);
        $this->assertFalse($berkah->is_own_business);
        $this->assertFalse($salara->is_own_business);
        $this->assertFalse($anugrah->is_own_business);
        $this->assertTrue($dapur->is_own_business);
    }

    public function test_seeder_mengisi_harga_menu_dari_data_kasir(): void
    {
        $this->seed();

        // Sebagian produk Dapur Riung CIC sudah berharga dari foto; sisanya
        // belum berharga. 183 menu mitra sudah berharga dari foto kasir.
        $this->assertSame(164, Menu::where('is_active', true)->whereNull('price')->count());
        $this->assertSame(195, Menu::whereNotNull('price')->count());

        $this->assertDatabaseHas('menus', ['name' => 'Nasi Ayam Penyet', 'price' => 27000]);
        $this->assertDatabaseHas('menus', ['name' => 'Paket Sukri 3', 'price' => 22000]);
        $this->assertDatabaseHas('menus', ['name' => 'Es Kopi Salara', 'price' => 18000]);
        $this->assertDatabaseHas('menus', ['name' => 'Nasi Kuning Kumplit', 'price' => 17000]);
        $this->assertDatabaseHas('menus', ['name' => 'Ramen BJ', 'price' => 23000]);
        $this->assertDatabaseHas('menus', ['name' => 'Kopi Kapal Api', 'price' => 6000]);
        $this->assertDatabaseHas('menus', ['name' => 'Toping Bakso', 'price' => 5000]);
    }

    public function test_urutan_tenant_mengikuti_sidebar_kasir(): void
    {
        $this->seed();

        $this->assertSame(
            ['Dapur Riung CIC', 'Kedai Mamapin', 'Berkah Jaya', 'Tangkringan Salara', 'Warung Nasi Anugrah'],
            Tenant::query()->orderBy('sort_order')->orderBy('id')->pluck('name')->all(),
        );
    }

    public function test_seeder_menonaktifkan_menu_dan_kategori_lama_berkah_jaya(): void
    {
        $this->seed();

        $berkah = Tenant::where('name', 'Berkah Jaya')->firstOrFail();

        $legacyCategory = Category::factory()->create([
            'tenant_id' => $berkah->id,
            'name' => 'Mie Persis',
            'is_active' => true,
        ]);
        $legacyMenu = Menu::factory()->create([
            'category_id' => $legacyCategory->id,
            'name' => 'Soto Mie',
            'price' => 12000,
            'is_active' => true,
        ]);

        $this->seed();

        $this->assertFalse($legacyMenu->refresh()->is_active);
        $this->assertFalse($legacyCategory->refresh()->is_active);
    }

    public function test_seeder_menonaktifkan_menu_lama_yang_tidak_ada_di_daftar(): void
    {
        $this->seed();

        $mamapin = Tenant::where('name', 'Kedai Mamapin')->firstOrFail();
        $category = $mamapin->categories()->firstOrFail();

        $legacy = Menu::factory()->create([
            'category_id' => $category->id,
            'name' => 'Menu Lama Mamapin',
            'price' => null,
            'is_active' => true,
        ]);

        $this->seed();

        $this->assertFalse($legacy->refresh()->is_active);
        $this->assertDatabaseCount('menus', 360);
    }

    public function test_seeder_menandai_pelacakan_stok_berdasarkan_pemilik_tenant(): void
    {
        $this->seed();

        // Menu Dapur Riung CIC (milik pengelola) dilacak; menu mitra tidak.
        $this->assertSame(176, Menu::where('track_stock', true)->count());
        $this->assertSame(183, Menu::where('track_stock', false)->count());

        $dapur = Tenant::where('name', 'Dapur Riung CIC')->firstOrFail();
        $category = Category::factory()->create(['tenant_id' => $dapur->id, 'name' => 'Makanan']);
        $menu = Menu::factory()->create([
            'category_id' => $category->id,
            'name' => 'Menu Pengelola',
            'price' => 10000,
            'track_stock' => false,
            'stock' => 7,
        ]);

        $this->seed();

        $menu->refresh();

        $this->assertTrue($menu->track_stock);
        $this->assertSame(7, $menu->stock);
    }

    public function test_kedai_mamapin_aktif_dengan_empat_kategori_dan_tiga_puluh_sembilan_menu(): void
    {
        $this->seed();

        $tenant = Tenant::where('name', 'Kedai Mamapin')->firstOrFail();

        $this->assertTrue($tenant->is_active);
        $this->assertSame(4, $tenant->categories()->count());
        $this->assertSame(39, $tenant->menus()->where('menus.is_active', true)->count());
        $this->assertSame(0, $tenant->menus()->whereNull('menus.price')->count());

        $this->assertSame(
            ['Aneka Jajanan', 'Bakaran', 'Gorengan', 'Minuman'],
            $tenant->categories()->orderBy('name')->pluck('name')->all(),
        );

        $this->assertDatabaseHas('menus', ['name' => 'Ketan Bakar Mamapin', 'price' => 15000]);
        $this->assertDatabaseHas('menus', ['name' => 'Lumpia Basah', 'price' => 15000]);
        $this->assertDatabaseHas('menus', ['name' => 'Es Krim Cup', 'price' => 13000]);
    }

    public function test_berkah_jaya_aktif_dengan_tiga_kategori_dan_empat_puluh_menu_berharga(): void
    {
        $this->seed();

        $tenant = Tenant::where('name', 'Berkah Jaya')->firstOrFail();

        $this->assertTrue($tenant->is_active);
        $this->assertSame(3, $tenant->categories()->count());
        $this->assertSame(40, $tenant->menus()->where('menus.is_active', true)->count());
        $this->assertSame(0, $tenant->menus()->whereNull('menus.price')->count());

        $this->assertSame(
            ['Aneka Mie & Ramen', 'Aneka Minuman', 'Toping'],
            $tenant->categories()->orderBy('name')->pluck('name')->all(),
        );

        $this->assertDatabaseHas('menus', ['name' => 'Ramen BJ', 'price' => 23000]);
        $this->assertDatabaseHas('menus', ['name' => 'Indomie Spesial BJ', 'price' => 23000]);
        $this->assertDatabaseHas('menus', ['name' => 'Toping Sosis', 'price' => 5000]);
        $this->assertDatabaseHas('menus', ['name' => 'Chocolatos BJ', 'price' => 6000]);
    }

    public function test_nama_kategori_boleh_sama_di_tenant_berbeda(): void
    {
        $this->seed();

        $makanan = Category::where('name', 'Makanan')->get();

        $this->assertCount(2, $makanan);
        $this->assertNotSame($makanan[0]->tenant_id, $makanan[1]->tenant_id);
    }

    public function test_user_seeder_tidak_berjalan_di_environment_testing(): void
    {
        $this->seed();

        $this->assertDatabaseCount('users', 0);
    }
}
