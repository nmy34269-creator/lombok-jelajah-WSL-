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
2. Import skema database:
   ```bash
   /opt/lampp/bin/mysql -u root < /opt/lampp/htdocs/lombok-wisata/database/schema.sql
   ```
   Alternatif: buka phpMyAdmin, buat/import `database/schema.sql`.
3. Jalankan importer Excel:
   ```bash
   /opt/lampp/bin/php /opt/lampp/htdocs/lombok-wisata/scripts/import_excel.php
   ```
   Importer juga dapat dibuka melalui:
   `http://localhost/lombok-wisata/scripts/import_excel.php`
4. Buka aplikasi:
   `http://localhost/lombok-wisata/`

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
- `detail-wisata.php`: saat dibuka peta hanya menampilkan lokasi wisata; peta rute ke toko berubah setelah pengunjung memilih Rute. Rekomendasi toko dibatasi pada kategori yang relevan untuk wisatawan (kuliner, penginapan, wisata, oleh-oleh, dan kebutuhan praktis) serta mengecualikan toko bangunan, perangkat keras, dan kategori konstruksi. Radius toko maksimal 10 km dan hanya dihitung untuk wisata dengan koordinat terverifikasi; lokasi tanpa koordinat tetap menampilkan rekomendasi area tanpa jarak numerik.
- `toko.php`: direktori toko dan UMKM; tombol Detail membuka modal informasi usaha dengan galeri foto geser dari `place_photos` dan kisaran harga bila tersedia.
- `tambah-data.php`: formulir kontribusi lokasi wisata atau toko/UMKM; kiriman dengan koordinat valid langsung tampil di direktori dan peta. Kontributor UMKM dapat mengisi kisaran harga produk/layanan. Kontributor juga dapat mengunggah hingga 5 foto JPEG, PNG, atau WebP (maksimal 5 MB per foto), yang disimpan di `storage/photos` dan direferensikan melalui `place_photos`.
- `api/toko-terdekat.php`: JSON rekomendasi toko dengan Haversine
- `api/wisata-filter.php`: JSON pencarian destinasi

Peta beranda hanya menggunakan koordinat wisata dan toko yang tersimpan di database. Layer wisata tampil secara default; layer toko/UMKM dapat diaktifkan melalui kontrol peta agar tampilan tetap ringkas. Kiriman pengguna langsung dipublikasikan, dan importer Excel mempertahankan kiriman tersebut saat data sumber diperbarui.
Pastikan akun proses Apache memiliki izin tulis ke `storage/photos`; jangan membuka izin folder ke semua pengguna.
