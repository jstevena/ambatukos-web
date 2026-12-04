<?php
declare(strict_types=1);

class DemoController extends Controller
{
    private DemoService $svc;

    public function __construct()
    {
        if (!DemoService::bolehAkses()) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Halaman tidak ditemukan']);
            exit;
        }
        $this->svc = new DemoService();
    }

    public function index(): void
    {
        $akun = $this->svc->akunDemo();
        $idPenyewa = isset($_GET['penyewa']) ? (int)$_GET['penyewa'] : (int)($_SESSION['demo_penyewa'] ?? ($akun['id_pengguna'] ?? 0));
        $daftarPem = $idPenyewa > 0 ? $this->svc->daftarPemesanan($idPenyewa) : [];
        $ids = array_map('intval', array_column($daftarPem, 'id_pemesanan'));
        $idPem = isset($_GET['pemesanan']) ? (int)$_GET['pemesanan'] : (int)($_SESSION['demo_pemesanan'] ?? 0);
        if (!in_array($idPem, $ids, true)) {
            $idPem = $ids[0] ?? 0;
        }
        $_SESSION['demo_penyewa'] = $idPenyewa;
        $_SESSION['demo_pemesanan'] = $idPem;
        $this->view('demo/index', [
            'title' => 'Demo Mode', 'skenario' => DemoService::SKENARIO, 'akun' => $akun,
            'penyewa' => $this->svc->daftarPenyewa(), 'idPenyewa' => $idPenyewa,
            'daftarPem' => $daftarPem, 'idPem' => $idPem, 'status' => $idPem > 0 ? $this->svc->status($idPem) : null,
        ]);
    }

    public function skenario(): void
    {
        $kunci = $this->input('skenario');
        $idPem = (int)($_POST['id_pemesanan'] ?? 0);
        $idPenyewa = (int)($_POST['penyewa'] ?? 0);
        $hasil = $this->svc->jalankan($kunci, $idPem);
        flash('success', 'Skenario "' . DemoService::SKENARIO[$kunci][1] . '" diterapkan pada kamar ' . $hasil['kamar'] . ' (' . $hasil['nama'] . '). Penjadwal dijalankan: ' . implode(' | ', $hasil['log']));
        $this->redirect('/demo?penyewa=' . $idPenyewa . '&pemesanan=' . $idPem);
    }

    public function penjadwal(): void
    {
        $log = $this->svc->jalankanPenjadwal();
        flash('success', 'Penjadwal dijalankan. ' . implode(' | ', $log));
        $this->redirect('/demo');
    }

    public function akun(): void
    {
        $this->svc->buatAkunDemo();
        unset($_SESSION['demo_penyewa'], $_SESSION['demo_pemesanan']);
        flash('success', 'Akun penyewa demo dibuat (kosong). Masuk dengan akun itu, lalu pesan kamar seperti penyewa biasa.');
        $this->redirect('/demo');
    }

    public function reset(): void
    {
        $this->svc->kosongkanAkunDemo();
        flash('success', 'Akun penyewa demo dikosongkan: semua pemesanan, tagihan, dan notifikasinya dihapus; kamar dibebaskan.');
        $this->redirect('/demo');
    }

    public function hapus(): void
    {
        $this->svc->hapusAkunDemo();
        unset($_SESSION['demo_penyewa'], $_SESSION['demo_pemesanan']);
        flash('success', 'Akun penyewa demo dihapus.');
        $this->redirect('/demo');
    }
}
