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

Untuk database yang sudah dibuat sebelum fitur kontribusi, jalankan migrasi satu kali sebelum importer:
```bash
/opt/lampp/bin/mysql -u root lombok_wisata < /opt/lampp/htdocs/lombok-wisata/database/migration_add_sumber_data.sql
```
Jangan jalankan migrasi ini pada database yang kolom `sumber_data`-nya sudah tersedia.

## Struktur fitur
- `index.php`: beranda dengan jumlah destinasi dan toko dari database, pencarian, kategori, kartu populer, dan peta split view
- `destinasi.php`: pencarian, filter, dan pagination
- `detail-wisata.php`: saat dibuka peta hanya menampilkan lokasi wisata; peta rute ke toko berubah setelah pengunjung memilih Rute. Rekomendasi toko dibatasi pada kategori yang relevan untuk wisatawan (kuliner, penginapan, wisata, oleh-oleh, dan kebutuhan praktis) serta mengecualikan toko bangunan, perangkat keras, dan kategori konstruksi. Radius toko maksimal 10 km dan hanya dihitung untuk wisata dengan koordinat terverifikasi; lokasi tanpa koordinat tetap menampilkan rekomendasi area tanpa jarak numerik.
- `toko.php`: direktori toko dan UMKM dengan foto pratinjau dan galeri foto. Galeri menampilkan foto yang tersimpan di database; foto tambahan yang hanya tercatat jumlahnya dapat dibuka melalui Google Maps.
- `tambah-data.php`: formulir kontribusi lokasi wisata atau toko/UMKM; kiriman dengan koordinat valid langsung tampil di direktori dan peta. Kontributor wisata dapat mengisi jam operasional dan harga tiket; kontributor toko dapat mengisi website, rating (0-5), dan jumlah ulasan. Informasi tambahan tersebut opsional.
- `api/toko-terdekat.php`: JSON rekomendasi toko dengan Haversine
- `api/wisata-filter.php`: JSON pencarian destinasi

Peta beranda hanya menggunakan koordinat wisata dan toko yang tersimpan di database. Layer wisata tampil secara default; layer toko/UMKM dapat diaktifkan melalui kontrol peta agar tampilan tetap ringkas. Kiriman pengguna langsung dipublikasikan, dan importer Excel mempertahankan kiriman tersebut saat data sumber diperbarui.
