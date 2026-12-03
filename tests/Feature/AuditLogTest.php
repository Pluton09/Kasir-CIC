<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_audit_memerlukan_login(): void
    {
        $this->get('/kelola/audit')->assertRedirect(route('login'));
    }

    public function test_perubahan_harga_menu_dicatat(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create(['margin_percent' => 25]);
        $category = Category::factory()->create(['tenant_id' => $tenant->id]);
        $menu = Menu::factory()->create([
            'category_id' => $category->id,
            'name' => 'Kopi Susu',
            'tenant_price' => null,
            'price' => null,
        ]);

        $this->actingAs($user)->patch(route('menus.price', $menu), [
            'tenant_price' => 20000,
        ])->assertRedirect();

        $log = AuditLog::query()->where('action', AuditLog::ACTION_MENU_PRICE)->firstOrFail();

        $this->assertSame($user->id, $log->user_id);
        $this->assertSame($menu->id, $log->subject_id);
        $this->assertSame(20000, $log->changes['tenant_price']['new']);
        $this->assertSame(25000, $log->changes['price']['new']);
        $this->assertSame(25000, $menu->refresh()->price);
    }

    public function test_restock_dan_opname_dicatat(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create();
        $category = Category::factory()->create(['tenant_id' => $tenant->id]);
        $menu = Menu::factory()->create([
            'category_id' => $category->id,
            'name' => 'Teh Botol',
            'track_stock' => true,
            'stock' => 10,
        ]);

        $this->actingAs($user)->post(route('stocks.restock', $menu), [
            'quantity' => 5,
        ])->assertRedirect();

        $restock = AuditLog::query()->where('action', AuditLog::ACTION_STOCK_RESTOCK)->firstOrFail();
        $this->assertSame(10, $restock->changes['stock']['old']);
        $this->assertSame(15, $restock->changes['stock']['new']);

        $this->actingAs($user)->post(route('stocks.opname', $menu), [
            'stock' => 12,
            'note' => 'Hitung ulang',
        ])->assertRedirect();

        $opname = AuditLog::query()->where('action', AuditLog::ACTION_STOCK_OPNAME)->firstOrFail();
        $this->assertSame(15, $opname->changes['stock']['old']);
        $this->assertSame(12, $opname->changes['stock']['new']);
    }

    public function test_perubahan_margin_tenant_dicatat(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create([
            'name' => 'Kedai Mamapin',
            'sort_order' => 1,
            'margin_percent' => 25,
        ]);

        $this->actingAs($user)->patch(route('tenants.update', $tenant), [
            'name' => 'Kedai Mamapin',
            'sort_order' => 1,
            'margin_percent' => 30,
        ])->assertRedirect();

        $log = AuditLog::query()->where('action', AuditLog::ACTION_TENANT_UPDATE)->firstOrFail();

        $this->assertSame(25, $log->changes['margin_percent']['old']);
        $this->assertSame(30, $log->changes['margin_percent']['new']);
    }

    public function test_halaman_audit_menampilkan_dan_memfilter_catatan(): void
    {
        $user = User::factory()->create(['name' => 'Kasir']);

        AuditLog::create([
            'user_id' => $user->id,
            'action' => AuditLog::ACTION_MENU_PRICE,
            'description' => 'Harga "Kopi Susu" diperbarui.',
        ]);
        AuditLog::create([
            'user_id' => $user->id,
            'action' => AuditLog::ACTION_STOCK_RESTOCK,
            'description' => 'Stok "Teh Botol" ditambah 5.',
        ]);

        $this->actingAs($user)->get('/kelola/audit')
            ->assertOk()
            ->assertSee('Log Audit')
            ->assertSee('Harga "Kopi Susu" diperbarui.')
            ->assertSee('Stok "Teh Botol" ditambah 5.');

        $this->actingAs($user)->get('/kelola/audit?aksi='.AuditLog::ACTION_MENU_PRICE)
            ->assertOk()
            ->assertSee('Harga "Kopi Susu" diperbarui.')
            ->assertDontSee('Stok "Teh Botol" ditambah 5.');

        $this->actingAs($user)->get('/kelola/audit?q=Teh+Botol')
            ->assertOk()
            ->assertSee('Stok "Teh Botol" ditambah 5.')
            ->assertDontSee('Harga "Kopi Susu" diperbarui.');
    }
}
