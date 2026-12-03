# Kasir Kantin — Wisata Ciwangun Parkland

Aplikasi kasir kantin multi-tenant untuk makan di tempat. Satu kasir dipakai bersama beberapa tenant, satu keranjang boleh berisi menu dari beberapa tenant dan dibayar sekali.

## Stack

- Laravel 13 (PHP 8.3+) + MySQL 8
- Blade + Vue 3 Composition API + Vite
- Vue hanya untuk layar kasir (`/kasir`); riwayat, kelola tenant, harga menu, dan login memakai Blade
- Tanpa Inertia, Vue Router, Sanctum, atau Tailwind

## Fitur

- Login email + password dengan pembatasan 5 percobaan per menit.
- Sidebar tenant, keranjang lintas tenant, dan panel pesanan dikelompokkan per tenant.
- Nomor meja, nama pelanggan, dan catatan opsional.
- Pembayaran Tunai (kembalian otomatis), QRIS, dan Transfer (konfirmasi manual).
- Struk transaksi dengan snapshot harga dan nama tenant.
- Cetak struk ke printer thermal Bluetooth (ESC/POS) atau lewat browser.
- Riwayat hari ini (WIB) dengan ringkasan penjualan per tenant, label “milik pengelola”/“mitra”, modal tenant, margin, dan tenant milik pengelola tampil lebih dulu.
- Kelola tenant: tambah, ubah nama, urutan, margin, aktif/nonaktif.
- Harga dua lapis: `menus.tenant_price` adalah harga tenant (modal) dan `menus.price` adalah harga jual kasir. Harga jual dihitung server dari harga tenant + `tenants.margin_percent`, lalu dibulatkan ke atas ke kelipatan Rp 500 (contoh modal Rp 20.000 + margin 25% = Rp 25.000). Margin dapat diubah per tenant di `/kelola`.
- Harga menu boleh kosong (NULL). Menu tanpa harga tetap tampil redup di kasir, diletakkan di bawah menu berharga, dan tidak bisa dijual sampai harganya diisi di `/kelola/menu`.
- Stok otomatis untuk menu yang dilacak: stok berkurang saat terjual, ditolak bila kurang, dan setiap perubahan tercatat di `stock_movements`.
- Kelola stok di `/kelola/stok`: stok masuk, opname, saklar pelacakan, filter habis/menipis, serta laporan harian dan ringkasan mingguan.
- Ganti password dari aplikasi lewat menu akun di kanan atas.
- Log audit perubahan harga menu, stok, dan tenant di `/kelola/audit` (filter jenis, pencarian, dan rentang tanggal).
- Backup database otomatis: `php artisan db:backup` menyimpan dump SQL ke `storage/app/backups`, menghapus berkas lama, dan dijadwalkan tiap hari pukul 23:30 WIB.
- Data awal berisi harga menu dari foto kasir: Kedai Mamapin (4 kategori, 39 menu), Berkah Jaya (3 kategori, 40 menu), Tangkringan Salara (3 kategori, 67 menu), dan Warung Nasi Anugrah (3 kategori, 37 menu). Dapur Riung CIC memakai 176 produk dari laporan stok harian `list pujasera1.xlsx` (5 kategori); 12 produk sudah diberi harga tenant dari foto (harga kasir dihitung otomatis) dan 164 produk masih tanpa harga sampai diisi lewat `/kelola/menu`. Produk `Beng beng` diberi stok awal 100 sebagai contoh stok manual.
- Penanda `tenants.is_own_business`: Dapur Riung CIC milik pengelola; Kedai Mamapin, Berkah Jaya, Tangkringan Salara, dan Warung Nasi Anugrah adalah mitra.

## Menjalankan

Prasyarat: MySQL Laragon berjalan di port 3306 dengan user `root` tanpa password.

```bash
composer install
npm install

# Siapkan database development
php artisan migrate:fresh --seed

# Isi ulang tenant/kategori/menu tanpa menghapus data lain
php artisan db:seed --class=KantinSeeder

npm run dev
php artisan serve
# Buka http://localhost:8000
```

`KantinSeeder` idempoten: harga dan stok yang sudah diisi manual tidak ditimpa, sedangkan menu lama yang tidak ada di daftar dinonaktifkan (tidak dihapus) agar riwayat transaksi tetap utuh.

Akun kasir contoh (hanya dibuat otomatis saat `APP_ENV=local`):

```text
Email    : kasir@kasir.cic
Password : CIC2026
```

Untuk produksi, jalankan sekali `php artisan db:seed --class=ProductionUserSeeder --force`
agar akun yang sama dibuat di server. Panduan unggah ke Hostinger ada di
[`docs/DEPLOY-HOSTINGER.md`](docs/DEPLOY-HOSTINGER.md).

## Perintah penting

```bash
# Test (memakai database kasir_testing)
php artisan test

# Build aset produksi
npm run build

# Format kode PHP
vendor/bin/pint

# Backup database manual (dump SQL ke storage/app/backups)
php artisan db:backup

# Jalankan penjadwalan (di server, cukup cron schedule:run)
php artisan schedule:run
```

## Deploy ke Hostinger

Panduan lengkap ada di [`docs/DEPLOY-HOSTINGER.md`](docs/DEPLOY-HOSTINGER.md).
Ringkasnya:

1. `npm run build` di lokal, lalu unggah aplikasi + `public/build` (folder ini
   tidak ikut Git).
2. Arahkan domain ke folder `public`, atau pindahkan isi `public` ke
   `public_html` dan sesuaikan path di `index.php`.
3. Isi `.env` produksi (`APP_ENV=production`, `APP_DEBUG=false`,
   `APP_URL=https://...`, kredensial MySQL, `SESSION_SECURE_COOKIE=true`).
4. Jalankan `php artisan key:generate --force`, `php artisan migrate --force`,
   `php artisan db:seed --class=KantinSeeder --force`,
   `php artisan db:seed --class=ProductionUserSeeder --force`, lalu
   `php artisan storage:link` dan `php artisan optimize`.
5. Aktifkan SSL dan uji login, transaksi, riwayat, serta cetak struk.
6. Daftarkan cron `php artisan schedule:run` tiap menit agar backup harian
   berjalan, lalu uji `php artisan db:backup` sekali.

## Setup printer Bluetooth

Struk dicetak memakai Web Bluetooth dari Chrome/Edge di tablet Android. Tidak ada library tambahan; perintah ESC/POS disusun sendiri di `resources/js/lib/escpos.js`.

### Browser dan koneksi

- Didukung: **Chrome atau Edge di Android** (versi terbaru). Chrome desktop bisa dipakai untuk mencoba, tetapi printer thermal biasanya dipasangkan ke tablet.
- Halaman **wajib dibuka lewat HTTPS** di domain produksi. `http://localhost` dan `http://127.0.0.1` dikecualikan untuk pengembangan.
- Web Bluetooth hanya bisa memakai **Bluetooth Low Energy (BLE)**. Printer **Bluetooth Classic** (banyak printer thermal murah) tidak akan muncul di daftar perangkat, meskipun sudah dipasangkan di pengaturan Android.
- Jika `navigator.bluetooth` tidak tersedia, dialog struk menampilkan penjelasan dan tombol **Cetak lewat browser** tetap bisa dipakai.

### Cara pairing

1. Nyalakan printer thermal dan aktifkan Bluetooth-nya.
2. Buka aplikasi di Chrome Android melalui HTTPS, lalu login dan selesaikan satu transaksi.
3. Pada dialog struk, ketuk **Hubungkan printer**.
4. Saat Chrome menampilkan daftar perangkat, pilih printer thermal yang mendukung BLE.
5. Jika Android meminta izin **Perangkat di sekitar** (Nearby devices), pilih **Izinkan**. Tanpa izin ini, daftar perangkat Bluetooth tidak akan muncul.
6. Setelah terhubung, ketuk **Cetak struk**. Tombol **Cetak tes** berguna untuk memastikan printer dan lebar kertas sudah benar.

### Pengaturan printer

Di dialog struk buka **Pengaturan printer**:

- **Lebar kertas**: 58 mm (32 karakter) atau 80 mm (48 karakter).
- **Nama usaha**: teks header pada struk.
- **Teks footer**: kalimat penutup pada struk.

Pengaturan disimpan di `localStorage` perangkat. Jika penyimpanan diblokir browser, pengaturan kembali ke nilai bawaan tanpa membuat aplikasi error.

### Jika printer macet

Data dikirim per potongan 100 byte dengan jeda pendek. Bila printer lambat atau macet, ubah `chunkSize` pada pemanggilan `printBytes` di `resources/js/components/cashier/ReceiptDialog.vue` (atau opsi di `resources/js/lib/printer.js`) menjadi 20 byte.

### Cetak lewat browser

Tombol **Cetak lewat browser** memakai `window.print()` dengan CSS `@media print` selebar 58 mm. Ini cadangan bila Web Bluetooth tidak tersedia. Di dialog cetak Chrome, pilih printer yang sesuai dan matikan header/footer browser.

## Struktur singkat

```text
app/Http/Controllers/         Controller web dan API (termasuk Audit)
app/Http/Requests/            Form Request
app/Models/                   Category, Menu, Tenant, Transaction, TransactionItem, StockMovement, AuditLog, User
app/Services/                 TransactionService, AuditLogger
database/seeders/             KantinSeeder (tenant/kategori/menu + harga), UserSeeder (lokal), ProductionUserSeeder (server)
resources/js/components/      Komponen Vue layar kasir (termasuk ReceiptDialog)
resources/js/lib/             escpos.js (builder), printer.js (Web Bluetooth), format.js, http.js
resources/views/              Halaman Blade (kasir, riwayat, kelola tenant, harga menu, stok, audit, password, login)
routes/web.php                Route web, auth, dan JSON
routes/console.php            Jadwal backup harian
```

## Lisensi

Aplikasi internal untuk Kantin Wisata Ciwangun Parkland.
