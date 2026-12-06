<?php
declare(strict_types=1);

class AkunController extends Controller
{
    public function form(): void
    {
        $authService = new AuthService();
        $this->view('akun/password', [
            'title' => 'Akun Saya', 'user' => Auth::user(),
            'googleAktif' => GoogleAuthService::aktif(), 'google' => $authService->infoGoogle(Auth::id()),
            'noHp' => $authService->noHp(Auth::id()),
            'emailInfo' => (new EmailService())->info(Auth::id()),
            'passwordDiatur' => $authService->sudahAturPassword(Auth::id()),
        ]);
    }

    /** Email notifikasi (opsional, khusus penyewa): kosongkan untuk menghapus. */
    public function ubahEmail(): void
    {
        $svc = new EmailService();
        $email = EmailService::normalisasi((string)($_POST['email'] ?? ''));
        if ($email === null) {
            $svc->hapus(Auth::id());
            flash('success', 'Email dihapus. Notifikasi lewat email dihentikan.');
            $this->redirect('/akun');
        }
        $svc->pasang(Auth::id(), $email, 'profil');
        flash('success', EmailService::aktif()
            ? 'Email disimpan. Kami mengirim email terima kasih dan konfirmasi ke ' . $email . '. Klik tautan konfirmasi agar notifikasi dikirim.'
            : 'Email disimpan.');
        $this->redirect('/akun');
    }

    public function kirimUlangEmail(): void
    {
        $info = (new EmailService())->info(Auth::id());
        if (empty($info['email'])) {
            throw new AppException('Belum ada email yang tersimpan.');
        }
        (new EmailService())->pasang(Auth::id(), (string)$info['email'], 'profil');
        flash('success', 'Email konfirmasi dikirim ulang ke ' . $info['email'] . '.');
        $this->redirect('/akun');
    }

    public function ubahNoHp(): void
    {
        $hp = (new AuthService())->ubahNoHp(Auth::id(), (string)($_POST['no_hp'] ?? ''));
        flash('success', 'Nomor HP diubah menjadi ' . $hp . '.');
        $this->redirect('/akun');
    }

    public function ubahNama(): void
    {
        $nama = (new AuthService())->ubahNama(Auth::id(), (string)($_POST['nama'] ?? ''));
        $_SESSION['user']['nama'] = $nama;
        flash('success', 'Nama berhasil diubah.');
        $this->redirect('/akun');
    }

    public function ubahUsername(): void
    {
        $baru = (new AuthService())->ubahUsername(Auth::id(), (string)($_POST['username'] ?? ''), (string)($_POST['password_lama'] ?? ''));
        $_SESSION['user']['username'] = $baru;
        flash('success', 'Username berhasil diubah. Gunakan username baru saat masuk berikutnya.');
        $this->redirect('/akun');
    }

    public function ubahPassword(): void
    {
        (new AuthService())->ubahPassword(
            Auth::id(),
            (string)($_POST['password_lama'] ?? ''),
            (string)($_POST['password'] ?? ''),
            (string)($_POST['password2'] ?? '')
        );
        flash('success', 'Password berhasil diubah.');
        $this->redirect('/akun');
    }

    public function aturPassword(): void
    {
        (new AuthService())->aturPassword(
            Auth::id(),
            (string)($_POST['password'] ?? ''),
            (string)($_POST['password2'] ?? '')
        );
        flash('success', 'Password berhasil diatur. Anda sekarang bisa masuk dengan email dan password.');
        $this->redirect('/akun');
    }
}
