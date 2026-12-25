<?php

namespace App\Services;

use App\Exceptions\KonflikException;
use App\Models\Attachment;
use App\Models\Category;
use App\Models\Deposit;
use App\Models\Expense;
use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Pengembalian deposit sewa dan deposit layanan (FR-73, BR-47).
 */
final class DepositService
{
    public function __construct(private readonly FileVault $vault, private readonly UploadProcessor $upload) {}

    /**
     * @param  array{potongan?: int|null, dikembalikan?: int|null, alasan_potongan?: string|null, tanggal: string, metode?: string|null}  $data
     * @param  list<UploadedFile|string>  $bukti
     */
    public function kembalikan(Deposit $deposit, array $data, array $bukti, ?User $oleh): Deposit
    {
        $tanggal = CarbonImmutable::parse($data['tanggal'], 'Asia/Jakarta')->startOfDay();
        if ($tanggal->greaterThan(CarbonImmutable::today('Asia/Jakarta'))) {
            throw ValidationException::withMessages(['tanggal' => 'Tanggal pengembalian tidak boleh setelah hari ini.']);
        }
        $berkas = array_map(fn ($b) => $this->upload->proses($b, 'bukti'), $bukti);

        return DB::transaction(function () use ($deposit, $data, $tanggal, $berkas, $oleh) {
            $d = Deposit::query()->with('lease.unit', 'lease.penanggungJawab', 'leaseService.service')->whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            if ($d->sudahKembali()) {
                throw new KonflikException('Deposit ini sudah dicatat kembali.');
            }
            if ($d->lease->status === 'aktif') {
                throw new KonflikException('Sewa masih aktif. Deposit dikembalikan setelah penghuni keluar.');
            }
            $total = $d->terkumpul();
            if ($total <= 0) {
                throw new KonflikException('Deposit ini belum pernah dibayar, jadi tidak ada yang dikembalikan.');
            }
            $potongan = (int) ($data['potongan'] ?? 0);
            $kembali = isset($data['dikembalikan']) ? (int) $data['dikembalikan'] : $total - $potongan;
            if ($potongan < 0 || $kembali < 0 || $potongan + $kembali !== $total) {
                throw ValidationException::withMessages(['dikembalikan' => 'Nominal kembali ditambah potongan harus sama dengan deposit '.Format::rupiah($total).'.']);
            }
            $alasan = trim((string) ($data['alasan_potongan'] ?? ''));
            if ($potongan > 0 && $alasan === '') {
                throw ValidationException::withMessages(['alasan_potongan' => 'Alasan potongan deposit wajib diisi.']);
            }

            $expense = null;
            if ($kembali > 0) {
                $unit = $d->lease->unit;
                $expense = Expense::query()->create([
                    'kode' => KodeGenerator::buat('PL', $tanggal),
                    'tanggal' => $tanggal->toDateString(),
                    'property_id' => $unit->property_id,
                    'unit_id' => $unit->id,
                    'lease_id' => $d->lease_id,
                    'category_id' => Category::sistem(Category::PENGEMBALIAN_DEPOSIT)->id,
                    'dibayar_ke' => $d->lease->penanggungJawab->nama,
                    'metode' => $data['metode'] ?? 'tunai',
                    'jumlah' => $kembali,
                    'keterangan' => 'Pengembalian '.lcfirst($d->nama()).' '.$unit->namaLengkap().($potongan > 0 ? ', dipotong '.Format::rupiah($potongan).': '.$alasan : ''),
                    'dicatat_oleh' => $oleh?->id,
                ]);
                foreach ($berkas as $b) {
                    Attachment::query()->create([
                        'attachable_type' => (new Expense)->getMorphClass(), 'attachable_id' => $expense->id,
                        'path' => $this->vault->simpan($b['isi'], 'bukti'), 'nama_asli' => $b['nama'],
                        'mime' => $b['mime'], 'ukuran' => $b['ukuran'], 'uploaded_by' => $oleh?->id,
                    ]);
                }
            }
            $d->update([
                'jumlah' => $total, 'dikembalikan' => $kembali, 'potongan' => $potongan, 'alasan_potongan' => $potongan > 0 ? mb_substr($alasan, 0, 255) : null,
                'dikembalikan_tanggal' => $tanggal->toDateString(), 'expense_id' => $expense?->id,
            ]);
            Audit::catat('deposit', $d->nama().' dikembalikan', $d, ['kamar' => $d->lease->unit->nomor, 'dikembalikan' => $kembali, 'potongan' => $potongan], $oleh);

            return $d;
        });
    }

    /** BR-47: setelah Kembali, status hanya bisa diubah lewat pembalikan beralasan. */
    public function batalkanPengembalian(Deposit $deposit, string $alasan, ?User $oleh): void
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw ValidationException::withMessages(['alasan' => 'Alasan pembatalan wajib diisi.']);
        }
        DB::transaction(function () use ($deposit, $alasan, $oleh) {
            $d = Deposit::query()->with('lease.unit', 'leaseService.service')->whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            if (! $d->sudahKembali()) {
                throw new KonflikException('Deposit ini belum dicatat kembali.');
            }
            $kembali = $d->dikembalikan;
            $d->expense?->delete();
            $d->update(['dikembalikan' => null, 'potongan' => null, 'alasan_potongan' => null, 'dikembalikan_tanggal' => null, 'expense_id' => null]);
            Audit::catat('deposit', 'Pengembalian '.lcfirst($d->nama()).' dibatalkan', $d, ['kamar' => $d->lease->unit->nomor, 'dikembalikan' => $kembali, 'alasan' => $alasan], $oleh);
        });
        $deposit->refresh();
    }
}
