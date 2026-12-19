CREATE TABLE place_photos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  place_type ENUM('wisata', 'toko') NOT NULL,
  place_id INT NOT NULL,
  photo_url VARCHAR(2048) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_place_photos_place (place_type, place_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO place_photos (place_type, place_id, photo_url)
SELECT 'wisata', id, gambar_url
FROM wisata
WHERE gambar_url IS NOT NULL AND TRIM(gambar_url) <> '';

INSERT INTO place_photos (place_type, place_id, photo_url)
SELECT 'toko', id, foto_url
FROM toko
WHERE foto_url IS NOT NULL AND TRIM(foto_url) <> '';

ALTER TABLE wisata DROP COLUMN gambar_url;
ALTER TABLE toko
  DROP COLUMN foto_url,
  DROP COLUMN raw_json;
