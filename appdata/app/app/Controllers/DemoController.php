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
        $this->view('demo/index', ['title' => 'Demo Mode', 'status' => $this->svc->status(), 'skenario' => DemoService::SKENARIO]);
    }

    public function skenario(): void
    {
        $kunci = $this->input('skenario');
        $log = $this->svc->jalankan($kunci);
        flash('success', 'Skenario "' . DemoService::SKENARIO[$kunci][1] . '" disiapkan dan penjadwal dijalankan. ' . implode(' | ', $log));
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
