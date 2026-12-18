# Lombok Jelajah

Aplikasi direktori destinasi wisata dan rekomendasi toko/UMKM terdekat untuk Lombok.

## Teknologi
- PHP 8.x native dengan PDO
- MySQL/MariaDB
- HTML5, CSS3, JavaScript
- Leaflet.js dan OpenStreetMap

## Setup di XAMPP Linux
1. Jalankan layanan:
   ```bash
   sudo /opt/lampp/lampp start
   ```
2. Pasang dependency PHP:
   ```bash
   cd /opt/lampp/htdocs/lombok-wisata
   composer install
   ```
3. Import skema database:
   ```bash
   /opt/lampp/bin/mysql -u root < /opt/lampp/htdocs/lombok-wisata/database/schema.sql
   ```
   Alternatif: buka phpMyAdmin, buat/import `database/schema.sql`.
4. Jalankan importer Excel:
   ```bash
   /opt/lampp/bin/php /opt/lampp/htdocs/lombok-wisata/scripts/import_excel.php
   ```
   Importer hanya dapat dijalankan melalui terminal, bukan browser.
5. Buka aplikasi:
   `http://localhost/lombok-wisata/`

URL halaman menggunakan rute tanpa ekstensi PHP, misalnya `/destinasi`, `/wisata?id=1`, `/toko`, dan `/admin/`. Permalinks ini memerlukan modul Apache `mod_rewrite` serta izin `AllowOverride All` untuk `.htaccess`.

Untuk database yang belum memiliki kolom `sumber_data`, jalankan migrasi kontribusi satu kali:
```bash
/opt/lampp/bin/mysql -u root lombok_wisata < /opt/lampp/htdocs/lombok-wisata/database/migration_add_sumber_data.sql
```
Untuk semua database lama yang belum memiliki tabel `place_photos`, jalankan migrasi foto satu kali:
```bash
/opt/lampp/bin/mysql -u root lombok_wisata < /opt/lampp/htdocs/lombok-wisata/database/migration_add_place_photos.sql
```
Migrasi foto membuat tabel relasional `place_photos`, memindahkan URL foto yang sudah ada, lalu menghapus kolom foto lama dan `raw_json`. Jalankan satu kali pada database lama; database baru sudah mendapat skema tersebut dari `database/schema.sql`.
Untuk database lama yang belum memiliki kolom kisaran harga UMKM, jalankan migrasi ini satu kali:
```bash
/opt/lampp/bin/mysql -u root lombok_wisata < /opt/lampp/htdocs/lombok-wisata/database/migration_add_toko_kisaran_harga.sql
```

## Struktur fitur
- `index.php`: beranda dengan jumlah destinasi dan toko dari database, pencarian, kategori, kartu populer, dan peta split view
- `destinasi.php`: pencarian, filter, dan pagination
- `detail-wisata.php`: menampilkan rating dan jumlah ulasan wisata, peta lokasi, serta rekomendasi toko. Peta rute ke toko berubah setelah pengunjung memilih Rute. Rekomendasi toko dibatasi pada kategori yang relevan untuk wisatawan (kuliner, penginapan, wisata, oleh-oleh, dan kebutuhan praktis) serta mengecualikan toko bangunan, perangkat keras, dan kategori konstruksi. Radius toko maksimal 10 km dan hanya dihitung untuk wisata dengan koordinat terverifikasi; lokasi tanpa koordinat tetap menampilkan rekomendasi area tanpa jarak numerik.
- `toko.php`: direktori toko dan UMKM; tombol Detail membuka modal informasi usaha dengan galeri foto geser dari `place_photos` dan kisaran harga bila tersedia.
- `tambah-data.php`: formulir kontribusi lokasi wisata atau toko/UMKM; kiriman langsung tampil dan masuk antrean tinjauan admin. Rating dan jumlah ulasan bersifat opsional. Kontributor dapat mengunggah file JPEG, PNG, atau WebP (maksimal 5 MB per file) atau menambahkan URL gambar publik; file disimpan di `storage/photos`, sedangkan URL eksternal hanya direferensikan melalui `place_photos`. Maksimal 5 foto gabungan per lokasi.
- `admin/`: dashboard di `/admin/` untuk meninjau kontribusi pengguna dan data dataset yang belum lengkap; admin dapat melengkapi informasi termasuk rating/jumlah ulasan, menambah atau menghapus foto terpilih melalui file atau URL eksternal (maksimal 5 foto per lokasi), menandai tinjauan selesai, atau mengarsipkan data. Data yang ditandai selesai ditinjau harus tetap memiliki minimal satu foto. Halaman tambah data tersedia di `/admin/create`.
- `api/toko-terdekat.php`: JSON rekomendasi toko dengan Haversine
- `api/wisata-filter.php`: JSON pencarian destinasi

Peta beranda hanya menggunakan koordinat wisata dan toko yang tersimpan di database. Layer wisata tampil secara default; layer toko/UMKM dapat diaktifkan melalui kontrol peta agar tampilan tetap ringkas. Data yang menunggu tinjauan tetap tampil selama status publikasinya aktif; proses tinjauan tidak mengubah visibilitas. Admin dapat mengarsipkan kiriman bermasalah secara terpisah. Importer Excel mempertahankan kiriman pengguna saat data sumber diperbarui.
Pastikan akun proses Apache memiliki izin tulis ke `storage/photos`; jangan membuka izin folder ke semua pengguna.

## Dashboard admin

Untuk database lama, tambahkan kolom rating wisata dan jumlah ulasan satu kali:
```bash
/opt/lampp/bin/mysql -u root lombok_wisata < /opt/lampp/htdocs/lombok-wisata/database/migration_add_wisata_rating.sql
```
Untuk shared hosting, jalankan isi file migrasi satu kali melalui phpMyAdmin. Database baru sudah memiliki kolom tersebut di `database/schema.sql`.

Perkuat login admin dengan MFA TOTP, batas 5 kegagalan per kombinasi username/IP (penguncian 15 menit), idle timeout 15 menit, dan batas sesi absolut 8 jam. Kode MFA berlaku 30 detik dan kode yang sama tidak dapat dipakai ulang. Sesi admin juga memakai cookie `HttpOnly`, `SameSite=Lax`, strict session mode, serta header anti-cache/clickjacking. Pembatasan memakai alamat dari `REMOTE_ADDR` dan tidak mempercayai `X-Forwarded-For`; jika hosting berada di belakang reverse proxy, pastikan server meneruskan IP klien tepercaya ke PHP.

Untuk database yang sudah ada, jalankan migrasi autentikasi satu kali sebelum admin login:
```bash
/opt/lampp/bin/mysql -u root lombok_wisata < /opt/lampp/htdocs/lombok-wisata/database/migration_harden_admin_auth.sql
```
Skema baru sudah memuat kolom dan tabel ini.

Secret TOTP dienkripsi di database. Buat kunci 32-byte:
```bash
openssl rand -base64 32
```
Simpan hasilnya sebagai `ADMIN_MFA_ENCRYPTION_KEY` di konfigurasi environment Apache/PHP (contoh XAMPP: `SetEnv ADMIN_MFA_ENCRYPTION_KEY "hasil-kunci"` di konfigurasi Apache), lalu restart Apache. Jika hosting tidak menyediakan konfigurasi environment variable, letakkan file `admin-secrets.php` di root aplikasi dengan isi:
```php
<?php
return [
    'ADMIN_MFA_ENCRYPTION_KEY' => 'hasil-kunci',
];
```
Aplikasi menggunakan file ini sebagai fallback saat environment variable tidak tersedia. Aturan `.htaccess` memblokir akses web langsung ke file tersebut. Jangan masukkan file ini ke repository. Buat backup kunci secara aman; secret MFA tidak dapat didekripsi jika kuncinya hilang.

Pada login pertama setelah migrasi, admin memasukkan password lalu memindai QR yang dibuat lokal pada halaman setup MFA dengan aplikasi authenticator di ponsel. Kunci manual tetap tersedia sebagai alternatif; secret tidak dikirim ke layanan QR eksternal. Untuk perangkat yang hilang, reset MFA hanya dari terminal tepercaya:
```bash
/opt/lampp/bin/php scripts/reset_admin_mfa.php admin
```
Admin tersebut harus setup authenticator kembali saat login berikutnya. Reset ini tidak mengubah password.

Gunakan HTTPS di hosting produksi. Cookie sesi otomatis memakai atribut `Secure` ketika HTTPS aktif; jangan mengandalkan perlindungan login admin melalui HTTP.

Untuk database lama yang belum memiliki kolom `status_publikasi`, jalankan migrasi moderasi setelah migrasi database lain (termasuk migrasi `place_photos`):
```bash
/opt/lampp/bin/mysql -u root lombok_wisata < /opt/lampp/htdocs/lombok-wisata/database/migration_add_content_review.sql
```

Jika database sudah memakai dashboard versi sebelumnya (sudah memiliki `status_publikasi`), jalankan migrasi pemisahan status ini agar data `pending` tetap tampil dan status tinjauan disimpan terpisah:
```bash
/opt/lampp/bin/mysql -u root lombok_wisata < /opt/lampp/htdocs/lombok-wisata/database/migration_separate_review_visibility.sql
```

Setelah salah satu migrasi di atas, jalankan migrasi syarat foto. Data berfoto tetap tampil meski lokasi belum lengkap; data tanpa foto menunggu tinjauan dan belum tampil:
```bash
/opt/lampp/bin/mysql -u root lombok_wisata < /opt/lampp/htdocs/lombok-wisata/database/migration_require_place_photos.sql
```

Nama tempat wajib tersedia. Data berfoto langsung tampil, termasuk saat kategori, kabupaten/kota, alamat, atau koordinat belum lengkap; data tersebut tetap berstatus tinjauan `pending`. Tanpa foto, data tetap tersimpan dan masuk antrean, tetapi belum tampil di website. Untuk menyelesaikan tinjauan, nama, kategori/tipe, kabupaten/kota, alamat, koordinat valid, dan minimal satu foto harus tersedia. Kontak, jam operasional, dan deskripsi merupakan informasi tambahan.

Buat akun admin dari terminal (password dimasukkan tanpa ditampilkan). Jika username sudah ada, password akun tersebut akan diperbarui; gunakan username baru untuk menambah akun:
```bash
cd /opt/lampp/htdocs/lombok-wisata
/opt/lampp/bin/php scripts/create_admin.php admin
```

Buka `http://localhost/lombok-wisata/admin/` untuk masuk. Untuk database baru, impor `database/schema.sql` seperti biasa, lalu buat akun admin dengan perintah di atas. Gunakan HTTPS dan password yang kuat saat hosting.
