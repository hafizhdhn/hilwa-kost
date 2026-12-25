<?php

namespace App\Services;

use App\Exceptions\KonflikException;
use App\Models\Bill;
use App\Models\Lease;
use App\Models\Service;
use App\Models\Unit;
use App\Support\JadwalTagihan;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Tagihan otomatis dan rinciannya (FR-18, FR-19, FR-72, BR-02, BR-12, BR-16, BR-22, BR-44 sampai BR-46).
 */
final class BillingService
{
    /**
     * Membuat tagihan pertama sewa baru. Untuk kontrakan dicicil, tanggal tiap cicilan bisa diubah (FR-19).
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

        Lease::query()->aktif()->with('unit.property', 'unit.type.riwayatHarga')->orderBy('id')->each(function (Lease $lease) use ($hariIni, &$baru) {
            $baru += $this->lengkapiTagihan($lease, $hariIni);
        });

        return $baru;
    }

    /** BR-43: jarak pembuatan tagihan diatur di Parameter Kost. */
    public static function hariSebelum(string $siklus): int
    {
        return ParameterService::ambil($siklus === 'tahunan' ? ParameterService::TAGIHAN_KONTRAKAN : ParameterService::TAGIHAN_KOST);
    }

    public function lengkapiTagihan(Lease $lease, CarbonImmutable $hariIni): int
    {
        $batas = $hariIni->addDays(self::hariSebelum($lease->siklus));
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
            if ($this->sudahAda($lease, $periode['periode_mulai'])) {
                continue;
            }
            $baru += count($this->buatUntukPeriode($lease, $periode));
        }

        return $baru;
    }

    private function sudahAda(Lease $lease, CarbonImmutable $periodeMulai): bool
    {
        return Bill::query()->where('lease_id', $lease->id)->whereDate('periode_mulai', $periodeMulai->toDateString())->exists();
    }

    /**
     * Periode berikutnya yang tagihannya belum dibuat; dasar pilihan "berlaku mulai" (FR-71, FR-74).
     *
     * @return list<CarbonImmutable>
     */
    public function periodeBelumDitagih(Lease $lease, int $jumlah = 3, ?CarbonImmutable $hariIni = null): array
    {
        $hariIni ??= CarbonImmutable::today('Asia/Jakarta');
        $terakhir = Bill::query()->where('lease_id', $lease->id)->max('periode_mulai');
        $sampai = max($hariIni, $lease->mulai, $terakhir ? CarbonImmutable::parse($terakhir, 'Asia/Jakarta') : $hariIni);
        $sampai = $lease->isTahunan() ? $sampai->addYears($jumlah + 1) : $sampai->addMonths($jumlah + 1);
        $hasil = [];
        foreach (JadwalTagihan::periode($lease->mulai, $lease->tanggal_jatuh_tempo, $lease->siklus, $sampai) as $p) {
            if ($p['periode_selesai']->lessThan($hariIni) || $this->sudahAda($lease, $p['periode_mulai'])) {
                continue;
            }
            $hasil[] = $p['periode_mulai'];
            if (count($hasil) >= $jumlah) {
                break;
            }
        }

        return $hasil;
    }

    /**
     * @param  array{periode_mulai: CarbonImmutable, periode_selesai: CarbonImmutable, jatuh_tempo: CarbonImmutable}  $periode
     * @param  list<string>|null  $tanggalCicilan
     * @return list<Bill>
     */
    private function buatUntukPeriode(Lease $lease, array $periode, ?array $tanggalCicilan = null): array
    {
        return DB::transaction(function () use ($lease, $periode, $tanggalCicilan) {
            // Sewa dikunci supaya cron dan Pengurus tidak membuat tagihan periode yang sama bersamaan.
            Lease::query()->whereKey($lease->id)->lockForUpdate()->first();
            $komponen = $this->komponen($lease, $periode['periode_mulai']);
            $hasil = [];
            if ($lease->siklus === 'tahunan' && $lease->cara_bayar === 'cicil') {
                $n = $lease->cicilan_jumlah;
                $tanggal = JadwalTagihan::jatuhTempoCicilan($periode['jatuh_tempo'], $n, $lease->cicilan_jarak_bulan);
                foreach (range(0, $n - 1) as $i) {
                    $jt = ! empty($tanggalCicilan[$i]) ? CarbonImmutable::parse($tanggalCicilan[$i], 'Asia/Jakarta') : $tanggal[$i];
                    $hasil[] = $this->simpan($lease, $periode, $jt, self::bagianCicilan($komponen, $n, $i), $i + 1);
                }
            } else {
                $hasil[] = $this->simpan($lease, $periode, $periode['jatuh_tempo'], $komponen, null);
            }

            return array_values(array_filter($hasil));
        });
    }

    /**
     * Komponen satu periode: sewa, layanan, biaya awal, lalu deposit layanan (BR-45, BR-46).
     *
     * @return list<array{jenis: string, nama: string, jumlah: int, lease_service_id: int|null}>
     */
    public function komponen(Lease $lease, CarbonImmutable $periodeMulai): array
    {
        $lease->loadMissing('unit.type.riwayatHarga');
        $layanan = $lease->leaseServices()->with('service.riwayatHarga', 'deposit')
            ->whereDate('mulai_periode', '<=', $periodeMulai->toDateString())
            ->where(fn ($q) => $q->whereNull('selesai')->orWhereDate('selesai', '>=', $periodeMulai->toDateString()))
            ->get();

        $item = [self::baris('sewa', $lease->isTahunan() ? 'Sewa kontrakan' : 'Sewa kamar', $lease->hargaPada($periodeMulai))];
        foreach ($layanan as $l) {
            $item[] = self::baris('layanan', $l->service->namaKomponen('layanan'), $l->biayaPada($periodeMulai), $l->id);
        }
        foreach ($layanan as $l) {
            if ($l->biaya_awal > 0 && ! $l->sudahDitagih('biaya_awal')) {
                $item[] = self::baris('biaya_awal', $l->service->namaKomponen('biaya_awal'), $l->biaya_awal, $l->id);
            }
        }
        foreach ($layanan as $l) {
            if ($l->deposit && ! $l->deposit->sudahKembali() && ! $l->sudahDitagih('deposit')) {
                $item[] = self::baris('deposit', $l->service->namaKomponen('deposit'), $l->deposit->jumlah, $l->id);
            }
        }

        return array_values(array_filter($item, fn ($i) => $i['jumlah'] > 0));
    }

    /** @return array{jenis: string, nama: string, jumlah: int, lease_service_id: int|null} */
    private static function baris(string $jenis, string $nama, int $jumlah, ?int $leaseServiceId = null): array
    {
        return ['jenis' => $jenis, 'nama' => $nama, 'jumlah' => $jumlah, 'lease_service_id' => $leaseServiceId];
    }

    /** Sewa dan layanan dibagi rata per cicilan; biaya awal dan deposit masuk cicilan pertama. */
    private static function bagianCicilan(array $komponen, int $n, int $i): array
    {
        $hasil = [];
        foreach ($komponen as $k) {
            if (in_array($k['jenis'], ['sewa', 'layanan'], true)) {
                $k['jumlah'] = JadwalTagihan::nominalCicilan($k['jumlah'], $n)[$i];
                $hasil[] = $k;
            } elseif ($i === 0) {
                $hasil[] = $k;
            }
        }

        return array_values(array_filter($hasil, fn ($k) => $k['jumlah'] > 0));
    }

    /**
     * Pratinjau biaya sebelum disimpan: tagihan pertama dan berikutnya (FR-71, FR-72).
     *
     * @param  iterable<Service>  $layananLain  layanan selain sewa AC
     * @return array{pertama: list<array{jenis: string, nama: string, jumlah: int}>, berikutnya: list<array{jenis: string, nama: string, jumlah: int}>, total_pertama: int, total_berikutnya: int}
     */
    public function pratinjau(Unit $unit, CarbonImmutable $tanggal, int $orang = 1, ?int $hargaKhusus = null, bool $sewaAc = false, iterable $layananLain = []): array
    {
        $unit->loadMissing('property', 'type.riwayatHarga');
        $sewa = self::baris('sewa', $unit->property->siklus() === 'tahunan' ? 'Sewa kontrakan' : 'Sewa kamar', $hargaKhusus ?: $unit->hargaPada($tanggal, $orang));
        $pertama = $berikutnya = [$sewa];
        foreach ([...($sewaAc ? [Service::sistem(Service::SEWA_AC)] : []), ...$layananLain] as $l) {
            $biaya = $l->biayaPada($tanggal);
            $bulanan = self::baris('layanan', $l->namaKomponen('layanan'), $biaya['biaya_periode']);
            $pertama[] = $bulanan;
            $berikutnya[] = $bulanan;
            if (! $l->isSewaAc() || $unit->status_ac !== 'sewaan') {
                $pertama[] = self::baris('biaya_awal', $l->namaKomponen('biaya_awal'), $biaya['biaya_awal']);
            }
            $pertama[] = self::baris('deposit', $l->namaKomponen('deposit'), $biaya['deposit']);
        }
        $saring = fn (array $d) => array_values(array_filter($d, fn ($i) => $i['jumlah'] > 0));
        $pertama = $saring($pertama);
        $berikutnya = $saring($berikutnya);

        return [
            'pertama' => $pertama, 'berikutnya' => $berikutnya,
            'total_pertama' => array_sum(array_column($pertama, 'jumlah')), 'total_berikutnya' => array_sum(array_column($berikutnya, 'jumlah')),
        ];
    }

    private function simpan(Lease $lease, array $periode, CarbonImmutable $jatuhTempo, array $komponen, ?int $cicilanKe): ?Bill
    {
        $ada = Bill::query()
            ->where('lease_id', $lease->id)
            ->whereDate('periode_mulai', $periode['periode_mulai']->toDateString())
            ->where(fn ($q) => $cicilanKe === null ? $q->whereNull('cicilan_ke') : $q->where('cicilan_ke', $cicilanKe))
            ->exists();
        if ($ada) {
            return null;
        }

        $bill = Bill::query()->create([
            'kode' => KodeGenerator::buat('TG', $jatuhTempo),
            'lease_id' => $lease->id,
            'tenant_id' => $lease->penanggung_jawab_id,
            'periode_mulai' => $periode['periode_mulai']->toDateString(),
            'periode_selesai' => $periode['periode_selesai']->toDateString(),
            'cicilan_ke' => $cicilanKe,
            'jatuh_tempo' => $jatuhTempo->toDateString(),
            'jumlah' => array_sum(array_column($komponen, 'jumlah')),
            'terbayar' => 0,
            'status' => 'belum_bayar',
        ]);
        foreach ($komponen as $k) {
            $bill->items()->create($k + ['terbayar' => 0]);
        }

        return $bill;
    }

    /** BR-16 dan BR-46: status dan alokasi komponen dihitung dari jumlah pembayaran aktif. */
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

        $sisa = $terbayar;
        foreach ($bill->items()->get() as $item) {
            $porsi = min($sisa, $item->jumlah);
            if ($item->terbayar !== $porsi) {
                $item->update(['terbayar' => $porsi]);
            }
            $sisa -= $porsi;
        }

        return $bill;
    }

    /** BR-38: tagihan yang belum lunas pindah ke penanggung jawab baru; yang sudah lunas tetap atas nama lama. */
    public function pindahkanTagihan(Lease $lease, int $tenantId): void
    {
        foreach ($lease->bills()->whereIn('status', Bill::BELUM_LUNAS)->get() as $b) {
            $b->update(['tenant_id' => $tenantId]);
        }
    }

    public function batalkan(Bill $bill, string $alasan): void
    {
        if ($bill->status === 'lunas') {
            throw new KonflikException('Tagihan yang sudah lunas tidak bisa dibatalkan.');
        }
        $bill->update(['status' => 'dibatalkan', 'alasan_batal' => $alasan]);
    }
}
