<?php
declare(strict_types=1);

/** UC-12 Buat Laporan Pendapatan: data turunan dari pembayaran Disetujui (LaporanPendapatan bukan tabel). */
class LaporanService
{
    private PembayaranRepository $pembayaran;
    private KamarRepository $kamar;

    public function __construct()
    {
        $this->pembayaran = new PembayaranRepository();
        $this->kamar = new KamarRepository();
    }

    public static function periodeValid(?string $p): string
    {
        return ($p !== null && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p)) ? $p : date('Y-m');
    }

    /** @return array{0: string, 1: string} */
    public static function rangeValid(?string $dari, ?string $sampai, ?string $periode = null): array
    {
        if ($dari === null && $sampai === null && $periode !== null) {
            $p = self::periodeValid($periode);
            return [$p, $p];
        }
        $a = self::periodeValid($dari);
        $b = self::periodeValid($sampai ?? $dari);
        return $a <= $b ? [$a, $b] : [$b, $a];
    }

    public function rekap(string $dari, ?string $sampai = null): array
    {
        $sampai ??= $dari;
        $awal = $dari . '-01 00:00:00';
        $akhir = date('Y-m-d H:i:s', strtotime($sampai . '-01 00:00:00 +1 month'));
        $rows = $this->pembayaran->disetujuiBulan($awal, $akhir);
        $total = 0.0;
        $perJenis = [];
        foreach ($rows as $r) {
            $total += (float)$r['jumlah'];
            $perJenis[$r['jenis']] = ($perJenis[$r['jenis']] ?? 0) + (float)$r['jumlah'];
        }
        return [
            'dari' => $dari, 'sampai' => $sampai, 'rows' => $rows, 'total' => $total, 'perJenis' => $perJenis,
            'jumlahKamarTerisi' => $this->kamar->countByStatus()['Terisi'],
        ];
    }

    /** Pendapatan 6 bulan terakhir untuk grafik dashboard. */
    public function enamBulan(): array
    {
        $bulan = [];
        for ($i = 5; $i >= 0; $i--) {
            $bulan[] = date('Y-m', strtotime(date('Y-m-01') . " -$i months"));
        }
        $data = $this->pembayaran->totalPerBulan($bulan[0] . '-01 00:00:00');
        $out = [];
        foreach ($bulan as $b) {
            $out[] = ['bulan' => $b, 'total' => $data[$b] ?? 0.0];
        }
        return $out;
    }

    public function totalBulanIni(): float
    {
        return $this->rekap(date('Y-m'))['total'];
    }

    public function excel(string $dari, ?string $sampai = null): string
    {
        $r = $this->rekap($dari, $sampai);
        $fmtBulan = static fn(string $ym): string => BULAN_ID[(int)substr($ym, 5, 2)] . ' ' . substr($ym, 0, 4);
        $periodeLabel = $r['dari'] === $r['sampai'] ? $fmtBulan($r['dari']) : $fmtBulan($r['dari']) . ' - ' . $fmtBulan($r['sampai']);
        $xml = static fn(mixed $v): string => htmlspecialchars((string)$v, ENT_XML1 | ENT_QUOTES, 'UTF-8');

        $rowsXml = '';
        $rowsXml .= '<Row ss:Height="24"><Cell ss:MergeAcross="6" ss:StyleID="title"><Data ss:Type="String">LAPORAN PENDAPATAN AMBATUKOS</Data></Cell></Row>';
        $rowsXml .= '<Row><Cell ss:MergeAcross="6" ss:StyleID="sub"><Data ss:Type="String">Periode: ' . $xml($periodeLabel) . '</Data></Cell></Row>';
        $rowsXml .= '<Row><Cell ss:MergeAcross="6" ss:StyleID="meta"><Data ss:Type="String">Jumlah Transaksi: ' . count($r['rows']) . '   |   Kamar Terisi Saat Ini: ' . (int)$r['jumlahKamarTerisi'] . '   |   Diunduh: ' . $xml(tgl(date('Y-m-d H:i:s'), true)) . '</Data></Cell></Row>';
        $rowsXml .= '<Row/>';

        // Ringkasan per jenis tagihan
        $rowsXml .= '<Row><Cell ss:MergeAcross="1" ss:StyleID="sec"><Data ss:Type="String">RINGKASAN PER JENIS TAGIHAN</Data></Cell></Row>';
        $rowsXml .= '<Row><Cell ss:StyleID="th"><Data ss:Type="String">Jenis Tagihan</Data></Cell><Cell ss:StyleID="thR"><Data ss:Type="String">Jumlah</Data></Cell></Row>';
        foreach ($r['perJenis'] as $jenis => $jumlah) {
            $rowsXml .= '<Row><Cell ss:StyleID="td"><Data ss:Type="String">' . $xml($jenis) . '</Data></Cell><Cell ss:StyleID="num"><Data ss:Type="Number">' . (float)$jumlah . '</Data></Cell></Row>';
        }
        $rowsXml .= '<Row><Cell ss:StyleID="tot"><Data ss:Type="String">Total</Data></Cell><Cell ss:StyleID="totNum"><Data ss:Type="Number">' . (float)$r['total'] . '</Data></Cell></Row>';
        $rowsXml .= '<Row/>';

        // Rincian transaksi
        $rowsXml .= '<Row><Cell ss:MergeAcross="6" ss:StyleID="sec"><Data ss:Type="String">RINCIAN TRANSAKSI</Data></Cell></Row>';
        $rowsXml .= '<Row>'
            . '<Cell ss:StyleID="thC"><Data ss:Type="String">No</Data></Cell>'
            . '<Cell ss:StyleID="th"><Data ss:Type="String">Tanggal Verifikasi</Data></Cell>'
            . '<Cell ss:StyleID="thC"><Data ss:Type="String">Kamar</Data></Cell>'
            . '<Cell ss:StyleID="th"><Data ss:Type="String">Penyewa</Data></Cell>'
            . '<Cell ss:StyleID="th"><Data ss:Type="String">Jenis Tagihan</Data></Cell>'
            . '<Cell ss:StyleID="thC"><Data ss:Type="String">Periode</Data></Cell>'
            . '<Cell ss:StyleID="thR"><Data ss:Type="String">Jumlah</Data></Cell>'
            . '</Row>';

        if ($r['rows'] === []) {
            $rowsXml .= '<Row><Cell ss:MergeAcross="6" ss:StyleID="td"><Data ss:Type="String">Tidak ada data transaksi pada periode ini.</Data></Cell></Row>';
        } else {
            foreach ($r['rows'] as $idx => $x) {
                $periodeKe = $x['periode_ke'] ? '#' . (int)$x['periode_ke'] : '-';
                $rowsXml .= '<Row>'
                    . '<Cell ss:StyleID="tdC"><Data ss:Type="Number">' . ($idx + 1) . '</Data></Cell>'
                    . '<Cell ss:StyleID="td"><Data ss:Type="String">' . $xml(tgl($x['tanggal_verifikasi'], true)) . '</Data></Cell>'
                    . '<Cell ss:StyleID="tdC"><Data ss:Type="String">' . $xml($x['nomor_kamar']) . '</Data></Cell>'
                    . '<Cell ss:StyleID="td"><Data ss:Type="String">' . $xml($x['nama_penyewa']) . '</Data></Cell>'
                    . '<Cell ss:StyleID="td"><Data ss:Type="String">' . $xml($x['jenis']) . '</Data></Cell>'
                    . '<Cell ss:StyleID="tdC"><Data ss:Type="String">' . $xml($periodeKe) . '</Data></Cell>'
                    . '<Cell ss:StyleID="num"><Data ss:Type="Number">' . (float)$x['jumlah'] . '</Data></Cell>'
                    . '</Row>';
            }
        }
        $rowsXml .= '<Row><Cell ss:MergeAcross="5" ss:StyleID="tot"><Data ss:Type="String">TOTAL PENDAPATAN (' . $xml($periodeLabel) . ')</Data></Cell><Cell ss:StyleID="totNum"><Data ss:Type="Number">' . (float)$r['total'] . '</Data></Cell></Row>';

        return '<?xml version="1.0" encoding="UTF-8"?>'
            . '<?mso-application progid="Excel.Sheet"?>'
            . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
            . ' xmlns:o="urn:schemas-microsoft-com:office:office"'
            . ' xmlns:x="urn:schemas-microsoft-com:office:excel"'
            . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'
            . '<Styles>'
            . '<Style ss:ID="Default" ss:Name="Normal"><Font ss:FontName="Calibri" ss:Size="11"/></Style>'
            . '<Style ss:ID="title"><Font ss:FontName="Calibri" ss:Size="14" ss:Bold="1" ss:Color="#1E293B"/></Style>'
            . '<Style ss:ID="sub"><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#334155"/></Style>'
            . '<Style ss:ID="meta"><Font ss:FontName="Calibri" ss:Size="10" ss:Color="#64748B"/></Style>'
            . '<Style ss:ID="sec"><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#0F172A"/></Style>'
            . '<Style ss:ID="th"><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#2F66B5" ss:Pattern="Solid"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#CBD5E1"/></Borders></Style>'
            . '<Style ss:ID="thC"><Alignment ss:Horizontal="Center"/><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#2F66B5" ss:Pattern="Solid"/></Style>'
            . '<Style ss:ID="thR"><Alignment ss:Horizontal="Right"/><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1" ss:Color="#FFFFFF"/><Interior ss:Color="#2F66B5" ss:Pattern="Solid"/></Style>'
            . '<Style ss:ID="td"><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>'
            . '<Style ss:ID="tdC"><Alignment ss:Horizontal="Center"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>'
            . '<Style ss:ID="num"><NumberFormat ss:Format="&quot;Rp&quot;#,##0"/><Borders><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#E2E8F0"/></Borders></Style>'
            . '<Style ss:ID="tot"><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1"/><Interior ss:Color="#F1F5F9" ss:Pattern="Solid"/><Borders><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#94A3B8"/><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#334155"/></Borders></Style>'
            . '<Style ss:ID="totNum"><Font ss:FontName="Calibri" ss:Size="11" ss:Bold="1"/><Interior ss:Color="#F1F5F9" ss:Pattern="Solid"/><NumberFormat ss:Format="&quot;Rp&quot;#,##0"/><Borders><Border ss:Position="Top" ss:LineStyle="Continuous" ss:Weight="1" ss:Color="#94A3B8"/><Border ss:Position="Bottom" ss:LineStyle="Continuous" ss:Weight="2" ss:Color="#334155"/></Borders></Style>'
            . '</Styles>'
            . '<Worksheet ss:Name="Laporan Pendapatan">'
            . '<Table>'
            . '<Column ss:Width="40"/><Column ss:Width="140"/><Column ss:Width="70"/><Column ss:Width="170"/><Column ss:Width="120"/><Column ss:Width="70"/><Column ss:Width="120"/>'
            . $rowsXml
            . '</Table>'
            . '</Worksheet>'
            . '</Workbook>';
    }
}
