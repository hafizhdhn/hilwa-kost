<?php

namespace App\Exports;

use App\Models\Setting;
use App\Services\FileVault;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\MemoryDrawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Format Excel bersama (9.2): header tebal dan dibekukan, autofilter, Rp #.##0, tanggal dd mmm yyyy, A4 lanskap.
 */
final class ExcelGaya
{
    public const RUPIAH = '"Rp"#,##0;-"Rp"#,##0';

    public const TANGGAL = 'dd mmm yyyy';

    public const TEAL = '0C3A3A';

    public const KREM = 'F6F3EE';

    /** @param list<string> $kolom */
    public static function header(Worksheet $ws, array $kolom, int $baris = 1): void
    {
        foreach ($kolom as $i => $judul) {
            $ws->setCellValue([$i + 1, $baris], $judul);
        }
        $akhir = self::huruf(count($kolom));
        $ws->getStyle("A{$baris}:{$akhir}{$baris}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::TEAL]],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $ws->freezePane('A'.($baris + 1));
    }

    public static function cetak(Worksheet $ws): void
    {
        $ws->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setFitToWidth(1)->setFitToHeight(0);
        $ws->getPageMargins()->setTop(0.5)->setBottom(0.5)->setLeft(0.4)->setRight(0.4);
    }

    public static function lebar(Worksheet $ws, array $lebar): void
    {
        foreach ($lebar as $i => $w) {
            $ws->getColumnDimension(self::huruf($i + 1))->setWidth($w);
        }
    }

    public static function huruf(int $kolom): string
    {
        return Coordinate::stringFromColumnIndex($kolom);
    }

    public static function tanggal(\DateTimeInterface $t): float
    {
        return ExcelDate::PHPToExcel($t->format('Y-m-d'));
    }

    public static function judulTebal(Worksheet $ws, string $sel): void
    {
        $ws->getStyle($sel)->getFont()->setBold(true);
    }

    /** P25: logo usaha (bila diunggah) di sel tertentu, tinggi 48 px. */
    public static function logo(Worksheet $ws, string $sel): void
    {
        $path = Setting::ambil('logo_usaha');
        if (! $path) {
            return;
        }
        try {
            $gambar = MemoryDrawing::fromString(app(FileVault::class)->ambil($path));
        } catch (\Throwable) {
            return;
        }
        $gambar->setName('Logo')->setCoordinates($sel)->setHeight(48)->setWorksheet($ws);
    }
}
