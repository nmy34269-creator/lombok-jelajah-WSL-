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

## Struktur fitur
- `index.php`: beranda, pencarian, kategori, kartu populer, dan peta split view
- `destinasi.php`: pencarian, filter, dan pagination
- `detail-wisata.php`: detail destinasi, peta, radius, dan toko terdekat. Bila koordinat wisata tidak tersedia, peta menampilkan toko di kecamatan/kabupaten terkait tanpa mengklaim jarak; tautan Google Maps tetap tersedia untuk navigasi destinasi.
- `toko.php`: direktori toko dan UMKM
- `api/toko-terdekat.php`: JSON rekomendasi toko dengan Haversine
- `api/wisata-filter.php`: JSON pencarian destinasi
