<?php

namespace App\Http\Controllers;

use App\Exports\ExportKustom;
use App\Exports\LaporanJadi;
use App\Models\ExportLog;
use App\Models\ExportTemplate;
use App\Models\Tenant;
use App\Services\FileVault;
use App\Services\ReportService;
use App\Services\RetentionService;
use App\Support\Periode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use ZipArchive;

/** FR-43 sampai FR-47 dan FR-56: unduhan Excel, ZIP bukti, dan ekspor data satu penghuni. */
class LaporanController extends Controller
{
    private const XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    /** Membaca periode dari query: ?cepat=1b|3b|6b|1t atau ?dari=YYYY-MM-DD&sampai=YYYY-MM-DD. */
    public static function periode(Request $request, string $bawaan = '1b'): Periode
    {
        $request->validate([
            'cepat' => ['nullable', 'in:1b,3b,6b,1t'],
            'dari' => ['nullable', 'date_format:Y-m-d', 'required_with:sampai'],
            'sampai' => ['nullable', 'date_format:Y-m-d', 'required_with:dari'],
        ], [], ['dari' => 'tanggal dari', 'sampai' => 'tanggal sampai']);

        try {
            return $request->filled('dari')
                ? Periode::dariString($request->string('dari'), $request->string('sampai'))
                : Periode::aksiCepat($request->string('cepat')->toString() ?: $bawaan);
        } catch (\InvalidArgumentException $e) {
            throw ValidationException::withMessages(['dari' => $e->getMessage()]);
        }
    }

    /** @return array<string, int|string> */
    public static function filter(Request $request): array
    {
        $data = $request->validate([
            'property_id' => ['nullable', 'integer', 'exists:properties,id'],
            'jenis' => ['nullable', 'in:kost,kontrakan'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ]);

        return array_filter($data);
    }

    public function jadi(Request $request, LaporanJadi $laporan): BinaryFileResponse
    {
        Gate::authorize('unduhLaporanJadi');
        $p = self::periode($request);
        $filter = self::filter($request);
        $path = tempnam(sys_get_temp_dir(), 'hilwa-lap-');
        $laporan->simpanKe($laporan->buat($p, $filter, $request->user()), $path);
        $this->catat($request, 'jadi', $p, $filter);

        return response()->download($path, $laporan->namaBerkas($p), ['Content-Type' => self::XLSX, 'Cache-Control' => 'no-store, private'])->deleteFileAfterSend();
    }

    public function kustom(Request $request, ExportKustom $export): BinaryFileResponse
    {
        $p = self::periode($request);
        $atur = $this->aturKustom($request);
        $path = tempnam(sys_get_temp_dir(), 'hilwa-kus-');
        $export->simpanKe($export->buat($p, $atur, $request->user()), $path);
        $this->catat($request, 'kustom', $p, ExportKustom::normalisasi($atur));

        return response()->download($path, 'Export-Kustom-Hilwa-Kost_'.$p->namaBerkas().'.xlsx', ['Content-Type' => self::XLSX, 'Cache-Control' => 'no-store, private'])->deleteFileAfterSend();
    }

    /** FR-46: semua bukti transaksi pada periode dalam satu ZIP, nama berkas memakai kode transaksi. */
    public function zipBukti(Request $request, ReportService $report, FileVault $vault): BinaryFileResponse
    {
        $p = self::periode($request);
        $filter = self::filter($request);
        $path = tempnam(sys_get_temp_dir(), 'hilwa-zip-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $jumlah = 0;
        $tambah = function (string $folder, string $kode, $lampiran) use ($zip, $vault, &$jumlah) {
            foreach ($lampiran as $i => $l) {
                $ext = match ($l->mime) { 'application/pdf' => 'pdf', 'image/png' => 'png', 'image/webp' => 'webp', default => 'jpg' };
                $zip->addFromString($folder.'/'.$kode.($i ? '-'.($i + 1) : '').'.'.$ext, $vault->ambil($l->path));
                $jumlah++;
            }
        };
        foreach ($report->incomes($p, $filter)->get() as $m) {
            $tambah('pemasukan', $m->kode, $m->attachments->concat($m->payment?->attachments ?? collect()));
        }
        foreach ($report->expenses($p, $filter)->get() as $m) {
            $tambah('pengeluaran', $m->kode, $m->attachments);
        }
        if ($jumlah === 0) {
            $zip->addFromString('BACA-SAYA.txt', 'Tidak ada bukti transaksi pada periode '.$p->label().'.');
        }
        $zip->close();
        $this->catat($request, 'zip', $p, $filter);

        return response()->download($path, 'Bukti-Hilwa-Kost_'.$p->namaBerkas().'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private'])->deleteFileAfterSend();
    }

    public function eksporPenghuni(Request $request, Tenant $tenant, RetentionService $retensi): BinaryFileResponse
    {
        Gate::authorize('update', $tenant);
        $path = $retensi->ekspor($tenant, $request->user());

        return response()->download($path, 'Data-'.$tenant->kode.'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store, private'])->deleteFileAfterSend();
    }

    public function formulir(): View
    {
        return view('cetak.formulir-persetujuan');
    }

    /** @return array<string, mixed> */
    private function aturKustom(Request $request): array
    {
        if ($request->filled('template')) {
            $template = ExportTemplate::query()->whereKey($request->integer('template'))->where('user_id', $request->user()->id)->firstOrFail();

            return (array) $template->pengaturan;
        }
        $request->validate([
            'kolom' => ['nullable', 'array', 'max:20'],
            'kolom.*' => ['string', 'in:'.implode(',', array_keys(ExportKustom::KOLOM))],
            'kelompok' => ['nullable', 'in:'.implode(',', array_keys(ExportKustom::KELOMPOK))],
            'sumber' => ['nullable', 'array'],
            'sumber.*' => ['in:pemasukan,pengeluaran'],
        ]);

        return [
            'kolom' => $request->input('kolom'),
            'kelompok' => $request->input('kelompok'),
            'sumber' => $request->input('sumber'),
            'sheet_ringkasan' => $request->boolean('sheet_ringkasan', true),
            'hyperlink' => $request->boolean('hyperlink', true),
            'filter' => self::filter($request),
        ];
    }

    /** FR-47: setiap export dicatat. */
    private function catat(Request $request, string $jenis, Periode $p, array $filter): void
    {
        ExportLog::query()->create([
            'user_id' => $request->user()->id,
            'jenis' => $jenis,
            'dari' => $p->dari->toDateString(),
            'sampai' => $p->sampai->toDateString(),
            'filter' => $filter,
        ]);
    }
}
