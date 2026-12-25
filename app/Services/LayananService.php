<?php

namespace App\Services;

use App\Exceptions\KonflikException;
use App\Models\Deposit;
use App\Models\Lease;
use App\Models\LeaseService;
use App\Models\Service;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Layanan tambahan pada sewa, terutama sewa AC (FR-71, BR-45, BR-48).
 */
final class LayananService
{
    public function __construct(private readonly BillingService $billing, private readonly HargaService $harga) {}

    /**
     * Memasang layanan ke sewa. Biaya awal dan deposit disalin dari Master Data saat ini, jadi perubahan nanti tidak memengaruhinya.
     * Kamar yang sudah punya AC sewaan tidak dikenai biaya pemasangan (K-32).
     */
    public function pasang(Lease $lease, Service $layanan, CarbonImmutable $mulaiPeriode, ?User $oleh): LeaseService
    {
        return DB::transaction(function () use ($lease, $layanan, $mulaiPeriode, $oleh) {
            $l = Lease::query()->with('unit.property')->whereKey($lease->id)->lockForUpdate()->firstOrFail();
            if ($l->status !== 'aktif') {
                throw new KonflikException('Sewa ini sudah selesai.');
            }
            if (! $layanan->aktif || $layanan->jenis_properti !== $l->unit->property->jenis) {
                throw ValidationException::withMessages(['service_id' => 'Layanan ini tidak tersedia untuk kamar ini.']);
            }
            if ($l->leaseServices()->aktif()->where('service_id', $layanan->id)->exists()) {
                throw new KonflikException($layanan->nama.' sudah dipakai di sewa ini.');
            }
            $unit = Unit::query()->whereKey($l->unit_id)->lockForUpdate()->firstOrFail();
            if ($layanan->isSewaAc() && $unit->status_ac === 'bawaan') {
                throw new KonflikException('Kamar ini sudah punya AC bawaan kost, jadi tidak perlu sewa AC.');
            }
            $biaya = $layanan->biayaPada($mulaiPeriode);
            $terpasang = $layanan->isSewaAc() && $unit->status_ac === 'sewaan';
            $ls = $l->leaseServices()->create([
                'service_id' => $layanan->id,
                'mulai_periode' => $mulaiPeriode->toDateString(),
                'biaya_awal' => $terpasang ? 0 : $biaya['biaya_awal'],
                'dicatat_oleh' => $oleh?->id,
            ]);
            if ($biaya['deposit'] > 0) {
                Deposit::query()->create(['lease_id' => $l->id, 'lease_service_id' => $ls->id, 'jumlah' => $biaya['deposit'], 'dicatat_oleh' => $oleh?->id]);
            }
            if ($layanan->isSewaAc()) {
                $this->harga->terapkanStatusAc($unit, 'sewaan', $oleh);
            }

            return $ls;
        });
    }

    /** Tambah layanan ke sewa yang sudah berjalan; masuk ke tagihan pertama yang belum dibuat mulai periode yang dipilih. */
    public function tambahKeSewaBerjalan(Lease $lease, Service $layanan, CarbonImmutable $mulai, ?User $oleh): LeaseService
    {
        if (! collect($this->billing->periodeBelumDitagih($lease))->contains(fn (CarbonImmutable $p) => $p->isSameDay($mulai))) {
            throw ValidationException::withMessages(['mulai' => 'Tagihan periode itu sudah dibuat. Pilih periode yang belum ditagih.']);
        }

        return $this->pasang($lease, $layanan, $mulai, $oleh);
    }

    /** Menutup layanan saat sewa berakhir. AC tetap terpasang di kamar (BR-45). */
    public function tutup(Lease $lease, CarbonImmutable $tanggal): void
    {
        foreach ($lease->leaseServices()->aktif()->get() as $ls) {
            $ls->update(['selesai' => $tanggal->toDateString()]);
        }
    }

    /**
     * BR-45: saat pindah kamar, AC sewaan ikut ke kamar baru tanpa deposit dan pemasangan baru.
     * Deposit yang sudah ditagih tetap dihitung dari tagihan lamanya; yang belum sempat ditagih ikut ke tagihan kamar baru.
     */
    public function pindahkanAc(Lease $lama, Lease $baru, ?User $oleh): bool
    {
        $lsLama = $lama->leaseServices()->with('service', 'deposit')->whereHas('service', fn ($q) => $q->where('kunci_sistem', Service::SEWA_AC))->latest('id')->first();
        $tujuan = Unit::query()->with('property')->whereKey($baru->unit_id)->lockForUpdate()->firstOrFail();
        if (! $lsLama || $lsLama->service->jenis_properti !== $tujuan->property->jenis || $tujuan->status_ac === 'bawaan') {
            return false;
        }
        $belumDipasang = $lsLama->biaya_awal > 0 && ! $lsLama->sudahDitagih('biaya_awal');
        $sudahTerpasang = $tujuan->status_ac === 'sewaan';
        $ls = $baru->leaseServices()->create([
            'service_id' => $lsLama->service_id,
            'mulai_periode' => $baru->mulai->toDateString(),
            'biaya_periode' => $lsLama->biaya_periode,
            'biaya_awal' => $belumDipasang && ! $sudahTerpasang ? $lsLama->biaya_awal : 0,
            'dicatat_oleh' => $oleh?->id,
        ]);
        if ($deposit = $lsLama->deposit) {
            $deposit->update(['lease_id' => $baru->id] + ($lsLama->sudahDitagih('deposit') ? [] : ['lease_service_id' => $ls->id]));
        }
        if (! $sudahTerpasang) {
            $asal = Unit::query()->whereKey($lama->unit_id)->lockForUpdate()->firstOrFail();
            $this->harga->terapkanStatusAc($asal, 'tanpa', $oleh);
            $this->harga->terapkanStatusAc($tujuan, 'sewaan', $oleh);
        }

        return true;
    }

    /**
     * Layanan selain AC ikut ke kamar baru saat pindah: tanpa biaya awal baru, dan depositnya dipindahkan.
     *
     * @param  Collection<int, LeaseService>  $daftar  layanan yang masih aktif sebelum sewa lama ditutup
     */
    public function pindahkanLain(Collection $daftar, Lease $baru, ?User $oleh): void
    {
        $jenis = $baru->unit()->with('property')->firstOrFail()->property->jenis;
        foreach ($daftar as $lama) {
            if ($lama->service->jenis_properti !== $jenis) {
                continue;
            }
            $ls = $baru->leaseServices()->create([
                'service_id' => $lama->service_id, 'mulai_periode' => $baru->mulai->toDateString(), 'biaya_periode' => $lama->biaya_periode,
                'biaya_awal' => $lama->sudahDitagih('biaya_awal') ? 0 : $lama->biaya_awal, 'dicatat_oleh' => $oleh?->id,
            ]);
            if ($deposit = $lama->deposit) {
                $deposit->update(['lease_id' => $baru->id] + ($lama->sudahDitagih('deposit') ? [] : ['lease_service_id' => $ls->id]));
            }
        }
    }
}
