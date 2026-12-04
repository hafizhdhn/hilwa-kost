<?php

namespace App\Exports;

use App\Models\Bill;
use App\Models\Category;
use App\Models\Expense;
use App\Models\Income;
use App\Models\Payment;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Unit;
use App\Models\User;
use App\Services\ReportService;
use App\Support\Format;
use App\Support\Periode;
use Carbon\CarbonImmutable;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Laporan Jadi (FR-43, bagian 9.2): sheet Info, Ringkasan, Pemasukan, Pengeluaran, Per Bulan, Per Kategori, Tunggakan.
 * Semua angka ringkasan berupa rumus SUMIFS atau SUBTOTAL yang merujuk sheet detail. Tanpa NIK (BR-33).
 */
final class LaporanJadi
{
    public function __construct(private readonly ReportService $report) {}

    public function namaBerkas(Periode $p): string
    {
        return 'Laporan-Hilwa-Kost_'.$p->namaBerkas().'.xlsx';
    }

    /** @param array<string, mixed> $filter */
    public function buat(Periode $p, array $filter, ?User $oleh): Spreadsheet
    {
        $ss = new Spreadsheet;
        $ss->getProperties()->setCreator((string) Setting::ambil('nama_usaha'))->setTitle('Laporan '.$p->label());
        $ss->getDefaultStyle()->getFont()->setName('Calibri')->setSize(11);

        $masuk = $this->report->incomes($p, $filter)->get();
        $keluar = $this->report->expenses($p, $filter)->get();
        $tunggakan = $this->report->tunggakan($p, $filter);
        $ringkas = $this->report->ringkasan($p, $filter);

        // Info
        $info = $ss->getActiveSheet()->setTitle('Info');
        $baris = [
            ['Nama usaha', (string) Setting::ambil('nama_usaha')],
            ['Laporan', 'Laporan Jadi pemasukan dan pengeluaran'],
            ['Periode', $p->label()],
            ['Filter', $this->labelFilter($filter)],
            ['Dibuat oleh', $oleh?->nama ?? 'Sistem'],
            ['Waktu dibuat', Format::waktu(now())],
            ['Catatan', 'Angka di sheet Ringkasan, Per Bulan, dan Per Kategori adalah rumus yang merujuk sheet Pemasukan dan Pengeluaran. Mengubah baris detail ikut mengubah total. Laporan ini tidak memuat NIK, No. KK, atau dokumen identitas.'],
        ];
        foreach ($baris as $i => [$k, $v]) {
            $info->setCellValue('A'.($i + 1), $k)->setCellValue('B'.($i + 1), $v);
        }
        $info->getStyle('A1:A7')->getFont()->setBold(true);
        $info->getColumnDimension('A')->setWidth(18);
        $info->getColumnDimension('B')->setWidth(100);
        $info->getStyle('B7')->getAlignment()->setWrapText(true);
        ExcelGaya::cetak($info);
        ExcelGaya::logo($info, 'C1');

        // Pemasukan
        $wsIn = $ss->createSheet()->setTitle('Pemasukan');
        ExcelGaya::header($wsIn, ['No', 'Tanggal', 'Properti', 'Kamar', 'Penghuni', 'Kategori', 'Periode', 'Metode', 'Jumlah', 'Keterangan', 'Bukti', 'Jenis']);
        $r = 2;
        foreach ($masuk as $n => $i) {
            /** @var Income $i */
            $wsIn->setCellValue("A{$r}", $n + 1)
                ->setCellValue("B{$r}", ExcelGaya::tanggal($i->tanggal))
                ->setCellValue("C{$r}", $i->property?->nama)
                ->setCellValue("D{$r}", $i->unit?->nomor)
                ->setCellValue("E{$r}", $i->tenant?->nama)
                ->setCellValue("F{$r}", $i->category?->nama)
                ->setCellValue("G{$r}", $i->payment?->bill?->labelPeriode() ?? '')
                ->setCellValue("H{$r}", Payment::METODE[$i->metode] ?? $i->metode)
                ->setCellValue("I{$r}", $i->jumlah)
                ->setCellValue("J{$r}", $i->keterangan)
                ->setCellValue("L{$r}", Property::JENIS[$i->property?->jenis] ?? '');
            $this->tautanBukti($wsIn, "K{$r}", $i->punyaBukti(), route('bukti.transaksi', ['jenis' => 'pemasukan', 'id' => $i->id]));
            $r++;
        }
        if ($masuk->isEmpty()) {
            $wsIn->setCellValue('A2', 'Tidak ada pemasukan pada periode ini');
            $r = 3;
        }
        $akhirIn = $r - 1;
        $wsIn->setCellValue("H{$r}", 'Total')->setCellValue("I{$r}", "=SUBTOTAL(9,I2:I{$akhirIn})");
        ExcelGaya::judulTebal($wsIn, "H{$r}:I{$r}");
        $wsIn->getStyle("B2:B{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::TANGGAL);
        $wsIn->getStyle("I2:I{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::RUPIAH);
        $wsIn->setAutoFilter("A1:L{$akhirIn}");
        ExcelGaya::lebar($wsIn, [6, 14, 18, 10, 24, 22, 16, 11, 16, 40, 12, 12]);
        ExcelGaya::cetak($wsIn);

        // Pengeluaran
        $wsOut = $ss->createSheet()->setTitle('Pengeluaran');
        ExcelGaya::header($wsOut, ['No', 'Tanggal', 'Properti', 'Kamar', 'Kategori', 'Dibayar ke', 'Metode', 'Jumlah', 'Keterangan', 'Bukti']);
        $r = 2;
        foreach ($keluar as $n => $e) {
            /** @var Expense $e */
            $wsOut->setCellValue("A{$r}", $n + 1)
                ->setCellValue("B{$r}", ExcelGaya::tanggal($e->tanggal))
                ->setCellValue("C{$r}", $e->labelProperti())
                ->setCellValue("D{$r}", $e->unit?->nomor)
                ->setCellValue("E{$r}", $e->category?->nama)
                ->setCellValue("F{$r}", $e->dibayar_ke)
                ->setCellValue("G{$r}", Payment::METODE[$e->metode] ?? $e->metode)
                ->setCellValue("H{$r}", $e->jumlah)
                ->setCellValue("I{$r}", $e->keterangan);
            $this->tautanBukti($wsOut, "J{$r}", $e->attachments->isNotEmpty(), route('bukti.transaksi', ['jenis' => 'pengeluaran', 'id' => $e->id]));
            $r++;
        }
        if ($keluar->isEmpty()) {
            $wsOut->setCellValue('A2', 'Tidak ada pengeluaran pada periode ini');
            $r = 3;
        }
        $akhirOut = $r - 1;
        $wsOut->setCellValue("G{$r}", 'Total')->setCellValue("H{$r}", "=SUBTOTAL(9,H2:H{$akhirOut})");
        ExcelGaya::judulTebal($wsOut, "G{$r}:H{$r}");
        $wsOut->getStyle("B2:B{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::TANGGAL);
        $wsOut->getStyle("H2:H{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::RUPIAH);
        $wsOut->setAutoFilter("A1:J{$akhirOut}");
        ExcelGaya::lebar($wsOut, [6, 14, 18, 10, 22, 22, 11, 16, 40, 12]);
        ExcelGaya::cetak($wsOut);

        $inJ = "Pemasukan!\$I\$2:\$I\${$akhirIn}";
        $inT = "Pemasukan!\$B\$2:\$B\${$akhirIn}";
        $inP = "Pemasukan!\$C\$2:\$C\${$akhirIn}";
        $inK = "Pemasukan!\$F\$2:\$F\${$akhirIn}";
        $inJenis = "Pemasukan!\$L\$2:\$L\${$akhirIn}";
        $outJ = "Pengeluaran!\$H\$2:\$H\${$akhirOut}";
        $outT = "Pengeluaran!\$B\$2:\$B\${$akhirOut}";
        $outP = "Pengeluaran!\$C\$2:\$C\${$akhirOut}";
        $outK = "Pengeluaran!\$E\$2:\$E\${$akhirOut}";

        // Tunggakan
        $wsT = $ss->createSheet()->setTitle('Tunggakan');
        ExcelGaya::header($wsT, ['Kamar', 'Penghuni', 'Periode', 'Cicilan ke-', 'Jatuh tempo', 'Jumlah', 'Terbayar', 'Sisa', 'Hari telat']);
        $r = 2;
        $hariIni = CarbonImmutable::today('Asia/Jakarta');
        foreach ($tunggakan as $b) {
            /** @var Bill $b */
            $wsT->setCellValue("A{$r}", $b->lease->unit->namaLengkap())
                ->setCellValue("B{$r}", $b->lease->penanggungJawab->nama)
                ->setCellValue("C{$r}", $b->labelPeriode())
                ->setCellValue("D{$r}", $b->cicilan_ke ? $b->cicilan_ke.'/4' : '-')
                ->setCellValue("E{$r}", ExcelGaya::tanggal($b->jatuh_tempo))
                ->setCellValue("F{$r}", $b->jumlah)
                ->setCellValue("G{$r}", $b->terbayar)
                ->setCellValue("H{$r}", "=F{$r}-G{$r}")
                ->setCellValue("I{$r}", $b->hariTelat($hariIni));
            $r++;
        }
        if ($tunggakan->isEmpty()) {
            $wsT->setCellValue('A2', 'Tidak ada tunggakan');
            $r = 3;
        }
        $akhirT = $r - 1;
        $wsT->setCellValue("G{$r}", 'Total')->setCellValue("H{$r}", "=SUBTOTAL(9,H2:H{$akhirT})");
        ExcelGaya::judulTebal($wsT, "G{$r}:H{$r}");
        $wsT->getStyle("E2:E{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::TANGGAL);
        $wsT->getStyle("F2:H{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::RUPIAH);
        $wsT->setAutoFilter("A1:I{$akhirT}");
        ExcelGaya::lebar($wsT, [14, 24, 18, 12, 14, 16, 16, 16, 10]);
        ExcelGaya::cetak($wsT);
        $totalTunggakanSel = "Tunggakan!H{$r}";

        // Ringkasan
        $wsR = $ss->createSheet(1)->setTitle('Ringkasan');
        $wsR->setCellValue('A1', 'Ringkasan '.$p->label());
        $wsR->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        ExcelGaya::header($wsR, ['Properti', 'Pemasukan', 'Pengeluaran', 'Saldo'], 3);
        $r = 4;
        $awalR = $r;
        foreach ($ringkas['per_properti'] as $pp) {
            $nama = $pp['nama'];
            $wsR->setCellValue("A{$r}", $nama)
                ->setCellValue("B{$r}", $pp['jenis'] === 'umum' ? 0 : "=SUMIFS({$inJ},{$inP},A{$r})")
                ->setCellValue("C{$r}", "=SUMIFS({$outJ},{$outP},A{$r})")
                ->setCellValue("D{$r}", "=B{$r}-C{$r}");
            $r++;
        }
        $akhirR = $r - 1;
        $wsR->setCellValue("A{$r}", 'Total')
            ->setCellValue("B{$r}", "=SUM({$inJ})")
            ->setCellValue("C{$r}", "=SUM({$outJ})")
            ->setCellValue("D{$r}", "=B{$r}-C{$r}");
        ExcelGaya::judulTebal($wsR, "A{$r}:D{$r}");
        $total = $r;
        $r += 2;
        $namaDeposit = Category::query()->where('kunci_sistem', Category::DEPOSIT)->value('nama');
        $namaKembali = Category::query()->where('kunci_sistem', Category::PENGEMBALIAN_DEPOSIT)->value('nama');
        $baris = [
            ['Deposit masuk (titipan)', "=SUMIFS({$inJ},{$inK},\"{$namaDeposit}\")"],
            ['Pengembalian deposit', "=SUMIFS({$outJ},{$outK},\"{$namaKembali}\")"],
            ['Saldo tanpa deposit', "=(B{$total}-B".($r).")-(C{$total}-B".($r + 1).')'],
            ['Deposit dipegang (sewa aktif)', $ringkas['deposit_dipegang']],
            ['Kamar terisi', $ringkas['kamar_terisi']],
            ['Kamar kosong', $ringkas['kamar_kosong']],
            ['Total tunggakan', "={$totalTunggakanSel}"],
        ];
        foreach ($baris as $i => [$k, $v]) {
            $wsR->setCellValue('A'.($r + $i), $k)->setCellValue('B'.($r + $i), $v);
        }
        $wsR->getStyle("B4:D{$total}")->getNumberFormat()->setFormatCode(ExcelGaya::RUPIAH);
        $wsR->getStyle('B'.$r.':B'.($r + 3))->getNumberFormat()->setFormatCode(ExcelGaya::RUPIAH);
        $wsR->getStyle('B'.($r + 6))->getNumberFormat()->setFormatCode(ExcelGaya::RUPIAH);
        ExcelGaya::lebar($wsR, [32, 18, 18, 18]);
        ExcelGaya::cetak($wsR);

        // Per Bulan
        $wsB = $ss->createSheet(4)->setTitle('Per Bulan');
        ExcelGaya::header($wsB, ['Bulan', 'Pemasukan Kost', 'Pemasukan Kontrakan', 'Pengeluaran', 'Saldo', 'Saldo kumulatif']);
        $r = 2;
        foreach ($ringkas['per_bulan'] as $b) {
            $awal = max($b['bulan'], $p->dari);
            $akhir = min($b['bulan']->endOfMonth()->startOfDay(), $p->sampai);
            $dA = "DATE({$awal->year},{$awal->month},{$awal->day})";
            $dZ = "DATE({$akhir->year},{$akhir->month},{$akhir->day})";
            $wsB->setCellValue("A{$r}", $b['label'])
                ->setCellValue("B{$r}", "=SUMIFS({$inJ},{$inT},\">=\"&{$dA},{$inT},\"<=\"&{$dZ},{$inJenis},\"Kost\")")
                ->setCellValue("C{$r}", "=SUMIFS({$inJ},{$inT},\">=\"&{$dA},{$inT},\"<=\"&{$dZ},{$inJenis},\"Kontrakan\")")
                ->setCellValue("D{$r}", "=SUMIFS({$outJ},{$outT},\">=\"&{$dA},{$outT},\"<=\"&{$dZ})")
                ->setCellValue("E{$r}", "=B{$r}+C{$r}-D{$r}")
                ->setCellValue("F{$r}", $r === 2 ? "=E{$r}" : '=F'.($r - 1)."+E{$r}");
            $r++;
        }
        $wsB->getStyle("B2:F{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::RUPIAH);
        ExcelGaya::lebar($wsB, [14, 18, 20, 18, 18, 18]);
        ExcelGaya::cetak($wsB);

        // Per Kategori
        $wsK = $ss->createSheet(5)->setTitle('Per Kategori');
        ExcelGaya::header($wsK, ['Jenis', 'Kategori', 'Total', 'Persentase']);
        $r = 2;
        foreach (['pemasukan' => [$inJ, $inK], 'pengeluaran' => [$outJ, $outK]] as $jenis => [$rngJ, $rngK]) {
            $kategori = collect($ringkas['per_kategori'])->where('jenis', $jenis);
            $awalK = $r;
            $akhirK = $r + $kategori->count() - 1;
            foreach ($kategori as $k) {
                $wsK->setCellValue("A{$r}", ucfirst($jenis))
                    ->setCellValue("B{$r}", $k['nama'])
                    ->setCellValue("C{$r}", "=SUMIFS({$rngJ},{$rngK},B{$r})")
                    ->setCellValue("D{$r}", "=IF(SUM({$rngJ})=0,0,C{$r}/SUM({$rngJ}))");
                $r++;
            }
            if ($kategori->isNotEmpty()) {
                $wsK->setCellValue("B{$r}", 'Total '.$jenis)->setCellValue("C{$r}", "=SUM(C{$awalK}:C{$akhirK})");
                ExcelGaya::judulTebal($wsK, "B{$r}:C{$r}");
                $r += 2;
            }
        }
        $wsK->getStyle("C2:C{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::RUPIAH);
        $wsK->getStyle("D2:D{$r}")->getNumberFormat()->setFormatCode('0.0%');
        ExcelGaya::lebar($wsK, [14, 28, 18, 12]);
        ExcelGaya::cetak($wsK);

        $ss->setActiveSheetIndex(1);

        return $ss;
    }

    private function tautanBukti($ws, string $sel, bool $ada, string $url): void
    {
        if ($ada) {
            $ws->setCellValue($sel, 'Lihat bukti');
            $ws->getCell($sel)->getHyperlink()->setUrl($url);
            $ws->getStyle($sel)->getFont()->setUnderline(true)->getColor()->setRGB('155050');
        } else {
            $ws->setCellValue($sel, 'Belum ada');
        }
    }

    public function labelFilter(array $filter): string
    {
        $bagian = [];
        if ($id = $filter['property_id'] ?? null) {
            $bagian[] = 'Properti: '.Property::find($id)?->nama;
        }
        if ($j = $filter['jenis'] ?? null) {
            $bagian[] = 'Jenis: '.(Property::JENIS[$j] ?? $j);
        }
        if ($id = $filter['category_id'] ?? null) {
            $bagian[] = 'Kategori: '.Category::find($id)?->nama;
        }
        if ($id = $filter['unit_id'] ?? null) {
            $bagian[] = 'Kamar: '.Unit::find($id)?->nomor;
        }

        return $bagian ? implode(', ', $bagian) : 'Semua properti';
    }

    public function simpanKe(Spreadsheet $ss, string $path): void
    {
        $w = new Xlsx($ss);
        $w->setPreCalculateFormulas(true);
        $w->save($path);
    }
}
