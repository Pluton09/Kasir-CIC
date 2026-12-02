<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KedaiMamapinSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_membuat_kedai_mamapin_aktif_dengan_menu_berharga(): void
    {
        $this->seed();

        $tenant = Tenant::where('name', 'Kedai Mamapin')->firstOrFail();

        $this->assertTrue($tenant->is_active);
        $this->assertSame(4, $tenant->categories()->count());
        $this->assertSame(39, $tenant->menus()->where('menus.is_active', true)->count());
        $this->assertSame(39, $tenant->menus()->whereNotNull('menus.price')->count());

        $this->assertDatabaseHas('menus', ['name' => 'Corndog', 'price' => 13000]);
        $this->assertDatabaseHas('menus', ['name' => 'Mochi Bites', 'price' => 12000]);
        $this->assertDatabaseHas('menus', ['name' => 'Thai Tea', 'price' => 15000]);
    }

    public function test_kedai_mamapin_tampil_di_api_menu_beserta_harga(): void
    {
        $this->seed();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/menus')->assertOk();

        $tenant = collect($response->json('tenants'))
            ->firstWhere('name', 'Kedai Mamapin');

        $this->assertNotNull($tenant);
        $this->assertCount(4, $tenant['categories']);

        $menus = collect($tenant['categories'])->flatMap(fn ($category) => $category['menus']);

        $this->assertCount(39, $menus);
        $this->assertTrue($menus->every(fn ($menu) => is_int($menu['price'])));
    }

    public function test_berkah_jaya_tampil_di_api_menu_beserta_harga(): void
    {
        $this->seed();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->getJson('/api/menus')->assertOk();

        $tenant = collect($response->json('tenants'))
            ->firstWhere('name', 'Berkah Jaya');

        $this->assertNotNull($tenant);
        $this->assertCount(3, $tenant['categories']);

        $menus = collect($tenant['categories'])->flatMap(fn ($category) => $category['menus']);

        $this->assertCount(40, $menus);
        $this->assertTrue($menus->every(fn ($menu) => is_int($menu['price'])));
    }

    public function test_menu_kedai_mamapin_dari_seeder_bisa_dijual(): void
    {
        $this->seed();

        $user = User::factory()->create();
        $menu = Menu::where('name', 'Corndog')->firstOrFail();

        $this->actingAs($user)->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 20000,
            'items' => [
                ['menu_id' => $menu->id, 'qty' => 1],
            ],
        ])->assertCreated()
            ->assertJsonPath('total', 13000)
            ->assertJsonPath('items.0.tenant_name', 'Kedai Mamapin')
            ->assertJsonPath('items.0.price', 13000);
    }

    public function test_menu_berkah_jaya_dari_seeder_bisa_dijual(): void
    {
        $this->seed();

        $user = User::factory()->create();
        $menu = Menu::where('name', 'Ramen BJ')->firstOrFail();

        $this->actingAs($user)->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 25000,
            'items' => [
                ['menu_id' => $menu->id, 'qty' => 1],
            ],
        ])->assertCreated()
            ->assertJsonPath('total', 23000)
            ->assertJsonPath('items.0.tenant_name', 'Berkah Jaya')
            ->assertJsonPath('items.0.price', 23000);
    }

    public function test_seeder_diulang_tidak_menggandakan_tenant_kategori_atau_menu(): void
    {
        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('tenants', 5);
        $this->assertDatabaseCount('categories', 18);
        $this->assertDatabaseCount('menus', 359);
        $this->assertSame(1, Tenant::where('name', 'Kedai Mamapin')->count());
        $this->assertSame(39, Menu::whereHas('category.tenant', fn ($query) => $query->where('name', 'Kedai Mamapin'))->count());
    }

    public function test_seeder_tidak_menimpa_harga_yang_sudah_diisi_manual(): void
    {
        $this->seed();

        $menu = Menu::where('name', 'Corndog')->firstOrFail();
        $menu->update(['price' => 5000]);

        $this->seed();

        $this->assertSame(5000, $menu->refresh()->price);
    }

    public function test_seeder_mengganti_alias_tenant_4_tanpa_membuat_duplikat(): void
    {
        Tenant::factory()->create([
            'name' => 'Tenant 4',
            'sort_order' => 4,
            'is_active' => false,
        ]);

        $this->seed();

        $this->assertDatabaseMissing('tenants', ['name' => 'Tenant 4']);
        $this->assertSame(1, Tenant::where('name', 'Kedai Mamapin')->count());

        $tenant = Tenant::where('name', 'Kedai Mamapin')->firstOrFail();

        $this->assertTrue($tenant->is_active);
        $this->assertSame(1, $tenant->sort_order);
    }

    public function test_seeder_mengganti_nama_tenant_lama_sesuai_data_kasir(): void
    {
        Tenant::factory()->create(['name' => 'Warmindo', 'sort_order' => 1, 'is_active' => true]);
        Tenant::factory()->create(['name' => 'Angkringan Salara', 'sort_order' => 3, 'is_active' => true]);

        $this->seed();

        $this->assertDatabaseMissing('tenants', ['name' => 'Warmindo']);
        $this->assertDatabaseMissing('tenants', ['name' => 'Angkringan Salara']);
        $this->assertDatabaseHas('tenants', ['name' => 'Berkah Jaya', 'is_active' => true, 'sort_order' => 2]);
        $this->assertDatabaseHas('tenants', ['name' => 'Tangkringan Salara', 'is_active' => true, 'sort_order' => 3]);
    }

    public function test_seeder_mengganti_nama_kedai_oriental_menjadi_berkah_jaya(): void
    {
        Tenant::factory()->create(['name' => 'Kedai Oriental', 'sort_order' => 2, 'is_active' => true]);

        $this->seed();

        $this->assertDatabaseMissing('tenants', ['name' => 'Kedai Oriental']);
        $this->assertDatabaseHas('tenants', ['name' => 'Berkah Jaya', 'is_active' => true, 'sort_order' => 2]);
    }

    public function test_ganti_nama_tenant_tidak_mengubah_snapshot_transaksi_lama(): void
    {
        $this->seed();

        $user = User::factory()->create();
        $tenant = Tenant::where('name', 'Kedai Mamapin')->firstOrFail();
        $menu = Menu::where('name', 'Corndog')->firstOrFail();

        $this->actingAs($user)->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 13000,
            'items' => [
                ['menu_id' => $menu->id, 'qty' => 1],
            ],
        ])->assertCreated();

        $this->actingAs($user)->patch(route('tenants.update', $tenant), [
            'name' => 'Kedai Mamapin Baru',
            'sort_order' => $tenant->sort_order,
        ])->assertRedirect();

        $item = Transaction::firstOrFail()->items()->firstOrFail();

        $this->assertSame($tenant->id, $item->tenant_id);
        $this->assertSame('Kedai Mamapin', $item->tenant_name);
    }
}
