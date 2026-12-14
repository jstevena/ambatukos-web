<?php
declare(strict_types=1);

/** Manajemen pengguna oleh admin dan pemilik kos: lihat, nonaktifkan/aktifkan, hapus. */
class PenggunaService
{
    public const PER_HALAMAN = 12;

    private PenggunaRepository $repo;
    private AuthService $auth;

    public function __construct()
    {
        $this->repo = new PenggunaRepository();
        $this->auth = new AuthService();
    }

    /** Akun pemilik kos hanya dapat dikelola oleh pemilik kos sendiri. */
    private function pastikanBolehMengelola(string $peranAktor, array $target): void
    {
        if ($peranAktor === 'admin' && $target['peran'] === 'pemilik') {
            throw new AppException('Admin tidak dapat menonaktifkan atau menghapus akun pemilik kos.');
        }
    }

    /** Peran yang boleh dibuat: admin -> penyewa & pengelola; pemilik -> penyewa, pengelola & admin. */
    public function peranBolehDibuat(string $peranAktor): array
    {
        return $peranAktor === 'pemilik'
            ? ['penyewa' => 'Penyewa', 'pengelola' => 'Pengelola', 'admin' => 'Admin']
            : ['penyewa' => 'Penyewa', 'pengelola' => 'Pengelola'];
    }

    /** @return string nama akun yang dibuat */
    public function buat(string $peranAktor, array $in): string
    {
        $peran = (string)($in['peran'] ?? 'penyewa');
        if (!array_key_exists($peran, $this->peranBolehDibuat($peranAktor))) {
            throw new AppException('Anda tidak berwenang membuat akun dengan peran tersebut.');
        }
        $nama = trim((string)($in['nama'] ?? ''));
        $username = trim((string)($in['username'] ?? ''));
        $password = (string)($in['password'] ?? '');
        $hpMentah = trim((string)($in['no_hp'] ?? ''));
        $noHp = normalisasi_hp($hpMentah);
        $nik = trim((string)($in['nik'] ?? ''));

        if ($nama === '' || $username === '' || $password === '') {
            throw new AppException('Nama, username, dan password wajib diisi.');
        }
        if ($peran === 'penyewa' && ($hpMentah === '' || $nik === '')) {
            throw new AppException('Untuk akun penyewa, nomor HP dan NIK wajib diisi.');
        }
        if (mb_strlen($nama) > 100) {
            throw new AppException('Nama maksimal 100 karakter.');
        }
        $this->auth->validasiUsername($username);
        $this->auth->pastikanPasswordKuat($password);
        if ($password !== (string)($in['password2'] ?? '')) {
            throw new AppException('Konfirmasi password tidak sama.');
        }
        if ($hpMentah !== '' && $noHp === null) {
            throw new AppException('Nomor HP tidak valid. Gunakan format 08xx atau +62xx.');
        }
        if ($nik !== '' && !preg_match('/^[0-9]{16}$/', $nik)) {
            throw new AppException('NIK harus 16 digit angka.');
        }
        if ($this->repo->byUsername($username) !== null) {
            throw new AppException('Username sudah dipakai.');
        }
        try {
            $this->repo->create([
                'nama' => $nama, 'username' => $username, 'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                'no_hp' => $noHp, 'nik' => $nik !== '' ? $nik : null,
                'peran' => $peran, 'status_akun' => 'aktif', 'created_at' => date('Y-m-d H:i:s'),
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('Username sudah dipakai.');
            }
            throw $e;
        }
        return $nama;
    }

    /**
     * Akun yang boleh diubah dari halaman Pengguna:
     *  - penyewa : oleh admin dan pemilik (nama, username, password)
     *  - admin   : oleh pemilik (nama, username, password)
     */
    public function targetUntukDiubah(string $peranAktor, int $id): array
    {
        $u = $this->repo->byId($id);
        if ($u === null) {
            throw new AppException('Pengguna tidak ditemukan.');
        }
        if (str_starts_with((string)$u['username'], 'terhapus_')) {
            throw new AppException('Data pribadi akun ini sudah dihapus.');
        }
        $boleh = in_array($u['peran'], ['penyewa', 'pengelola'], true) || ($u['peran'] === 'admin' && $peranAktor === 'pemilik');
        if (!$boleh) {
            throw new AppException('Anda tidak berwenang mengubah akun ini.');
        }
        $u['bisa_password'] = true; // penyewa (admin/pemilik) dan admin (pemilik) boleh direset password-nya
        return $u;
    }

    /** @return string nama akun */
    public function ubahAkun(string $peranAktor, int $id, array $in): string
    {
        $u = $this->targetUntukDiubah($peranAktor, $id);
        $nama = trim((string)($in['nama'] ?? ''));
        $username = trim((string)($in['username'] ?? ''));
        if ($nama === '') {
            throw new AppException('Nama tidak boleh kosong.');
        }
        if (mb_strlen($nama) > 100) {
            throw new AppException('Nama maksimal 100 karakter.');
        }
        $hpMentah = trim((string)($in['no_hp'] ?? ''));
        $hp = normalisasi_hp($hpMentah);
        if ($hpMentah === '' && $u['peran'] === 'penyewa') {
            throw new AppException('Nomor HP wajib diisi untuk penyewa.');
        }
        if ($hpMentah !== '' && $hp === null) {
            throw new AppException('Nomor HP tidak valid. Gunakan format 08xx atau +62xx.');
        }
        $this->auth->validasiUsername($username);
        $ada = $this->repo->byUsername($username);
        if ($ada !== null && (int)$ada['id_pengguna'] !== $id) {
            throw new AppException('Username sudah dipakai.');
        }
        $data = ['nama' => $nama, 'username' => $username, 'no_hp' => $hp];
        $password = (string)($in['password'] ?? '');
        if ($u['bisa_password'] && $password !== '') {
            $this->auth->pastikanPasswordKuat($password);
            $data['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
            $data['password_diatur'] = 1;
        }
        try {
            $this->repo->update($id, $data);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new AppException('Username sudah dipakai.');
            }
            throw $e;
        }
        return $nama;
    }

    /** Tandai/cabut blacklist penyewa (blacklist otomatis terjadi pada putus sewa sepihak). */
    public function ubahBlacklist(int $id, bool $flag): string
    {
        $u = $this->repo->byId($id);
        if ($u === null || $u['peran'] !== 'penyewa') {
            throw new AppException('Hanya akun penyewa yang dapat di-blacklist.');
        }
        $this->repo->update($id, ['blacklist' => $flag ? 1 : 0, 'catatan_blacklist' => $flag ? 'Ditandai oleh pengelola' : null]);
        return $u['nama'];
    }

    public function daftar(?string $peran, string $q, int $page): array
    {
        if (!in_array($peran, ['penyewa', 'mantan', 'admin', 'pengelola', 'pemilik'], true)) {
            $peran = null;
        }
        [$rows, $total] = $this->repo->paginate($peran, trim($q), $page, self::PER_HALAMAN);
        return ['rows' => $rows, 'total' => $total, 'pages' => (int)max(1, ceil($total / self::PER_HALAMAN))];
    }

    /** @return array{nama: string, anonim: bool} anonim = true bila hanya data pribadi yang dihapus */
    public function hapus(int $idAktor, string $peranAktor, int $id): array
    {
        if ($id === $idAktor) {
            throw new AppException('Anda tidak dapat menghapus akun Anda sendiri.');
        }
        $u = $this->repo->byId($id);
        if ($u === null) {
            throw new AppException('Pengguna tidak ditemukan.');
        }
        $this->pastikanBolehMengelola($peranAktor, $u);
        if (in_array($u['peran'], ['admin', 'pemilik'], true) && $this->repo->countByPeran($u['peran']) <= 1) {
            throw new AppException('Tidak dapat menghapus satu-satunya akun ' . $u['peran'] . '.');
        }
        try {
            Database::transaction(fn() => $this->repo->hapus($id));
            return ['nama' => $u['nama'], 'anonim' => false];
        } catch (PDOException $e) {
            if ($e->getCode() !== '23000') {
                throw $e;
            }
        }
        // Punya riwayat transaksi: baris tidak boleh hilang (FK RESTRICT). Mantan penyewa -> hapus data pribadi saja.
        if ($u['peran'] !== 'penyewa') {
            throw new AppException('Akun "' . $u['nama'] . '" terkait data kamar/pembayaran sehingga tidak dapat dihapus. Nonaktifkan saja akunnya.');
        }
        if ($this->repo->punyaPemesananBerjalan($id)) {
            throw new AppException('Pengguna masih memiliki pemesanan atau sewa yang berjalan. Batalkan pemesanan / akhiri sewa terlebih dahulu.');
        }
        if ($this->repo->punyaTagihanBelumLunas($id)) {
            throw new AppException('Pengguna masih memiliki tagihan yang belum lunas.');
        }
        if ($this->repo->punyaPengembalianTertunda($id)) {
            throw new AppException('Masih ada pengembalian DP yang belum diproses. Selesaikan dulu di menu Verifikasi Pembayaran.');
        }
        Database::transaction(fn() => $this->repo->anonimkan($id));
        return ['nama' => $u['nama'], 'anonim' => true];
    }

    public function ubahStatus(int $idAktor, string $peranAktor, int $id, string $status): string
    {
        if (!in_array($status, ['aktif', 'nonaktif'], true)) {
            throw new AppException('Status tidak valid.');
        }
        if ($id === $idAktor) {
            throw new AppException('Anda tidak dapat menonaktifkan akun Anda sendiri.');
        }
        $u = $this->repo->byId($id);
        if ($u === null) {
            throw new AppException('Pengguna tidak ditemukan.');
        }
        $this->pastikanBolehMengelola($peranAktor, $u);
        if ($status === 'nonaktif' && in_array($u['peran'], ['admin', 'pemilik'], true)
            && $u['status_akun'] === 'aktif' && $this->repo->countByPeran($u['peran'], true) <= 1) {
            throw new AppException('Tidak dapat menonaktifkan satu-satunya akun ' . $u['peran'] . ' yang aktif.');
        }
        $this->repo->setStatus($id, $status);
        return $u['nama'];
    }
}
