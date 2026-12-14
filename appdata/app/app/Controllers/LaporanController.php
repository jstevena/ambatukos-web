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
        $csv = (new LaporanService())->csv($dari, $sampai);
        $suffix = $dari === $sampai ? $dari : $dari . '_sd_' . $sampai;
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="laporan-pendapatan-' . $suffix . '.csv"');
        echo $csv;
        exit;
    }
}
