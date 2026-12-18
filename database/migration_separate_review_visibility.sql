ALTER TABLE wisata
  ADD COLUMN status_tinjauan ENUM('pending', 'reviewed', 'rejected') NOT NULL DEFAULT 'reviewed'
  AFTER status_publikasi;

ALTER TABLE toko
  ADD COLUMN status_tinjauan ENUM('pending', 'reviewed', 'rejected') NOT NULL DEFAULT 'reviewed'
  AFTER status_publikasi;

UPDATE wisata
SET status_tinjauan = 'pending'
WHERE status_publikasi = 'pending'
   OR (status_publikasi = 'published' AND (
       COALESCE(NULLIF(TRIM(kategori), ''), NULLIF(TRIM(kelompok_kategori), ''), '') = ''
       OR COALESCE(TRIM(kabupaten_kota), '') = ''
       OR COALESCE(TRIM(alamat_lengkap), '') = ''
       OR NOT EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type = 'wisata' AND p.place_id = wisata.id)
       OR lintang IS NULL OR bujur IS NULL
       OR lintang NOT BETWEEN -90 AND 90 OR bujur NOT BETWEEN -180 AND 180
   ));

UPDATE toko
SET status_tinjauan = 'pending'
WHERE status_publikasi = 'pending'
   OR (status_publikasi = 'published' AND (
       COALESCE(NULLIF(TRIM(kategori), ''), NULLIF(TRIM(tipe_toko), ''), '') = ''
       OR COALESCE(TRIM(kota_kabupaten), '') = ''
       OR COALESCE(TRIM(alamat), '') = ''
       OR NOT EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type = 'toko' AND p.place_id = toko.id)
       OR lintang IS NULL OR bujur IS NULL
       OR lintang NOT BETWEEN -90 AND 90 OR bujur NOT BETWEEN -180 AND 180
   ));

UPDATE wisata
SET status_tinjauan = 'rejected'
WHERE status_publikasi = 'rejected';

UPDATE toko
SET status_tinjauan = 'rejected'
WHERE status_publikasi = 'rejected';

UPDATE wisata
SET status_publikasi = 'published'
WHERE status_publikasi = 'pending'
  AND EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type = 'wisata' AND p.place_id = wisata.id);

UPDATE toko
SET status_publikasi = 'published'
WHERE status_publikasi = 'pending'
  AND EXISTS (SELECT 1 FROM place_photos p WHERE p.place_type = 'toko' AND p.place_id = toko.id);
