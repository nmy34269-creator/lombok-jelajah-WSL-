ALTER TABLE admin_users
  ADD COLUMN mfa_secret VARCHAR(255) NULL AFTER password_hash,
  ADD COLUMN mfa_last_counter BIGINT UNSIGNED NULL AFTER mfa_secret;

CREATE TABLE admin_login_attempts (
  username_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ip_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  failed_attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  window_started_at BIGINT UNSIGNED NOT NULL,
  locked_until BIGINT UNSIGNED NULL,
  PRIMARY KEY (username_hash, ip_hash),
  INDEX idx_admin_login_attempts_window (window_started_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
