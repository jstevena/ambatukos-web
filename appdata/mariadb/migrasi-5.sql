-- Migrasi untuk database yang SUDAH berjalan (aman dijalankan berulang): email notifikasi.
ALTER TABLE pengguna
  ADD COLUMN IF NOT EXISTS email_terverifikasi TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS email_token VARCHAR(64) NULL,
  ADD UNIQUE INDEX IF NOT EXISTS uq_pengguna_email_token (email_token);

-- Email yang berasal dari Google sudah terverifikasi oleh Google.
UPDATE pengguna SET email_terverifikasi = 1 WHERE google_id IS NOT NULL AND email IS NOT NULL;

CREATE TABLE IF NOT EXISTS email_antrian (
  id_email    INT AUTO_INCREMENT PRIMARY KEY,
  id_pengguna INT NULL,
  ke          VARCHAR(100) NOT NULL,
  subjek      VARCHAR(200) NOT NULL,
  isi_teks    TEXT NOT NULL,
  isi_html    MEDIUMTEXT NULL,
  status      ENUM('Menunggu','Mengirim','Terkirim','Gagal') NOT NULL DEFAULT 'Menunggu',
  percobaan   TINYINT NOT NULL DEFAULT 0,
  galat       VARCHAR(255) NULL,
  dibuat      DATETIME NOT NULL,
  diproses    DATETIME NULL,
  dikirim     DATETIME NULL,
  KEY idx_email_status (status, id_email),
  KEY idx_email_pengguna (id_pengguna)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
