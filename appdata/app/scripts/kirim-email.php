<?php
declare(strict_types=1);
/**
 * Kirim antrean email sekarang. Dipicu otomatis setelah ada email baru di antrean (lihat EmailService::picuPengirim),
 * dan dapat dijalankan manual:  docker compose exec ambatukos-web php scripts/kirim-email.php
 */
require __DIR__ . '/../app/bootstrap.php';

try {
    $n = (new EmailService())->kirimAntrian();
    echo "Terkirim: $n\n";
} catch (Throwable $e) {
    error_log('[Email] kirim-email: ' . $e->getMessage());
    exit(1);
}
