<?php

namespace App\Exports;

use App\Models\Expense;
use App\Models\Income;
use App\Models\Payment;
use App\Models\Setting;
use App\Models\User;
use App\Services\ReportService;
use App\Support\Format;
use App\Support\Periode;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Export Kustom (FR-44): pilih kolom dan urutan, pengelompokan dengan subtotal berupa rumus, sheet tambahan, hyperlink bukti.
 * Tidak pernah memuat NIK, No. KK, atau berkas identitas (BR-33).
 */
final class ExportKustom
{
    public const KOLOM = [
        'tanggal' => 'Tanggal',
        'kode' => 'Kode',
        'properti' => 'Properti',
        'kamar' => 'Kamar',
        'penghuni' => 'Penghuni',
        'kategori' => 'Kategori',
        'periode' => 'Periode tagihan',
        'metode' => 'Metode',
        'dibayar_ke' => 'Dibayar ke',
        'jumlah' => 'Jumlah',
        'keterangan' => 'Keterangan',
        'bukti' => 'Bukti',
    ];

    public const KOLOM_BAWAAN = ['tanggal', 'properti', 'kamar', 'kategori', 'metode', 'jumlah', 'keterangan', 'bukti'];

    public const KELOMPOK = ['tanpa' => 'Tanpa pengelompokan', 'bulan' => 'Per bulan', 'kategori' => 'Per kategori', 'kamar' => 'Per kamar', 'properti' => 'Per properti'];

    public const SUMBER = ['pemasukan' => 'Pemasukan', 'pengeluaran' => 'Pengeluaran'];

    public function __construct(private readonly ReportService $report) {}

    /**
     * @param  array<string, mixed>  $atur
     * @return array<string, mixed>
     */
    public static function normalisasi(array $atur): array
    {
        $kolom = array_values(array_filter((array) ($atur['kolom'] ?? self::KOLOM_BAWAAN), fn ($k) => isset(self::KOLOM[$k])));
        if (! in_array('jumlah', $kolom, true)) {
            $kolom[] = 'jumlah';
        }
        $sumber = array_values(array_intersect(array_keys(self::SUMBER), (array) ($atur['sumber'] ?? ['pemasukan', 'pengeluaran'])));

        return [
            'kolom' => $kolom,
            'kelompok' => isset(self::KELOMPOK[$atur['kelompok'] ?? '']) ? $atur['kelompok'] : 'tanpa',
            'sumber' => $sumber ?: ['pemasukan', 'pengeluaran'],
            'sheet_ringkasan' => (bool) ($atur['sheet_ringkasan'] ?? true),
            'hyperlink' => (bool) ($atur['hyperlink'] ?? true),
            'sheet_tunggakan' => (bool) ($atur['sheet_tunggakan'] ?? false),
            'filter' => array_filter([
                'property_id' => $atur['filter']['property_id'] ?? null,
                'jenis' => $atur['filter']['jenis'] ?? null,
                'category_id' => $atur['filter']['category_id'] ?? null,
                'unit_id' => $atur['filter']['unit_id'] ?? null,
            ]),
        ];
    }

    /** @return Collection<int, array<string, mixed>> */
    public function baris(Periode $p, array $atur, string $sumber): Collection
    {
        $atur = self::normalisasi($atur);
        $data = $sumber === 'pemasukan' ? $this->report->incomes($p, $atur['filter'])->get() : $this->report->expenses($p, $atur['filter'])->get();

        $rows = $data->map(function (Income|Expense $m) use ($sumber) {
            $isIncome = $m instanceof Income;

            return [
                'tanggal' => $m->tanggal,
                'kode' => $m->kode,
                'properti' => $isIncome ? $m->property?->nama : $m->labelProperti(),
                'kamar' => $m->unit?->nomor,
                'penghuni' => $isIncome ? $m->tenant?->nama : null,
                'kategori' => $m->category?->nama,
                'periode' => $isIncome ? $m->payment?->bill?->labelPeriode() : null,
                'metode' => Payment::METODE[$m->metode] ?? $m->metode,
                'dibayar_ke' => $isIncome ? null : $m->dibayar_ke,
                'jumlah' => $m->jumlah,
                'keterangan' => $m->keterangan,
                'bukti' => $isIncome ? $m->punyaBukti() : $m->attachments->isNotEmpty(),
                '_url' => route('bukti.transaksi', ['jenis' => $sumber, 'id' => $m->id]),
                '_bulan' => Format::BULAN_PENDEK[$m->tanggal->month].' '.$m->tanggal->year,
                '_bulan_urut' => $m->tanggal->format('Y-m'),
            ];
        });

        return match ($atur['kelompok']) {
            'bulan' => $rows->sortBy([['_bulan_urut', 'asc'], ['tanggal', 'asc']])->values(),
            'kategori' => $rows->sortBy([['kategori', 'asc'], ['tanggal', 'asc']])->values(),
            'kamar' => $rows->sortBy([['kamar', 'asc'], ['tanggal', 'asc']])->values(),
            'properti' => $rows->sortBy([['properti', 'asc'], ['tanggal', 'asc']])->values(),
            default => $rows->values(),
        };
    }

    /** Pratinjau 10 baris pertama, sama dengan isi berkas (FR-44). */
    public function pratinjau(Periode $p, array $atur): array
    {
        $atur = self::normalisasi($atur);
        $hasil = [];
        foreach ($atur['sumber'] as $sumber) {
            $hasil[$sumber] = $this->baris($p, $atur, $sumber)->take(10)->map(fn ($r) => collect($atur['kolom'])->mapWithKeys(fn ($k) => [$k => $this->nilaiTampil($k, $r[$k])])->all())->all();
        }

        return $hasil;
    }

    private function nilaiTampil(string $kolom, mixed $v): string
    {
        return match ($kolom) {
            'tanggal' => Format::tanggal($v),
            'jumlah' => Format::rupiah($v),
            'bukti' => $v ? 'Lihat bukti' : 'Belum ada',
            default => (string) ($v ?? ''),
        };
    }

    public function buat(Periode $p, array $atur, ?User $oleh): Spreadsheet
    {
        $atur = self::normalisasi($atur);
        $ss = new Spreadsheet;
        $ss->removeSheetByIndex(0);
        $ss->getProperties()->setCreator((string) Setting::ambil('nama_usaha'))->setTitle('Export Kustom '.$p->label());
        $kunciKelompok = ['bulan' => '_bulan', 'kategori' => 'kategori', 'kamar' => 'kamar', 'properti' => 'properti'][$atur['kelompok']] ?? null;
        $totalSel = [];

        foreach ($atur['sumber'] as $sumber) {
            $ws = $ss->createSheet()->setTitle(self::SUMBER[$sumber]);
            $kolom = $atur['kolom'];
            ExcelGaya::header($ws, array_map(fn ($k) => self::KOLOM[$k], $kolom));
            $iJumlah = array_search('jumlah', $kolom, true) + 1;
            $hJumlah = ExcelGaya::huruf($iJumlah);
            $baris = $this->baris($p, $atur, $sumber);
            $r = 2;
            $kelompok = $kunciKelompok ? $baris->groupBy(fn ($x) => (string) ($x[$kunciKelompok] ?? '(kosong)')) : collect(['' => $baris]);
            foreach ($kelompok as $nama => $isi) {
                if ($kunciKelompok) {
                    $ws->setCellValue("A{$r}", $nama === '' ? '(kosong)' : $nama);
                    $ws->getStyle("A{$r}")->getFont()->setBold(true);
                    $ws->getStyle("A{$r}:".ExcelGaya::huruf(count($kolom))."{$r}")->getFill()->setFillType('solid')->getStartColor()->setRGB(ExcelGaya::KREM);
                    $r++;
                }
                $awal = $r;
                foreach ($isi as $x) {
                    foreach ($kolom as $i => $k) {
                        $sel = ExcelGaya::huruf($i + 1).$r;
                        match ($k) {
                            'tanggal' => $ws->setCellValue($sel, ExcelGaya::tanggal($x['tanggal'])),
                            'bukti' => $this->bukti($ws, $sel, $x['bukti'], $x['_url'], $atur['hyperlink']),
                            default => $ws->setCellValue($sel, $x[$k]),
                        };
                    }
                    $r++;
                }
                if ($kunciKelompok && $r > $awal) {
                    $ws->setCellValue("A{$r}", 'Subtotal '.($nama === '' ? '(kosong)' : $nama));
                    $ws->setCellValue("{$hJumlah}{$r}", "=SUBTOTAL(9,{$hJumlah}{$awal}:{$hJumlah}".($r - 1).')');
                    $ws->getStyle("A{$r}:{$hJumlah}{$r}")->getFont()->setBold(true);
                    $r += 2;
                }
            }
            if ($baris->isEmpty()) {
                $ws->setCellValue('A2', 'Tidak ada data pada periode ini');
                $r = 3;
            }
            $ws->setCellValue("A{$r}", 'Total '.strtolower(self::SUMBER[$sumber]));
            $ws->setCellValue("{$hJumlah}{$r}", "=SUBTOTAL(9,{$hJumlah}2:{$hJumlah}".max(2, $r - 1).')');
            $ws->getStyle("A{$r}:{$hJumlah}{$r}")->getFont()->setBold(true);
            $totalSel[$sumber] = "'".self::SUMBER[$sumber]."'!{$hJumlah}{$r}";
            if ($i = array_search('tanggal', $kolom, true)) {
                $h = ExcelGaya::huruf($i + 1);
                $ws->getStyle("{$h}2:{$h}{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::TANGGAL);
            } elseif (($kolom[0] ?? null) === 'tanggal') {
                $ws->getStyle("A2:A{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::TANGGAL);
            }
            $ws->getStyle("{$hJumlah}2:{$hJumlah}{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::RUPIAH);
            foreach ($kolom as $i => $k) {
                $ws->getColumnDimension(ExcelGaya::huruf($i + 1))->setWidth(match ($k) {
                    'keterangan' => 40, 'penghuni', 'kategori', 'dibayar_ke', 'properti' => 22, 'tanggal', 'kode', 'jumlah', 'periode' => 16, default => 12,
                });
            }
            ExcelGaya::cetak($ws);
        }

        if ($atur['sheet_tunggakan']) {
            $this->sheetTunggakan($ss, $p, $atur['filter']);
        }

        if ($atur['sheet_ringkasan']) {
            $ws = $ss->createSheet(0)->setTitle('Ringkasan');
            $ws->setCellValue('A1', 'Export Kustom '.(string) Setting::ambil('nama_usaha'))->setCellValue('A2', 'Periode: '.$p->label())->setCellValue('A3', 'Dibuat: '.Format::waktu(now()).' oleh '.($oleh?->nama ?? 'Sistem'));
            $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
            ExcelGaya::logo($ws, 'D1');
            $r = 5;
            foreach ($totalSel as $sumber => $ref) {
                $ws->setCellValue("A{$r}", 'Total '.strtolower(self::SUMBER[$sumber]))->setCellValue("B{$r}", '='.$ref);
                $r++;
            }
            if (isset($totalSel['pemasukan'], $totalSel['pengeluaran'])) {
                $ws->setCellValue("A{$r}", 'Saldo')->setCellValue("B{$r}", '=B5-B6');
                $ws->getStyle("A{$r}:B{$r}")->getFont()->setBold(true);
            }
            $ws->getStyle("B5:B{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::RUPIAH);
            ExcelGaya::lebar($ws, [28, 20]);
        }
        $ss->setActiveSheetIndex(0);

        return $ss;
    }

    private function sheetTunggakan(Spreadsheet $ss, Periode $p, array $filter): void
    {
        $ws = $ss->createSheet()->setTitle('Tunggakan');
        ExcelGaya::header($ws, ['Kamar', 'Penanggung jawab', 'Periode', 'Jatuh tempo', 'Jumlah', 'Terbayar', 'Sisa', 'Hari telat']);
        $r = 2;
        $tunggakan = $this->report->tunggakan($p, $filter);
        foreach ($tunggakan as $b) {
            $ws->setCellValue("A{$r}", $b->lease->unit->namaLengkap())
                ->setCellValue("B{$r}", $b->lease->penanggungJawab?->nama)
                ->setCellValue("C{$r}", $b->labelPeriode())
                ->setCellValue("D{$r}", ExcelGaya::tanggal($b->jatuh_tempo))
                ->setCellValue("E{$r}", $b->jumlah)
                ->setCellValue("F{$r}", $b->terbayar)
                ->setCellValue("G{$r}", "=E{$r}-F{$r}")
                ->setCellValue("H{$r}", $b->hariTelat());
            $r++;
        }
        if ($tunggakan->isEmpty()) {
            $ws->setCellValue('A2', 'Tidak ada tunggakan');
            $r = 3;
        }
        $ws->setCellValue("F{$r}", 'Total')->setCellValue("G{$r}", '=SUBTOTAL(9,G2:G'.($r - 1).')');
        $ws->getStyle("F{$r}:G{$r}")->getFont()->setBold(true);
        $ws->getStyle("D2:D{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::TANGGAL);
        $ws->getStyle("E2:G{$r}")->getNumberFormat()->setFormatCode(ExcelGaya::RUPIAH);
        ExcelGaya::lebar($ws, [14, 24, 18, 14, 16, 16, 16, 10]);
        ExcelGaya::cetak($ws);
    }

    private function bukti($ws, string $sel, bool $ada, string $url, bool $hyperlink): void
    {
        $ws->setCellValue($sel, $ada ? 'Lihat bukti' : 'Belum ada');
        if ($ada && $hyperlink) {
            $ws->getCell($sel)->getHyperlink()->setUrl($url);
            $ws->getStyle($sel)->getFont()->setUnderline(true)->getColor()->setRGB('155050');
        }
    }

    public function simpanKe(Spreadsheet $ss, string $path): void
    {
        $w = new Xlsx($ss);
        $w->setPreCalculateFormulas(true);
        $w->save($path);
    }
}
