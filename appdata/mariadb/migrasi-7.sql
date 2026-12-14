-- Migrasi untuk database yang SUDAH berjalan (aman dijalankan berulang): pengajuan berhenti menyewa oleh penyewa.
ALTER TABLE pemesanan
  ADD COLUMN IF NOT EXISTS tanggal_keluar_rencana DATE NULL,
  ADD COLUMN IF NOT EXISTS alasan_keluar VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS status_keluar ENUM('Diajukan','Selesai') NULL;
