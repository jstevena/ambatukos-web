<?php
declare(strict_types=1);
/**
 * Uji konfigurasi SMTP secara langsung (tanpa antrean).
 *   docker compose exec ambatukos-web php scripts/email-uji.php alamat@tujuan.com
 */
require __DIR__ . '/../app/bootstrap.php';

$ke = $argv[1] ?? '';
if (filter_var($ke, FILTER_VALIDATE_EMAIL) === false) {
    fwrite(STDERR, "Pemakaian: php scripts/email-uji.php alamat@tujuan.com\n");
    exit(2);
}
$m = SmtpMailer::dariEnv();
if ($m === null) {
    fwrite(STDERR, "SMTP belum dikonfigurasi (isi SMTP_HOST dan MAIL_FROM di .env).\n");
    exit(2);
}
try {
    $m->kirim($ke, 'Uji email AmbatuKos', "Halo,\n\nIni email uji dari AmbatuKos. Jika Anda membacanya, konfigurasi SMTP sudah benar.\n", '<p>Halo,</p><p>Ini email uji dari <strong>AmbatuKos</strong>. Jika Anda membacanya, konfigurasi SMTP sudah benar.</p>');
    echo "Terkirim ke $ke\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'GAGAL: ' . $e->getMessage() . "\n");
    exit(1);
}
