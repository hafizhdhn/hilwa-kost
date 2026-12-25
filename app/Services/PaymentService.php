<?php

namespace App\Services;

use App\Exceptions\KonflikException;
use App\Models\Attachment;
use App\Models\Bill;
use App\Models\Category;
use App\Models\Deposit;
use App\Models\Income;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Catat pembayaran (FR-21), kelebihan bayar (BR-13), dan pembalikan (FR-22, BR-21).
 */
final class PaymentService
{
    public function __construct(
        private readonly BillingService $billing,
        private readonly FileVault $vault,
        private readonly UploadProcessor $upload,
    ) {}

    /**
     * @param  list<UploadedFile|string>  $berkas  berkas bukti (UploadedFile atau path sementara)
     * @return list<Payment>
     */
    public function catat(Bill $bill, int $jumlah, CarbonImmutable $tanggal, string $metode, ?string $keterangan, array $berkas, ?User $oleh): array
    {
        if ($jumlah <= 0) {
            throw ValidationException::withMessages(['jumlah' => 'Jumlah harus lebih dari 0.']);
        }
        if (! array_key_exists($metode, Payment::METODE)) {
            throw ValidationException::withMessages(['metode' => 'Metode pembayaran tidak dikenal.']);
        }

        $bukti = array_map(fn ($b) => $this->upload->proses($b, 'bukti'), $berkas);

        return DB::transaction(function () use ($bill, $jumlah, $tanggal, $metode, $keterangan, $bukti, $oleh) {
            $bill = Bill::query()->whereKey($bill->id)->lockForUpdate()->firstOrFail();
            if ($bill->status === 'dibatalkan') {
                throw new KonflikException('Tagihan ini sudah dibatalkan dan tidak bisa dibayar.');
            }
            if ($bill->status === 'lunas') {
                throw new KonflikException('Tagihan ini sudah lunas.');
            }

            // BR-13: kelebihan dialokasikan ke cicilan atau periode berikutnya yang paling awal.
            $target = Bill::query()
                ->where('lease_id', $bill->lease_id)
                ->whereIn('status', Bill::BELUM_LUNAS)
                ->where(fn ($q) => $q->whereKey($bill->id)->orWhere('jatuh_tempo', '>', $bill->jatuh_tempo)
                    ->orWhere(fn ($w) => $w->where('jatuh_tempo', $bill->jatuh_tempo)->where('cicilan_ke', '>', (int) $bill->cicilan_ke)))
                ->orderByRaw('CASE WHEN id = ? THEN 0 ELSE 1 END', [$bill->id])
                ->orderBy('jatuh_tempo')->orderBy('cicilan_ke')
                ->lockForUpdate()
                ->get();

            $totalSisa = (int) $target->sum(fn (Bill $b) => $b->sisa());
            if ($jumlah > $totalSisa) {
                throw ValidationException::withMessages(['jumlah' => 'Jumlah melebihi total sisa tagihan ('.Format::rupiah($totalSisa).').']);
            }

            $paths = array_map(fn ($b) => ['path' => $this->vault->simpan($b['isi'], 'bukti'), 'b' => $b], $bukti);

            $hasil = [];
            $sisaBayar = $jumlah;
            foreach ($target as $t) {
                if ($sisaBayar <= 0) {
                    break;
                }
                $porsi = min($sisaBayar, $t->sisa());
                if ($porsi <= 0) {
                    continue;
                }
                $payment = Payment::query()->create([
                    'kode' => KodeGenerator::buat('BY', $tanggal),
                    'bill_id' => $t->id,
                    'tanggal' => $tanggal->toDateString(),
                    'jumlah' => $porsi,
                    'metode' => $metode,
                    'status' => 'aktif',
                    'keterangan' => $keterangan,
                    'dicatat_oleh' => $oleh?->id,
                ]);
                foreach ($paths as $p) {
                    Attachment::query()->create([
                        'attachable_type' => (new Payment)->getMorphClass(),
                        'attachable_id' => $payment->id,
                        'path' => $p['path'],
                        'nama_asli' => $p['b']['nama'],
                        'mime' => $p['b']['mime'],
                        'ukuran' => $p['b']['ukuran'],
                        'uploaded_by' => $oleh?->id,
                    ]);
                }
                $this->billing->hitungUlang($t);
                $this->sinkronPemasukan($t);
                $hasil[] = $payment;
                $sisaBayar -= $porsi;
            }

            return $hasil;
        });
    }

    public function batalkan(Payment $payment, string $alasan, ?User $oleh): Payment
    {
        $alasan = trim($alasan);
        if ($alasan === '') {
            throw ValidationException::withMessages(['alasan' => 'Alasan pembatalan wajib diisi.']);
        }

        return DB::transaction(function () use ($payment, $alasan, $oleh) {
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($payment->status === 'dibatalkan') {
                throw new KonflikException('Pembayaran ini sudah dibatalkan.');
            }
            $bill = Bill::query()->whereKey($payment->bill_id)->lockForUpdate()->firstOrFail();
            $layanan = $bill->items()->where('jenis', 'deposit')->where('terbayar', '>', 0)->pluck('lease_service_id');
            if ($layanan->isNotEmpty() && Deposit::query()->whereIn('lease_service_id', $layanan)->whereNotNull('dikembalikan')->exists()) {
                throw new KonflikException('Deposit di tagihan ini sudah dikembalikan. Batalkan pengembalian depositnya dulu.');
            }
            $payment->update(['status' => 'dibatalkan', 'alasan_batal' => $alasan]);
            $payment->incomes->each->delete();
            $this->billing->hitungUlang($bill);
            $this->sinkronPemasukan($bill);
            Audit::catat('pembayaran', 'Pembayaran dibatalkan', $payment, ['kode' => $payment->kode, 'jumlah' => $payment->jumlah, 'alasan' => $alasan], $oleh);

            return $payment;
        });
    }

    /**
     * BR-46: pembayaran dialokasikan berurutan ke komponen tagihan. Bagian deposit masuk Deposit (titipan), sisanya pendapatan.
     * Dijalankan juga setelah pembatalan karena alokasi pembayaran lain di tagihan yang sama ikut bergeser.
     */
    private function sinkronPemasukan(Bill $bill): void
    {
        $lease = $bill->lease()->with('unit.property')->first();
        $property = $lease->unit->property;
        $kategori = [
            'sewa' => Category::sistem($property->jenis === Property::KONTRAKAN ? Category::SEWA_KONTRAKAN : Category::SEWA_KAMAR)->id,
            'deposit' => Category::sistem(Category::DEPOSIT)->id,
        ];
        $bukanDeposit = (int) $bill->items()->where('jenis', '!=', 'deposit')->sum('jumlah');
        $sebelum = 0;
        foreach ($bill->payments()->where('status', 'aktif')->orderBy('id')->get() as $p) {
            $sampai = $sebelum + $p->jumlah;
            $sewa = max(0, min($sampai, $bukanDeposit) - $sebelum);
            $sebelum = $sampai;
            foreach (['sewa' => $sewa, 'deposit' => $p->jumlah - $sewa] as $jenis => $jumlah) {
                $income = $p->incomes->first(fn (Income $i) => ($i->category_id === $kategori['deposit']) === ($jenis === 'deposit'));
                if ($jumlah <= 0) {
                    $income?->delete();

                    continue;
                }
                if ($income) {
                    if ($income->jumlah !== $jumlah) {
                        $income->update(['jumlah' => $jumlah]);
                    }

                    continue;
                }
                $kodeDipakai = Income::withTrashed()->where('kode', $p->kode)->exists();
                Income::query()->create([
                    'kode' => $kodeDipakai || $jenis === 'deposit' ? KodeGenerator::buat('PM', $p->tanggal) : $p->kode,
                    'tanggal' => $p->tanggal->toDateString(),
                    'property_id' => $property->id,
                    'unit_id' => $lease->unit_id,
                    'tenant_id' => $bill->tenant_id,
                    'lease_id' => $lease->id,
                    'payment_id' => $p->id,
                    'category_id' => $kategori[$jenis],
                    'sumber' => 'pembayaran',
                    'metode' => $p->metode,
                    'jumlah' => $jumlah,
                    'keterangan' => trim(($jenis === 'deposit' ? 'Deposit layanan dari ' : 'Pembayaran ').$bill->kode.($p->keterangan ? '. '.$p->keterangan : '')),
                    'dicatat_oleh' => $p->dicatat_oleh,
                ]);
            }
        }
    }
}
