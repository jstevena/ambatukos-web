<?php
declare(strict_types=1);

/**
 * Klien SMTP minimal tanpa library: SSL implisit (port 465), STARTTLS (587), atau tanpa enkripsi.
 * Otentikasi AUTH LOGIN / AUTH PLAIN. Pesan multipart (teks + HTML) dengan badan base64 UTF-8.
 */
final class SmtpMailer
{
    /** @var resource|null */
    private $fp = null;
    private string $domain;

    public function __construct(
        private string $host,
        private int $port,
        private string $user,
        private string $pass,
        private string $enkripsi,
        private string $dari,
        private string $namaDari,
        private ?string $balasKe = null
    ) {
        $this->domain = substr((string)strrchr($dari, '@'), 1) ?: 'localhost';
    }

    /** Pengaturan dari .env; null bila SMTP belum dikonfigurasi. */
    public static function dariEnv(): ?self
    {
        $host = env('SMTP_HOST');
        $dari = env('MAIL_FROM');
        if ($host === null || $dari === null) {
            return null;
        }
        return new self(
            $host, (int)env('SMTP_PORT', '587'), (string)env('SMTP_USER', ''), (string)env('SMTP_PASS', ''),
            strtolower((string)env('SMTP_ENC', 'tls')), $dari, (string)env('MAIL_FROM_NAME', 'AmbatuKos'), env('MAIL_REPLY_TO')
        );
    }

    public function kirim(string $ke, string $subjek, string $teks, ?string $html = null): void
    {
        $alamat = ($this->enkripsi === 'ssl' ? 'ssl://' : 'tcp://') . $this->host . ':' . $this->port;
        $errno = 0;
        $errstr = '';
        $fp = @stream_socket_client($alamat, $errno, $errstr, 15);
        if ($fp === false) {
            throw new RuntimeException("Tidak dapat terhubung ke SMTP ($errstr)");
        }
        stream_set_timeout($fp, 20);
        $this->fp = $fp;
        try {
            $this->harap([220]);
            $kemampuan = $this->perintah("EHLO {$this->domain}", [250]);
            if ($this->enkripsi === 'tls') {
                $this->perintah('STARTTLS', [220]);
                $metode = STREAM_CRYPTO_METHOD_TLS_CLIENT;
                if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                    $metode |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
                }
                if (!@stream_socket_enable_crypto($fp, true, $metode)) {
                    throw new RuntimeException('Gagal memulai koneksi TLS ke SMTP');
                }
                $kemampuan = $this->perintah("EHLO {$this->domain}", [250]);
            }
            if ($this->user !== '') {
                $this->autentikasi($kemampuan);
            }
            $this->perintah('MAIL FROM:<' . $this->dari . '>', [250]);
            $this->perintah('RCPT TO:<' . $ke . '>', [250, 251]);
            $this->perintah('DATA', [354]);
            $pesan = self::susunPesan($this->dari, $this->namaDari, $ke, $subjek, $teks, $html, $this->balasKe, $this->domain);
            fwrite($fp, preg_replace('/^\./m', '..', $pesan) . "\r\n.\r\n");
            $this->harap([250]);
            try {
                $this->perintah('QUIT', [221]);
            } catch (Throwable) {
                // penutupan sesi tidak kritis
            }
        } finally {
            fclose($fp);
            $this->fp = null;
        }
    }

    /** Menyusun pesan MIME lengkap (dipisahkan agar dapat diuji tanpa jaringan). */
    public static function susunPesan(
        string $dari, string $namaDari, string $ke, string $subjek, string $teks, ?string $html, ?string $balasKe, string $domain
    ): string {
        $batas = 'b' . bin2hex(random_bytes(12));
        $h = [
            'Date: ' . date('r'),
            'From: ' . self::encodeNama($namaDari) . ' <' . str_replace(["\r", "\n"], '', $dari) . '>',
            'To: <' . str_replace(["\r", "\n"], '', $ke) . '>',
            'Subject: ' . self::encodeSubjek($subjek),
            'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
            'MIME-Version: 1.0',
            'Auto-Submitted: auto-generated',
        ];
        if ($balasKe) {
            $h[] = 'Reply-To: <' . str_replace(["\r", "\n"], '', $balasKe) . '>';
        }
        if ($html === null) {
            $h[] = 'Content-Type: text/plain; charset=UTF-8';
            $h[] = 'Content-Transfer-Encoding: base64';
            return implode("\r\n", $h) . "\r\n\r\n" . chunk_split(base64_encode($teks));
        }
        $h[] = 'Content-Type: multipart/alternative; boundary="' . $batas . '"';
        $badan = "--$batas\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($teks))
            . "--$batas\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html))
            . "--$batas--\r\n";
        return implode("\r\n", $h) . "\r\n\r\n" . $badan;
    }

    public static function encodeSubjek(string $s): string
    {
        $s = trim(str_replace(["\r", "\n"], ' ', $s));
        if (preg_match('/^[\x20-\x7e]*$/', $s) === 1) {
            return $s;
        }
        $out = [];
        foreach (mb_str_split($s, 24) as $potong) {
            $out[] = '=?UTF-8?B?' . base64_encode($potong) . '?=';
        }
        return implode("\r\n ", $out);
    }

    private static function encodeNama(string $n): string
    {
        $n = trim(str_replace(["\r", "\n", '"'], ' ', $n));
        if (preg_match('/^[\x20-\x7e]*$/', $n) === 1) {
            return '"' . $n . '"';
        }
        return '=?UTF-8?B?' . base64_encode($n) . '?=';
    }

    private function autentikasi(string $kemampuan): void
    {
        $up = strtoupper($kemampuan);
        if (str_contains($up, 'AUTH') && !str_contains($up, 'LOGIN') && str_contains($up, 'PLAIN')) {
            $this->perintah('AUTH PLAIN ' . base64_encode("\0{$this->user}\0{$this->pass}"), [235]);
            return;
        }
        $this->perintah('AUTH LOGIN', [334]);
        $this->perintah(base64_encode($this->user), [334]);
        $this->perintah(base64_encode($this->pass), [235]);
    }

    /** @return array{0: int, 1: string} kode dan teks balasan (balasan multibaris digabung) */
    private function baca(): array
    {
        $teks = '';
        $kode = 0;
        while (($baris = fgets($this->fp, 1024)) !== false) {
            $teks .= $baris;
            $kode = (int)substr($baris, 0, 3);
            if (!isset($baris[3]) || $baris[3] !== '-') {
                break; // baris terakhir balasan ("250 ..." bukan "250-...")
            }
        }
        if ($teks === '') {
            throw new RuntimeException('SMTP tidak merespons');
        }
        return [$kode, trim($teks)];
    }

    private function harap(array $kodeBoleh): string
    {
        [$kode, $teks] = $this->baca();
        if (!in_array($kode, $kodeBoleh, true)) {
            throw new RuntimeException("SMTP $kode: " . substr($teks, 0, 140));
        }
        return $teks;
    }

    private function perintah(string $cmd, array $kodeBoleh): string
    {
        fwrite($this->fp, $cmd . "\r\n");
        return $this->harap($kodeBoleh);
    }
}
