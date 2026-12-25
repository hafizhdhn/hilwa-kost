<?php

use App\Exceptions\KonflikException;
use App\Models\Facility;
use App\Models\Reason;
use App\Models\Service;
use App\Models\UnitType;
use App\Services\HargaService;
use App\Services\MasterDataService;
use App\Services\TenancyService;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    dataAwal();
    $this->master = app(MasterDataService::class);
});

it('menghapus item yang belum dipakai dan hanya menonaktifkan yang sudah dipakai', function () {
    $baru = $this->master->tambah(Facility::class, ['nama' => '  Dispenser ']);
    expect($baru->nama)->toBe('Dispenser');
    $this->master->hapus($baru);

    $kasur = Facility::query()->where('nama', 'Kasur')->first();
    expect(Facility::query()->where('nama', 'Dispenser')->exists())->toBeFalse()
        ->and(fn () => $this->master->hapus($kasur))->toThrow(KonflikException::class);
    $this->master->aturAktif($kasur, false);
    expect($kasur->fresh()->aktif)->toBeFalse();
});

it('mengunci item bawaan sistem', function () {
    $lainnya = Reason::query()->where('jenis', 'keluar')->where('nama', 'Lainnya')->first();
    foreach ([$lainnya, UnitType::sistem('non_ac'), Service::sistem(Service::SEWA_AC)] as $item) {
        expect(fn () => $this->master->hapus($item))->toThrow(KonflikException::class)
            ->and(fn () => $this->master->aturAktif($item, false))->toThrow(KonflikException::class);
    }
    expect(fn () => $this->master->gantiNama($lainnya, 'Lain'))->toThrow(KonflikException::class);
});

it('menolak nama kosong atau kembar tanpa membedakan huruf besar', function () {
    expect(fn () => $this->master->tambah(Facility::class, ['nama' => 'kasur']))->toThrow(ValidationException::class)
        ->and(fn () => $this->master->tambah(Facility::class, ['nama' => ' ']))->toThrow(ValidationException::class)
        ->and($this->master->tambah(Reason::class, ['jenis' => 'pindah', 'nama' => 'Lulus'])->exists)->toBeTrue();
});

it('mewajibkan keterangan untuk alasan Lainnya dan menolak alasan nonaktif', function () {
    ['tenant' => $t] = penghuniMasuk('A3', tanggal: '2026-01-01');
    $keluar = fn (array $d) => app(TenancyService::class)->keluar($t, $d + ['tanggal' => '2026-02-01'], [], pengurus());
    expect(fn () => $keluar(['reason_id' => alasan('Lainnya')]))->toThrow(ValidationException::class);
    $lulus = Reason::query()->find(alasan('Lulus'));
    $this->master->aturAktif($lulus, false);
    expect(fn () => $keluar(['reason_id' => $lulus->id]))->toThrow(ValidationException::class);
});

it('menghapus tipe kamar tambahan beserta riwayat harganya bila belum dipakai', function () {
    $tipe = app(HargaService::class)->buatTipe(['nama' => 'Kamar besar', 'jenis_properti' => 'kost', 'kapasitas' => 3, 'harga_default' => 2_000_000], pengurus());
    $this->master->hapus($tipe);
    expect(UnitType::query()->where('nama', 'Kamar besar')->exists())->toBeFalse();
});
