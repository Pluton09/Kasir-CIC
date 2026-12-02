<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\StockMovement;
use App\Models\Tenant;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StockTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
    }

    public function test_stok_berkurang_saat_terjual_dan_movement_terhubung_ke_transaksi(): void
    {
        $menu = $this->createMenu(stock: 50);

        $response = $this->actingAs($this->user)->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 50000,
            'items' => [
                ['menu_id' => $menu->id, 'qty' => 5],
            ],
        ]);

        $response->assertCreated()->assertJsonPath('total', 50000);

        $transaction = Transaction::firstOrFail();
        $movement = StockMovement::firstOrFail();

        $this->assertSame(45, $menu->refresh()->stock);
        $this->assertSame(StockMovement::TYPE_SALE, $movement->type);
        $this->assertSame(-5, $movement->quantity);
        $this->assertSame(45, $movement->balance_after);
        $this->assertSame($transaction->id, $movement->transaction_id);
        $this->assertSame($this->user->id, $movement->user_id);
        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_stok_kurang_ditolak_tanpa_efek_samping(): void
    {
        $menu = $this->createMenu(stock: 3);

        $response = $this->actingAs($this->user)->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 50000,
            'items' => [
                ['menu_id' => $menu->id, 'qty' => 5],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors('items')
            ->assertJsonPath('errors.items.0', 'Stok Kopi Kenangan tidak cukup (sisa 3)');

        $this->assertSame(3, $menu->refresh()->stock);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('transaction_items', 0);
        $this->assertDatabaseCount('sequences', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_menu_yang_tidak_dilacak_tidak_berubah(): void
    {
        $menu = $this->createMenu(stock: 7, trackStock: false);

        $this->actingAs($this->user)->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 50000,
            'items' => [
                ['menu_id' => $menu->id, 'qty' => 5],
            ],
        ])->assertCreated();

        $this->assertSame(7, $menu->refresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_item_duplikat_digabung_sebelum_stok_dicek(): void
    {
        $menu = $this->createMenu(stock: 5);

        $this->actingAs($this->user)->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 50000,
            'items' => [
                ['menu_id' => $menu->id, 'qty' => 2],
                ['menu_id' => $menu->id, 'qty' => 3],
            ],
        ])->assertCreated()
            ->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.qty', 5);

        $this->assertSame(0, $menu->refresh()->stock);
        $this->assertDatabaseHas('stock_movements', [
            'menu_id' => $menu->id,
            'type' => StockMovement::TYPE_SALE,
            'quantity' => -5,
            'balance_after' => 0,
        ]);
    }

    public function test_total_item_duplikat_yang_melebihi_stok_ditolak(): void
    {
        $menu = $this->createMenu(stock: 4);

        $response = $this->actingAs($this->user)->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 50000,
            'items' => [
                ['menu_id' => $menu->id, 'qty' => 2],
                ['menu_id' => $menu->id, 'qty' => 3],
            ],
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('errors.items.0', 'Stok Kopi Kenangan tidak cukup (sisa 4)');

        $this->assertSame(4, $menu->refresh()->stock);
        $this->assertDatabaseCount('transactions', 0);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_stok_masuk_dan_opname_benar(): void
    {
        $menu = $this->createMenu(stock: 10);

        $this->actingAs($this->user)
            ->post(route('stocks.restock', $menu), [
                'quantity' => 5,
                'note' => 'Belanja pagi',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(15, $menu->refresh()->stock);

        $restock = StockMovement::where('type', StockMovement::TYPE_RESTOCK)->firstOrFail();

        $this->assertSame(5, $restock->quantity);
        $this->assertSame(15, $restock->balance_after);
        $this->assertSame('Belanja pagi', $restock->note);

        $this->actingAs($this->user)
            ->post(route('stocks.opname', $menu), [
                'stock' => 8,
                'note' => 'Hitung ulang',
            ])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame(8, $menu->refresh()->stock);

        $adjustment = StockMovement::where('type', StockMovement::TYPE_ADJUSTMENT)->firstOrFail();

        $this->assertSame(-7, $adjustment->quantity);
        $this->assertSame(8, $adjustment->balance_after);
        $this->assertSame('Hitung ulang', $adjustment->note);
    }

    public function test_balance_after_selalu_sama_dengan_stok_menu(): void
    {
        $menu = $this->createMenu(stock: 0);

        $this->assertLatestBalanceMatchesStock($menu);

        $this->actingAs($this->user)->post(route('stocks.restock', $menu), [
            'quantity' => 10,
        ])->assertRedirect();

        $this->assertLatestBalanceMatchesStock($menu);

        $this->actingAs($this->user)->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 30000,
            'items' => [
                ['menu_id' => $menu->id, 'qty' => 3],
            ],
        ])->assertCreated();

        $this->assertLatestBalanceMatchesStock($menu);

        $this->actingAs($this->user)->post(route('stocks.opname', $menu), [
            'stock' => 5,
            'note' => 'Opname',
        ])->assertRedirect();

        $this->assertLatestBalanceMatchesStock($menu);

        $this->actingAs($this->user)->post(route('stocks.toggle', $menu))->assertRedirect();
        $this->assertFalse($menu->refresh()->track_stock);

        $this->actingAs($this->user)->post(route('stocks.toggle', $menu))->assertRedirect();
        $this->assertTrue($menu->refresh()->track_stock);

        $this->assertLatestBalanceMatchesStock($menu);
        $this->assertSame(5, $menu->stock);
    }

    public function test_stok_tidak_bisa_negatif(): void
    {
        $menu = $this->createMenu(stock: 2);

        $this->actingAs($this->user)->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 30000,
            'items' => [
                ['menu_id' => $menu->id, 'qty' => 3],
            ],
        ])->assertStatus(422);

        $this->assertSame(2, $menu->refresh()->stock);

        foreach ([0, -1, 'abc', '1.5'] as $value) {
            $this->actingAs($this->user)
                ->post(route('stocks.restock', $menu), ['quantity' => $value])
                ->assertSessionHasErrors('quantity');
        }

        foreach ([-1, 'abc', '1.5'] as $value) {
            $this->actingAs($this->user)
                ->post(route('stocks.opname', $menu), [
                    'stock' => $value,
                    'note' => 'Coba',
                ])
                ->assertSessionHasErrors('stock');
        }

        $this->assertSame(2, $menu->refresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_laporan_harian_cocok_dengan_movements(): void
    {
        $menu = $this->createMenu(stock: 0);

        try {
            $this->travelTo(Carbon::parse('2026-11-28 10:00:00', 'Asia/Jakarta'));

            $this->actingAs($this->user)->post(route('stocks.restock', $menu), [
                'quantity' => 10,
            ])->assertRedirect();

            $this->travelTo(Carbon::parse('2026-11-29 09:00:00', 'Asia/Jakarta'));

            $this->actingAs($this->user)->postJson('/api/transactions', [
                'payment_method' => 'Tunai',
                'paid_amount' => 30000,
                'items' => [
                    ['menu_id' => $menu->id, 'qty' => 3],
                ],
            ])->assertCreated();

            $this->actingAs($this->user)->post(route('stocks.restock', $menu), [
                'quantity' => 5,
            ])->assertRedirect();

            $this->actingAs($this->user)->post(route('stocks.opname', $menu), [
                'stock' => 9,
                'note' => 'Hitung ulang',
            ])->assertRedirect();

            $this->assertSame(9, $menu->refresh()->stock);

            $response = $this->actingAs($this->user)
                ->get('/kelola/stok?tanggal=2026-11-29')
                ->assertOk();

            $response->assertViewHas('dailyReport', function ($rows) use ($menu) {
                $row = $rows->first(fn ($item) => $item['menu']->id === $menu->id);

                return $row !== null
                    && $row['opening'] === 10
                    && $row['in'] === 5
                    && $row['sold'] === 3
                    && $row['adjustment'] === -3
                    && $row['closing'] === 9
                    && $row['current'] === 9;
            });

            $response->assertViewHas('weeklyReport', function ($week) {
                return $week['in'] === 15
                    && $week['sold'] === 3
                    && $week['adjustment'] === -3;
            });
        } finally {
            $this->travelBack();
        }
    }

    public function test_toggle_pelacakan_membuat_movement_initial(): void
    {
        $menu = $this->createMenu(stock: 7, trackStock: false);

        $this->actingAs($this->user)
            ->post(route('stocks.toggle', $menu))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertTrue($menu->refresh()->track_stock);

        $initial = StockMovement::firstOrFail();

        $this->assertSame(StockMovement::TYPE_INITIAL, $initial->type);
        $this->assertSame(7, $initial->quantity);
        $this->assertSame(7, $initial->balance_after);

        $this->actingAs($this->user)->post(route('stocks.toggle', $menu))->assertRedirect();
        $this->assertFalse($menu->refresh()->track_stock);

        $this->actingAs($this->user)->post(route('stocks.toggle', $menu))->assertRedirect();
        $this->assertTrue($menu->refresh()->track_stock);

        $this->assertDatabaseCount('stock_movements', 1);
    }

    public function test_restock_dan_opname_menolak_menu_tidak_dilacak(): void
    {
        $menu = $this->createMenu(stock: 4, trackStock: false);

        $this->actingAs($this->user)
            ->post(route('stocks.restock', $menu), ['quantity' => 2])
            ->assertSessionHasErrors('stock');

        $this->actingAs($this->user)
            ->post(route('stocks.opname', $menu), [
                'stock' => 2,
                'note' => 'Coba',
            ])
            ->assertSessionHasErrors('stock');

        $this->assertSame(4, $menu->refresh()->stock);
        $this->assertDatabaseCount('stock_movements', 0);
    }

    public function test_opname_wajib_catatan(): void
    {
        $menu = $this->createMenu(stock: 10);

        $this->actingAs($this->user)
            ->post(route('stocks.opname', $menu), ['stock' => 8])
            ->assertSessionHasErrors('note');

        $this->assertSame(10, $menu->refresh()->stock);
    }

    public function test_halaman_stok_memerlukan_login(): void
    {
        $this->get('/kelola/stok')->assertRedirect(route('login'));
    }

    public function test_halaman_stok_menampilkan_menu_dilacak_dan_filter(): void
    {
        $tenant = $this->createTenant();
        $tracked = $this->createMenu(stock: 0, tenant: $tenant, name: 'Menu Habis');
        $untracked = $this->createMenu(stock: 3, trackStock: false, tenant: $tenant, name: 'Menu Mitra');

        $this->actingAs($this->user)
            ->get('/kelola/stok')
            ->assertOk()
            ->assertSee('Menu Habis')
            ->assertSee('Habis')
            ->assertSee('Stok masuk')
            ->assertSee('Opname')
            ->assertDontSee('Menu Mitra');

        $this->actingAs($this->user)
            ->get('/kelola/stok?semua=1')
            ->assertOk()
            ->assertSee('Menu Mitra')
            ->assertSee('Aktifkan pelacakan');

        $this->actingAs($this->user)
            ->get('/kelola/stok?habis=1')
            ->assertOk()
            ->assertSee('Menu Habis')
            ->assertDontSee('Menu Mitra');

        $this->actingAs($this->user)
            ->get('/kelola/stok?menipis=1')
            ->assertOk()
            ->assertSee('Menu Habis')
            ->assertDontSee('Menu Mitra');

        $this->assertNotNull($tracked);
        $this->assertNotNull($untracked);
    }

    public function test_filter_menipis_memakai_batas_lima(): void
    {
        $tenant = $this->createTenant();
        $this->createMenu(stock: 0, tenant: $tenant, name: 'Stok Nol');
        $this->createMenu(stock: 5, tenant: $tenant, name: 'Stok Lima');
        $this->createMenu(stock: 6, tenant: $tenant, name: 'Stok Enam');

        $this->actingAs($this->user)
            ->get('/kelola/stok?menipis=1')
            ->assertOk()
            ->assertSee('Stok Nol')
            ->assertSee('Stok Lima')
            ->assertDontSee('Stok Enam');
    }

    private function assertLatestBalanceMatchesStock(Menu $menu): void
    {
        $menu->refresh();
        $latest = $menu->stockMovements()->latest('id')->first();

        if ($latest !== null) {
            $this->assertSame($menu->stock, $latest->balance_after);
        }
    }

    private function createTenant(string $name = 'Dapur Riung CIC', bool $ownBusiness = true): Tenant
    {
        return Tenant::factory()->create([
            'name' => $name,
            'sort_order' => 0,
            'is_active' => true,
            'is_own_business' => $ownBusiness,
        ]);
    }

    private function createMenu(
        int $stock = 50,
        bool $trackStock = true,
        ?Tenant $tenant = null,
        string $name = 'Kopi Kenangan',
        int $price = 10000,
    ): Menu {
        $tenant ??= $this->createTenant();

        $category = Category::firstOrCreate([
            'tenant_id' => $tenant->id,
            'name' => 'Minuman',
        ]);

        return Menu::factory()->create([
            'category_id' => $category->id,
            'name' => $name,
            'price' => $price,
            'track_stock' => $trackStock,
            'stock' => $stock,
        ]);
    }
}
