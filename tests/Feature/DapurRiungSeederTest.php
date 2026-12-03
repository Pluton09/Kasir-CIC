<?php

namespace Tests\Feature;

use App\Models\Menu;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DapurRiungSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_membuat_produk_dapur_riung_cic_tanpa_harga(): void
    {
        $this->seed();

        $tenant = Tenant::where('name', 'Dapur Riung CIC')->firstOrFail();

        $this->assertTrue($tenant->is_active);
        $this->assertTrue($tenant->is_own_business);
        $this->assertSame(5, $tenant->categories()->count());
        $this->assertSame(176, $tenant->menus()->where('menus.is_active', true)->count());
        $this->assertSame(164, $tenant->menus()->whereNull('menus.price')->count());
        $this->assertSame(176, $tenant->menus()->where('menus.track_stock', true)->count());

        $this->assertSame(
            ['Kebutuhan Rumah Tangga', 'Makanan & Camilan', 'Minuman', 'Obat & Perawatan', 'Rokok'],
            $tenant->categories()->orderBy('name')->pluck('name')->all(),
        );

        $this->assertDatabaseHas('menus', ['name' => 'Leminerale 600ml', 'price' => null]);
        $this->assertDatabaseHas('menus', ['name' => 'Beng beng', 'price' => null]);
        $this->assertDatabaseHas('menus', ['name' => 'Roko Garpit', 'price' => null]);
        $this->assertDatabaseHas('menus', ['name' => 'Gas Portable', 'price' => null]);

        // Harga tenant dari foto, harga kasir dihitung dengan margin 25% lalu
        // dibulatkan ke atas ke kelipatan Rp 500.
        $this->assertDatabaseHas('menus', [
            'name' => 'Aqua 600ml',
            'tenant_price' => 5000,
            'price' => 6500,
        ]);
        $this->assertDatabaseHas('menus', [
            'name' => 'Roma Sandwich',
            'tenant_price' => 12000,
            'price' => 15000,
        ]);
        $this->assertDatabaseHas('menus', [
            'name' => 'Keripik Pedes DR',
            'tenant_price' => 5000,
            'price' => 6500,
        ]);
    }

    public function test_beng_beng_stok_awal_seratus_berkurang_lima_setelah_dibeli(): void
    {
        $this->seed();

        $user = User::factory()->create();
        $menu = Menu::where('name', 'Beng beng')->firstOrFail();

        $this->assertSame(100, $menu->stock);
        $this->assertNull($menu->price);

        // Seeder belum mengisi harga; isi dulu supaya menu bisa dijual.
        $menu->update(['price' => 3000]);

        $this->actingAs($user)->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 15000,
            'items' => [
                ['menu_id' => $menu->id, 'qty' => 5],
            ],
        ])->assertCreated()
            ->assertJsonPath('total', 15000)
            ->assertJsonPath('items.0.menu_name', 'Beng beng');

        $this->assertSame(95, $menu->refresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'menu_id' => $menu->id,
            'type' => StockMovement::TYPE_SALE,
            'quantity' => -5,
            'balance_after' => 95,
        ]);
    }

    public function test_seeder_diulang_tidak_menimpa_stok_manual(): void
    {
        $this->seed();

        $user = User::factory()->create();
        $menu = Menu::where('name', 'Beng beng')->firstOrFail();

        $this->actingAs($user)->post(route('stocks.opname', $menu), [
            'stock' => 42,
            'note' => 'Hitung ulang manual',
        ])->assertRedirect();

        $this->seed();

        $this->assertSame(42, $menu->refresh()->stock);

        // Satu movement initial dari seed pertama, satu adjustment dari opname.
        $this->assertDatabaseCount('stock_movements', 2);
    }
}
