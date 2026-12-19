UPDATE wisata
SET status_tinjauan = 'pending',
    status_publikasi = CASE WHEN COALESCE(TRIM(nama_wisata), '') <> '' AND EXISTS (
      SELECT 1 FROM place_photos p
      WHERE p.place_type = 'wisata' AND p.place_id = wisata.id
    ) THEN 'published' ELSE 'pending' END
WHERE status_publikasi <> 'rejected'
  AND (COALESCE(TRIM(nama_wisata), '') = ''
    OR status_publikasi = 'pending' OR status_tinjauan = 'pending'
    OR COALESCE(NULLIF(TRIM(kategori), ''), NULLIF(TRIM(kelompok_kategori), ''), '') = ''
    OR COALESCE(TRIM(kabupaten_kota), '') = ''
    OR COALESCE(TRIM(alamat_lengkap), '') = ''
    OR NOT EXISTS (
      SELECT 1 FROM place_photos p
      WHERE p.place_type = 'wisata' AND p.place_id = wisata.id
    )
    OR lintang IS NULL OR bujur IS NULL
    OR lintang NOT BETWEEN -90 AND 90 OR bujur NOT BETWEEN -180 AND 180);

UPDATE toko
SET status_tinjauan = 'pending',
    status_publikasi = CASE WHEN COALESCE(TRIM(nama_toko), '') <> '' AND EXISTS (
      SELECT 1 FROM place_photos p
      WHERE p.place_type = 'toko' AND p.place_id = toko.id
    ) THEN 'published' ELSE 'pending' END
WHERE status_publikasi <> 'rejected'
  AND (COALESCE(TRIM(nama_toko), '') = ''
    OR status_publikasi = 'pending' OR status_tinjauan = 'pending'
    OR COALESCE(NULLIF(TRIM(kategori), ''), NULLIF(TRIM(tipe_toko), ''), '') = ''
    OR COALESCE(TRIM(kota_kabupaten), '') = ''
    OR COALESCE(TRIM(alamat), '') = ''
    OR NOT EXISTS (
      SELECT 1 FROM place_photos p
      WHERE p.place_type = 'toko' AND p.place_id = toko.id
    )
    OR lintang IS NULL OR bujur IS NULL
    OR lintang NOT BETWEEN -90 AND 90 OR bujur NOT BETWEEN -180 AND 180);
