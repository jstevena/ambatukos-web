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
        $this->view('demo/index', [
            'title' => 'Demo Mode', 'status' => $this->svc->status(), 'skenario' => DemoService::SKENARIO,
            'penyewa' => $this->svc->daftarPenyewa(), 'dipilih' => (int)($_SESSION['demo_penyewa'] ?? 0),
        ]);
    }

    public function skenario(): void
    {
        $kunci = $this->input('skenario');
        $idPenyewa = (int)($_POST['id_penyewa'] ?? 0);
        $hasil = $this->svc->jalankan($kunci, $idPenyewa);
        $_SESSION['demo_penyewa'] = $idPenyewa; // ingat pilihan untuk skenario berikutnya
        flash('success', 'Skenario "' . DemoService::SKENARIO[$kunci][1] . '" disiapkan untuk ' . $hasil['nama'] . '. Penjadwal dijalankan: ' . implode(' | ', $hasil['log']));
        $this->redirect('/demo');
    }

    public function penjadwal(): void
    {
        $log = $this->svc->jalankanPenjadwal();
        flash('success', 'Penjadwal dijalankan. ' . implode(' | ', $log));
        $this->redirect('/demo');
    }

    public function hapus(): void
    {
        $this->svc->hapusSemua();
        flash('success', 'Semua data demo dihapus.');
        $this->redirect('/demo');
    }
}
