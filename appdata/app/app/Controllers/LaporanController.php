<?php
declare(strict_types=1);

class LaporanController extends Controller
{
    /** UI-13 Laporan Pendapatan. */
    public function index(): void
    {
        [$dari, $sampai] = LaporanService::rangeValid($_GET['dari'] ?? null, $_GET['sampai'] ?? null, $_GET['periode'] ?? null);
        $this->view('laporan/index', [
            'title' => 'Laporan Pendapatan',
            'r' => (new LaporanService())->rekap($dari, $sampai),
            'dari' => $dari,
            'sampai' => $sampai,
        ]);
    }

    public function unduh(): void
    {
        [$dari, $sampai] = LaporanService::rangeValid($_GET['dari'] ?? null, $_GET['sampai'] ?? null, $_GET['periode'] ?? null);
        $xls = (new LaporanService())->excel($dari, $sampai);
        $suffix = $dari === $sampai ? $dari : $dari . '_sd_' . $sampai;
        header('Content-Type: application/vnd.ms-excel; charset=UTF-8');
        header('Content-Disposition: attachment; filename="laporan-pendapatan-' . $suffix . '.xls"');
        echo $xls;
        exit;
    }
}
