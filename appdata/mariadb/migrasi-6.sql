-- Migrasi untuk database yang SUDAH berjalan (aman dijalankan berulang): peran pengelola & status kamar Maintenance.
ALTER TABLE pengguna
  MODIFY COLUMN peran ENUM('penyewa','admin','pengelola','pemilik') NOT NULL DEFAULT 'penyewa';

ALTER TABLE kamar
  MODIFY COLUMN status ENUM('Tersedia','Dipesan','Terisi','Maintenance') NOT NULL DEFAULT 'Tersedia';
