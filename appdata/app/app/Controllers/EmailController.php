<?php
declare(strict_types=1);

class EmailController extends Controller
{
    /** Tautan konfirmasi dari email (publik; token acak sekali pakai). */
    public function verifikasi(string $token): void
    {
        $u = (new EmailService())->verifikasi($token);
        if ($u === null) {
            flash('error', 'Tautan konfirmasi tidak valid atau sudah digunakan.');
        } else {
            flash('success', 'Email berhasil dikonfirmasi. Notifikasi pembayaran dan jatuh tempo akan dikirim ke ' . $u['email'] . '.');
        }
        $this->redirect(Auth::check() ? '/akun' : '/login');
    }
}
