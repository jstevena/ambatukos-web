<?php
declare(strict_types=1);

/**
 * Email notifikasi (opsional, khusus penyewa). Email hanya dikirim ke alamat yang sudah dikonfirmasi, melalui antrean
 * tabel email_antrian yang diproses penjadwal, sehingga halaman web tidak menunggu SMTP.
 * Jenis notifikasi yang dikirim lewat email: tagihan, verifikasi pembayaran, dan pengingat jatuh tempo.
 */
class EmailService
{
    public const JENIS_EMAIL = ['tagihan', 'verifikasi', 'pengingat'];

    /** Pengirim latar belakang sudah dipicu pada permintaan web ini (cukup sekali per permintaan). */
    private static bool $dipicu = false;

    private const SUBJEK = [
        'tagihan' => 'Informasi tagihan',
        'verifikasi' => 'Pembaruan verifikasi pembayaran',
        'pengingat' => 'Pengingat tagihan',
    ];

    private const CATATAN = 'Email ini dikirim otomatis karena Anda mencantumkan email di AmbatuKos. Email dapat digunakan untuk login dan akan digunakan juga untuk mengirim notifikasi pembayaran, jatuh tempo, dan persetujuan pembayaran. Anda dapat mengubah atau menghapus email kapan saja di menu Akun Saya.';

    public static function aktif(): bool
    {
        return env('SMTP_HOST') !== null && env('MAIL_FROM') !== null;
    }

    /** Alamat dasar aplikasi untuk tautan di email (atur APP_URL di .env agar benar saat dikirim penjadwal). */
    public static function appUrl(): string
    {
        $u = env('APP_URL');
        return $u !== null ? rtrim($u, '/') : 'https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    /** null = kosong; melempar AppException bila format tidak valid. */
    public static function normalisasi(string $email): ?string
    {
        $e = strtolower(trim($email));
        if ($e === '') {
            return null;
        }
        if (mb_strlen($e) > 100 || filter_var($e, FILTER_VALIDATE_EMAIL) === false) {
            throw new AppException('Format email tidak valid.');
        }
        return $e;
    }

    public function info(int $idPengguna): array
    {
        $u = (new PenggunaRepository())->byId($idPengguna);
        return ['email' => $u['email'] ?? null, 'terverifikasi' => !empty($u['email_terverifikasi']), 'smtp' => self::aktif()];
    }

    /** Pastikan email belum dipakai akun lain (dipakai sebelum membuat akun). */
    public function pastikanBelumDipakai(string $email, ?int $kecualiId = null): void
    {
        $lain = (new PenggunaRepository())->byEmail($email);
        if ($lain !== null && (int)$lain['id_pengguna'] !== (int)$kecualiId) {
            throw new AppException('Email sudah dipakai akun lain.');
        }
    }

    /** Email yang dipegang akun lain tetapi BELUM dikonfirmasi dilepas, agar pemilik sah (terverifikasi Google) dapat memakainya. */
    public function bebaskanEmailBelumTerverifikasi(string $email, ?int $kecualiId = null): void
    {
        Database::exec(
            'UPDATE pengguna SET email = NULL, email_token = NULL WHERE email = ? AND email_terverifikasi = 0 AND id_pengguna <> ?',
            [$email, (int)$kecualiId]
        );
    }

    /** Pasang/ubah email penyewa lalu kirim email terima kasih + konfirmasi. $konteks: 'daftar' atau 'profil'. */
    public function pasang(int $idPengguna, string $email, string $konteks): void
    {
        $repo = new PenggunaRepository();
        $u = $repo->byId($idPengguna);
        if ($u === null || $u['peran'] !== 'penyewa') {
            throw new AppException('Email notifikasi hanya untuk akun penyewa.');
        }
        $email = self::normalisasi($email) ?? throw new AppException('Email tidak boleh kosong.');
        $this->pastikanBelumDipakai($email, $idPengguna);
        if (($u['email'] ?? null) === $email && !empty($u['email_terverifikasi'])) {
            throw new AppException('Email ini sudah terdaftar dan terverifikasi.');
        }
        $token = bin2hex(random_bytes(16));
        try {
            $repo->update($idPengguna, ['email' => $email, 'email_terverifikasi' => 0, 'email_token' => $token]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('Email sudah dipakai akun lain.');
            }
            throw $e;
        }
        $this->antrikanSambutan((string)$u['nama'], $email, $token, $konteks);
    }

    public function hapus(int $idPengguna): void
    {
        (new PenggunaRepository())->update($idPengguna, ['email' => null, 'email_terverifikasi' => 0, 'email_token' => null]);
    }

    /** Pendaftaran lewat Google: email sudah terverifikasi oleh Google, cukup kirim ucapan terima kasih. */
    public function sambutanGoogle(string $nama, string $email): void
    {
        $this->antrikanSambutan($nama, $email, null, 'daftar');
    }

    /** @return array|null pengguna yang berhasil dikonfirmasi */
    public function verifikasi(string $token): ?array
    {
        if (preg_match('/^[a-f0-9]{32}$/', $token) !== 1) {
            return null;
        }
        $repo = new PenggunaRepository();
        $u = $repo->byEmailToken($token);
        if ($u === null) {
            return null;
        }
        $repo->update((int)$u['id_pengguna'], ['email_terverifikasi' => 1, 'email_token' => null]);
        return $u;
    }

    /** Dipanggil NotifikasiService: antrikan email bila jenis sesuai dan penyewa punya email terverifikasi. Tidak pernah melempar galat. */
    public function notifikasiKePengguna(int $idPengguna, string $jenis, string $pesan): void
    {
        if (!self::aktif() || !in_array($jenis, self::JENIS_EMAIL, true)) {
            return;
        }
        try {
            $u = (new PenggunaRepository())->byId($idPengguna);
            if ($u === null || $u['peran'] !== 'penyewa' || empty($u['email']) || empty($u['email_terverifikasi'])) {
                return;
            }
            $judul = self::SUBJEK[$jenis];
            [$teks, $html] = self::render($judul, ['Halo ' . $u['nama'] . ',', $pesan], ['Buka AmbatuKos', self::appUrl() . '/pembayaran'], self::CATATAN);
            $this->antrikan($idPengguna, (string)$u['email'], $judul . ' - AmbatuKos', $teks, $html);
        } catch (Throwable $e) {
            error_log('[Email] notifikasi: ' . $e->getMessage());
        }
    }

    // ---------------- Antrean & pengiriman ----------------

    /** Kirim email yang menunggu (dipanggil penjadwal). @return int jumlah terkirim */
    public function kirimAntrian(int $maks = 20): int
    {
        $mailer = SmtpMailer::dariEnv();
        if ($mailer === null) {
            return 0;
        }
        $sekarang = date('Y-m-d H:i:s');
        Database::exec("UPDATE email_antrian SET status = 'Menunggu' WHERE status = 'Mengirim' AND diproses < ?", [date('Y-m-d H:i:s', strtotime('-15 minutes'))]);
        Database::exec("DELETE FROM email_antrian WHERE status = 'Terkirim' AND dikirim < ?", [date('Y-m-d H:i:s', strtotime('-30 days'))]);

        $terkirim = 0;
        foreach (Database::all("SELECT id_email FROM email_antrian WHERE status = 'Menunggu' AND percobaan < 3 ORDER BY id_email LIMIT " . (int)$maks) as $b) {
            $id = (int)$b['id_email'];
            if (Database::exec("UPDATE email_antrian SET status = 'Mengirim', diproses = ? WHERE id_email = ? AND status = 'Menunggu'", [$sekarang, $id]) !== 1) {
                continue; // diambil proses lain
            }
            $e = Database::one('SELECT * FROM email_antrian WHERE id_email = ?', [$id]);
            try {
                $mailer->kirim((string)$e['ke'], (string)$e['subjek'], (string)$e['isi_teks'], $e['isi_html'] !== null ? (string)$e['isi_html'] : null);
                Database::exec("UPDATE email_antrian SET status = 'Terkirim', dikirim = ?, galat = NULL WHERE id_email = ?", [date('Y-m-d H:i:s'), $id]);
                $terkirim++;
            } catch (Throwable $ex) {
                $p = (int)$e['percobaan'] + 1;
                Database::exec(
                    'UPDATE email_antrian SET status = ?, percobaan = ?, galat = ? WHERE id_email = ?',
                    [$p >= 3 ? 'Gagal' : 'Menunggu', $p, mb_substr($ex->getMessage(), 0, 250), $id]
                );
                error_log('[Email] gagal #' . $id . ': ' . $ex->getMessage());
                if (str_starts_with($ex->getMessage(), 'Tidak dapat terhubung')) {
                    break; // SMTP tidak terjangkau: coba lagi pada putaran berikutnya
                }
            }
        }
        return $terkirim;
    }

    private function antrikan(?int $idPengguna, string $ke, string $subjek, string $teks, ?string $html): void
    {
        Database::exec(
            "INSERT INTO email_antrian (id_pengguna, ke, subjek, isi_teks, isi_html, status, percobaan, dibuat) VALUES (?, ?, ?, ?, ?, 'Menunggu', 0, ?)",
            [$idPengguna, $ke, mb_substr($subjek, 0, 200), $teks, $html, date('Y-m-d H:i:s')]
        );
        self::picuPengirim();
    }

    /**
     * Kirim sekarang tanpa menunggu penjadwal: jalankan scripts/kirim-email.php di latar belakang (tidak menahan halaman).
     * Jeda 2 detik memberi waktu transaksi database yang sedang berjalan untuk selesai. Bila exec() dinonaktifkan atau
     * gagal, penjadwal tetap mengirim pada putaran berikutnya.
     */
    private static function picuPengirim(): void
    {
        if (self::$dipicu || PHP_SAPI === 'cli' || !self::aktif() || !function_exists('exec')) {
            return;
        }
        self::$dipicu = true;
        $php = is_executable('/usr/local/bin/php') ? '/usr/local/bin/php' : 'php';
        $perintah = 'sleep 2; ' . escapeshellarg($php) . ' ' . escapeshellarg(BASE_PATH . '/scripts/kirim-email.php');
        @exec('nohup sh -c ' . escapeshellarg($perintah) . ' > /dev/null 2>&1 &');
    }

    private function antrikanSambutan(string $nama, string $email, ?string $token, string $konteks): void
    {
        if (!self::aktif()) {
            return;
        }
        $daftar = $konteks === 'daftar';
        $subjek = $daftar ? 'Terima kasih sudah mendaftar di AmbatuKos' : 'Terima kasih sudah mencantumkan email di AmbatuKos';
        $para = ['Halo ' . $nama . ','];
        $para[] = $daftar ? 'Terima kasih sudah mendaftar di AmbatuKos.' : 'Terima kasih sudah mencantumkan email pada akun AmbatuKos Anda.';
        $para[] = 'Email ini dapat digunakan untuk login dan akan digunakan juga untuk mengirim notifikasi pembayaran, pengingat jatuh tempo, dan persetujuan pembayaran. Pencantuman email bersifat opsional dan tidak dipakai untuk promosi.';
        $tombol = null;
        if ($token !== null) {
            $para[] = 'Konfirmasi alamat email ini agar dapat dipakai untuk login dan menerima notifikasi:';
            $tombol = ['Konfirmasi email', self::appUrl() . '/email/verifikasi/' . $token];
        } else {
            $para[] = 'Email Anda sudah terverifikasi melalui Google, sehingga dapat dipakai untuk login dan notifikasi akan dikirim ke alamat ini.';
        }
        $para[] = 'Jika Anda tidak merasa melakukan ini, abaikan email ini.';
        [$teks, $html] = self::render($subjek, $para, $tombol, self::CATATAN);
        $this->antrikan(null, $email, $subjek, $teks, $html);
    }

    /** @return array{0: string, 1: string} [teks, html] */
    private static function render(string $judul, array $paragraf, ?array $tombol, string $catatan): array
    {
        $teks = implode("\n\n", $paragraf);
        if ($tombol !== null) {
            $teks .= "\n\n" . $tombol[0] . ': ' . $tombol[1];
        }
        $teks .= "\n\n--\nAmbatuKos\n" . $catatan . "\n";

        $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $isi = '';
        foreach ($paragraf as $p) {
            $isi .= '<p style="margin:0 0 14px;line-height:1.6">' . nl2br($esc($p)) . '</p>';
        }
        if ($tombol !== null) {
            $isi .= '<p style="margin:20px 0"><a href="' . $esc($tombol[1]) . '" style="background:#7a5cdb;color:#ffffff;text-decoration:none;padding:11px 22px;border-radius:999px;font-weight:bold;display:inline-block">' . $esc($tombol[0]) . '</a></p>';
        }
        $html = '<!doctype html><html lang="id"><body style="margin:0;background:#f4f2fa;padding:24px;font-family:Arial,Helvetica,sans-serif;color:#1b1830">'
            . '<div style="max-width:520px;margin:0 auto;background:#ffffff;border-radius:16px;padding:28px">'
            . '<div style="font-size:20px;font-weight:bold;color:#7a5cdb;margin-bottom:6px">AmbatuKos</div>'
            . '<h3 style="margin:0 0 18px;font-size:16px">' . $esc($judul) . '</h3>' . $isi
            . '<p style="margin:24px 0 0;font-size:12px;line-height:1.5;color:#6c6885">' . $esc($catatan) . '</p>'
            . '</div></body></html>';
        return [$teks, $html];
    }
}
