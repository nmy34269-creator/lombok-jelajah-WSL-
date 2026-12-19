ALTER TABLE wisata
  ADD COLUMN status_publikasi ENUM('pending', 'published', 'rejected') NOT NULL DEFAULT 'published'
  AFTER sumber_data,
  ADD COLUMN status_tinjauan ENUM('pending', 'reviewed', 'rejected') NOT NULL DEFAULT 'reviewed'
  AFTER status_publikasi;

ALTER TABLE toko
  ADD COLUMN status_publikasi ENUM('pending', 'published', 'rejected') NOT NULL DEFAULT 'published'
  AFTER sumber_data,
  ADD COLUMN status_tinjauan ENUM('pending', 'reviewed', 'rejected') NOT NULL DEFAULT 'reviewed'
  AFTER status_publikasi,
  MODIFY lintang DECIMAL(10,7) NULL,
  MODIFY bujur DECIMAL(10,7) NULL;

CREATE TABLE IF NOT EXISTS admin_users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(64) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE wisata
SET status_tinjauan = 'pending'
WHERE status_publikasi <> 'rejected'
  AND (COALESCE(NULLIF(TRIM(kategori), ''), NULLIF(TRIM(kelompok_kategori), ''), '') = ''
   OR COALESCE(TRIM(kabupaten_kota), '') = ''
   OR COALESCE(TRIM(alamat_lengkap), '') = ''
   OR NOT EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type = 'wisata' AND p.place_id = wisata.id)
   OR lintang IS NULL OR bujur IS NULL
   OR lintang < -90 OR lintang > 90 OR bujur < -180 OR bujur > 180);

UPDATE toko
SET status_tinjauan = 'pending'
WHERE status_publikasi <> 'rejected'
  AND (status_publikasi = 'pending'
   OR COALESCE(NULLIF(TRIM(kategori), ''), NULLIF(TRIM(tipe_toko), ''), '') = ''
   OR COALESCE(TRIM(kota_kabupaten), '') = ''
   OR COALESCE(TRIM(alamat), '') = ''
   OR NOT EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type = 'toko' AND p.place_id = toko.id)
   OR lintang IS NULL OR bujur IS NULL
   OR lintang < -90 OR lintang > 90 OR bujur < -180 OR bujur > 180);

UPDATE wisata
SET status_tinjauan = 'pending'
WHERE status_publikasi = 'pending';

UPDATE wisata
SET status_publikasi = 'published'
WHERE status_publikasi = 'pending'
  AND EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type = 'wisata' AND p.place_id = wisata.id);

UPDATE toko
SET status_publikasi = 'published'
WHERE status_publikasi = 'pending'
  AND EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type = 'toko' AND p.place_id = toko.id);

UPDATE wisata
SET status_publikasi = 'pending'
WHERE status_publikasi <> 'rejected'
  AND NOT EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type = 'wisata' AND p.place_id = wisata.id);

UPDATE toko
SET status_publikasi = 'pending'
WHERE status_publikasi <> 'rejected'
  AND NOT EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type = 'toko' AND p.place_id = toko.id);
