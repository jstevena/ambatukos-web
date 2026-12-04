<?php
declare(strict_types=1);

/**
 * Mode demo (DEMO_MODE=true di .env). Akun penyewa demo dibuat KOSONG; penyewa memesan kamar lewat alur biasa.
 * Panel demo lalu menggeser tanggal/status pada SEWA YANG DIPILIH untuk menyimulasikan jatuh tempo,
 * dan menjalankan penjadwal sungguhan. Hanya admin dan pemilik.
 */
class DemoService
{
    public const USERNAME = 'demo_penyewa';
    public const PASSWORD = 'Demo12345';
    private const KAMAR_LAMA = 'DEMO'; // kamar rekaan dari versi demo sebelumnya (dibersihkan bila masih ada)

    /** key => [grup, label, hasil yang diharapkan, status pemesanan yang dibutuhkan]. Angka denda mengikuti Pengaturan Denda. */
    public const SKENARIO = [
        'b:-3' => ['Tagihan bulanan', 'H-3 (3 hari sebelum jatuh tempo)', 'Notifikasi pengingat H-3; status "Menunggu Pembayaran"; denda Rp0.', 'Aktif'],
        'b:-1' => ['Tagihan bulanan', 'H-1 (besok jatuh tempo)', 'Notifikasi pengingat "BESOK (H-1)".', 'Aktif'],
        'b:0' => ['Tagihan bulanan', 'Hari H (jatuh tempo hari ini)', 'Notifikasi "HARI INI"; status "Jatuh Tempo Hari Ini".', 'Aktif'],
        'b:1' => ['Tagihan bulanan', 'H+1 (masa tenggang)', 'Status "Terlambat (Masa Tenggang)"; denda Rp0; notifikasi keterlambatan.', 'Aktif'],
        'b:3' => ['Tagihan bulanan', 'H+3 (akhir masa tenggang)', 'Masih "Masa Tenggang"; denda tetap Rp0.', 'Aktif'],
        'b:4' => ['Tagihan bulanan', 'H+4 (denda mulai)', 'Status "Terlambat (Denda Berjalan)"; denda hari pertama.', 'Aktif'],
        'b:8' => ['Tagihan bulanan', 'H+8 (menunggak)', 'Status "Menunggak"; banner Prioritas Tagih Langsung di dashboard admin; akun penyewa: peringatan keras dan keluhan dikunci.', 'Aktif'],
        'b:15' => ['Tagihan bulanan', 'H+15 (lewat batas toleransi)', 'Tombol "Putus Sewa Sepihak" muncul di menu Penyewa Belum Bayar (admin).', 'Aktif'],
        'terbit' => ['Penerbitan tagihan', 'Tagihan berikutnya terbit otomatis (H-7)', 'Tagihan periode berikutnya terbit dengan jatuh tempo 7 hari lagi; penyewa dapat notifikasi. Tanggal mulai sewa pemesanan ini disesuaikan.', 'Aktif'],
        'janji:diajukan' => ['Janji bayar', 'Janji bayar diajukan (terlambat 10 hari)', 'Setujui/tolak di menu Penyewa Belum Bayar (admin). Denda sudah berjalan.', 'Aktif'],
        'janji:disetujui' => ['Janji bayar', 'Janji bayar disetujui (denda dijeda)', 'Denda tidak bertambah sampai tanggal janji; tampil "Janji bayar disetujui".', 'Aktif'],
        'dp' => ['DP & pelunasan', 'DP tidak dibayar 24 jam', 'Pemesanan menjadi "Kedaluwarsa", tagihan DP dibatalkan, kamar kembali Tersedia.', 'Menunggu DP'],
        'pelunasan' => ['DP & pelunasan', 'Pelunasan lewat tanggal masuk', 'Pemesanan "Kedaluwarsa", pembayaran DP berstatus "Hangus", kamar kembali Tersedia.', 'Menunggu Pelunasan'],
    ];

    public static function aktif(): bool
    {
        return strtolower((string)env('DEMO_MODE', 'false')) === 'true';
    }

    public static function bolehAkses(): bool
    {
        return self::aktif() && Auth::check() && in_array(Auth::role(), ['admin', 'pemilik'], true);
    }

    // ---------------- Akun demo ----------------

    public function akunDemo(): ?array
    {
        return (new PenggunaRepository())->byUsername(self::USERNAME);
    }

    /** Akun penyewa demo KOSONG: tanpa kamar dan tanpa tagihan. */
    public function buatAkunDemo(): void
    {
        if ($this->akunDemo() !== null) {
            throw new AppException('Akun penyewa demo sudah ada.');
        }
        (new PenggunaRepository())->create([
            'nama' => 'Demo Penyewa', 'username' => self::USERNAME, 'password_hash' => password_hash(self::PASSWORD, PASSWORD_DEFAULT),
            'no_hp' => '+6281200009999', 'nik' => '3200000000009999', 'peran' => 'penyewa', 'status_akun' => 'aktif',
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /** Kosongkan akun demo: hapus semua pemesanan, tagihan, pembayaran, keluhan, dan notifikasinya; kamar dibebaskan. */
    public function kosongkanAkunDemo(): void
    {
        $berkas = [];
        Database::transaction(function () use (&$berkas) {
            $this->bersihkanKamarLama();
            $u = $this->akunDemo();
            if ($u === null) {
                return;
            }
            $idU = (int)$u['id_pengguna'];
            foreach (Database::all(
                'SELECT pb.bukti_transfer FROM pembayaran pb JOIN tagihan t ON t.id_tagihan = pb.id_tagihan
                   JOIN pemesanan p ON p.id_pemesanan = t.id_pemesanan WHERE p.id_penyewa = ?', [$idU]
            ) as $r) {
                $berkas[] = (string)$r['bukti_transfer'];
            }
            $kamar = new KamarRepository();
            foreach (Database::all("SELECT id_kamar FROM pemesanan WHERE id_penyewa = ? AND status IN ('Menunggu DP','Menunggu Pelunasan','Aktif')", [$idU]) as $r) {
                $kamar->setStatus((int)$r['id_kamar'], 'Tersedia');
            }
            $in = '(SELECT t.id_tagihan FROM tagihan t JOIN pemesanan p ON p.id_pemesanan = t.id_pemesanan WHERE p.id_penyewa = ?)';
            Database::exec("DELETE FROM janji_bayar WHERE id_tagihan IN $in", [$idU]);
            Database::exec("DELETE FROM tagihan_denda WHERE id_tagihan IN $in", [$idU]);
            Database::exec("DELETE FROM pembayaran WHERE id_tagihan IN $in", [$idU]);
            Database::exec('DELETE FROM tagihan WHERE id_pemesanan IN (SELECT id_pemesanan FROM pemesanan WHERE id_penyewa = ?)', [$idU]);
            Database::exec('DELETE FROM keluhan WHERE id_penyewa = ?', [$idU]);
            Database::exec('DELETE FROM pemesanan WHERE id_penyewa = ?', [$idU]);
            Database::exec('DELETE FROM notifikasi WHERE id_pengguna = ?', [$idU]);
            Database::exec('UPDATE pengguna SET blacklist = 0, catatan_blacklist = NULL WHERE id_pengguna = ?', [$idU]);
        });
        $fh = new FileStorageHandler();
        foreach ($berkas as $b) {
            $fh->hapus($b);
        }
    }

    public function hapusAkunDemo(): void
    {
        $this->kosongkanAkunDemo();
        $u = $this->akunDemo();
        if ($u !== null) {
            Database::exec('DELETE FROM pengguna WHERE id_pengguna = ?', [(int)$u['id_pengguna']]);
        }
    }

    // ---------------- Pilihan & status ----------------

    /** Penyewa aktif yang dapat dipilih; akun demo ditaruh paling atas. */
    public function daftarPenyewa(): array
    {
        return Database::all(
            "SELECT id_pengguna, nama, username FROM pengguna
              WHERE peran = 'penyewa' AND status_akun = 'aktif' AND username NOT LIKE 'terhapus\\\\_%'
              ORDER BY (username = ?) DESC, created_at DESC, nama LIMIT 200",
            [self::USERNAME]
        );
    }

    /** Sewa/pemesanan penyewa yang masih berjalan (dapat disimulasikan). */
    public function daftarPemesanan(int $idPenyewa): array
    {
        return Database::all(
            "SELECT p.id_pemesanan, p.status, p.tanggal_masuk, p.tanggal_mulai_sewa, k.nomor_kamar
               FROM pemesanan p JOIN kamar k ON k.id_kamar = p.id_kamar
              WHERE p.id_penyewa = ? AND p.status IN ('Menunggu DP','Menunggu Pelunasan','Aktif')
              ORDER BY p.id_pemesanan DESC",
            [$idPenyewa]
        );
    }

    public function status(int $idPemesanan): ?array
    {
        $p = (new PemesananRepository())->find($idPemesanan);
        if ($p === null) {
            return null;
        }
        $idU = (int)$p['id_penyewa'];
        $u = (new PenggunaRepository())->byId($idU);
        return [
            'user' => $u, 'kamar' => (new KamarRepository())->find((int)$p['id_kamar']), 'pemesanan' => $p,
            'tagihan' => (new TagihanRepository())->byPemesanan($idPemesanan),
            'pembayaran' => Database::all(
                'SELECT t.jenis, pb.status, pb.jumlah FROM pembayaran pb JOIN tagihan t ON t.id_tagihan = pb.id_tagihan
                  WHERE t.id_pemesanan = ? ORDER BY pb.id_pembayaran', [$idPemesanan]
            ),
            'notif' => (new NotifikasiRepository())->terbaru($idU, 8),
            'menunggak' => (new TagihanService())->menunggak($idU),
            'batasPutus' => PengaturanService::int('batas_putus_hari'),
        ];
    }

    // ---------------- Menjalankan skenario ----------------

    /** @return array{log: string[], nama: string, kamar: string} */
    public function jalankan(string $kunci, int $idPemesanan): array
    {
        if (!isset(self::SKENARIO[$kunci])) {
            throw new AppException('Skenario demo tidak dikenal.');
        }
        $info = ['nama' => '', 'kamar' => ''];
        Database::transaction(function () use ($kunci, $idPemesanan, &$info) {
            $p = (new PemesananRepository())->find($idPemesanan, true);
            if ($p === null) {
                throw new AppException('Pilih sewa yang valid. Penyewa harus memesan kamar dulu lewat akunnya.');
            }
            $butuh = self::SKENARIO[$kunci][3];
            if ($p['status'] !== $butuh) {
                throw new AppException("Skenario ini membutuhkan pemesanan berstatus \"$butuh\" (saat ini: \"{$p['status']}\").");
            }
            $this->terapkan($kunci, $p);
            $u = (new PenggunaRepository())->byId((int)$p['id_penyewa']);
            $k = (new KamarRepository())->find((int)$p['id_kamar']);
            $info = ['nama' => (string)$u['nama'], 'kamar' => (string)$k['nomor_kamar']];
        });
        return ['log' => (new Penjadwal())->jalankan(), 'nama' => $info['nama'], 'kamar' => $info['kamar']];
    }

    public function jalankanPenjadwal(): array
    {
        return (new Penjadwal())->jalankan();
    }

    private function terapkan(string $kunci, array $p): void
    {
        $id = (int)$p['id_pemesanan'];
        $tagihan = new TagihanRepository();
        $now = date('Y-m-d H:i:s');

        if ($kunci === 'dp') {
            $dp = $tagihan->findByJenis($id, 'DP');
            if ($dp === null || $dp['status'] !== 'Belum Dibayar') {
                throw new AppException('Tagihan DP harus berstatus Belum Dibayar (belum ada bukti yang menunggu verifikasi).');
            }
            $lalu = date('Y-m-d H:i:s', strtotime('-1 hour'));
            (new PemesananRepository())->update($id, ['batas_bayar_dp' => $lalu]);
            $tagihan->update((int)$dp['id_tagihan'], ['jatuh_tempo' => $lalu]);
            return;
        }

        if ($kunci === 'pelunasan') {
            $pel = $tagihan->findByJenis($id, 'Pelunasan');
            if ($pel === null || !in_array($pel['status'], ['Belum Dibayar', 'Terlambat'], true)) {
                throw new AppException('Tagihan pelunasan harus berstatus Belum Dibayar (belum ada bukti yang menunggu verifikasi).');
            }
            $tagihan->update((int)$pel['id_tagihan'], ['jatuh_tempo' => self::geser(1) . ' 23:59:59']);
            return;
        }

        if ($kunci === 'terbit') {
            $berikutnya = $tagihan->maxPeriode($id) + 1;
            (new PemesananRepository())->update($id, ['tanggal_mulai_sewa' => $this->mulaiUntuk(self::geser(-7), $berikutnya - 1)]);
            return;
        }

        // Skenario tagihan bulanan (termasuk janji bayar)
        $hari = str_starts_with($kunci, 'janji:') ? 10 : (int)substr($kunci, 2);
        $idT = $this->siapkanTagihanBulanan($p, $hari);
        if (str_starts_with($kunci, 'janji:')) {
            $disetujui = $kunci === 'janji:disetujui';
            (new JanjiBayarRepository())->create([
                'id_tagihan' => $idT, 'id_admin' => $disetujui ? Auth::id() : null, 'tanggal_janji' => self::geser(-3),
                'alasan' => 'Demo: gaji belum cair', 'status' => $disetujui ? 'Disetujui' : 'Diajukan', 'tanggal_ajukan' => $now,
            ]);
        }
    }

    /** Geser jatuh tempo tagihan sewa belum lunas (atau buat tagihan periode berikutnya) ke $hariTelat hari lalu. */
    private function siapkanTagihanBulanan(array $p, int $hariTelat): int
    {
        $repo = new TagihanRepository();
        $id = (int)$p['id_pemesanan'];
        $target = null;
        foreach ($repo->byPemesanan($id) as $t) {
            if (!in_array($t['jenis'], ['Sewa Bulanan', 'Sewa Tahunan'], true)) {
                continue;
            }
            if ($t['status'] === 'Menunggu Verifikasi') {
                throw new AppException('Ada bukti pembayaran sewa yang menunggu verifikasi. Proses dulu di Verifikasi Pembayaran.');
            }
            if ($target === null && in_array($t['status'], ['Belum Dibayar', 'Terlambat'], true)) {
                $target = $t;
            }
        }
        $due = self::geser($hariTelat);
        $jt = $due . ' 23:59:59';
        if ($target === null) {
            $kamar = (new KamarRepository())->find((int)$p['id_kamar']);
            $idT = $repo->create([
                'id_pemesanan' => $id, 'jenis' => 'Sewa Bulanan', 'periode_ke' => $repo->maxPeriode($id) + 1,
                'jumlah' => (new KamarService())->biayaEfektif($kamar, $due),
                'tanggal_terbit' => date('Y-m-d H:i:s', strtotime("$due -7 days 08:00")), 'jatuh_tempo' => $jt,
                'status' => 'Belum Dibayar', 'pengingat_terkirim' => 0,
            ]);
        } else {
            $idT = (int)$target['id_tagihan'];
            $repo->update($idT, ['jatuh_tempo' => $jt, 'status' => 'Belum Dibayar', 'pengingat_terkirim' => 0, 'pengingat_terakhir' => null]);
        }
        Database::exec('DELETE FROM tagihan_denda WHERE id_tagihan = ?', [$idT]);
        Database::exec('DELETE FROM janji_bayar WHERE id_tagihan = ?', [$idT]);
        return $idT;
    }

    /** Tanggal = hari ini dikurangi $telat hari (negatif = masa depan). */
    private static function geser(int $telat): string
    {
        return (new DateTimeImmutable('today'))->modify(($telat >= 0 ? '-' : '+') . abs($telat) . ' days')->format('Y-m-d');
    }

    /** Tanggal mulai sewa agar jatuh tempo (mulai + $bulan bulan) tepat pada $due. */
    private function mulaiUntuk(string $due, int $bulan): string
    {
        $svc = new TagihanService();
        $dasar = (new DateTimeImmutable($due))->modify("-$bulan months");
        for ($d = -4; $d <= 4; $d++) {
            $c = $dasar->modify(($d >= 0 ? '+' : '-') . abs($d) . ' days')->format('Y-m-d');
            if ($svc->hitungJatuhTempo($c, $bulan) === $due) {
                return $c;
            }
        }
        throw new AppException('Tanggal mulai sewa tidak dapat disesuaikan untuk skenario ini pada tanggal sekarang. Coba skenario lain.');
    }

    /** Membersihkan kamar rekaan "DEMO" dari versi demo sebelumnya, bila masih ada. */
    private function bersihkanKamarLama(): void
    {
        $k = (new KamarRepository())->byNomor(self::KAMAR_LAMA);
        if ($k === null) {
            return;
        }
        $idK = (int)$k['id_kamar'];
        $in = '(SELECT t.id_tagihan FROM tagihan t JOIN pemesanan p ON p.id_pemesanan = t.id_pemesanan WHERE p.id_kamar = ?)';
        Database::exec("DELETE FROM janji_bayar WHERE id_tagihan IN $in", [$idK]);
        Database::exec("DELETE FROM tagihan_denda WHERE id_tagihan IN $in", [$idK]);
        Database::exec("DELETE FROM pembayaran WHERE id_tagihan IN $in", [$idK]);
        Database::exec('DELETE FROM tagihan WHERE id_pemesanan IN (SELECT id_pemesanan FROM pemesanan WHERE id_kamar = ?)', [$idK]);
        Database::exec('DELETE FROM keluhan WHERE id_kamar = ?', [$idK]);
        Database::exec('DELETE FROM pemesanan WHERE id_kamar = ?', [$idK]);
        Database::exec('DELETE FROM pengumuman_sewa WHERE id_kamar = ?', [$idK]);
        Database::exec('DELETE FROM kamar_foto WHERE id_kamar = ?', [$idK]);
        Database::exec('DELETE FROM kamar WHERE id_kamar = ?', [$idK]);
    }
}
