<?php
declare(strict_types=1);
/** Mengisi akun awal dan data demo saat tabel pengguna masih kosong. Aman dijalankan berulang. */
require __DIR__ . '/../app/bootstrap.php';

$pdo = null;
for ($i = 0; $i < 40; $i++) {
    try {
        $pdo = Database::pdo();
        $pdo->query('SELECT 1 FROM pengguna LIMIT 1');
        break;
    } catch (Throwable $e) {
        Database::reset();
        $pdo = null;
        sleep(2);
    }
}
if ($pdo === null) {
    fwrite(STDERR, "[seed] database belum siap\n");
    exit(1);
}

$repo = new PenggunaRepository();
if ($repo->count() > 0) {
    echo "[seed] data sudah ada, dilewati\n";
    exit(0);
}

$now = date('Y-m-d H:i:s');
$buat = static fn(array $d) => $repo->create($d + ['status_akun' => 'aktif', 'created_at' => $now]);

$idPemilik = $buat([
    'nama' => 'Mas Amba', 'username' => 'ambaperrel', 'password_hash' => password_hash(env('SEED_PEMILIK_PASSWORD', 'AmbatukamNGAWI555'), PASSWORD_DEFAULT),
    'no_hp' => '+6281200000001', 'peran' => 'pemilik',
]);
$idAdmin = $buat([
    'nama' => 'Mas Rusdi', 'username' => 'rusdiwijaya', 'password_hash' => password_hash(env('SEED_ADMIN_PASSWORD', 'RusdiBOGOR555'), PASSWORD_DEFAULT),
    'no_hp' => '+6281200000002', 'peran' => 'admin',
]);
$buat([
    'nama' => 'Mas Fuad', 'username' => 'fuadit', 'password_hash' => password_hash(env('SEED_PENGELOLA_PASSWORD', 'FuadNGAWI555'), PASSWORD_DEFAULT),
    'no_hp' => '+6281200000004', 'peran' => 'pengelola',
]);
echo "[seed] akun pemilik, admin & pengelola dibuat\n";

// SEED_PENYEWA & SEED_KAMAR mengatur data contoh secara terpisah.
// Jika belum diisi, nilainya mengikuti SEED_DEMO (kompatibel dengan .env lama).
$aktif = static fn(string $key): bool => strtolower((string)env($key, env('SEED_DEMO', 'true'))) === 'true';

$idRinto = null;
$idDjemi = null;
if ($aktif('SEED_PENYEWA')) {
    $buat([
        'nama' => 'Andi Pratama', 'username' => 'andi', 'password_hash' => password_hash(env('SEED_PENYEWA_PASSWORD', 'penyewa123'), PASSWORD_DEFAULT),
        'no_hp' => '+6281200000003', 'nik' => '3273010101010001', 'peran' => 'penyewa',
    ]);
    $idRinto = $buat([
        'nama' => 'Rinto', 'username' => 'rinto', 'password_hash' => password_hash('rinto123', PASSWORD_DEFAULT),
        'no_hp' => '+6281200000005', 'nik' => '3273010101010002', 'peran' => 'penyewa',
    ]);
    $idDjemi = $buat([
        'nama' => 'Djemi', 'username' => 'djemi', 'password_hash' => password_hash('djemi123', PASSWORD_DEFAULT),
        'no_hp' => '+6281200000006', 'nik' => '3273010101010003', 'peran' => 'penyewa',
    ]);
    echo "[seed] penyewa demo (andi, rinto, djemi) dibuat\n";
}

$kamarIds = [];
if ($aktif('SEED_KAMAR')) {
    $kamar = new KamarRepository();
    $demo = [
        ['101', 9.00, 'Spring bed, bantal & guling, AC, Lemari baju, Meja & kursi kerja', 1200000, null, 'tetap'],
        ['102', 9.00, 'Spring bed, bantal & guling, AC, Lemari baju, Meja & kursi kerja', 1200000, null, 'tetap'],
        ['103', 12.00, 'Spring bed, bantal & guling, AC, Lemari baju, Meja & kursi kerja, Jendela besar', 1400000, null, 'tetap'],
        ['201', 9.00, 'Spring bed, bantal & guling, AC, Lemari baju, Meja & kursi kerja', 1250000, null, 'tetap'],
        ['202', 12.00, 'Spring bed, bantal & guling, AC, Lemari baju, Meja & kursi kerja, Balkon', 1500000, null, 'tetap'],
        ['203', 9.00, 'Spring bed, bantal & guling, AC, Lemari baju, Meja & kursi kerja', 1250000, null, 'tetap'],
    ];
    foreach ($demo as [$no, $luas, $fas, $bulan, $tahun, $jenis]) {
        $kamarIds[$no] = $kamar->create([
            'id_pemilik' => $idPemilik, 'nomor_kamar' => $no, 'luas' => $luas, 'fasilitas' => $fas,
            'biaya_per_bulan' => $bulan, 'biaya_per_tahun' => $tahun, 'jenis_sewa' => $jenis, 'status' => 'Tersedia',
        ]);
    }
    echo "[seed] 6 kamar contoh dibuat\n";
}

if ($idRinto !== null && $idDjemi !== null && isset($kamarIds['101'], $kamarIds['102'])) {
    $pemesananRepo = new PemesananRepository();
    $tagihanRepo = new TagihanRepository();
    $pembayaranRepo = new PembayaranRepository();
    $kamarRepo = new KamarRepository();
    $tahun = date('Y');

    $seedSewa = static function (int $idPenyewa, int $idKamar, string $blnMasuk, int $tglMasuk) use ($pemesananRepo, $tagihanRepo, $pembayaranRepo, $kamarRepo, $idAdmin, $tahun): void {
        $masuk = sprintf('%s-%s-%02d', $tahun, $blnMasuk, $tglMasuk);
        $kunjungan = date('Y-m-d', strtotime($masuk . ' -1 day'));
        $pesan = date('Y-m-d', strtotime($masuk . ' -2 days')) . ' 10:00:00';
        $batasDp = date('Y-m-d H:i:s', strtotime($pesan . ' +24 hours'));

        $idP = $pemesananRepo->create([
            'id_penyewa' => $idPenyewa, 'id_kamar' => $idKamar, 'tanggal_pesan' => $pesan,
            'batas_bayar_dp' => $batasDp, 'tanggal_kunjungan' => $kunjungan, 'tanggal_masuk' => $masuk,
            'jenis_sewa' => 'tetap', 'durasi_bulan' => null, 'tanggal_mulai_sewa' => $masuk, 'status' => 'Aktif',
        ]);
        $kamarRepo->setStatus($idKamar, 'Terisi');

        $tDp = $tagihanRepo->create([
            'id_pemesanan' => $idP, 'jenis' => 'DP', 'periode_ke' => null, 'jumlah' => 360000,
            'tanggal_terbit' => $pesan, 'jatuh_tempo' => $batasDp, 'status' => 'Lunas', 'pengingat_terkirim' => 0,
        ]);
        $pembayaranRepo->create([
            'id_tagihan' => $tDp, 'id_admin' => $idAdmin,
            'tanggal_bayar' => date('Y-m-d', strtotime($pesan)) . ' 13:00:00',
            'jumlah' => 360000, 'bukti_transfer' => 'seed/bukti-dp.jpg',
            'status' => 'Disetujui', 'tanggal_verifikasi' => date('Y-m-d', strtotime($pesan)) . ' 14:00:00',
        ]);

        $tPel = $tagihanRepo->create([
            'id_pemesanan' => $idP, 'jenis' => 'Pelunasan', 'periode_ke' => null, 'jumlah' => 840000,
            'tanggal_terbit' => date('Y-m-d', strtotime($pesan)) . ' 14:00:00',
            'jatuh_tempo' => $masuk . ' 23:59:59', 'status' => 'Lunas', 'pengingat_terkirim' => 0,
        ]);
        $pembayaranRepo->create([
            'id_tagihan' => $tPel, 'id_admin' => $idAdmin,
            'tanggal_bayar' => $masuk . ' 09:00:00', 'jumlah' => 840000,
            'bukti_transfer' => 'seed/bukti-pelunasan.jpg',
            'status' => 'Disetujui', 'tanggal_verifikasi' => $masuk . ' 10:00:00',
        ]);
    };

    // Penyewa bulan Oktober (Rinto - Kamar 101) + pembayaran periode 2 di November
    $seedSewa($idRinto, $kamarIds['101'], '10', 5);
    // Penyewa bulan November (Djemi - Kamar 102)
    $seedSewa($idDjemi, $kamarIds['102'], '11', 10);
    echo "[seed] sewa & pembayaran demo bulan Oktober (rinto) & November (djemi) dibuat\n";
}
