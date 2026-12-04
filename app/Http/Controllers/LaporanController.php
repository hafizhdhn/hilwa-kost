<?php

namespace App\Http\Controllers;

use App\Exports\ExportKustom;
use App\Exports\LaporanJadi;
use App\Models\ExportLog;
use App\Models\ExportTemplate;
use App\Models\Tenant;
use App\Services\Audit;
use App\Services\FileVault;
use App\Services\ReportService;
use App\Services\RetentionService;
use App\Support\Periode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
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

    /**
     * FR-46: siapkan ZIP bukti ber-password AES-256. Password dibuat acak dan hanya ditampilkan sekali;
     * pengaturan disimpan di sesi (terenkripsi) dan tautan unduh bertanda tangan berlaku 5 menit, sekali pakai.
     *
     * @return array{url: string, sandi: string}
     */
    public static function siapkanZip(Periode $p, array $filter): array
    {
        $token = Str::random(40);
        $sandi = implode('-', str_split(Str::upper(Str::random(12)), 4));
        session()->put('zip_bukti.'.$token, Crypt::encrypt(['sandi' => $sandi, 'dari' => $p->dari->toDateString(), 'sampai' => $p->sampai->toDateString(), 'filter' => $filter]));

        return ['url' => URL::temporarySignedRoute('laporan.zip', now()->addMinutes(5), ['token' => $token]), 'sandi' => $sandi];
    }

    public function zipBukti(Request $request, string $token, ReportService $report, FileVault $vault): BinaryFileResponse
    {
        // SEC: ZIP bukti wajib terenkripsi AES-256; jangan pernah membuat ZIP tanpa password.
        abort_unless(ZipArchive::isEncryptionMethodSupported(ZipArchive::EM_AES_256), 503, 'Server belum mendukung ZIP terenkripsi. Hubungi pengelola aplikasi.');
        $simpanan = $request->session()->pull('zip_bukti.'.$token);
        abort_unless(is_string($simpanan), 410, 'Tautan ZIP sudah dipakai atau kedaluwarsa. Buat ZIP baru dari halaman Export Kustom.');
        $atur = Crypt::decrypt($simpanan);
        $p = Periode::dariString($atur['dari'], $atur['sampai']);
        $filter = (array) $atur['filter'];

        $path = tempnam(sys_get_temp_dir(), 'hilwa-zip-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $jumlah = 0;
        $tambah = function (string $folder, string $kode, $lampiran) use ($zip, $vault, $atur, &$jumlah) {
            foreach ($lampiran->values() as $i => $l) {
                $ext = match ($l->mime) {
                    'application/pdf' => 'pdf', 'image/png' => 'png', 'image/webp' => 'webp', default => 'jpg'
                };
                $nama = $folder.'/'.$kode.($i ? '-'.($i + 1) : '').'.'.$ext;
                $zip->addFromString($nama, $vault->ambil($l->path));
                $zip->setEncryptionName($nama, ZipArchive::EM_AES_256, $atur['sandi']);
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
            $zip->setEncryptionName('BACA-SAYA.txt', ZipArchive::EM_AES_256, $atur['sandi']);
        }
        $zip->close();
        $this->catat($request, 'zip', $p, $filter + ['jumlah_file' => $jumlah]);
        Audit::catat('laporan', 'ZIP bukti diunduh', null, ['periode' => $p->label(), 'jumlah_file' => $jumlah] + $filter, $request->user());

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
            'sheet_tunggakan' => $request->boolean('sheet_tunggakan'),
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
        if ($jenis !== 'zip') {
            Audit::catat('laporan', 'Unduh '.ExportLog::JENIS[$jenis], null, ['periode' => $p->label()], $request->user());
        }
    }
}
