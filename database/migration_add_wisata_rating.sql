ALTER TABLE wisata
  ADD COLUMN rating DECIMAL(3,2) NULL AFTER harga_tiket,
  ADD COLUMN jumlah_ulasan INT NULL AFTER rating;
