<?php
declare(strict_types=1);

/** UC-04 Pesan Kamar, UC-15 Batalkan Pemesanan, serta penutupan pemesanan oleh Penjadwal (BR-01, BR-05, BR-06). */
class PemesananService
{
    private PemesananRepository $pemesanan;
    private KamarRepository $kamar;
    private TagihanRepository $tagihan;
    private PembayaranRepository $pembayaran;
    private KamarService $kamarSvc;
    private NotifikasiService $notif;
    private PenggunaRepository $pengguna;

    public function __construct()
    {
        $this->pemesanan = new PemesananRepository();
        $this->kamar = new KamarRepository();
        $this->tagihan = new TagihanRepository();
        $this->pembayaran = new PembayaranRepository();
        $this->kamarSvc = new KamarService();
        $this->notif = new NotifikasiService();
        $this->pengguna = new PenggunaRepository();
    }

    public function daftarPenyewa(int $idPenyewa): array
    {
        return $this->pemesanan->byPenyewa($idPenyewa);
    }

    public function aktifPenyewa(int $idPenyewa): array
    {
        return $this->pemesanan->aktifByPenyewa($idPenyewa);
    }

    public function detail(int $id): ?array
    {
        return $this->pemesanan->detail($id);
    }

    public static function persenDp(): float
    {
        $p = (float)env('DP_PERSEN', '30');
        return ($p > 0 && $p < 100) ? $p : 30.0;
    }

    /** Estimasi untuk ditampilkan pada form (BR-02, BR-04). */
    public function estimasi(array $kamar, ?string $tanggalMasuk = null): array
    {
        $biaya = $this->kamarSvc->biayaEfektif($kamar, $tanggalMasuk ?: date('Y-m-d'));
        $dp = round($biaya * self::persenDp() / 100, 2);
        return ['biaya' => $biaya, 'dp' => $dp, 'pelunasan' => round($biaya - $dp, 2)];
    }

    public function buat(int $idPenyewa, int $idKamar, array $in): int
    {
        $penyewa = $this->pengguna->byId($idPenyewa);
        if (!empty($penyewa['blacklist'])) {
            throw new AppException('Akun Anda masuk daftar hitam karena tunggakan sebelumnya sehingga tidak dapat memesan kamar. Hubungi pengelola kos.');
        }
        $kunjungan = $this->tanggal((string)($in['tanggal_kunjungan'] ?? ''), 'Tanggal kunjungan');
        $masuk = $this->tanggal((string)($in['tanggal_masuk'] ?? ''), 'Tanggal masuk');
        $hariIni = date('Y-m-d');
        if ($kunjungan < $hariIni) {
            throw new AppException('Tanggal kunjungan tidak boleh sebelum hari ini.');
        }
        if ($kunjungan > $masuk) {
            throw new AppException('Tanggal kunjungan harus sebelum atau sama dengan tanggal masuk.');
        }
        $jenis = 'tetap'; // semua sewa bersifat tetap: minimal 1 bulan dan berlanjut tiap bulan
        $durasi = null;

        return Database::transaction(function () use ($idPenyewa, $idKamar, $kunjungan, $masuk, $jenis, $durasi) {
            // Cek ketersediaan + ubah status dalam satu transaksi dengan penguncian baris kamar.
            $kamar = $this->kamar->findForUpdate($idKamar);
            if ($kamar === null) {
                throw new AppException('Kamar tidak ditemukan.');
            }
            if ($kamar['status'] !== 'Tersedia') {
                throw new AppException('Kamar sudah dipesan pihak lain.');
            }
            $now = date('Y-m-d H:i:s');
            $batas = date('Y-m-d H:i:s', strtotime('+24 hours'));
            $est = $this->estimasi($kamar, $masuk);

            $id = $this->pemesanan->create([
                'id_penyewa' => $idPenyewa, 'id_kamar' => $idKamar, 'tanggal_pesan' => $now, 'batas_bayar_dp' => $batas,
                'tanggal_kunjungan' => $kunjungan, 'tanggal_masuk' => $masuk, 'jenis_sewa' => $jenis,
                'durasi_bulan' => $durasi, 'status' => 'Menunggu DP',
            ]);
            $this->kamar->setStatus($idKamar, 'Dipesan');
            $this->tagihan->create([
                'id_pemesanan' => $id, 'jenis' => 'DP', 'periode_ke' => null, 'jumlah' => $est['dp'],
                'tanggal_terbit' => $now, 'jatuh_tempo' => $batas, 'status' => 'Belum Dibayar', 'pengingat_terkirim' => 0,
            ]);
            $this->notif->kirim($idPenyewa, 'tagihan', sprintf(
                'Tagihan DP kamar %s sebesar %s terbit. Bayar dan unggah bukti sebelum %s.',
                $kamar['nomor_kamar'], rupiah($est['dp']), tgl($batas, true)
            ));
            return $id;
        });
    }

    /** UC-15 sisi penyewa. */
    public function batalkan(int $idPenyewa, int $id, string $alasan): void
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw new AppException('Alasan pembatalan wajib diisi.');
        }
        Database::transaction(function () use ($idPenyewa, $id, $alasan) {
            $p = $this->pemesanan->find($id, true);
            if ($p === null || (int)$p['id_penyewa'] !== $idPenyewa) {
                throw new AppException('Pemesanan tidak ditemukan.');
            }
            if (!in_array($p['status'], ['Menunggu DP', 'Menunggu Pelunasan'], true)) {
                throw new AppException('Pemesanan ini tidak dapat dibatalkan.');
            }
            if ($p['status'] === 'Menunggu Pelunasan' && date('Y-m-d') > $p['tanggal_masuk']) {
                throw new AppException('Batas pelunasan sudah lewat; pemesanan akan ditutup otomatis oleh sistem.');
            }
            $pel = $this->tagihan->findByJenis($id, 'Pelunasan');
            if ($pel !== null && $pel['status'] === 'Menunggu Verifikasi') {
                throw new AppException('Pelunasan Anda sedang diverifikasi admin, pembatalan belum dapat dilakukan.');
            }

            $this->pemesanan->update($id, ['status' => 'Dibatalkan', 'alasan_batal' => mb_substr($alasan, 0, 255)]);
            $this->kamar->setStatus((int)$p['id_kamar'], 'Tersedia');
            foreach ($this->tagihan->byPemesanan($id) as $t) {
                if (in_array($t['status'], ['Belum Dibayar', 'Terlambat', 'Menunggu Verifikasi'], true)) {
                    $this->tagihan->update((int)$t['id_tagihan'], ['status' => 'Dibatalkan']);
                }
            }
            // BR-05: DP yang sudah dibayar dikembalikan penuh oleh admin.
            $dp = $this->pembayaran->dpAktif($id);
            if ($dp !== null && in_array($dp['status'], ['Disetujui', 'Menunggu Verifikasi'], true)) {
                $this->pembayaran->update((int)$dp['id_pembayaran'], [
                    'status' => 'Menunggu Pengembalian', 'catatan_admin' => 'Dibatalkan penyewa: ' . mb_substr($alasan, 0, 200),
                ]);
                $this->notif->kirimKeAdmin('pengembalian_dp', sprintf('Pemesanan #%d dibatalkan. Kembalikan DP %s ke penyewa.', $id, rupiah($dp['jumlah'])));
            }
            $this->notif->kirim($idPenyewa, 'pengembalian_dp', $dp !== null
                ? 'Pemesanan dibatalkan. DP Anda akan dikembalikan penuh oleh admin.'
                : 'Pemesanan dibatalkan dan kamar kembali tersedia.');
        });
    }

    /** Penyewa mengajukan berhenti menyewa kosan (notice period, non-refundable, cek kamar & kunci). */
    public function ajukanBerhenti(int $idPenyewa, int $id, array $in): void
    {
        $tglKeluar = $this->tanggal((string)($in['tanggal_keluar'] ?? ''), 'Rencana tanggal keluar');
        if ($tglKeluar < date('Y-m-d')) {
            throw new AppException('Rencana tanggal keluar tidak boleh sebelum hari ini.');
        }
        $alasan = trim((string)($in['alasan'] ?? ''));
        if ($alasan === '') {
            throw new AppException('Alasan berhenti menyewa wajib diisi.');
        }
        if (empty($in['setuju'])) {
            throw new AppException('Anda wajib menyetujui ketentuan berhenti menyewa terlebih dahulu.');
        }
        Database::transaction(function () use ($idPenyewa, $id, $tglKeluar, $alasan) {
            $p = $this->pemesanan->find($id, true);
            if ($p === null || (int)$p['id_penyewa'] !== $idPenyewa) {
                throw new AppException('Pemesanan tidak ditemukan.');
            }
            if ($p['status'] !== 'Aktif') {
                throw new AppException('Hanya sewa yang berstatus Aktif yang dapat diajukan berhenti.');
            }
            if (($p['status_keluar'] ?? null) === 'Diajukan') {
                throw new AppException('Pengajuan berhenti menyewa sudah dikirim sebelumnya.');
            }
            if ($this->tagihan->tertunggakByPemesanan($id) > 0) {
                throw new AppException('Anda masih memiliki tunggakan tagihan yang sudah jatuh tempo. Lunasi terlebih dahulu sebelum mengajukan berhenti menyewa.');
            }
            $this->pemesanan->update($id, [
                'tanggal_keluar_rencana' => $tglKeluar,
                'alasan_keluar' => mb_substr($alasan, 0, 255),
                'status_keluar' => 'Diajukan',
            ]);
            $kamar = $this->kamar->find((int)$p['id_kamar']);
            $u = $this->pengguna->byId($idPenyewa);
            $this->notif->kirimKePeran(
                ['admin', 'pengelola', 'pemilik'],
                'keluar_kos',
                sprintf(
                    'Penyewa %s (Kamar %s) mengajukan berhenti menyewa dengan rencana keluar %s.',
                    $u['nama'] ?? 'Penyewa',
                    $kamar['nomor_kamar'] ?? '-',
                    tgl($tglKeluar)
                )
            );
        });
    }

    public function batalBerhenti(int $idPenyewa, int $id): void
    {
        Database::transaction(function () use ($idPenyewa, $id) {
            $p = $this->pemesanan->find($id, true);
            if ($p === null || (int)$p['id_penyewa'] !== $idPenyewa) {
                throw new AppException('Pemesanan tidak ditemukan.');
            }
            if ($p['status'] !== 'Aktif' || ($p['status_keluar'] ?? null) !== 'Diajukan') {
                throw new AppException('Tidak ada pengajuan berhenti menyewa yang dapat dibatalkan.');
            }
            $this->pemesanan->update($id, [
                'tanggal_keluar_rencana' => null,
                'alasan_keluar' => null,
                'status_keluar' => null,
            ]);
        });
    }

    /** Admin/pengelola mengakhiri sewa (penyewa keluar). Kamar masuk status Maintenance. */
    public function akhiriSewa(int $id, bool $cekKamar = false, bool $cekKunci = false): void
    {
        Database::transaction(function () use ($id, $cekKamar, $cekKunci) {
            $p = $this->pemesanan->find($id, true);
            if ($p === null || $p['status'] !== 'Aktif') {
                throw new AppException('Sewa aktif tidak ditemukan.');
            }
            if (($p['status_keluar'] ?? null) === 'Diajukan' && (!$cekKamar || !$cekKunci)) {
                throw new AppException('Pastikan kondisi kamar sudah dicek dan seluruh kunci/kartu akses sudah dikembalikan sebelum mengakhiri sewa.');
            }
            if ($this->tagihan->tertunggakByPemesanan($id) > 0) {
                throw new AppException('Masih ada tunggakan tagihan yang sudah jatuh tempo. Selesaikan terlebih dahulu.');
            }
            $this->selesaikan($p);
        });
    }

    private function selesaikan(array $p): void
    {
        $idP = (int)$p['id_pemesanan'];
        $upd = ['status' => 'Selesai'];
        if (($p['status_keluar'] ?? null) === 'Diajukan') {
            $upd['status_keluar'] = 'Selesai';
        }
        $this->pemesanan->update($idP, $upd);
        // Batalkan tagihan periode berikutnya yang terbit H-7 tapi belum jatuh tempo.
        foreach ($this->tagihan->byPemesanan($idP) as $t) {
            if ($t['status'] === 'Belum Dibayar' && substr((string)$t['jatuh_tempo'], 0, 10) > date('Y-m-d')) {
                $this->tagihan->update((int)$t['id_tagihan'], ['status' => 'Dibatalkan']);
            }
        }
        $this->kamar->setStatus((int)$p['id_kamar'], 'Maintenance');
        $this->notif->kirim((int)$p['id_penyewa'], 'tagihan', 'Masa sewa Anda telah berakhir. Terima kasih telah menyewa di AmbatuKos.');
    }

    /** Putus sewa sepihak: hanya setelah melewati batas toleransi; kamar dikosongkan dan penyewa masuk blacklist. */
    public function putusSepihak(int $id): void
    {
        Database::transaction(function () use ($id) {
            $p = $this->pemesanan->find($id, true);
            if ($p === null || $p['status'] !== 'Aktif') {
                throw new AppException('Sewa aktif tidak ditemukan.');
            }
            $t = $this->tagihan->tertuaBelumLunasByPemesanan($id);
            $batas = PengaturanService::int('batas_putus_hari');
            $hari = $t === null ? 0 : hari_telat($t['jatuh_tempo']);
            if ($t === null || $hari <= $batas) {
                throw new AppException("Penyewa belum melewati batas toleransi ($batas hari keterlambatan).");
            }
            $alasan = "Putus sewa sepihak: menunggak $hari hari";
            $this->pemesanan->update($id, ['status' => 'Selesai', 'alasan_batal' => $alasan]);
            $this->kamar->setStatus((int)$p['id_kamar'], 'Maintenance');
            $this->pengguna->update((int)$p['id_penyewa'], ['blacklist' => 1, 'catatan_blacklist' => $alasan]);
            $this->notif->kirim((int)$p['id_penyewa'], 'tagihan', 'Sewa Anda diputus sepihak karena tunggakan melewati batas toleransi. Akun Anda masuk daftar hitam; tunggakan tetap harus dilunasi.');
        });
    }

    // ---------- Dipanggil Penjadwal (UC-11) ----------

    public function kedaluwarsakanDp(): int
    {
        $n = 0;
        foreach ($this->pemesanan->dpKedaluwarsa(date('Y-m-d H:i:s')) as $row) {
            $id = (int)$row['id_pemesanan'];
            $n += (int)Database::transaction(function () use ($id) {
                $p = $this->pemesanan->find($id, true);
                $dp = $this->tagihan->findByJenis($id, 'DP');
                if ($p === null || $p['status'] !== 'Menunggu DP' || $dp === null || $dp['status'] !== 'Belum Dibayar') {
                    return 0;
                }
                $this->pemesanan->update($id, ['status' => 'Kedaluwarsa']);
                $this->tagihan->update((int)$dp['id_tagihan'], ['status' => 'Dibatalkan']);
                $this->kamar->setStatus((int)$p['id_kamar'], 'Tersedia');
                $this->notif->kirim((int)$p['id_penyewa'], 'tagihan', 'Pemesanan kedaluwarsa karena DP tidak dibayar dalam 24 jam. Kamar kembali tersedia.');
                return 1;
            });
        }
        return $n;
    }

    public function kedaluwarsakanPelunasan(): int
    {
        $n = 0;
        foreach ($this->pemesanan->pelunasanKedaluwarsa(date('Y-m-d H:i:s')) as $row) {
            $id = (int)$row['id_pemesanan'];
            $n += (int)Database::transaction(function () use ($id) {
                $p = $this->pemesanan->find($id, true);
                $pel = $this->tagihan->findByJenis($id, 'Pelunasan');
                if ($p === null || $p['status'] !== 'Menunggu Pelunasan' || $pel === null || $pel['status'] === 'Menunggu Verifikasi' || $pel['status'] === 'Lunas') {
                    return 0;
                }
                $this->pemesanan->update($id, ['status' => 'Kedaluwarsa']);
                $this->tagihan->update((int)$pel['id_tagihan'], ['status' => 'Dibatalkan']);
                $this->kamar->setStatus((int)$p['id_kamar'], 'Tersedia');
                $dp = $this->pembayaran->dpAktif($id);
                if ($dp !== null && $dp['status'] === 'Disetujui') {
                    $this->pembayaran->update((int)$dp['id_pembayaran'], ['status' => 'Hangus', 'catatan_admin' => 'Pelunasan tidak dibayar sampai tanggal masuk (BR-06).']);
                }
                $this->notif->kirim((int)$p['id_penyewa'], 'tagihan', 'Pemesanan kedaluwarsa karena pelunasan tidak dibayar sampai tanggal masuk. DP berstatus hangus.');
                return 1;
            });
        }
        return $n;
    }

    /** Sewa sementara berakhir pada tanggal mulai + durasi bulan (BR-11). */
    public function selesaikanSewaSementara(): int
    {
        $tagihanSvc = new TagihanService();
        $n = 0;
        foreach ($this->pemesanan->aktifSementara() as $p) {
            $akhir = $tagihanSvc->hitungJatuhTempo((string)$p['tanggal_mulai_sewa'], (int)$p['durasi_bulan']);
            if (date('Y-m-d') >= $akhir) {
                Database::transaction(fn() => $this->selesaikan($p));
                $n++;
            }
        }
        return $n;
    }

    private function tanggal(string $v, string $label): string
    {
        $d = DateTime::createFromFormat('Y-m-d', $v);
        if ($d === false || $d->format('Y-m-d') !== $v) {
            throw new AppException("$label tidak valid.");
        }
        return $v;
    }
}
