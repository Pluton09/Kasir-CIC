<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Menu;
use App\Models\StockMovement;
use App\Models\Tenant;
use Illuminate\Database\Seeder;

/**
 * Data awal tenant, kategori, dan menu kantin.
 *
 * Daftar menu dan harga mitra diambil dari data kasir (foto menu per tenant)
 * pada 1 Desember 2026. Produk Dapur Riung CIC diambil dari laporan stok
 * harian "list pujasera1.xlsx" (Sheet 1). Harga tenant untuk sebagian produk
 * Dapur Riung CIC diambil dari foto harga; harga kasirnya dihitung dari
 * margin tenant (default 25%). Menu yang belum ada di foto tetap tanpa harga
 * dan tampil di bawah menu berharga. Harga hanya diisi kalau masih kosong,
 * jadi harga yang sudah diubah manual lewat halaman Kelola Menu tidak
 * ditimpa. Menu lama yang tidak ada di daftar dinonaktifkan (tidak dihapus)
 * agar riwayat transaksi tetap utuh.
 *
 * Seeder ini tidak dijalankan otomatis oleh aplikasi. Jalankan hanya lewat
 * perintah eksplisit, misalnya:
 *
 *     php artisan db:seed --class=KantinSeeder
 */
class KantinSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->tenants() as $tenantData) {
            $tenant = $this->resolveTenant($tenantData);
            $activeMenuIds = [];

            foreach ($tenantData['categories'] as $categoryName => $menus) {
                $category = Category::updateOrCreate(
                    ['tenant_id' => $tenant->id, 'name' => $categoryName],
                    ['is_active' => true],
                );

                foreach ($menus as $name => $price) {
                    $menu = Menu::firstOrNew([
                        'category_id' => $category->id,
                        'name' => $name,
                    ]);

                    $menu->is_active = true;

                    // Isi harga hanya kalau belum ada. Harga yang sudah diisi
                    // manual lewat /kelola/menu tidak boleh ditimpa seeder.
                    if ($menu->price === null) {
                        $menu->price = $price;
                    }

                    $menu->save();

                    $activeMenuIds[] = $menu->id;
                }
            }

            // Harga tenant dari foto hanya dipakai untuk menu yang belum
            // punya harga sama sekali. Harga kasir dihitung dari margin.
            if (! empty($tenantData['tenant_prices'])) {
                $this->applyTenantPrices($tenant, $tenantData['tenant_prices']);
            }

            // Stok awal hanya diisi untuk menu yang belum punya pergerakan
            // stok. Stok yang sudah diubah manual tidak ditimpa.
            if (! empty($tenantData['initial_stock'])) {
                $this->applyInitialStock($tenant, $tenantData['initial_stock']);
            }

            // Menu lama yang tidak ada di daftar ini dinonaktifkan, bukan
            // dihapus, supaya riwayat transaksi tetap utuh.
            if ($tenantData['categories'] !== []) {
                Menu::query()
                    ->whereHas('category', fn ($query) => $query->where('tenant_id', $tenant->id))
                    ->whereNotIn('id', $activeMenuIds)
                    ->update(['is_active' => false]);

                // Kategori yang tidak punya menu aktif lagi dinonaktifkan agar
                // tidak muncul sebagai tab kosong di layar kasir.
                Category::query()
                    ->where('tenant_id', $tenant->id)
                    ->whereDoesntHave('menus', fn ($query) => $query->where('is_active', true))
                    ->update(['is_active' => false]);
            }
        }

        // Pelacakan stok mengikuti pemilik tenant, bukan daftar menu di atas.
        // Dengan begitu menu baru yang ditambahkan dari sumber lain tetap
        // mendapat pengaturan yang benar saat seeder dijalankan ulang.
        // Stok yang sudah diisi manual tidak disentuh.
        Menu::query()
            ->whereHas('category.tenant', fn ($query) => $query->where('is_own_business', true))
            ->update(['track_stock' => true]);

        Menu::query()
            ->whereHas('category.tenant', fn ($query) => $query->where('is_own_business', false))
            ->update(['track_stock' => false]);
    }

    /**
     * Isi harga tenant dari foto, lalu hitung harga jual kasir dari margin
     * tenant. Hanya menu yang belum punya harga tenant dan harga kasir yang
     * disentuh, sehingga perubahan manual tidak ditimpa saat seeder diulang.
     *
     * @param  array<string, int>  $prices
     */
    private function applyTenantPrices(Tenant $tenant, array $prices): void
    {
        $margin = (int) ($tenant->margin_percent ?? 25);

        foreach ($prices as $menuName => $tenantPrice) {
            $menu = Menu::query()
                ->whereHas('category', fn ($query) => $query->where('tenant_id', $tenant->id))
                ->where('name', $menuName)
                ->first();

            if ($menu === null || $menu->tenant_price !== null || $menu->price !== null) {
                continue;
            }

            $menu->update([
                'tenant_price' => $tenantPrice,
                'price' => Menu::priceFromTenantPrice($tenantPrice, $margin),
            ]);
        }
    }

    /**
     * Isi stok awal untuk menu tertentu. Hanya dijalankan kalau menu belum
     * punya pergerakan stok dan stoknya masih nol, sehingga stok yang sudah
     * diubah manual lewat halaman Kelola Stok tidak ditimpa saat seeder
     * diulang.
     *
     * @param  array<string, int>  $stocks
     */
    private function applyInitialStock(Tenant $tenant, array $stocks): void
    {
        foreach ($stocks as $menuName => $quantity) {
            $menu = Menu::query()
                ->whereHas('category', fn ($query) => $query->where('tenant_id', $tenant->id))
                ->where('name', $menuName)
                ->first();

            if ($menu === null) {
                continue;
            }

            if ($menu->stock !== 0 || $menu->stockMovements()->exists()) {
                continue;
            }

            $menu->update(['stock' => $quantity]);

            StockMovement::create([
                'menu_id' => $menu->id,
                'type' => StockMovement::TYPE_INITIAL,
                'quantity' => $quantity,
                'balance_after' => $quantity,
                'note' => 'Stok awal data Dapur Riung CIC',
            ]);
        }
    }

    /**
     * Cari tenant lewat nama barunya, lalu lewat alias lama (mis. "Tenant 4",
     * "Warmindo", atau "Kedai Oriental"), supaya seeder aman diulang dan tidak
     * membuat tenant dobel ketika nama sudah diubah.
     *
     * @param  array<string, mixed>  $tenantData
     */
    private function resolveTenant(array $tenantData): Tenant
    {
        $tenant = Tenant::query()
            ->where('name', $tenantData['name'])
            ->first();

        if ($tenant === null && ! empty($tenantData['aliases'])) {
            $tenant = Tenant::query()
                ->whereIn('name', $tenantData['aliases'])
                ->orderBy('id')
                ->first();
        }

        if ($tenant !== null) {
            $tenant->update([
                'name' => $tenantData['name'],
                'sort_order' => $tenantData['sort_order'],
                'is_active' => $tenantData['is_active'],
                'is_own_business' => $tenantData['is_own_business'],
            ]);

            return $tenant;
        }

        return Tenant::create([
            'name' => $tenantData['name'],
            'sort_order' => $tenantData['sort_order'],
            'is_active' => $tenantData['is_active'],
            'is_own_business' => $tenantData['is_own_business'],
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function tenants(): array
    {
        return [
            [
                // Tenant milik pengelola. Daftar produk diambil dari laporan
                // stok harian "list pujasera1.xlsx" (Sheet 1). Harga tenant di
                // bawah ini diambil dari foto harga yang cocok dengan produk;
                // sisanya sengaja NULL dan diisi lewat halaman Kelola Menu.
                'name' => 'Dapur Riung CIC',
                'sort_order' => 0,
                'is_active' => true,
                'is_own_business' => true,
                'tenant_prices' => [
                    'Keripik Pedes DR' => 5000,
                    'anak mas' => 2000,
                    'Adem Sari Botol' => 10000,
                    'Adem Sari Kaleng' => 8000,
                    'Antangin' => 5000,
                    'Aqua 600ml' => 5000,
                    'Aqua 1500ml' => 10000,
                    'pocky' => 7000,
                    'roma' => 11000,
                    'Malkist' => 11000,
                    'Roma Sandwich' => 12000,
                    'Sari gandum' => 12000,
                ],
                'initial_stock' => [
                    'Beng beng' => 100,
                ],
                'categories' => [
                    'Minuman' => [
                        'Leminerale 600ml' => null,
                        'Leminerale 1500ml' => null,
                        'Galon Le Mineral 15L' => null,
                        'Le Mineral 3L' => null,
                        'Aqua 600ml' => null,
                        'Aqua 1500ml' => null,
                        'Teh Pucuk' => null,
                        'Pocari Besar' => null,
                        'Pocari Kecil' => null,
                        'Mogu mogu' => null,
                        'Kopi Kenangan' => null,
                        'Pulpy Orange' => null,
                        'Nipis Madu' => null,
                        'Floridina' => null,
                        'Greentea' => null,
                        'Fisian Flag' => null,
                        'Golda' => null,
                        'Good Day Botol' => null,
                        'Hydro Coco' => null,
                        'Mizone' => null,
                        'Adem Sari Botol' => null,
                        'Larutan 500ml' => null,
                        'Larutan Kecil' => null,
                        'cimory' => null,
                        'C1000' => null,
                        'You botol' => null,
                        'Yakult' => null,
                        'Jelly Vit' => null,
                        'Teh Kotak' => null,
                        'Teh Botol' => null,
                        'Susu Ultra Full Cream' => null,
                        'Susu Ultra Stw' => null,
                        'Susu Ultra Cokelat' => null,
                        'Cincau Panda' => null,
                        'Adem Sari Kaleng' => null,
                        'Teh Gelas' => null,
                        'Nescafe' => null,
                        'Fruittea' => null,
                        'Nutriboost' => null,
                        'Teh botol 350ml' => null,
                        'Coca Cola' => null,
                        'Fanta' => null,
                        'Twisko' => null,
                        'Susu Beruang' => null,
                        'Cimory sq' => null,
                    ],
                    'Makanan & Camilan' => [
                        'kurma' => null,
                        'Chitato Besar' => null,
                        'Happy tos besar' => null,
                        'Japota Besar' => null,
                        'Serena Monde' => null,
                        'Maxsicorn' => null,
                        'Chiki Twist' => null,
                        'Chiki Ball' => null,
                        'Fren Fries Besar' => null,
                        'Fren fries kecil' => null,
                        'Jet zet Besar' => null,
                        'Soes walen' => null,
                        'roma' => null,
                        'wafello' => null,
                        'anak mas' => null,
                        'Mikako' => null,
                        'snac besar' => null,
                        'kacang garuda besar' => null,
                        'Inaco' => null,
                        'Roti Aoka' => null,
                        'Snap' => null,
                        'Nabati' => null,
                        'Slaiolay' => null,
                        'Chokolatos' => null,
                        'Superstar' => null,
                        'Choki choki' => null,
                        'Sosis sonice' => null,
                        'Jagoan Neon' => null,
                        'Alpenlible' => null,
                        'Nisin Kelapa' => null,
                        'Chocopie' => null,
                        'Qtela' => null,
                        'Kusuka' => null,
                        'Nyam-nyam' => null,
                        'Nexstar saset' => null,
                        'Twist Jumbo' => null,
                        'Monde Egg' => null,
                        'Snack MMPIN' => null,
                        'Genji' => null,
                        'Good Time' => null,
                        'Beng beng' => null,
                        'smax' => null,
                        'cheetos' => null,
                        'gulali' => null,
                        'Pillows' => null,
                        'Skippy' => null,
                        'Kuaci Rebo Saset' => null,
                        'Kokokrunch saset' => null,
                        'Roti Warung' => null,
                        'Mie gemes' => null,
                        'Momogi' => null,
                        'Sari gandum' => null,
                        'crunchy garuda saset' => null,
                        'Taro 32gr' => null,
                        'snack 300gr' => null,
                        'Kerupuk kecil' => null,
                        'kerupuk black 1pak' => null,
                        'pocky' => null,
                        'tic-tic bawang 70gr' => null,
                        'Miatos 140gr' => null,
                        'cikruh' => null,
                        'Pilus' => null,
                        'Sukro' => null,
                        'Mastor' => null,
                        'R. Juara' => null,
                        'Chuba' => null,
                        'Jetz Tortrila' => null,
                        'Pop Mie All' => null,
                        'Indomie All' => null,
                        'Mie Sedap Selection' => null,
                        'Popmie All' => null,
                        'Mie sukses double' => null,
                        'Kanzler' => null,
                        'Topokki' => null,
                        'mochi' => null,
                        'Keripik Pedes DR' => null,
                        'Keju Cake' => null,
                        'Kerupuk Cikruh' => null,
                        'Bori-Bori' => null,
                        'Bonita' => null,
                        'Lolipop' => null,
                        'Tango' => null,
                        'Tabs' => null,
                        'Go Potato' => null,
                        'Roma Sandwich' => null,
                        'Malkist' => null,
                        'gula putih' => null,
                        'Ciki Ball Jumbo' => null,
                    ],
                    'Rokok' => [
                        'Roko Garpit' => null,
                        'Roko Magnum' => null,
                        'Roko Sampurna Mild' => null,
                        'Roko Jarcok' => null,
                        'Roko Signatur' => null,
                        'Roko camel' => null,
                        'Roko Surya 16' => null,
                        'Roko Garpit Kretek' => null,
                        'Roko Garam Merah' => null,
                        'Rokok djarum super' => null,
                        'Rokok Janaka' => null,
                        'Rokok class mild' => null,
                        'Rokok LA Bold' => null,
                        'Rokok Malboro Red' => null,
                        'Rokok Malboro' => null,
                        'Rokok Samsoe Refill' => null,
                    ],
                    'Kebutuhan Rumah Tangga' => [
                        'Tissue Basah' => null,
                        'Tisu Paseo' => null,
                        'Sendal Jepit' => null,
                        'Jas Hujan seat' => null,
                        'Jas Huan Ponco' => null,
                        'Pepsodent' => null,
                        'Lifebouy' => null,
                        'Sunlight' => null,
                        'autan saset' => null,
                        'shampo saset' => null,
                        'Soklin' => null,
                        'softex kecil' => null,
                        'softex besar' => null,
                        'Korek' => null,
                        'Super Glue' => null,
                        'Gas Portable' => null,
                        'Minyak goreng' => null,
                    ],
                    'Obat & Perawatan' => [
                        'colagen' => null,
                        'salonpas' => null,
                        'hansaplast' => null,
                        'Promag' => null,
                        'Ultraflu' => null,
                        'bodrex' => null,
                        'Panadol' => null,
                        'Antangin' => null,
                        'Decolsin' => null,
                        'Plossa' => null,
                    ],
                ],
            ],
            [
                'name' => 'Kedai Mamapin',
                'aliases' => ['Tenant 4'],
                'sort_order' => 1,
                'is_active' => true,
                'is_own_business' => false,
                'categories' => [
                    'Bakaran' => [
                        'Jagung Bakar' => 16000,
                        'Ketan Bakar Mamapin' => 15000,
                    ],
                    'Gorengan' => [
                        'Bakwan/tahu isi/tempe/pisgor (1 pcs)' => 3000,
                        'Chitkua/crabstick/twister/baso kecil' => 4000,
                        'Cireng Belut Mamapin' => 13000,
                        'Cireng Kuah Mamapin' => 18000,
                        'Corndog' => 13000,
                        'Gorengan Spcs' => 13000,
                        'Lumpia Basah' => 15000,
                    ],
                    'Aneka Jajanan' => [
                        'Baso Ikan Mamapin' => 13000,
                        'Cake roll' => 8000,
                        'Dumpling chick/dumpling cheese/or...' => 5000,
                        'Jajuke' => 13000,
                        'Kacang Mamapin' => 3000,
                        'Karedok' => 18000,
                        'Karedok Basreng' => 15000,
                        'Lontong Kari Mamapin' => 20000,
                        'Mamapin Snack' => 5000,
                        'Mochi Bites' => 12000,
                        'Paket Sukri 1' => 13000,
                        'Paket Sukri 2' => 18000,
                        'Paket Sukri 3' => 22000,
                        'Pangsi Jontor' => 15000,
                        'Salmon/bali/ekor udang/scalop/fishroll' => 4000,
                        'Sosis/Baso jumbo Mamapin' => 13000,
                        'Tahu isi/pcs' => 2500,
                        'Tempe goreng/pcs' => 2500,
                    ],
                    'Minuman' => [
                        'Es Jomblo' => 15000,
                        'Es Krim' => 6000,
                        'Es Krim Cup' => 13000,
                        'Es Kulkul Mamapin' => 6000,
                        'Es Teh Manis Original' => 7000,
                        'Es Teh Manis Varian Rasa' => 10000,
                        'Es Teller Biasa' => 13000,
                        'Es Teller Es Krim' => 16000,
                        'Green Thai Tea' => 15000,
                        'Kopi Panas' => 5000,
                        'Thai Tea' => 15000,
                        'Wedang Ronde Mamapin' => 18000,
                    ],
                ],
            ],
            [
                // Dulu bernama "Warmindo" (dan sempat "Kedai Oriental").
                // Daftar menu dan harga diambil dari foto kasir Berkah Jaya.
                'name' => 'Berkah Jaya',
                'aliases' => ['Warmindo', 'Kedai Oriental'],
                'sort_order' => 2,
                'is_active' => true,
                'is_own_business' => false,
                'categories' => [
                    'Aneka Mie & Ramen' => [
                        'Ramen BJ' => 23000,
                        'Mie Gacoan/Tektek BJ' => 18000,
                        'Mie Jebew BJ' => 18000,
                        'Indomie Komplit' => 16000,
                        'Indomie Kuah Double Masak' => 17000,
                        'Indomie Rebus Masak' => 11000,
                        'Indomie Spesial BJ' => 23000,
                        'Indomie Goreng Double Masak' => 17000,
                        'Indomie Goreng Masak' => 11000,
                        'Popmie Goreng Masak' => 11000,
                        'Popmie Kuah Masak' => 11000,
                        'Popmie Mini Masak' => 7000,
                    ],
                    'Toping' => [
                        'Telor Ayam Kampung BJ' => 8000,
                        'Toping Bakso' => 5000,
                        'Toping Keju' => 5000,
                        'Toping Kornet' => 5000,
                        'Toping Sosis' => 5000,
                        'Toping Telor' => 5000,
                    ],
                    'Aneka Minuman' => [
                        'STMJ' => 6000,
                        'Susu Jahe' => 5000,
                        'Teh Manis' => 7000,
                        'Teh Tarik' => 7000,
                        'Teh Tawar' => 7000,
                        'Kopi Kapal Api' => 6000,
                        'Kopi Liong' => 6000,
                        'Kopi Mocacinno' => 5000,
                        'Kopi SUSU' => 5000,
                        'Lemon Tea' => 5000,
                        'Luwak White Coffe' => 5000,
                        'Milo panas' => 6000,
                        'Jeruk Peras Panas BJ' => 12000,
                        'Bajigur BJ' => 6000,
                        'Kopi Good day Cappuccino BJ' => 6000,
                        'Kopi Hitam' => 5000,
                        'Kopi Ali BJ' => 7000,
                        'Bandrek BJ' => 6000,
                        'Beng-beng Drink BJ' => 6000,
                        'Chocolatos BJ' => 6000,
                        'Dancow' => 8000,
                        'Energen Vanilla/Coklat' => 5000,
                    ],
                ],
            ],
            [
                // Dulu bernama "Angkringan Salara".
                'name' => 'Tangkringan Salara',
                'aliases' => ['Angkringan Salara'],
                'sort_order' => 3,
                'is_active' => true,
                'is_own_business' => false,
                'categories' => [
                    'Makanan' => [
                        'Ayam aja Salara' => 15000,
                        'Ayam katsu aja Salara' => 17000,
                        'Ayam Katsu + Kentang Goreng' => 28000,
                        'Bakso Mercon Salara' => 17000,
                        'Mie-Dog (Mie Endog)' => 17000,
                        'Mie Goreng Double Salara' => 16000,
                        'Mie Goreng Salara' => 10000,
                        'Mie Nyemek' => 18000,
                        'Mie Tulang' => 20000,
                        'Nasi + Ayam Garang Asam' => 27000,
                        'Nasi + Ayam goreng salara' => 28000,
                        'Nasi + Gurame Salara' => 37000,
                        'Nasi + Ikan Goreng Salara' => 30000,
                        'Nasi Ayam Katsu' => 28000,
                        'Nasi Goreng Ayam Geprek Salara' => 30000,
                        'Nasi Goreng Katsu' => 30000,
                        'Nasi Goreng Katsu Komplit' => 35000,
                        'Nasi Goreng Spesial' => 27000,
                        'Nasi Polos Salara' => 7000,
                        'Nasi Telur Balado' => 18000,
                        'Nasi Telur Dadar Kari' => 18000,
                        'Nasi Telur Sambal Geprek' => 18000,
                        'Omelette Salara' => 20000,
                        'Paket hemat salara' => 10000,
                        'Paket Nasi Gebuk Salara' => 30000,
                        'Paket Rebusan Salara isi 4' => 15000,
                        'Rebusan Kentang Salara' => 3000,
                        'Rebusan Salara Komplit' => 20000,
                        'Rebusan Telur Salara' => 4000,
                        'Seblak Prasmanan Biasa' => 15000,
                        'Seblak Prasmanan Luar Biasa' => 23000,
                        'Seblak Prasmanan Spesial' => 20000,
                        'Seblak sedang salara' => 15000,
                        'Timbel Komplit Salara' => 35000,
                        'Tumisan Salara' => 15000,
                    ],
                    'Camilan' => [
                        'Keripik' => 7000,
                        'Kentang Goreng Sosis/Nugget' => 18000,
                        'Paket Gorengan Salara' => 15000,
                        'Paket Kue Basah Salara' => 15000,
                        'Snack Salara (kecil)' => 5000,
                        'Tahu Cabe Garam' => 17000,
                        'Tahu Gejrot' => 17000,
                        'Telor Goreng Salara' => 6000,
                    ],
                    'Minuman' => [
                        'Aneka Nutrisari' => 8000,
                        'Americano Salara' => 18000,
                        'Bubur Kacang' => 15000,
                        'Cappucino Cincau' => 10000,
                        'Dancow Dingin' => 10000,
                        'Es Jeruk Salara' => 10000,
                        'Es Kopi Salara' => 18000,
                        'Es Teh Tawar Salara' => 5000,
                        'Hot Coffe Salara' => 6000,
                        'Jossu' => 17000,
                        'Jus Melon' => 18000,
                        'Jus Naga Salara' => 18000,
                        'Jus Nanas Salara' => 15000,
                        'Jus Strawberry' => 20000,
                        'Jus Tomat' => 15000,
                        'Kopi Dingin' => 10000,
                        'Pink Lava Salara' => 15000,
                        'Pop Ice' => 8000,
                        'Soda gembira' => 17000,
                        'Teh Manis Dingin Salara' => 7000,
                        'Teh Tarik Dingin' => 8000,
                        "W'dank Bajigur" => 6000,
                        "W'dank Bandrek" => 6000,
                        "W'dank Sareh jahe nipis" => 6000,
                    ],
                ],
            ],
            [
                'name' => 'Warung Nasi Anugrah',
                'sort_order' => 4,
                'is_active' => true,
                'is_own_business' => false,
                'categories' => [
                    'Makanan' => [
                        'Asin Peda' => 7000,
                        'Asin Sepat' => 10000,
                        'Ayam aja' => 10000,
                        'Bakso Anugrah' => 15000,
                        'Jengkol' => 10000,
                        'Jukut Goreng' => 10000,
                        'Mie Ayam Baso Ceker' => 18000,
                        'Nasi Ayam Bakar Paket' => 27000,
                        'Nasi Ayam Goreng Paket' => 27000,
                        'Nasi Ayam Hemat' => 25000,
                        'Nasi Ayam Pepes' => 27000,
                        'Nasi Ayam Penyet' => 27000,
                        'Nasi Ayam Polos' => 18000,
                        'Nasi Ayam Serundeng Anugrah' => 30000,
                        'Nasi Bakar Ayam Suwir Anugrah' => 23000,
                        'Nasi Kuning Kumplit' => 17000,
                        'Nasi Liwet aja' => 10000,
                        'Nasi Pindang Ikan Mas' => 27000,
                        'Nasi Putih' => 6000,
                        'Nasi Rames' => 17000,
                        'Nasi Telur' => 12000,
                        'Nasi Tempe Orek' => 10000,
                        'Nasi paket Ikan' => 30000,
                        'Pesgobar M' => 46000,
                        'Pesgobar Medium Ayam Pejantan' => 39000,
                        'Tumis Anugrah' => 5000,
                    ],
                    'Aneka Cemilan' => [
                        'Gorengan Anugrah isi 5pcs' => 12000,
                        'Gorengan Anugrah perpcs' => 2500,
                        'Perkedel Anugrah' => 4000,
                        'Rujak Anugrah' => 15000,
                        'Sambel Anugrah' => 3000,
                        'Sate Ati/Usus Anugrah' => 3000,
                        'Tahu' => 2500,
                        'Telur Goreng' => 6000,
                        'Tempe' => 2500,
                    ],
                    'Minuman' => [
                        'Es Kelapa' => 6000,
                        'Es Kelapa Jeruk' => 8000,
                    ],
                ],
            ],
        ];
    }
}
