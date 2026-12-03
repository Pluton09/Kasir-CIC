<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_riwayat_memerlukan_login(): void
    {
        $this->get('/riwayat')->assertRedirect(route('login'));
    }

    public function test_ringkasan_total_penjualan_per_tenant_hari_ini(): void
    {
        $user = User::factory()->create();
        $warmindo = Tenant::factory()->create(['name' => 'Warmindo']);
        $anugrah = Tenant::factory()->create(['name' => 'Warung Nasi Anugrah']);

        $indomi = $this->createMenu($warmindo, 'Indomi', 11000);
        $ayamPenyet = $this->createMenu($anugrah, 'Ayam Penyet', 27000);

        $this->travelTo(Carbon::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

        try {
            $this->actingAs($user);

            $this->postJson('/api/transactions', [
                'payment_method' => 'Tunai',
                'paid_amount' => 25000,
                'items' => [
                    ['menu_id' => $indomi->id, 'qty' => 2],
                ],
            ])->assertCreated();

            $this->postJson('/api/transactions', [
                'payment_method' => 'QRIS',
                'items' => [
                    ['menu_id' => $ayamPenyet->id, 'qty' => 1],
                ],
            ])->assertCreated();

            $response = $this->get('/riwayat');

            $response->assertOk()
                ->assertSee('Warmindo')
                ->assertSee('Warung Nasi Anugrah')
                ->assertSee('Rp 22.000')
                ->assertSee('Rp 27.000')
                ->assertSee('Rp 49.000');

            $response->assertViewHas('tenantTotals', function ($totals) {
                $byName = $totals->keyBy('tenant_name');

                return (int) $byName['Warmindo']->total === 22000
                    && (int) $byName['Warmindo']->qty === 2
                    && (int) $byName['Warung Nasi Anugrah']->total === 27000
                    && (int) $byName['Warung Nasi Anugrah']->qty === 1;
            });

            $response->assertViewHas('grandTotal', 49000);
        } finally {
            $this->travelBack();
        }
    }

    public function test_ringkasan_menampilkan_modal_tenant_dan_margin(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create(['name' => 'Dapur Riung CIC']);
        $menu = $this->createMenu($tenant, 'Nasi Goreng', 25000);
        $menu->update(['tenant_price' => 20000]);

        $this->travelTo(Carbon::parse('2026-11-25 10:00:00', 'Asia/Jakarta'));

        try {
            $this->actingAs($user)->postJson('/api/transactions', [
                'payment_method' => 'QRIS',
                'items' => [
                    ['menu_id' => $menu->id, 'qty' => 2],
                ],
            ])->assertCreated();

            $response = $this->get('/riwayat');

            $response->assertOk()
                ->assertSee('Modal tenant Rp 40.000')
                ->assertSee('Margin Rp 10.000');

            $response->assertViewHas('tenantTotals', function ($totals) {
                $row = $totals->first();

                return (int) $row->total === 50000
                    && (int) $row->tenant_total === 40000
                    && (int) $row->margin === 10000;
            });

            $response->assertViewHas('grandTenantTotal', 40000);
            $response->assertViewHas('grandMargin', 10000);
        } finally {
            $this->travelBack();
        }
    }

    public function test_transaksi_kemarin_tidak_masuk_ringkasan_hari_ini(): void
    {
        $user = User::factory()->create();
        $tenant = Tenant::factory()->create(['name' => 'Warmindo']);
        $menu = $this->createMenu($tenant, 'Indomi', 11000);

        try {
            $this->travelTo(Carbon::parse('2026-11-24 23:30:00', 'Asia/Jakarta'));

            $this->actingAs($user)->postJson('/api/transactions', [
                'payment_method' => 'Tunai',
                'paid_amount' => 11000,
                'items' => [
                    ['menu_id' => $menu->id, 'qty' => 1],
                ],
            ])->assertCreated();

            $this->travelTo(Carbon::parse('2026-11-25 00:30:00', 'Asia/Jakarta'));

            $this->postJson('/api/transactions', [
                'payment_method' => 'Tunai',
                'paid_amount' => 22000,
                'items' => [
                    ['menu_id' => $menu->id, 'qty' => 2],
                ],
            ])->assertCreated();

            $response = $this->get('/riwayat');

            $response->assertOk()
                ->assertViewHas('transactions', fn ($transactions) => $transactions->count() === 1)
                ->assertViewHas('grandTotal', 22000)
                ->assertViewHas('tenantTotals', function ($totals) {
                    return $totals->count() === 1
                        && (int) $totals->first()->total === 22000
                        && (int) $totals->first()->qty === 2;
                });
        } finally {
            $this->travelBack();
        }
    }

    public function test_riwayat_menampilkan_nama_tenant_per_item(): void
    {
        $user = User::factory()->create();
        $warmindo = Tenant::factory()->create(['name' => 'Warmindo']);
        $salara = Tenant::factory()->create(['name' => 'Angkringan Salara']);

        $indomi = $this->createMenu($warmindo, 'Indomi', 11000);
        $nasgor = $this->createMenu($salara, 'Nasgor Spesial', 27000);

        $this->actingAs($user)->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 50000,
            'items' => [
                ['menu_id' => $indomi->id, 'qty' => 1],
                ['menu_id' => $nasgor->id, 'qty' => 1],
            ],
        ])->assertCreated();

        $this->get('/riwayat')
            ->assertOk()
            ->assertSee('Warmindo')
            ->assertSee('Indomi')
            ->assertSee('Angkringan Salara')
            ->assertSee('Nasgor Spesial')
            ->assertSee('Rp 38.000');
    }

    public function test_ringkasan_tenant_diberi_label_dan_dapur_riung_cic_lebih_dulu(): void
    {
        $user = User::factory()->create();
        $dapur = Tenant::factory()->create([
            'name' => 'Dapur Riung CIC',
            'sort_order' => 0,
            'is_own_business' => true,
        ]);
        $mitra = Tenant::factory()->create([
            'name' => 'Warmindo',
            'sort_order' => 1,
            'is_own_business' => false,
        ]);

        $kopi = $this->createMenu($dapur, 'Kopi Kenangan', 10000);
        $indomi = $this->createMenu($mitra, 'Indomi', 50000);

        $this->actingAs($user);

        $this->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 10000,
            'items' => [
                ['menu_id' => $kopi->id, 'qty' => 1],
            ],
        ])->assertCreated();

        $this->postJson('/api/transactions', [
            'payment_method' => 'Tunai',
            'paid_amount' => 50000,
            'items' => [
                ['menu_id' => $indomi->id, 'qty' => 1],
            ],
        ])->assertCreated();

        $response = $this->get('/riwayat');

        $response->assertOk()
            ->assertSee('milik pengelola')
            ->assertSee('mitra')
            ->assertViewHas('tenantTotals', function ($totals) {
                return $totals->first()->tenant_name === 'Dapur Riung CIC'
                    && $totals->first()->is_own_business === true
                    && $totals->last()->tenant_name === 'Warmindo'
                    && $totals->last()->is_own_business === false;
            });
    }

    private function createMenu(Tenant $tenant, string $name, int $price): Menu
    {
        $category = Category::factory()->create([
            'tenant_id' => $tenant->id,
        ]);

        return Menu::factory()->create([
            'category_id' => $category->id,
            'name' => $name,
            'price' => $price,
        ]);
    }
}
