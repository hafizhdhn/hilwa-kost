<?php

namespace App\Services;

use App\Exceptions\KonflikException;
use App\Models\Lease;
use App\Models\PriceHistory;
use App\Models\Service;
use App\Models\Unit;
use App\Models\UnitType;
use App\Models\User;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Harga tipe kamar, biaya layanan, harga khusus, dan status AC (FR-69 sampai FR-71, FR-74, FR-76, BR-44, BR-48).
 * Tagihan yang sudah dibuat tidak pernah diubah dari sini.
 */
final class HargaService
{
    public const MAKS_HARGA = 1_000_000_000;

    public function __construct(private readonly BillingService $billing) {}

    /** Sewa aktif yang mengikuti harga tipe ini (tanpa harga khusus sewa maupun kamar). */
    public function sewaYangIkut(UnitType $tipe): Builder
    {
        return Lease::query()->aktif()->whereNull('harga_khusus')
            ->whereHas('unit', fn ($q) => $q->where('unit_type_id', $tipe->id)->whereNull('harga_khusus'));
    }

    /** Sewa aktif yang membayar layanan ini menurut biaya di Master Data. */
    public function sewaPemakaiLayanan(Service $layanan): Builder
    {
        return Lease::query()->aktif()->whereHas('leaseServices', fn ($q) => $q->aktif()->where('service_id', $layanan->id)->whereNull('biaya_periode'));
    }

    /** @param  array{nama: string, jenis_properti: string, kapasitas: int, harga_default: int, harga_berdua?: int|null}  $data */
    public function buatTipe(array $data, ?User $oleh): UnitType
    {
        $harga = $this->angka($data['harga_default'] ?? null, 'harga_default');
        $berdua = blank($data['harga_berdua'] ?? null) ? null : $this->angka($data['harga_berdua'], 'harga_berdua');

        return DB::transaction(function () use ($data, $harga, $berdua, $oleh) {
            $hariIni = CarbonImmutable::today('Asia/Jakarta')->toDateString();
            $tipe = UnitType::query()->create([
                'nama' => $data['nama'], 'jenis_properti' => $data['jenis_properti'], 'kapasitas' => $data['kapasitas'],
                'harga_default' => $harga, 'harga_berdua' => $berdua === $harga ? null : $berdua, 'berlaku_sejak' => $hariIni, 'aktif' => true,
            ]);
            $tipe->riwayatHarga()->create(['nilai' => ['harga_default' => $harga, 'harga_berdua' => $tipe->harga_berdua], 'berlaku_sejak' => $hariIni, 'diubah_oleh' => $oleh?->id]);

            return $tipe;
        });
    }

    public function ubahHargaTipe(UnitType $tipe, int $harga, ?int $berdua, CarbonImmutable $berlaku, ?User $oleh): void
    {
        $harga = $this->angka($harga, 'harga_default');
        $berdua = $berdua === null || $berdua === $harga ? null : $this->angka($berdua, 'harga_berdua');
        $this->periksaTanggal($berlaku);
        DB::transaction(function () use ($tipe, $harga, $berdua, $berlaku, $oleh) {
            $tipe = UnitType::query()->whereKey($tipe->id)->lockForUpdate()->firstOrFail();
            $this->catatRiwayat($tipe, ['harga_default' => $harga, 'harga_berdua' => $berdua], $berlaku, $oleh);
        });
        $tipe->refresh()->unsetRelation('riwayatHarga');
    }

    /** @param  array{nama: string, jenis_properti: string, biaya_periode: int, biaya_awal?: int, deposit?: int}  $data */
    public function buatLayanan(array $data, ?User $oleh): Service
    {
        $nilai = $this->nilaiLayanan($data);

        return DB::transaction(function () use ($data, $nilai, $oleh) {
            $hariIni = CarbonImmutable::today('Asia/Jakarta')->toDateString();
            $layanan = Service::query()->create(['nama' => $data['nama'], 'jenis_properti' => $data['jenis_properti'], 'berlaku_sejak' => $hariIni, 'aktif' => true] + $nilai);
            $layanan->riwayatHarga()->create(['nilai' => $nilai, 'berlaku_sejak' => $hariIni, 'diubah_oleh' => $oleh?->id]);

            return $layanan;
        });
    }

    /** @param  array{biaya_periode: int, biaya_awal?: int, deposit?: int}  $data */
    public function ubahBiayaLayanan(Service $layanan, array $data, CarbonImmutable $berlaku, ?User $oleh): void
    {
        $nilai = $this->nilaiLayanan($data);
        $this->periksaTanggal($berlaku);
        DB::transaction(function () use ($layanan, $nilai, $berlaku, $oleh) {
            $layanan = Service::query()->whereKey($layanan->id)->lockForUpdate()->firstOrFail();
            $this->catatRiwayat($layanan, $nilai, $berlaku, $oleh);
        });
        $layanan->refresh()->unsetRelation('riwayatHarga');
    }

    private function catatRiwayat(UnitType|Service $induk, array $nilai, CarbonImmutable $berlaku, ?User $oleh): void
    {
        $induk->riwayatHarga()->create(['nilai' => $nilai, 'berlaku_sejak' => $berlaku->toDateString(), 'diubah_oleh' => $oleh?->id]);
        $induk->unsetRelation('riwayatHarga');
        // Kolom di tabel induk menyimpan nilai dari catatan dengan tanggal berlaku paling akhir.
        /** @var PriceHistory $terbaru */
        $terbaru = $induk->riwayatHarga()->first();
        $induk->update($terbaru->nilai + ['berlaku_sejak' => $terbaru->berlaku_sejak->toDateString()]);
    }

    /** Harga sama dengan harga tipe berarti ikut harga tipe (BR-44). */
    public function normalkanHargaKamar(UnitType $tipe, mixed $harga): ?int
    {
        if (blank($harga)) {
            return null;
        }
        $harga = $this->angka($harga, 'harga_khusus');

        return $harga === $tipe->hargaPada(CarbonImmutable::today('Asia/Jakarta')) ? null : $harga;
    }

    /** FR-74: harga khusus untuk satu sewa aktif mulai periode yang tagihannya belum dibuat. */
    public function ubahHargaSewa(Lease $lease, int $harga, CarbonImmutable $mulai, ?string $alasan, ?User $oleh): void
    {
        $harga = $this->angka($harga, 'harga');
        DB::transaction(function () use ($lease, $harga, $mulai, $alasan, $oleh) {
            $l = Lease::query()->with('unit.type.riwayatHarga')->whereKey($lease->id)->lockForUpdate()->firstOrFail();
            if ($l->status !== 'aktif') {
                throw new KonflikException('Sewa ini sudah selesai.');
            }
            $pilihan = $this->pilihanMulaiHarga($l);
            if (! collect($pilihan)->contains(fn (CarbonImmutable $p) => $p->isSameDay($mulai))) {
                throw ValidationException::withMessages(['mulai' => 'Tagihan periode itu sudah dibuat. Pilih periode yang belum ditagih.']);
            }
            $lama = $l->hargaPada($mulai);
            $bawaan = $l->unit->hargaPada($mulai, $l->jumlahOrang());
            $ikut = $harga === $bawaan;
            $l->update($ikut
                ? ['harga_khusus' => null, 'harga_khusus_mulai' => null]
                : ['harga_khusus' => $harga, 'harga_khusus_mulai' => $mulai->toDateString()]);
            Audit::catat('sewa', 'Harga sewa diubah', $l, array_filter([
                'harga_lama' => $lama, 'harga_baru' => $harga, 'mulai' => $mulai->toDateString(),
                'mengikuti' => $ikut ? 'Harga kamar' : 'Harga khusus sewa', 'alasan' => trim((string) $alasan) ?: null,
            ]), $oleh);
        });
        $lease->refresh();
    }

    /**
     * Sewa yang sudah punya harga khusus hanya bisa diganti mulai periode berikutnya, supaya tidak ada periode tanpa harga yang jelas.
     *
     * @return list<CarbonImmutable>
     */
    public function pilihanMulaiHarga(Lease $lease): array
    {
        return $this->billing->periodeBelumDitagih($lease, $lease->harga_khusus !== null ? 1 : 3);
    }

    /** FR-76, BR-48: status AC menentukan tipe harga kamar. Terkunci selama penghuninya masih menyewa AC. */
    public function ubahStatusAc(Unit $unit, string $status, ?User $oleh): void
    {
        if (! isset(Unit::STATUS_AC[$status])) {
            throw ValidationException::withMessages(['status_ac' => 'Status AC tidak dikenal.']);
        }
        DB::transaction(function () use ($unit, $status, $oleh) {
            $u = Unit::query()->with('property', 'type')->whereKey($unit->id)->lockForUpdate()->firstOrFail();
            if ($u->property->siklus() === 'tahunan') {
                throw ValidationException::withMessages(['status_ac' => 'Status AC hanya untuk kamar kost.']);
            }
            if ($u->status_ac === $status) {
                return;
            }
            if ($u->sewaAcAktif()) {
                throw new KonflikException('Penghuni kamar ini masih menyewa AC, jadi status AC belum bisa diubah.');
            }
            $this->terapkanStatusAc($u, $status, $oleh);
        });
        $unit->refresh();
    }

    /** Dipakai juga oleh alur masuk, pindah, dan keluar. */
    public function terapkanStatusAc(Unit $unit, string $status, ?User $oleh): void
    {
        $lama = $unit->status_ac;
        if ($lama === $status) {
            return;
        }
        $ubah = ['status_ac' => $status];
        $unit->loadMissing('type');
        if ($status === 'bawaan') {
            $ubah['unit_type_id'] = UnitType::sistem(UnitType::AC_BAWAAN)->id;
        } elseif ($unit->type->kunci_sistem === UnitType::AC_BAWAAN) {
            $ubah['unit_type_id'] = UnitType::sistem(UnitType::NON_AC)->id;
        }
        $unit->update($ubah);
        $unit->unsetRelation('type');
        Audit::catat('kamar', 'Status AC diubah', $unit, ['kamar' => $unit->nomor, 'dari' => Unit::STATUS_AC[$lama], 'ke' => Unit::STATUS_AC[$status]], $oleh);
    }

    private function nilaiLayanan(array $data): array
    {
        return [
            'biaya_periode' => $this->angka($data['biaya_periode'] ?? null, 'biaya_periode', 0),
            'biaya_awal' => $this->angka($data['biaya_awal'] ?? 0, 'biaya_awal', 0),
            'deposit' => $this->angka($data['deposit'] ?? 0, 'deposit', 0),
        ];
    }

    private function angka(mixed $nilai, string $kolom, int $min = 1): int
    {
        // Kolom angka di formulir bisa mengirim 1300000.0.
        $nilai = is_float($nilai) && floor($nilai) === $nilai && abs($nilai) < 1e12 ? (int) $nilai : $nilai;
        $n = is_int($nilai) ? $nilai : (is_string($nilai) && preg_match('/^\d{1,12}$/', $nilai) ? (int) $nilai : -1);
        if ($n < $min) {
            throw ValidationException::withMessages([$kolom => $min === 0 ? 'Nominal tidak boleh kurang dari 0.' : 'Harga harus lebih dari 0.']);
        }
        if ($n > self::MAKS_HARGA) {
            throw ValidationException::withMessages([$kolom => 'Nominal paling banyak '.Format::rupiah(self::MAKS_HARGA).'.']);
        }

        return $n;
    }

    private function periksaTanggal(CarbonImmutable $berlaku): void
    {
        $hariIni = CarbonImmutable::today('Asia/Jakarta');
        if ($berlaku->format('Y-m-d') < $hariIni->format('Y-m-d') || $berlaku->greaterThan($hariIni->addYear())) {
            throw ValidationException::withMessages(['berlaku_sejak' => 'Tanggal berlaku mulai hari ini sampai paling lama 1 tahun ke depan.']);
        }
    }
}
