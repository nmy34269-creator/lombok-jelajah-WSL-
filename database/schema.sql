CREATE DATABASE IF NOT EXISTS lombok_wisata CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE lombok_wisata;

DROP TABLE IF EXISTS place_photos;
DROP TABLE IF EXISTS toko;
DROP TABLE IF EXISTS wisata;

CREATE TABLE wisata (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sumber_data VARCHAR(20) NOT NULL DEFAULT 'excel',
  status_publikasi ENUM('pending', 'published', 'rejected') NOT NULL DEFAULT 'pending',
  status_tinjauan ENUM('pending', 'reviewed', 'rejected') NOT NULL DEFAULT 'pending',
  no_urut INT NULL,
  nama_wisata VARCHAR(255) NOT NULL,
  kategori VARCHAR(100) NULL,
  kelompok_kategori VARCHAR(100) NULL,
  desa_kelurahan VARCHAR(120) NULL,
  kecamatan VARCHAR(120) NULL,
  kabupaten_kota VARCHAR(120) NULL,
  alamat_lengkap TEXT NULL,
  jam_operasional VARCHAR(150) NULL,
  daya_tarik TEXT NULL,
  lintang DECIMAL(10,7) NULL,
  bujur DECIMAL(10,7) NULL,
  link_gmaps VARCHAR(255) NULL,
  url_gmaps TEXT NULL,
  harga_tiket VARCHAR(150) NULL,
  rating DECIMAL(3,2) NULL,
  jumlah_ulasan INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_wisata_coords (lintang, bujur),
  INDEX idx_wisata_kab (kabupaten_kota),
  INDEX idx_wisata_kat (kategori)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE toko (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sumber_data VARCHAR(20) NOT NULL DEFAULT 'excel',
  status_publikasi ENUM('pending', 'published', 'rejected') NOT NULL DEFAULT 'pending',
  status_tinjauan ENUM('pending', 'reviewed', 'rejected') NOT NULL DEFAULT 'pending',
  query_pencarian VARCHAR(255) NULL,
  nama_toko VARCHAR(255) NOT NULL,
  subtypes VARCHAR(255) NULL,
  kategori VARCHAR(120) NULL,
  tipe_toko VARCHAR(120) NULL,
  telepon VARCHAR(50) NULL,
  website TEXT NULL,
  alamat TEXT NULL,
  jalan VARCHAR(255) NULL,
  kota_kabupaten VARCHAR(120) NULL,
  kecamatan_area VARCHAR(150) NULL,
  provinsi VARCHAR(120) NULL,
  kode_pos VARCHAR(20) NULL,
  negara VARCHAR(100) NULL,
  lintang DECIMAL(10,7) NULL,
  bujur DECIMAL(10,7) NULL,
  rating DECIMAL(3,2) NULL,
  jumlah_ulasan INT NULL,
  status_bisnis VARCHAR(50) NULL,
  jam_buka TEXT NULL,
  kisaran_harga VARCHAR(150) NULL,
  deskripsi TEXT NULL,
  link_gmaps TEXT NULL,
  place_id VARCHAR(150) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_toko_coords (lintang, bujur),
  INDEX idx_toko_kat (kategori)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(64) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  mfa_secret VARCHAR(255) NULL,
  mfa_last_counter BIGINT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE admin_login_attempts (
  username_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ip_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  window_started_at BIGINT UNSIGNED NOT NULL,
  locked_until BIGINT UNSIGNED NULL,
  PRIMARY KEY (username_hash, ip_hash),
  INDEX idx_admin_login_attempts_window (window_started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE place_photos (
  id INT AUTO_INCREMENT PRIMARY KEY,
  place_type ENUM('wisata', 'toko') NOT NULL,
  place_id INT NOT NULL,
  photo_url VARCHAR(2048) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_place_photos_place (place_type, place_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
