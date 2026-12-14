<?php
declare(strict_types=1);

class KamarController extends Controller
{
    private KamarService $svc;

    public function __construct()
    {
        $this->svc = new KamarService();
    }

    /** UI-03 Daftar Kamar. */
    public function index(): void
    {
        $status = $this->input('status') ?: null;
        $page = $this->page();
        $d = $this->svc->daftar($status, $page);
        $this->view('kamar/index', ['title' => 'Daftar Kamar', 'd' => $d, 'status' => $status, 'page' => $page]);
    }

    /** UI-04 Detail Kamar. */
    public function show(string $id): void
    {
        $k = $this->svc->detail((int)$id);
        if ($k === null) {
            $this->notFound();
        }
        $this->view('kamar/show', ['title' => 'Kamar ' . $k['nomor_kamar'], 'k' => $k, 'dpPersen' => PemesananService::persenDp()]);
    }

    // ---------- Admin: UI-09 Kelola Data Kamar ----------

    public function kelola(): void
    {
        $status = $this->input('status') ?: null;
        $page = $this->page();
        $this->view('kamar/kelola', [
            'title' => 'Kelola Kamar', 'd' => $this->svc->daftar($status, $page), 'status' => $status, 'page' => $page,
            'sewaAktif' => $this->svc->pengajuanKeluarPerKamar(),
        ]);
    }

    public function formBaru(): void
    {
        $this->view('kamar/form', ['title' => 'Tambah Kamar', 'k' => null]);
    }

    public function simpanBaru(): void
    {
        $idPemilik = Auth::role() === 'pemilik' ? Auth::id() : $this->svc->pemilikId();
        $this->svc->simpan(null, $idPemilik, $_POST, FileStorageHandler::normalisasi($_FILES['foto'] ?? null));
        flash('success', 'Kamar berhasil ditambahkan.');
        $this->redirect('/admin/kamar');
    }

    public function formUbah(string $id): void
    {
        $k = $this->svc->detail((int)$id);
        if ($k === null) {
            $this->notFound();
        }
        $this->view('kamar/form', ['title' => 'Ubah Kamar ' . $k['nomor_kamar'], 'k' => $k]);
    }

    public function simpanUbah(string $id): void
    {
        $this->svc->simpan((int)$id, Auth::id(), $_POST, FileStorageHandler::normalisasi($_FILES['foto'] ?? null));
        flash('success', 'Data kamar berhasil diperbarui.');
        $this->redirect('/admin/kamar');
    }

    public function hapus(string $id): void
    {
        $this->svc->hapus((int)$id);
        flash('success', 'Kamar berhasil dihapus.');
        $this->redirect('/admin/kamar');
    }

    public function hapusFoto(string $id): void
    {
        $idKamar = $this->svc->hapusFoto((int)$id);
        flash('success', 'Foto dihapus.');
        $this->redirect('/admin/kamar/' . $idKamar . '/ubah');
    }

    public function maintenance(string $id): void
    {
        $status = $this->input('status');
        $nomor = $this->svc->ubahStatusMaintenance((int)$id, $status);
        flash('success', $status === 'Tersedia'
            ? 'Maintenance kamar ' . $nomor . ' selesai. Kamar kembali Tersedia.'
            : 'Kamar ' . $nomor . ' ditandai dalam status Maintenance.');
        $this->redirect('/admin/kamar');
    }

    private function notFound(): never
    {
        http_response_code(404);
        View::render('errors/404', ['title' => 'Halaman tidak ditemukan']);
        exit;
    }
}
