<?php
declare(strict_types=1);

class AuthService
{
    private PenggunaRepository $repo;

    public function __construct()
    {
        $this->repo = new PenggunaRepository();
    }

    /** UC-01 Registrasi Akun: selalu berperan penyewa (calon penyewa = penyewa tanpa pemesanan aktif). */
    public function registrasi(array $in): int
    {
        $nama = trim((string)($in['nama'] ?? ''));
        $username = trim((string)($in['username'] ?? ''));
        $password = (string)($in['password'] ?? '');
        $hpMentah = trim((string)($in['no_hp'] ?? ''));
        $noHp = normalisasi_hp($hpMentah);
        $nik = trim((string)($in['nik'] ?? ''));
        $email = EmailService::normalisasi((string)($in['email'] ?? '')); // opsional

        if ($nama === '' || $username === '' || $password === '' || $hpMentah === '' || $nik === '') {
            throw new AppException('Semua kolom wajib diisi.');
        }
        if (mb_strlen($nama) > 100) {
            throw new AppException('Nama maksimal 100 karakter.');
        }
        if (!preg_match('/^[A-Za-z0-9_.]{4,50}$/', $username)) {
            throw new AppException('Username 4-50 karakter: huruf, angka, titik, atau garis bawah.');
        }
        $this->pastikanPasswordKuat($password);
        if ($password !== (string)($in['password2'] ?? '')) {
            throw new AppException('Konfirmasi password tidak sama.');
        }
        if ($noHp === null) {
            throw new AppException('Nomor HP tidak valid. Gunakan format 08xx atau +62xx.');
        }
        if (!preg_match('/^[0-9]{16}$/', $nik)) {
            throw new AppException('NIK harus 16 digit angka.');
        }
        if ($this->repo->byUsername($username) !== null) {
            throw new AppException('Username sudah dipakai.');
        }
        if ($email !== null) {
            (new EmailService())->pastikanBelumDipakai($email);
        }
        try {
            $id = $this->repo->create([
                'nama' => $nama, 'username' => $username,
                'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'no_hp' => $noHp, 'nik' => $nik,
                'peran' => 'penyewa', 'status_akun' => 'aktif', 'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('Username sudah dipakai.');
            }
            throw $e;
        }
        if ($email !== null) {
            try {
                (new EmailService())->pasang($id, $email, 'daftar'); // email terima kasih + konfirmasi
            } catch (Throwable $e) {
                error_log('[Email] pendaftaran: ' . $e->getMessage()); // pendaftaran tetap berhasil
            }
        }
        return $id;
    }

    /** Aturan password: 8-72 karakter, ada huruf besar, huruf kecil, dan angka. */
    public function pastikanPasswordKuat(string $password): void
    {
        if (strlen($password) < 8 || strlen($password) > 72
            || !preg_match('/[a-z]/', $password) || !preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
            throw new AppException('Password 8-72 karakter dan harus mengandung huruf besar, huruf kecil, dan angka.');
        }
    }

    /** Ubah password sendiri (semua peran): wajib memasukkan password saat ini. */
    public function ubahPassword(int $idPengguna, string $lama, string $baru, string $konfirmasi): void
    {
        $u = $this->repo->byId($idPengguna);
        if ($u === null || !password_verify($lama, $u['password_hash'])) {
            throw new AppException('Password saat ini salah.');
        }
        if ($baru !== $konfirmasi) {
            throw new AppException('Konfirmasi password baru tidak sama.');
        }
        $this->pastikanPasswordKuat($baru);
        if (hash_equals($lama, $baru)) {
            throw new AppException('Password baru harus berbeda dari password saat ini.');
        }
        $this->repo->updatePassword($idPengguna, password_hash($baru, PASSWORD_DEFAULT));
    }

    /** Atur password pertama kali untuk user Google yang belum pernah set password. */
    public function aturPassword(int $idPengguna, string $baru, string $konfirmasi): void
    {
        $u = $this->repo->byId($idPengguna);
        if ($u === null) {
            throw new AppException('Akun tidak ditemukan.');
        }
        if (!empty($u['password_diatur'])) {
            throw new AppException('Password sudah pernah diatur. Gunakan ubah password.');
        }
        if ($baru !== $konfirmasi) {
            throw new AppException('Konfirmasi password tidak sama.');
        }
        $this->pastikanPasswordKuat($baru);
        $this->repo->updatePassword($idPengguna, password_hash($baru, PASSWORD_DEFAULT));
        $this->repo->update($idPengguna, ['password_diatur' => 1]);
    }

    /** Cek apakah pengguna sudah mengatur password sendiri. */
    public function sudahAturPassword(int $idPengguna): bool
    {
        $u = $this->repo->byId($idPengguna);
        return $u !== null && !empty($u['password_diatur']);
    }

    // ---------- Login Google ----------

    public function cariDariGoogle(string $sub): ?array
    {
        $u = $this->repo->byGoogleId($sub);
        if ($u !== null && $u['status_akun'] !== 'aktif') {
            throw new AppException('Akun belum aktif. Hubungi pengelola kos.');
        }
        return $u;
    }

    public function emailTerpakai(string $email): bool
    {
        $u = $this->repo->byEmail($email);
        return $u !== null && !empty($u['email_terverifikasi']); // email yang belum dikonfirmasi tidak menghalangi pemilik sah
    }

    public function infoGoogle(int $idPengguna): array
    {
        $u = $this->repo->byId($idPengguna);
        return ['terhubung' => !empty($u['google_id']), 'email' => $u['email'] ?? null];
    }

    /** Hubungkan Google ke akun penyewa yang sedang login (pencocokan lewat google_id, bukan email). */
    public function tautkanGoogle(int $idPengguna, string $sub, string $email): void
    {
        $u = $this->repo->byId($idPengguna);
        if ($u === null || $u['peran'] !== 'penyewa') {
            throw new AppException('Hanya akun penyewa yang dapat dihubungkan dengan Google.');
        }
        if (!empty($u['google_id'])) {
            throw new AppException('Akun ini sudah terhubung dengan Google.');
        }
        $lain = $this->repo->byGoogleId($sub);
        if ($lain !== null && (int)$lain['id_pengguna'] !== $idPengguna) {
            throw new AppException('Akun Google ini sudah terhubung dengan akun lain.');
        }
        (new EmailService())->bebaskanEmailBelumTerverifikasi($email, $idPengguna);
        $emailLain = $this->repo->byEmail($email);
        if ($emailLain !== null && (int)$emailLain['id_pengguna'] !== $idPengguna) {
            throw new AppException('Email Google ini sudah dipakai akun lain.');
        }
        $this->repo->update($idPengguna, ['google_id' => $sub, 'email' => $email, 'email_terverifikasi' => 1, 'email_token' => null]);
    }

    /** Pendaftaran penyewa baru lewat Google; NIK dan nomor HP tetap wajib diisi. */
    public function daftarDariGoogle(array $pending, array $in): array
    {
        $nama = trim((string)($in['nama'] ?? ''));
        $hpMentah = trim((string)($in['no_hp'] ?? ''));
        $noHp = normalisasi_hp($hpMentah);
        $nik = trim((string)($in['nik'] ?? ''));
        if ($nama === '' || $hpMentah === '' || $nik === '') {
            throw new AppException('Semua kolom wajib diisi.');
        }
        if (mb_strlen($nama) > 100) {
            throw new AppException('Nama maksimal 100 karakter.');
        }
        if ($noHp === null) {
            throw new AppException('Nomor HP tidak valid. Gunakan format 08xx atau +62xx.');
        }
        if (!preg_match('/^[0-9]{16}$/', $nik)) {
            throw new AppException('NIK harus 16 digit angka.');
        }
        (new EmailService())->bebaskanEmailBelumTerverifikasi((string)$pending['email']);
        if ($this->repo->byGoogleId($pending['sub']) !== null || $this->repo->byEmail($pending['email']) !== null) {
            throw new AppException('Akun Google ini sudah terdaftar. Silakan masuk dengan Google.');
        }
        try {
            $id = $this->repo->create([
                'nama' => $nama, 'username' => $this->usernameDariEmail($pending['email']),
                'email' => $pending['email'], 'email_terverifikasi' => 1, 'google_id' => $pending['sub'],
                'password_hash' => password_hash(bin2hex(random_bytes(24)), PASSWORD_DEFAULT),
                'password_diatur' => 0,
                'no_hp' => $noHp, 'nik' => $nik,
                'peran' => 'penyewa', 'status_akun' => 'aktif', 'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('Akun sudah terdaftar atau username bentrok. Silakan coba lagi.');
            }
            throw $e;
        }
        try {
            (new EmailService())->sambutanGoogle($nama, (string)$pending['email']);
        } catch (Throwable $e) {
            error_log('[Email] sambutan Google: ' . $e->getMessage());
        }
        return $this->repo->byId($id);
    }

    private function usernameDariEmail(string $email): string
    {
        $base = preg_replace('/[^A-Za-z0-9_.]/', '', (string)strstr($email, '@', true));
        if (strlen($base) < 4) {
            $base .= 'user';
        }
        $base = substr($base, 0, 40);
        $u = $base;
        for ($i = 0; $i < 10 && $this->repo->byUsername($u) !== null; $i++) {
            $u = $base . random_int(100, 9999);
        }
        return $u;
    }

    public function noHp(int $idPengguna): ?string
    {
        return $this->repo->byId($idPengguna)['no_hp'] ?? null;
    }

    /** Setiap pengguna dapat mengubah nomor HP-nya sendiri (disimpan dalam format +62). */
    public function ubahNoHp(int $idPengguna, string $hp): string
    {
        $baru = normalisasi_hp(trim($hp));
        if ($baru === null) {
            throw new AppException('Nomor HP tidak valid. Gunakan format 08xx atau +62xx.');
        }
        $this->repo->update($idPengguna, ['no_hp' => $baru]);
        return $baru;
    }

    /** Setiap pengguna dapat mengubah namanya sendiri. */
    public function ubahNama(int $idPengguna, string $nama): string
    {
        $nama = trim($nama);
        if ($nama === '') {
            throw new AppException('Nama tidak boleh kosong.');
        }
        if (mb_strlen($nama) > 100) {
            throw new AppException('Nama maksimal 100 karakter.');
        }
        $this->repo->update($idPengguna, ['nama' => $nama]);
        return $nama;
    }

    public function validasiUsername(string $username): void
    {
        if (!preg_match('/^[A-Za-z0-9_.]{4,50}$/', $username)) {
            throw new AppException('Username 4-50 karakter: huruf, angka, titik, atau garis bawah.');
        }
    }

    /** Admin/pemilik mengubah username sendiri. Penyewa tidak diizinkan (diubah oleh admin/pemilik). */
    public function ubahUsername(int $idPengguna, string $usernameBaru, string $password): string
    {
        $u = $this->repo->byId($idPengguna);
        if ($u === null) {
            throw new AppException('Akun tidak ditemukan.');
        }
        if ($u['peran'] === 'penyewa') {
            throw new AppException('Penyewa tidak dapat mengubah username. Hubungi admin.');
        }
        if (!password_verify($password, $u['password_hash'])) {
            throw new AppException('Password saat ini salah.');
        }
        $usernameBaru = trim($usernameBaru);
        $this->validasiUsername($usernameBaru);
        $ada = $this->repo->byUsername($usernameBaru);
        if ($ada !== null && (int)$ada['id_pengguna'] !== $idPengguna) {
            throw new AppException('Username sudah dipakai.');
        }
        try {
            $this->repo->update($idPengguna, ['username' => $usernameBaru]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('Username sudah dipakai.');
            }
            throw $e;
        }
        return $usernameBaru;
    }

    /** UC-02 Login: verifikasi hash, cek status akun, kembalikan data pengguna. Menerima username atau email. */
    public function autentikasi(string $username, string $password): array
    {
        $input = trim($username);
        $lewatEmail = str_contains($input, '@');
        $u = $lewatEmail
            ? $this->repo->byEmail(strtolower($input))
            : $this->repo->byUsername($input);
        if ($u === null || empty($u['password_diatur']) || !password_verify($password, $u['password_hash'])) {
            throw new AppException('Username/email atau password salah.');
        }
        // Email baru dapat dipakai login setelah dikonfirmasi (dicek setelah password benar agar tidak membocorkan keberadaan akun).
        if ($lewatEmail && empty($u['email_terverifikasi'])) {
            throw new AppException('Email ini belum dikonfirmasi sehingga belum bisa dipakai untuk login. Konfirmasi lewat tautan di email, atau masuk dengan username.');
        }
        if ($u['status_akun'] !== 'aktif') {
            throw new AppException('Akun belum aktif. Hubungi pengelola kos.');
        }
        return $u;
    }
}
