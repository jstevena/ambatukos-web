<?php
declare(strict_types=1);

$r = new Router();
$P = ['penyewa'];
$A = ['admin'];
$O = ['pemilik'];
$AO = ['admin', 'pemilik'];
$AP = ['admin', 'pengelola'];
$AOP = ['admin', 'pemilik', 'pengelola'];
$ALL = ['*'];

// Publik
$r->get('/', [HomeController::class, 'index']);
$r->get('/login', [AuthController::class, 'formLogin']);
$r->post('/login', [AuthController::class, 'login']);
$r->get('/daftar', [AuthController::class, 'formRegistrasi']);
$r->post('/daftar', [AuthController::class, 'registrasi']);
$r->get('/auth/google', [GoogleAuthController::class, 'mulai']);
$r->get('/auth/google/callback', [GoogleAuthController::class, 'callback']);
$r->get('/daftar/google', [GoogleAuthController::class, 'formLengkapi']);
$r->post('/daftar/google', [GoogleAuthController::class, 'simpanLengkapi']);
$r->post('/logout', [AuthController::class, 'logout'], $ALL);
$r->get('/kamar', [KamarController::class, 'index']);
$r->get('/kamar/{id}', [KamarController::class, 'show']);

// Dashboard per peran
$r->get('/dashboard', [HomeController::class, 'dashboard'], $AOP);
$r->get('/beranda', [HomeController::class, 'beranda'], $P);

// Penyewa: pemesanan & pembayaran
$r->get('/pesan/{id}', [PemesananController::class, 'form'], $P);
$r->post('/pesan/{id}', [PemesananController::class, 'simpan'], $P);
$r->get('/pemesanan', [PemesananController::class, 'saya'], $P);
$r->get('/pemesanan/{id}', [PemesananController::class, 'show'], $P);
$r->post('/pemesanan/{id}/batal', [PemesananController::class, 'batal'], $P);
$r->post('/pemesanan/{id}/berhenti', [PemesananController::class, 'berhenti'], $P);
$r->post('/pemesanan/{id}/batal-berhenti', [PemesananController::class, 'batalBerhenti'], $P);
$r->get('/pembayaran', [PembayaranController::class, 'index'], $P);
$r->get('/pembayaran/upload/{id}', [PembayaranController::class, 'formUnggah'], $P);
$r->post('/pembayaran/upload/{id}', [PembayaranController::class, 'unggah'], $P);

// Berkas bukti (akses dibatasi per peran)
$r->get('/berkas/bukti/{id}', [PembayaranController::class, 'bukti'], $ALL);

// Admin, Pemilik & Pengelola
$r->get('/admin/kamar', [KamarController::class, 'kelola'], $AOP);
$r->get('/admin/kamar/baru', [KamarController::class, 'formBaru'], $AO);
$r->post('/admin/kamar', [KamarController::class, 'simpanBaru'], $AO);
$r->get('/admin/kamar/{id}/ubah', [KamarController::class, 'formUbah'], $AO);
$r->post('/admin/kamar/{id}', [KamarController::class, 'simpanUbah'], $AO);
$r->post('/admin/kamar/{id}/hapus', [KamarController::class, 'hapus'], $AO);
$r->post('/admin/kamar/foto/{id}/hapus', [KamarController::class, 'hapusFoto'], $AO);
$r->post('/admin/kamar/{id}/maintenance', [KamarController::class, 'maintenance'], $AP);
$r->post('/admin/pemesanan/{id}/akhiri', [PemesananController::class, 'akhiri'], $AOP);
$r->get('/admin/verifikasi', [PembayaranController::class, 'verifikasi'], $AP);
$r->get('/admin/verifikasi/{id}', [PembayaranController::class, 'tinjau'], $AP);
$r->post('/admin/verifikasi/{id}/setujui', [PembayaranController::class, 'setujui'], $AP);
$r->post('/admin/verifikasi/{id}/tolak', [PembayaranController::class, 'tolak'], $AP);
$r->post('/admin/pengembalian/{id}', [PembayaranController::class, 'kembalikanDp'], $AP);
$r->get('/admin/belum-bayar', [PembayaranController::class, 'belumBayar'], $A);
$r->get('/admin/pengumuman', [PengumumanSewaController::class, 'admin'], $A);
$r->post('/admin/pengumuman/{id}/umumkan', [PengumumanSewaController::class, 'umumkan'], $A);

// Pemilik & Admin
$r->get('/pemilik/kenaikan-sewa', [PengumumanSewaController::class, 'pemilik'], $AO);
$r->post('/pemilik/kenaikan-sewa', [PengumumanSewaController::class, 'tetapkan'], $AO);
$r->post('/pemilik/kenaikan-sewa/aturan', [PengumumanSewaController::class, 'aturan'], $AO);
$r->post('/pemilik/kenaikan-sewa/{id}/umumkan', [PengumumanSewaController::class, 'umumkanPemilik'], $AO);

// Manajemen pengguna (admin & pemilik)
$r->get('/pengguna', [PenggunaController::class, 'index'], $AO);
$r->post('/pengguna/{id}/hapus', [PenggunaController::class, 'hapus'], $AO);
$r->post('/pengguna/{id}/status', [PenggunaController::class, 'status'], $AO);
$r->get('/pengguna/baru', [PenggunaController::class, 'formBaru'], $AO);
$r->post('/pengguna', [PenggunaController::class, 'simpanBaru'], $AO);
$r->get('/pengguna/{id}/ubah', [PenggunaController::class, 'formUbah'], $AO);
$r->post('/pengguna/{id}/ubah', [PenggunaController::class, 'ubah'], $AO);

// Laporan (hanya pemilik)
$r->get('/laporan', [LaporanController::class, 'index'], $O);
$r->get('/laporan/unduh', [LaporanController::class, 'unduh'], $O);

// Keluhan
$r->get('/keluhan', [KeluhanController::class, 'index'], ['penyewa', 'admin', 'pemilik']);
$r->post('/keluhan', [KeluhanController::class, 'ajukan'], $P);
$r->post('/keluhan/{id}/status', [KeluhanController::class, 'ubahStatus'], $AO);

// Akun saya (semua peran)
$r->get('/akun', [AkunController::class, 'form'], $ALL);
$r->post('/akun/password', [AkunController::class, 'ubahPassword'], $ALL);
$r->post('/akun/atur-password', [AkunController::class, 'aturPassword'], $ALL);
$r->post('/akun/username', [AkunController::class, 'ubahUsername'], $AO);
$r->post('/akun/nama', [AkunController::class, 'ubahNama'], $ALL);
$r->post('/akun/hp', [AkunController::class, 'ubahNoHp'], $ALL);
$r->post('/akun/email', [AkunController::class, 'ubahEmail'], $P);
$r->post('/akun/email/kirim-ulang', [AkunController::class, 'kirimUlangEmail'], $P);
$r->get('/email/verifikasi/{token}', [EmailController::class, 'verifikasi']);

// Notifikasi
$r->get('/notifikasi', [NotifikasiController::class, 'index'], $ALL);
$r->post('/notifikasi/baca-semua', [NotifikasiController::class, 'bacaSemua'], $ALL);
$r->post('/notifikasi/baca/{id}', [NotifikasiController::class, 'baca'], $ALL);

// Fasilitas umum (pemilik & admin) & pengaturan denda (admin)
$r->get('/pemilik/fasilitas', [PengaturanController::class, 'fasilitas'], $AO);
$r->post('/pemilik/fasilitas', [PengaturanController::class, 'simpanFasilitas'], $AO);
$r->get('/admin/denda', [PengaturanController::class, 'denda'], $A);
$r->post('/admin/denda', [PengaturanController::class, 'simpanDenda'], $A);

// Janji bayar
$r->get('/pembayaran/janji/{id}', [JanjiBayarController::class, 'form'], $P);
$r->post('/pembayaran/janji/{id}', [JanjiBayarController::class, 'ajukan'], $P);
$r->post('/admin/janji/{id}/setujui', [JanjiBayarController::class, 'setujui'], $A);
$r->post('/admin/janji/{id}/tolak', [JanjiBayarController::class, 'tolak'], $A);

// Putus sewa sepihak (admin) & blacklist
$r->post('/admin/pemesanan/{id}/putus', [PemesananController::class, 'putus'], $A);
$r->post('/pengguna/{id}/blacklist', [PenggunaController::class, 'blacklist'], $AO);


// Demo Mode (DEMO_MODE=true di .env; admin & pemilik)
$r->get('/demo', [DemoController::class, 'index'], $AO);
$r->post('/demo/skenario', [DemoController::class, 'skenario'], $AO);
$r->post('/demo/penjadwal', [DemoController::class, 'penjadwal'], $AO);
$r->post('/demo/akun', [DemoController::class, 'akun'], $AO);
$r->post('/demo/reset', [DemoController::class, 'reset'], $AO);
$r->post('/demo/hapus', [DemoController::class, 'hapus'], $AO);

return $r;
