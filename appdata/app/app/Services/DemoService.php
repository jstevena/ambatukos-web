<?php
declare(strict_types=1);

/**
 * Mode demo (DEMO_MODE=true di .env): menyimulasikan seluruh alur jatuh tempo pada data demo yang TERPISAH
 * (penyewa "demo_penyewa" dan kamar "DEMO"), lalu menjalankan penjadwal sungguhan. Hanya admin dan pemilik.
 */
class DemoService
{
    public const USERNAME = 'demo_penyewa';
    public const PASSWORD = 'Demo12345';
    public const KAMAR = 'DEMO';
    private const HARGA = 1200000;
    private const DP = 360000;

    /** key => [grup, label, hasil yang diharapkan]. Angka denda mengikuti Pengaturan Denda. */
    public const SKENARIO = [
        'b:-3' => ['Tagihan bulanan', 'H-3 (3 hari sebelum jatuh tempo)', 'Notifikasi pengingat H-3; status "Menunggu Pembayaran"; denda Rp0.'],
        'b:-1' => ['Tagihan bulanan', 'H-1 (besok jatuh tempo)', 'Notifikasi pengingat "BESOK (H-1)".'],
        'b:0' => ['Tagihan bulanan', 'Hari H (jatuh tempo hari ini)', 'Notifikasi "HARI INI"; status "Jatuh Tempo Hari Ini".'],
        'b:1' => ['Tagihan bulanan', 'H+1 (masa tenggang)', 'Status "Terlambat (Masa Tenggang)"; denda Rp0; notifikasi keterlambatan.'],
        'b:3' => ['Tagihan bulanan', 'H+3 (akhir masa tenggang)', 'Masih "Masa Tenggang"; denda tetap Rp0.'],
        'b:4' => ['Tagihan bulanan', 'H+4 (denda mulai)', 'Status "Terlambat (Denda Berjalan)"; denda hari pertama.'],
        'b:8' => ['Tagihan bulanan', 'H+8 (menunggak)', 'Status "Menunggak"; banner Prioritas Tagih Langsung di dashboard admin; akun penyewa demo: peringatan keras dan keluhan dikunci.'],
        'b:15' => ['Tagihan bulanan', 'H+15 (lewat batas toleransi)', 'Tombol "Putus Sewa Sepihak" muncul di menu Penyewa Belum Bayar (admin).'],
        'terbit' => ['Penerbitan tagihan', 'Tagihan terbit otomatis (H-7)', 'Tagihan "Sewa Bulanan #2" terbit dengan jatuh tempo 7 hari lagi; penyewa dapat notifikasi.'],
        'janji:diajukan' => ['Janji bayar', 'Janji bayar diajukan (terlambat 10 hari)', 'Setujui/tolak di menu Penyewa Belum Bayar (admin). Denda sudah berjalan.'],
        'janji:disetujui' => ['Janji bayar', 'Janji bayar disetujui (denda dijeda)', 'Denda tidak bertambah sampai tanggal janji; tampil "Janji bayar disetujui".'],
        'dp' => ['DP & pelunasan', 'DP tidak dibayar 24 jam', 'Pemesanan menjadi "Kedaluwarsa", tagihan DP dibatalkan, kamar demo kembali Tersedia.'],
        'pelunasan' => ['DP & pelunasan', 'Pelunasan lewat tanggal masuk', 'Pemesanan "Kedaluwarsa", pembayaran DP berstatus "Hangus", kamar demo kembali Tersedia.'],
    ];

    public static function aktif(): bool
    {
        return strtolower((string)env('DEMO_MODE', 'false')) === 'true';
    }

    public static function bolehAkses(): bool
    {
        return self::aktif() && Auth::check() && in_array(Auth::role(), ['admin', 'pemilik'], true);
    }

    /**
     * Siapkan data untuk skenario pada penyewa pilihan ($idPenyewa = 0: penyewa demo bawaan), lalu jalankan penjadwal.
     * Hanya transaksi yang menempel pada kamar DEMO yang diganti; data sewa asli penyewa tidak disentuh.
     *
     * @return array{log: string[], nama: string}
     */
    public function jalankan(string $kunci, int $idPenyewa = 0): array
    {
        if (!isset(self::SKENARIO[$kunci])) {
            throw new AppException('Skenario demo tidak dikenal.');
        }
        $nama = '';
        Database::transaction(function () use ($kunci, $idPenyewa, &$nama) {
            $c = $this->pastikanDasar($idPenyewa);
            $nama = $c['nama'];
            $this->hapusTransaksiKamar((int)$c['id_kamar']);
            $this->bangun($kunci, $c);
        });
        return ['log' => (new Penjadwal())->jalankan(), 'nama' => $nama];
    }

    /** Penyewa aktif yang dapat dipilih (selain akun demo bawaan). */
    public function daftarPenyewa(): array
    {
        return Database::all(
            "SELECT id_pengguna, nama, username FROM pengguna
              WHERE peran = 'penyewa' AND status_akun = 'aktif' AND username <> ? AND username NOT LIKE 'terhapus\\_%'
              ORDER BY created_at DESC, nama LIMIT 200",
            [self::USERNAME]
        );
    }

    public function jalankanPenjadwal(): array
    {
        return (new Penjadwal())->jalankan();
    }

    /** Hapus seluruh data demo (transaksi pada kamar DEMO, kamar DEMO, dan akun demo bawaan). Akun penyewa lain tidak dihapus. */
    public function hapusSemua(): void
    {
        Database::transaction(function () {
            $u = (new PenggunaRepository())->byUsername(self::USERNAME);
            $k = (new KamarRepository())->byNomor(self::KAMAR);
            if ($k !== null) {
                $this->hapusTransaksiKamar((int)$k['id_kamar']);
                Database::exec('DELETE FROM kamar_foto WHERE id_kamar = ?', [(int)$k['id_kamar']]);
                Database::exec('DELETE FROM kamar WHERE id_kamar = ?', [(int)$k['id_kamar']]);
            }
            if ($u !== null) {
                $idU = (int)$u['id_pengguna'];
                Database::exec('DELETE FROM keluhan WHERE id_penyewa = ?', [$idU]);
                Database::exec('DELETE FROM notifikasi WHERE id_pengguna = ?', [$idU]);
                Database::exec('DELETE FROM pengguna WHERE id_pengguna = ?', [$idU]);
            }
        });
    }

    public function status(): array
    {
        $k = (new KamarRepository())->byNomor(self::KAMAR);
        if ($k === null) {
            return ['siap' => false];
        }
        $p = Database::one('SELECT * FROM pemesanan WHERE id_kamar = ? ORDER BY id_pemesanan DESC LIMIT 1', [(int)$k['id_kamar']]);
        if ($p === null) {
            return ['siap' => false, 'kamar' => $k];
        }
        $u = (new PenggunaRepository())->byId((int)$p['id_penyewa']);
        $idU = (int)$p['id_penyewa'];
        return [
            'siap' => true, 'user' => $u, 'kamar' => $k, 'pemesanan' => $p,
            'tagihan' => (new TagihanRepository())->byPemesanan((int)$p['id_pemesanan']),
            'pembayaran' => Database::all(
                'SELECT t.jenis, pb.status, pb.jumlah FROM pembayaran pb JOIN tagihan t ON t.id_tagihan = pb.id_tagihan
                  WHERE t.id_pemesanan = ? ORDER BY pb.id_pembayaran', [(int)$p['id_pemesanan']]
            ),
            'notif' => (new NotifikasiRepository())->terbaru($idU, 8),
            'menunggak' => (new TagihanService())->menunggak($idU),
            'batasPutus' => PengaturanService::int('batas_putus_hari'),
            'akunDemo' => $u !== null && $u['username'] === self::USERNAME,
        ];
    }

    // ------------------------------------------------------------------

    private function pastikanDasar(int $idPenyewa): array
    {
        $penggunaRepo = new PenggunaRepository();
        $kamarRepo = new KamarRepository();
        if ($idPenyewa > 0) {
            $u = $penggunaRepo->byId($idPenyewa);
            if ($u === null || $u['peran'] !== 'penyewa' || $u['status_akun'] !== 'aktif' || str_starts_with((string)$u['username'], 'terhapus_')) {
                throw new AppException('Penyewa yang dipilih tidak valid atau tidak aktif.');
            }
        } else {
            $u = $penggunaRepo->byUsername(self::USERNAME);
            if ($u === null) {
                $id = $penggunaRepo->create([
                    'nama' => 'Demo Penyewa', 'username' => self::USERNAME, 'password_hash' => password_hash(self::PASSWORD, PASSWORD_DEFAULT),
                    'no_hp' => '+6281200009999', 'nik' => '3200000000009999', 'peran' => 'penyewa', 'status_akun' => 'aktif',
                    'created_at' => date('Y-m-d H:i:s'),
                ]);
                $u = $penggunaRepo->byId($id);
            }
        }
        $k = $kamarRepo->byNomor(self::KAMAR);
        if ($k === null) {
            $pemilik = $penggunaRepo->idsByPeran('pemilik');
            if ($pemilik === []) {
                throw new AppException('Akun pemilik belum tersedia.');
            }
            $id = $kamarRepo->create([
                'id_pemilik' => $pemilik[0], 'nomor_kamar' => self::KAMAR, 'luas' => 9, 'fasilitas' => 'Kamar contoh untuk mode demo',
                'biaya_per_bulan' => self::HARGA, 'biaya_per_tahun' => null, 'jenis_sewa' => 'tetap', 'status' => 'Tersedia',
            ]);
            $k = $kamarRepo->find($id);
        }
        return ['id_penyewa' => (int)$u['id_pengguna'], 'id_kamar' => (int)$k['id_kamar'], 'nama' => (string)$u['nama']];
    }

    /** Hapus semua transaksi yang menempel pada kamar DEMO (bukan transaksi lain milik penyewa). */
    private function hapusTransaksiKamar(int $idKamar): void
    {
        if ($idKamar <= 0) {
            return;
        }
        $in = '(SELECT t.id_tagihan FROM tagihan t JOIN pemesanan p ON p.id_pemesanan = t.id_pemesanan WHERE p.id_kamar = ?)';
        Database::exec("DELETE FROM janji_bayar WHERE id_tagihan IN $in", [$idKamar]);
        Database::exec("DELETE FROM tagihan_denda WHERE id_tagihan IN $in", [$idKamar]);
        Database::exec("DELETE FROM pembayaran WHERE id_tagihan IN $in", [$idKamar]);
        Database::exec('DELETE FROM tagihan WHERE id_pemesanan IN (SELECT id_pemesanan FROM pemesanan WHERE id_kamar = ?)', [$idKamar]);
        Database::exec('DELETE FROM keluhan WHERE id_kamar = ?', [$idKamar]);
        Database::exec('DELETE FROM pemesanan WHERE id_kamar = ?', [$idKamar]);
        Database::exec('DELETE FROM pengumuman_sewa WHERE id_kamar = ?', [$idKamar]);
        (new KamarRepository())->setStatus($idKamar, 'Tersedia');
    }

    /** Tanggal = hari ini dikurangi $telat hari (negatif = masa depan). */
    private static function geser(int $telat): string
    {
        return (new DateTimeImmutable('today'))->modify(($telat >= 0 ? '-' : '+') . abs($telat) . ' days')->format('Y-m-d');
    }

    /** Tanggal mulai sewa agar jatuh tempo periode 2 (mulai + 1 bulan) tepat pada $due. */
    private function mulaiUntukJatuhTempo(string $due): string
    {
        $svc = new TagihanService();
        for ($h = 28; $h <= 31; $h++) {
            $m = date('Y-m-d', strtotime("$due -$h days"));
            if ($svc->hitungJatuhTempo($m, 1) === $due) {
                return $m;
            }
        }
        return date('Y-m-d', strtotime("$due -30 days"));
    }

    private function buatPemesanan(array $c, string $status, string $kunjungan, string $masuk, ?string $mulai, string $pesan, string $batasDp): int
    {
        return (new PemesananRepository())->create([
            'id_penyewa' => $c['id_penyewa'], 'id_kamar' => $c['id_kamar'], 'tanggal_pesan' => $pesan, 'batas_bayar_dp' => $batasDp,
            'tanggal_kunjungan' => $kunjungan, 'tanggal_masuk' => $masuk, 'jenis_sewa' => 'tetap', 'durasi_bulan' => null,
            'tanggal_mulai_sewa' => $mulai, 'status' => $status,
        ]);
    }

    private function bangun(string $kunci, array $c): void
    {
        $tagihan = new TagihanRepository();
        $kamar = new KamarRepository();
        $now = date('Y-m-d H:i:s');
        $hariIni = self::geser(0);

        if ($kunci === 'dp') {
            $id = $this->buatPemesanan($c, 'Menunggu DP', self::geser(-3), self::geser(-7), null, date('Y-m-d H:i:s', strtotime('-25 hours')), date('Y-m-d H:i:s', strtotime('-1 hour')));
            $tagihan->create([
                'id_pemesanan' => $id, 'jenis' => 'DP', 'periode_ke' => null, 'jumlah' => self::DP, 'tanggal_terbit' => date('Y-m-d H:i:s', strtotime('-25 hours')),
                'jatuh_tempo' => date('Y-m-d H:i:s', strtotime('-1 hour')), 'status' => 'Belum Dibayar', 'pengingat_terkirim' => 0,
            ]);
            $kamar->setStatus($c['id_kamar'], 'Dipesan');
            return;
        }

        if ($kunci === 'pelunasan') {
            $id = $this->buatPemesanan($c, 'Menunggu Pelunasan', self::geser(6), self::geser(1), null, date('Y-m-d H:i:s', strtotime('-7 days')), date('Y-m-d H:i:s', strtotime('-6 days')));
            $idDp = $tagihan->create([
                'id_pemesanan' => $id, 'jenis' => 'DP', 'periode_ke' => null, 'jumlah' => self::DP, 'tanggal_terbit' => date('Y-m-d H:i:s', strtotime('-7 days')),
                'jatuh_tempo' => date('Y-m-d H:i:s', strtotime('-6 days')), 'status' => 'Lunas', 'pengingat_terkirim' => 0,
            ]);
            // tanggal_verifikasi sengaja NULL agar tidak ikut laporan pendapatan
            (new PembayaranRepository())->create([
                'id_tagihan' => $idDp, 'tanggal_bayar' => date('Y-m-d H:i:s', strtotime('-7 days')), 'jumlah' => self::DP,
                'bukti_transfer' => 'bukti/demo.png', 'status' => 'Disetujui', 'catatan_admin' => 'Data demo',
            ]);
            $tagihan->create([
                'id_pemesanan' => $id, 'jenis' => 'Pelunasan', 'periode_ke' => null, 'jumlah' => self::HARGA - self::DP,
                'tanggal_terbit' => date('Y-m-d H:i:s', strtotime('-6 days')), 'jatuh_tempo' => self::geser(1) . ' 23:59:59',
                'status' => 'Belum Dibayar', 'pengingat_terkirim' => 0,
            ]);
            $kamar->setStatus($c['id_kamar'], 'Dipesan');
            return;
        }

        // Skenario bulanan: sewa Aktif dengan tagihan periode 2
        if ($kunci === 'terbit') {
            $n = -7;
        } elseif (str_starts_with($kunci, 'janji:')) {
            $n = 10;
        } else {
            $n = (int)substr($kunci, 2);
        }
        $due = self::geser($n);
        $mulai = $this->mulaiUntukJatuhTempo($due);
        $id = $this->buatPemesanan($c, 'Aktif', date('Y-m-d', strtotime("$mulai -3 days")), $mulai, $mulai, date('Y-m-d H:i:s', strtotime("$mulai -7 days 10:00")), date('Y-m-d H:i:s', strtotime("$mulai -6 days 10:00")));
        $kamar->setStatus($c['id_kamar'], 'Terisi');
        if ($kunci === 'terbit') {
            return; // tagihan diterbitkan oleh penjadwal
        }
        $idT = $tagihan->create([
            'id_pemesanan' => $id, 'jenis' => 'Sewa Bulanan', 'periode_ke' => 2, 'jumlah' => self::HARGA,
            'tanggal_terbit' => date('Y-m-d H:i:s', strtotime("$due -7 days 08:00")), 'jatuh_tempo' => $due . ' 23:59:59',
            'status' => 'Belum Dibayar', 'pengingat_terkirim' => 0,
        ]);
        if (str_starts_with($kunci, 'janji:')) {
            $disetujui = $kunci === 'janji:disetujui';
            (new JanjiBayarRepository())->create([
                'id_tagihan' => $idT, 'id_admin' => $disetujui ? Auth::id() : null, 'tanggal_janji' => self::geser(-3),
                'alasan' => 'Demo: gaji belum cair', 'status' => $disetujui ? 'Disetujui' : 'Diajukan', 'tanggal_ajukan' => $now,
            ]);
        }
    }
}
