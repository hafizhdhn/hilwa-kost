<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\Lease;
use App\Support\JadwalTagihan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Tagihan otomatis (FR-18, FR-19, BR-02, BR-12, BR-16, BR-22).
 */
final class BillingService
{
    /**
     * Membuat tagihan pertama sewa baru. Untuk kontrakan dicicil, tanggal 4 cicilan bisa diubah (FR-19).
     *
     * @param  list<string>|null  $tanggalCicilan
     * @return list<Bill>
     */
    public function buatTagihanAwal(Lease $lease, ?array $tanggalCicilan = null): array
    {
        $periode = JadwalTagihan::periode($lease->mulai, $lease->tanggal_jatuh_tempo, $lease->siklus, $lease->mulai)[0];

        return $this->buatUntukPeriode($lease, $periode, $tanggalCicilan);
    }

    /**
     * Membuat tagihan periode berikutnya untuk semua sewa aktif (dipanggil cron harian). Idempoten.
     *
     * @return int jumlah tagihan baru
     */
    public function buatTagihanBerikutnya(?CarbonImmutable $hariIni = null): int
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');
        $baru = 0;

        Lease::query()->aktif()->with('unit.property')->orderBy('id')->each(function (Lease $lease) use ($hariIni, &$baru) {
            $baru += $this->lengkapiTagihan($lease, $hariIni);
        });

        return $baru;
    }

    public function lengkapiTagihan(Lease $lease, CarbonImmutable $hariIni): int
    {
        $hariSebelum = (int) config('hilwa.buat_tagihan_hari_sebelum.'.$lease->siklus, 35);
        $batas = $hariIni->addDays($hariSebelum);
        if ($lease->selesai && $lease->selesai->lessThan($batas)) {
            $batas = $lease->selesai;
        }
        $baru = 0;
        foreach (JadwalTagihan::periode($lease->mulai, $lease->tanggal_jatuh_tempo, $lease->siklus, $batas) as $periode) {
            if ($periode['jatuh_tempo']->greaterThan($batas) && ! $periode['periode_mulai']->equalTo($lease->mulai)) {
                continue;
            }
            if ($lease->selesai && $periode['periode_mulai']->greaterThan($lease->selesai)) {
                continue;
            }
            $ada = Bill::query()->where('lease_id', $lease->id)->whereDate('periode_mulai', $periode['periode_mulai']->toDateString())->exists();
            if ($ada) {
                continue;
            }
            $baru += count($this->buatUntukPeriode($lease, $periode));
        }

        return $baru;
    }

    /**
     * @param  array{periode_mulai: CarbonImmutable, periode_selesai: CarbonImmutable, jatuh_tempo: CarbonImmutable}  $periode
     * @param  list<string>|null  $tanggalCicilan
     * @return list<Bill>
     */
    private function buatUntukPeriode(Lease $lease, array $periode, ?array $tanggalCicilan = null): array
    {
        return DB::transaction(function () use ($lease, $periode, $tanggalCicilan) {
            $hasil = [];
            if ($lease->siklus === 'tahunan' && $lease->cara_bayar === 'cicil_25') {
                $nominal = JadwalTagihan::nominalCicilan($lease->harga);
                $tanggal = JadwalTagihan::jatuhTempoCicilan($periode['jatuh_tempo']);
                foreach ([0, 1, 2, 3] as $i) {
                    $jt = isset($tanggalCicilan[$i]) && $tanggalCicilan[$i] ? CarbonImmutable::parse($tanggalCicilan[$i]) : $tanggal[$i];
                    $hasil[] = $this->simpan($lease, $periode, $jt, $nominal[$i], $i + 1);
                }
            } else {
                $hasil[] = $this->simpan($lease, $periode, $periode['jatuh_tempo'], $lease->harga, null);
            }

            return array_values(array_filter($hasil));
        });
    }

    private function simpan(Lease $lease, array $periode, CarbonImmutable $jatuhTempo, int $jumlah, ?int $cicilanKe): ?Bill
    {
        $ada = Bill::query()
            ->where('lease_id', $lease->id)
            ->whereDate('periode_mulai', $periode['periode_mulai']->toDateString())
            ->where(fn ($q) => $cicilanKe === null ? $q->whereNull('cicilan_ke') : $q->where('cicilan_ke', $cicilanKe))
            ->exists();
        if ($ada) {
            return null;
        }

        return Bill::query()->create([
            'kode' => KodeGenerator::buat('TG', $jatuhTempo),
            'lease_id' => $lease->id,
            'periode_mulai' => $periode['periode_mulai']->toDateString(),
            'periode_selesai' => $periode['periode_selesai']->toDateString(),
            'cicilan_ke' => $cicilanKe,
            'jatuh_tempo' => $jatuhTempo->toDateString(),
            'jumlah' => $jumlah,
            'terbayar' => 0,
            'status' => 'belum_bayar',
        ]);
    }

    /** BR-16: status tersimpan dihitung dari jumlah terbayar pembayaran aktif. */
    public function hitungUlang(Bill $bill): Bill
    {
        $terbayar = (int) $bill->payments()->where('status', 'aktif')->sum('jumlah');
        $bill->terbayar = $terbayar;
        if ($bill->status !== 'dibatalkan') {
            $bill->status = match (true) {
                $terbayar >= $bill->jumlah => 'lunas',
                $terbayar > 0 => 'sebagian',
                default => 'belum_bayar',
            };
        }
        $bill->save();

        return $bill;
    }

    public function batalkan(Bill $bill, string $alasan): void
    {
        if ($bill->status === 'lunas') {
            throw new \App\Exceptions\KonflikException('Tagihan yang sudah lunas tidak bisa dibatalkan.');
        }
        $bill->update(['status' => 'dibatalkan', 'alasan_batal' => $alasan]);
    }
}
