# AmbatuKos

PHP 8.3 (tanpa framework) + MariaDB 11 + Docker.

## Menjalankan
```bash
docker compose up -d --build
```
- Aplikasi: `http://172.20.0.1:8079` (port di-bind ke IP gateway network `ambatukos`, subnet `172.20.0.0/16`). Arahkan reverse proxy/Traefik ke sana, atau ubah `BIND_IP` di `.env` menjadi `127.0.0.1` untuk akses lokal.
- Jika subnet 172.20.0.0/16 bentrok di server Anda, ganti subnet di `docker-compose.yml` dan `BIND_IP`.
- Pengaturan ada di `.env` (ganti password sebelum dipakai sungguhan).

Saat database masih kosong, akun awal dibuat otomatis:

| Peran | Username | Password |
|---|---|---|
| Pemilik Kos | `ambaperrel` | `AmbatukamNGAWI555` |
| Admin | `rusdiwijaya` | `RusdiBOGOR555` |
| Pengelola | `fuadit` | `FuadNGAWI555` |
| Penyewa (demo, Okt) | `rinto` | `rinto123` |
| Penyewa (demo, Nov) | `djemi` | `djemi123` |

Plus 6 kamar contoh serta data sewa/pembayaran demo Oktober (`rinto`) dan November (`djemi`). Gunakan `SEED_DEMO=false` (atau atur `SEED_PENYEWA` / `SEED_KAMAR` secara terpisah) di `.env` untuk mematikan data demo. Reset total: `docker compose down` lalu hapus `appdata/mariadb/data/`.

Untuk database yang sudah berjalan, jalankan file migrasi di `appdata/mariadb/` (`migrasi-6.sql`, `migrasi-7.sql`).

## Peran & Alur Utama
- **Penyewa**: memesan kamar (DP 30% batas 24 jam, pelunasan 70% sebelum/saat tanggal masuk), membayar tagihan bulanan (terbit H-7), mengajukan janji bayar, keluhan, serta **berhenti menyewa** (diblokir bila ada tunggakan jatuh tempo; tagihan bulan berikutnya yang terbit H-7 otomatis dibatalkan saat keluar diselesaikan).
- **Pengelola**: verifikasi pembayaran & pengembalian DP, pengecekan kondisi kamar/kunci saat penyewa keluar, serta mengubah status kamar (`Maintenance` ↔ `Tersedia`).
- **Admin**: mengelola seluruh operasional kos (kamar, tarif, kenaikan sewa & aturan masa pemberitahuan, fasilitas umum, pengguna, keluhan, penunggak/denda) termasuk seluruh tugas pengelola (tanpa laporan pendapatan).
- **Pemilik Kos**: memantau usaha kos, mengelola kamar/kenaikan sewa/fasilitas/pengguna, serta melihat & mengunduh **Laporan Pendapatan** (filter rentang bulan + ekspor Excel `.xls`).

## Struktur (pola `appdata/` seperti johanz-web)
```
docker-compose.yml        x-common-keys, batas cpu/mem, network khusus
appdata/php/              Dockerfile, apache.conf, php.ini, entrypoint.sh
appdata/mariadb/init.sql  skema (semua FK ON DELETE RESTRICT); data/ = volume database (di-gitignore)
appdata/app/              kode aplikasi (di-mount ke /var/www/html)
  public/                 document root (index.php = front controller, assets, uploads/kamar)
  app/Controllers/        lapisan presentasi
  app/Services/           logika bisnis (BR-xx), transaksi
  app/Repositories/       akses data (PDO prepared statement) + FileStorageHandler
  app/Penjadwal.php       proses otomatis UC-11
  app/views/              tampilan responsif
  scheduler/run.php       dijalankan container ambatukos-scheduler
  storage/bukti/          bukti transfer, di luar web root, dilayani via /berkas/bukti/{id} dengan cek peran
```
Jalankan penjadwal manual: `docker compose exec ambatukos-web php scheduler/run.php`