# Deploy ke Hostinger

Panduan ini untuk memasang aplikasi kasir di shared hosting Hostinger memakai
subdomain/domain sendiri, PHP 8.3, dan MySQL. Aplikasi tetap memakai Laravel
biasa (bukan Laravel Octane), jadi tidak butuh Node.js di server.

> **Penting:** `public/build` tidak ikut Git (lihat `.gitignore`). Aset Vite
> harus di-build di komputer lokal lalu diunggah, atau di-build di server bila
> SSH + Node.js tersedia.

## 1. Yang perlu disiapkan

- Paket Hostinger dengan **PHP 8.3** dan **MySQL**.
- **SSH/terminal** (sangat disarankan) atau File Manager/FTP.
- Domain/subdomain, misalnya `kasir.domainanda.com`.
- **SSL aktif** (hPanel → Security → SSL). Login memakai cookie `Secure`,
  jadi HTTPS wajib sebelum aplikasi dipakai.
- Build aset dari komputer lokal:

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
```

## 2. Unggah berkas

Struktur yang disarankan:

```text
/home/uXXXXXXX/
├── kasir/                  <- seluruh aplikasi (tanpa public_html)
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── public/             <- isi folder ini dipindah/diarahkan ke public_html
│   ├── resources/
│   ├── routes/
│   ├── storage/
│   ├── vendor/             <- hasil composer install
│   ├── .env
│   └── artisan
└── domains/kasir.domainanda.com/public_html/   <- isi dari kasir/public
```

Yang **tidak perlu** diunggah: `node_modules`, `.git`, `tests`, `storage/logs/*`,
`public/hot`.

### Opsi A — Document Root diarahkan ke `public` (paling bersih)

Jika hPanel menyediakan pengaturan **Document Root** (Websites → Manage →
Advanced), arahkan domain ke `/home/uXXXXXXX/kasir/public`. Tidak perlu
memindahkan berkas.

### Opsi B — Isi `public` dipindah ke `public_html`

1. Unggah aplikasi ke folder `kasir` di luar `public_html`.
2. Salin **isi** `kasir/public` (`index.php`, `.htaccess`, `build/`,
   `images/`, `robots.txt`) ke `public_html`.
3. Edit `public_html/index.php`:

```php
require __DIR__.'/../kasir/vendor/autoload.php';

$app = require_once __DIR__.'/../kasir/bootstrap/app.php';

$app->handleRequest(Request::capture());
```

Sesuaikan path bila folder aplikasi berbeda. Jangan menaruh `.env` di dalam
`public_html`.

## 3. Database

1. hPanel → Databases → MySQL Databases: buat database dan user baru.
2. Catat nama database, username, dan password. Host biasanya `localhost`.
3. Jangan memakai user `root` di produksi.

## 4. Berkas `.env` produksi

Buat `.env` di folder aplikasi (bukan di `public_html`). Contoh lengkap ada
di `.env.production.example`; salin lalu sesuaikan:

```bash
cp .env.production.example .env
```

Isi pokoknya:

```dotenv
APP_NAME="Kasir Kantin"
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://kasir.domainanda.com
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id
APP_FALLBACK_LOCALE=en

DB_CONNECTION=mysql
DB_HOST=localhost
DB_PORT=3306
DB_DATABASE=nama_database
DB_USERNAME=user_database
DB_PASSWORD=password_database

# Backup database (opsional; default memakai mysqldump dari PATH).
MYSQLDUMP_PATH=mysqldump
BACKUP_KEEP_DAYS=14

SESSION_DRIVER=database
SESSION_LIFETIME=120
SESSION_SECURE_COOKIE=true
SESSION_SAME_SITE=lax

CACHE_STORE=database
QUEUE_CONNECTION=database
LOG_CHANNEL=stack
LOG_LEVEL=error
```

`APP_URL` wajib memakai `https://` dan harus sama dengan domain yang dibuka.
Aplikasi otomatis memaksa skema HTTPS saat `APP_ENV=production`
(`app/Providers/AppServiceProvider.php`).

## 5. Perintah instalasi (SSH/terminal)

Jalankan dari folder aplikasi:

```bash
php -v                     # pastikan PHP 8.3+
composer install --no-dev --optimize-autoloader

php artisan key:generate --force
php artisan migrate --force

# Isi tenant, kategori, menu, dan harga awal
php artisan db:seed --class=KantinSeeder --force

# Buat akun kasir produksi (cukup sekali)
php artisan db:seed --class=ProductionUserSeeder --force

php artisan storage:link
php artisan optimize
```

Akun hasil seeder:

```text
Email    : kasir@kasir.cic
Password : CIC2026
```

`kasir@kasir.cic` dipakai sebagai nama login. Aplikasi belum mengirim email,
jadi domain email tersebut tidak perlu benar-benar aktif.

Ganti password setelah login pertama lewat menu akun di kanan atas
(**Ganti Password**). Masukkan kata sandi lama, kata sandi baru (minimal 8
karakter), lalu konfirmasi. Tidak perlu tinker.

Bila memakai Opsi B, pastikan `public_html/build` berisi hasil `npm run build`
dan `public_html/images/logo-cic.png` ikut terunggah.

## 6. Izin folder

Folder berikut harus bisa ditulis proses PHP:

```bash
chmod -R 775 storage bootstrap/cache
```

Jika Hostinger memakai user web berbeda, gunakan File Manager → Permissions
(`storage` dan `bootstrap/cache` beserta isinya: **755** untuk folder,
**644** untuk berkas, dan pastikan owner-nya user hosting).

## 7. Pemeriksaan setelah deploy

1. Buka `https://kasir.domainanda.com` → harus muncul halaman login.
2. Login dengan akun di atas.
3. Buka **Kasir**, pilih tenant, tambah menu, lalu uji **Pembayaran**.
4. Buka **Riwayat** dan pastikan transaksi muncul.
5. Uji **Cetak lewat browser**; cetak Bluetooth diuji manual di Chrome/Edge
   Android lewat HTTPS.
6. Buka **Kelola → Harga Menu**, ubah satu harga, lalu cek harga baru muncul
   di kasir.

Jika muncul error 500, sementara ubah `APP_DEBUG=true`, buka halaman sekali,
lalu periksa `storage/logs/laravel.log` dan kembalikan `APP_DEBUG=false`.

## 8. Memperbarui aplikasi

```bash
php artisan down --secret="kunci-maintenance"
# unggah berkas baru + public/build baru
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize:clear
php artisan optimize
php artisan up
```

Selalu ekspor database sebelum migrasi. Hostinger menyediakan backup harian di
hPanel → Files → Backups. Unduh juga dump SQL berkala dari phpMyAdmin.

### Backup database dari aplikasi

Aplikasi bisa membuat dump SQL sendiri:

```bash
php artisan db:backup
```

Hasilnya disimpan di `storage/app/backups/kasir-YYYYMMDD-HHMMSS.sql`.
Berkas yang lebih lama dari `BACKUP_KEEP_DAYS` (default 14 hari) dihapus
otomatis. Perintah ini memakai binary `mysqldump`; bila tidak ditemukan,
isi path absolutnya di `.env`:

```dotenv
MYSQLDUMP_PATH=/usr/bin/mysqldump
BACKUP_KEEP_DAYS=14
```

Jadwalkan otomatis lewat cron hPanel (Advanced → Cron Jobs), jalankan tiap
menit (atau tiap 5 menit bila paket hosting membatasi) agar Laravel Scheduler
memutuskan sendiri kapan waktunya:

```bash
* * * * * cd /home/uXXXXXXX/kasir && /usr/bin/php artisan schedule:run >> /dev/null 2>&1
```

Sesuaikan path folder dan binary PHP. Backup berjalan setiap hari pukul
**23:30 WIB**. Uji sekali dengan `php artisan schedule:test` atau jalankan
`php artisan db:backup` manual. Bila hosting menonaktifkan `exec`/`proc_open`,
perintah ini akan gagal; gunakan backup hPanel sebagai gantinya.

## 9. Catatan keamanan

- `APP_ENV=production`, `APP_DEBUG=false`, dan `APP_URL=https://...`.
- Jangan commit `.env`; jangan taruh `.env` di `public_html`.
- Ganti password akun kasir setelah serah terima.
- Batasi akses SSH/FTP; jangan membagikan kredensial database.
- `public/robots.txt` sudah menonaktifkan indeks mesin pencari agar aplikasi
  internal tidak muncul di Google.
- Login sudah dibatasi 5 percobaan per menit per email + IP.

## 10. Fitur yang belum ada (opsional)

- Manajemen beberapa pengguna (saat ini satu akun kasir).
- Menyalin hasil backup ke penyimpanan luar hosting.
- Mode offline/PWA untuk kasir saat internet putus.
