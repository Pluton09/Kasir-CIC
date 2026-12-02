# AGENTS.md — Aplikasi Kasir Kantin

## Stack

- Laravel 13 (PHP 8.3+), MySQL 8.
- Frontend: Blade + Vue 3 Composition API + Vite.
- Vue hanya dipakai untuk layar kasir (`/kasir`). Riwayat, kelola tenant, harga menu, stok, dan login adalah halaman Blade biasa.
- Tidak memakai Inertia, Vue Router, Sanctum, atau Tailwind.
- Semua teks antarmuka berbahasa Indonesia. Format uang: `Rp 6.000`.
- Zona waktu aplikasi: `Asia/Jakarta` (WIB). “Hari ini” pada riwayat mengikuti WIB.
- Database development: `kasir`. Database test: `kasir_testing`.
- Test dikonfigurasi di `phpunit.xml` dan **wajib** memakai `DB_DATABASE=kasir_testing`, bukan `kasir`.

## Perintah

```bash
# Prasyarat: MySQL Laragon berjalan di port 3306, root tanpa password.

composer install
npm install

# Siapkan database development
php artisan migrate:fresh --seed

# Isi ulang data tenant/kategori/menu secara eksplisit (tanpa fresh)
php artisan db:seed --class=KantinSeeder

# Jalankan aplikasi
npm run dev
php artisan serve
# Buka http://localhost:8000

# Jalankan test (memakai kasir_testing)
php artisan test

# Format kode PHP
vendor/bin/pint

# Build aset produksi
npm run build
```

Akun kasir contoh (hanya dibuat saat `APP_ENV=local`):

```text
Email    : kasir@kasir.test
Password : password
```

## Aturan bisnis

- Hanya makan di tempat. Tidak ada opsi bawa pulang/take away.
- Kasir dipakai bersama beberapa tenant. Setiap tenant punya kategori dan menu sendiri.
- Menu mengikuti tenant lewat kategori (`categories.tenant_id`).
- Satu keranjang boleh berisi item dari beberapa tenant dan dibayar sekali. Panel pesanan dikelompokkan per tenant.
- Satu pesanan boleh memiliki nomor meja, nama pelanggan, dan catatan — semuanya opsional.
- Metode bayar: `Tunai`, `QRIS`, `Transfer`.
- Tunai: kasir memasukkan uang diterima; kembalian dihitung otomatis. Uang diterima tidak boleh kurang dari total.
- QRIS/Transfer: konfirmasi manual “sudah lunas”. Belum ada payment gateway.
- Harga item transaksi adalah snapshot. Perubahan harga menu tidak boleh mengubah riwayat. `transaction_items.price` selalu terisi (NOT NULL).
- Harga menu boleh kosong (`menus.price` NULL) yang berarti “harga belum diisi”, bukan gratis dan bukan 0. Menu tanpa harga tetap tampil di kasir dengan kartu redup, tetapi tidak bisa ditambahkan ke pesanan; `POST /api/transactions` juga menolaknya.
- Harga diisi cepat lewat `/kelola/menu`: tabel per tenant, isian harga inline, simpan per baris, dan filter “hanya yang belum berharga”. Validasi harga: bilangan bulat, minimal 0.
- Nama tenant pada item transaksi juga snapshot (`transaction_items.tenant_id`, `tenant_name`). Server mengisinya dari database; frontend tidak mengirim tenant.
- Total, subtotal, dan kembalian selalu dihitung di server. Jangan percaya nilai total dari frontend.
- Struk dicetak dari respons server (`code`, `created_at`, `items`, `total`, `paid_amount`, `change_amount`), bukan hitungan ulang di frontend.
- Gagal mencetak struk tidak boleh membatalkan atau mengubah transaksi yang sudah tersimpan. Tampilkan pesan error berbahasa Indonesia dan tombol coba lagi.
- Urutan tenant disimpan di `tenants.sort_order` dan dipakai sidebar kasir serta halaman kelola. Mengganti nama tenant tidak mengubah `transaction_items.tenant_name` pada transaksi lama.
- Transaksi dan item disimpan dalam satu `DB::transaction`.
- Nomor transaksi: `TRX-YYYYMMDD-001`, reset setiap hari. Dibuat aman dari race condition memakai tabel `sequences` dengan `lockForUpdate()`.
- Kategori, menu, atau tenant nonaktif tidak muncul di kasir dan ditolak oleh `POST /api/transactions`. Data transaksi lama tetap utuh.
- Riwayat hari ini (WIB) menampilkan ringkasan total penjualan per tenant dari `transaction_items`.
- `tenants.is_own_business` menandai tenant milik pengelola. Dapur Riung CIC = true; Kedai Mamapin, Berkah Jaya, Tangkringan Salara, dan Warung Nasi Anugrah = false.
- Ringkasan `/riwayat` memberi label “milik pengelola” atau “mitra”, dan tenant milik pengelola tampil lebih dulu.
- `menus.track_stock` dan `menus.stock` hanya dipakai untuk menu yang dilacak. Menu mitra tidak dilacak dan selalu tersedia. Semua produk Dapur Riung CIC dilacak; stok awalnya 0, kecuali contoh `Beng beng` yang diisi 100 dari seeder.
- Setiap perubahan stok wajib tercatat di `stock_movements` (`initial`, `restock`, `sale`, `adjustment`). `quantity` bertanda: positif masuk, negatif keluar. `balance_after` harus sama dengan `menus.stock` setelah perubahan. Movement `initial` buatan seeder tidak punya user (`user_id` NULL); movement dari transaksi/restock/opname tetap menyimpan user.
- Penjualan mengurangi stok di `DB::transaction` yang sama dengan transaksi. Cek stok memakai total qty setelah item duplikat digabung. Stok kurang ditolak 422 dengan pesan `Stok <nama> tidak cukup (sisa N)`; tidak boleh ada transaksi, nomor, atau movement yang tersimpan.
- Halaman `/kelola/stok` mengelola stok masuk, opname, dan saklar pelacakan, dengan filter tenant, kategori, pencarian, `habis`, dan `menipis` (batas `LOW_STOCK_THRESHOLD = 5`). Opname wajib catatan dan mencatat selisih sebagai `adjustment`.
- Laporan stok harian (WIB) menampilkan Qty Pagi (stok awal), Masuk, Keluar (terjual), Penyesuaian, dan Qty Sore (stok akhir) dari `stock_movements`. Ringkasan mingguan menampilkan total masuk, keluar, dan penyesuaian untuk minggu tanggal laporan.
- Tidak ada fitur diskon, pajak, laporan lanjutan, multi-cabang, atau hapus permanen menu/kategori/tenant.

## Aturan teknis

- Route JSON (`/api/menus`, `/api/transactions`) diletakkan di `routes/web.php` di dalam middleware `auth`, bukan `routes/api.php`, agar session auth dan CSRF Laravel bekerja.
- `GET /api/menus` mengembalikan tenant aktif, masing-masing berisi kategori aktif dan menu aktif, termasuk `track_stock` dan `stock`.
- Kelola tenant (tambah, ubah nama, urutan, aktif/nonaktif) ada di `/kelola`. Tenant baru tidak di-hardcode.
- Kelola harga menu ada di `/kelola/menu` (tabel per tenant, simpan per baris, filter `?kosong=1`).
- Kelola stok ada di `/kelola/stok` (filter `tenant`, `kategori`, `q`, `habis`, `menipis`, `semua`; aksi `stocks.restock`, `stocks.opname`, `stocks.toggle`). Stok masuk minimal 1, opname minimal 0 dan wajib catatan.
- Layar kasir menampilkan `Stok N` pada kartu menu terlacak, menandai `Habis` saat stok 0, dan membatasi qty keranjang sesuai stok. Stok dimuat ulang setelah transaksi sukses.
- Login memakai email + password, maksimal 5 percobaan per menit per email + IP, dan session diregenerasi setelah login berhasil.
- Cetak struk memakai Web Bluetooth (`navigator.bluetooth`) dengan ESC/POS builder sendiri di `resources/js/lib/escpos.js` dan service koneksi di `resources/js/lib/printer.js`. Jangan menambah library printer.
- Koneksi printer dipicu klik pengguna lewat tombol “Hubungkan printer” (`acceptAllDevices: true` + `optionalServices` UUID printer thermal). Setelah terhubung, cari characteristic writable secara otomatis.
- Kirim data per potongan 100 byte dengan jeda pendek. Ukuran potongan harus mudah diubah ke 20 byte bila printer macet.
- Builder mendukung init, rata kiri/tengah/kanan, tebal, baris dua kolom, garis, feed, dan potong kertas. Teks diubah ke ASCII (é menjadi e). Lebar 58 mm = 32 karakter, 80 mm = 48 karakter.
- Pengaturan printer (lebar kertas, nama usaha header, teks footer) disimpan di `localStorage` dengan `try/catch`.
- `ReceiptDialog` menyediakan “Cetak struk” (Bluetooth), “Cetak tes”, dan “Cetak lewat browser” (`window.print` + `@media print` 58 mm). Bila `navigator.bluetooth` tidak ada, tampilkan penjelasan (butuh Chrome/Edge Android + HTTPS), bukan error kosong.
- Gunakan Form Request untuk validasi input.
- Logika transaksi berada di `app/Services/TransactionService.php`.
- Jangan menambah library atau fitur di luar daftar tanpa persetujuan.
- Halaman kelola menu/kategori dibuat sederhana, bukan back office lengkap.
- Test fitur menggunakan `RefreshDatabase`; pastikan tidak menyentuh database `kasir`.
- Seeder user hanya berjalan di environment `local`.
- Seeder `KantinSeeder` berisi tenant, kategori, menu, dan harga dari data kasir (foto menu per tenant) per 1 Desember 2026. Produk Dapur Riung CIC diambil dari laporan stok harian `list pujasera1.xlsx` (Sheet 1): 5 kategori dan 176 produk tanpa harga (NULL) karena file sumber tidak memuat harga. Seeder hanya berjalan lewat perintah eksplisit (`migrate:fresh --seed` atau `db:seed --class=KantinSeeder`), tidak otomatis di production.
- Seeder `KantinSeeder` harus idempoten dan aman diulang: cari tenant lewat nama baru atau alias lama (`Tenant 4` → `Kedai Mamapin`, `Warmindo`/`Kedai Oriental` → `Berkah Jaya`, `Angkringan Salara` → `Tangkringan Salara`), isi harga hanya bila masih NULL, jangan menimpa harga/stok manual, dan selaraskan `sort_order` dengan urutan sidebar (Dapur Riung CIC, Kedai Mamapin, Berkah Jaya, Tangkringan Salara, Warung Nasi Anugrah). Stok awal (`initial_stock`) hanya diisi untuk menu yang stoknya masih 0 dan belum punya movement; contohnya `Beng beng` = 100. Menu dan kategori lama yang tidak ada di daftar dinonaktifkan (tidak dihapus). Pelacakan stok diatur ulang berdasarkan `is_own_business` tenant (own business = true, mitra = false).

## Setup printer Bluetooth

- Browser yang didukung: **Chrome atau Edge di Android** versi terbaru. Chrome desktop bisa dipakai untuk mencoba, tetapi printer thermal biasanya dipasangkan ke tablet kasir.
- Halaman produksi **wajib HTTPS**. `http://localhost` dan `http://127.0.0.1` dikecualikan untuk pengembangan.
- Web Bluetooth hanya mendukung **BLE (Bluetooth Low Energy)**. Printer **Bluetooth Classic** tidak akan muncul di daftar perangkat meskipun sudah dipasangkan di Android.
- Cara pairing: nyalakan printer → buka aplikasi di Chrome Android → selesaikan transaksi → ketuk **Hubungkan printer** → pilih printer BLE.
- Saat Android meminta izin **Perangkat di sekitar** (Nearby devices), pilih **Izinkan**. Tanpa izin itu daftar perangkat Bluetooth tidak muncul.
- Pengaturan printer (lebar kertas 58/80 mm, nama usaha, footer) disimpan di `localStorage` perangkat. Tombol **Cetak tes** dipakai untuk memastikan printer siap.
- Jika printer macet, ubah ukuran potongan pengiriman dari 100 byte menjadi 20 byte.
- Printer fisik tidak bisa diuji otomatis oleh test PHP. Uji manual yang diperlukan: pairing BLE, cetak tes, cetak struk asli, pengaturan 58/80 mm, dan tombol **Cetak lewat browser**.

## Tahapan pengerjaan

1. Database + model + factory + seeder.
2. Login minimal + API menu/transaksi + validasi.
3. Layar kasir.
4. Pembayaran + struk.
5. Riwayat + kelola tenant/menu/kategori + penyempurnaan login.
6. Tenant ganda: sidebar tenant, keranjang lintas tenant, snapshot tenant, ringkasan per tenant.
7. Harga menu kosong: `price` NULL, kartu redup di kasir, isi harga inline di `/kelola/menu`.
8. Data menu dan harga dari foto kasir: Kedai Mamapin (4 kategori, 39 menu), Berkah Jaya (3 kategori, 40 menu), Tangkringan Salara (3 kategori, 67 menu), dan Warung Nasi Anugrah (3 kategori, 37 menu). Dapur Riung CIC memakai 176 produk dari laporan stok harian (5 kategori) tanpa harga sampai diisi manual. Urutan tenant di `/kelola` diselaraskan.
9. Cetak struk thermal Bluetooth (ESC/POS) + pengaturan printer + cadangan cetak browser.
10. Stok otomatis: `is_own_business`, `track_stock`, `stock`, `stock_movements`, `/kelola/stok`, dan laporan stok harian/mingguan. Produk Dapur Riung CIC dilacak penuh; `Beng beng` diberi stok awal 100 sebagai contoh, dan penjualan 5 mengurangi stok menjadi 95.

## Struktur utama

```text
app/Http/Controllers/         Controller web dan API (termasuk History, Tenant, MenuManagement, Stock)
app/Http/Requests/            Form Request (termasuk RestockStockRequest, OpnameStockRequest)
app/Models/                   Category, Menu, Tenant, Transaction, TransactionItem, StockMovement, User
app/Services/                 TransactionService (nomor, total, snapshot tenant/menu, stok, tolak harga kosong, simpan)
database/migrations/          Skema database
database/factories/           Factory model
database/seeders/             KantinSeeder (tenant/kategori/menu + harga dari data kasir) dan UserSeeder
resources/js/components/      Komponen Vue layar kasir (termasuk TenantSidebar, PaymentDialog, ReceiptDialog)
resources/js/lib/             escpos.js (builder ESC/POS), printer.js (Web Bluetooth), format.js, http.js
resources/views/              Halaman Blade (kasir, riwayat, kelola tenant, harga menu, stok, login)
routes/web.php                Route web, auth, dan JSON
docs/prototype.html           Acuan tampilan layar kasir
```
