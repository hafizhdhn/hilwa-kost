<?php

namespace App\Services;

use App\Exceptions\KonflikException;
use App\Models\Attachment;
use App\Models\Bill;
use App\Models\Category;
use App\Models\Income;
use App\Models\Payment;
use App\Models\Property;
use App\Models\User;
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
                throw ValidationException::withMessages(['jumlah' => 'Jumlah melebihi total sisa tagihan ('.\App\Support\Format::rupiah($totalSisa).').']);
            }

            $lease = $bill->lease()->with('unit.property')->first();
            $property = $lease->unit->property;
            $kategori = Category::sistem($property->jenis === Property::KONTRAKAN ? Category::SEWA_KONTRAKAN : Category::SEWA_KAMAR);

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
                $kode = KodeGenerator::buat('BY', $tanggal);
                $income = Income::query()->create([
                    'kode' => $kode,
                    'tanggal' => $tanggal->toDateString(),
                    'property_id' => $property->id,
                    'unit_id' => $lease->unit_id,
                    'tenant_id' => $lease->penanggung_jawab_id,
                    'lease_id' => $lease->id,
                    'category_id' => $kategori->id,
                    'sumber' => 'pembayaran',
                    'metode' => $metode,
                    'jumlah' => $porsi,
                    'keterangan' => trim('Pembayaran '.$t->kode.($keterangan ? '. '.$keterangan : '')),
                    'dicatat_oleh' => $oleh?->id,
                ]);
                $payment = Payment::query()->create([
                    'kode' => $kode,
                    'bill_id' => $t->id,
                    'tanggal' => $tanggal->toDateString(),
                    'jumlah' => $porsi,
                    'metode' => $metode,
                    'status' => 'aktif',
                    'keterangan' => $keterangan,
                    'income_id' => $income->id,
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
            $payment->update(['status' => 'dibatalkan', 'alasan_batal' => $alasan]);
            $payment->income?->delete();
            $this->billing->hitungUlang($payment->bill);
            Audit::catat('pembayaran', 'Pembayaran dibatalkan', $payment, ['kode' => $payment->kode, 'jumlah' => $payment->jumlah, 'alasan' => $alasan], $oleh);

            return $payment;
        });
    }
}
