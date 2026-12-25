<?php

use App\Models\Setting;
use App\Models\Unit;
use App\Models\Vehicle;
use App\Services\AkunPenghuniService;
use App\Services\BillingService;
use App\Services\KendaraanService;
use App\Services\ParameterService as P;
use App\Services\ReminderService;
use App\Services\RetentionService;
use App\Services\TenancyService;
use App\Support\JadwalPengingat;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => dataAwal());

it('memakai nilai bawaan dan mencatat perubahan parameter', function () {
    expect(P::ambil(P::TAGIHAN_KOST))->toBe(14)->and(P::ambil(P::PENGINGAT_KOST))->toBe([5, 1]);
    app(P::class)->ubah(P::TAGIHAN_KOST, 20, 'Biar lebih awal', pengurus());
    expect(P::ambil(P::TAGIHAN_KOST))->toBe(20)
        ->and(Setting::query()->find(P::TAGIHAN_KOST)->updated_by)->toBe(pengurus()->id);
    $log = Activity::query()->where('log_name', 'parameter')->latest('id')->first();
    expect($log->properties->toArray())->toMatchArray(['nilai_lama' => '14 hari sebelum jatuh tempo', 'nilai_baru' => '20 hari sebelum jatuh tempo', 'alasan' => 'Biar lebih awal']);
});

it('menolak nilai di luar batas', function (string $kunci, mixed $nilai) {
    expect(fn () => app(P::class)->ubah($kunci, $nilai, null, pengurus()))->toThrow(ValidationException::class);
})->with([
    [P::TAGIHAN_KOST, 6], [P::TAGIHAN_KOST, 61], [P::TAGIHAN_KOST, 'abc'], [P::TAGIHAN_KOST, 14.5],
    [P::DEPOSIT_MIN, 60], [P::DEPOSIT_MAKS, 10], [P::CICILAN_JUMLAH, 6], [P::CICILAN_JARAK, 4],
    [P::PENGINGAT_KOST, []], [P::PENGINGAT_KOST, [5, 3, 2, 1]], [P::PENGINGAT_KOST, [20]], [P::MASA_SIMPAN, 0], ['kunci_asing', 1],
]);

it('membuat tagihan kost sesuai jumlah hari di parameter', function () {
    ['lease' => $l] = penghuniMasuk('A3', tanggal: '2026-12-01');
    $b = app(BillingService::class);
    expect($b->buatTagihanBerikutnya(hari('2026-12-17')))->toBe(0)
        ->and($b->buatTagihanBerikutnya(hari('2026-12-18')))->toBe(1);
});

it('menghitung hari pengingat dari parameter', function () {
    $jt = hari('2026-12-31');
    $cek = fn (array $p, string $t, int $telat = 3) => JadwalPengingat::untukTanggal($p, $jt, hari($t), $telat);
    expect($cek([5, 1], '2026-12-26'))->toBe(['jenis' => 'sebelum_hari', 'hari' => 5])
        ->and($cek([5, 1], '2026-12-27'))->toBeNull()
        ->and($cek(['1b', 5], '2026-11-30'))->toBe(['jenis' => 'sebelum_bulan', 'hari' => 1])
        ->and($cek([5], '2027-01-03'))->toBe(['jenis' => 'telat', 'hari' => 3])
        ->and($cek([5], '2027-01-04'))->toBeNull()
        ->and(JadwalPengingat::label('sebelum_hari', 5))->toBe('H-5');
});

it('mengirim pengingat semua kamar hanya ke Pengurus dan Pemilik', function () {
    ['tenant' => $t] = penghuniMasuk('A3', tanggal: '2026-12-10');
    $akun = app(AkunPenghuniService::class)->buat($t, pengurus())['user'];
    $akun->update(['kanal_notifikasi' => ['push' => true, 'email' => true, 'aplikasi' => true]]);
    pengurus()->update(['kanal_notifikasi' => ['aplikasi' => true]]);
    app(ReminderService::class)->kirim(hari('2026-12-05'));
    expect(pengurus()->notifications()->count())->toBe(1)->and($akun->notifications()->count())->toBe(0);
});

it('menyimpan lebih dari satu kendaraan dan mewajibkan nomor polisi motor', function () {
    ['tenant' => $t] = penghuniMasuk('A3', tambahan: ['kendaraan' => [
        ['jenis' => 'motor', 'merek_tipe' => 'Beat', 'nomor_polisi' => 'b1234 xyz'], ['jenis' => 'sepeda'],
    ]]);
    expect($t->vehicles)->toHaveCount(2)->and($t->vehicles[0]->nomor_polisi)->toBe('B 1234 XYZ')
        ->and(fn () => KendaraanService::tambah($t, [['jenis' => 'motor']], pengurus()))->toThrow(ValidationException::class);
});

it('menghapus kendaraan dan akun bersama data identitas, tanpa sisa nomor polisi di jejak audit', function () {
    ['tenant' => $t] = penghuniMasuk('A3', tanggal: '2026-01-01', tambahan: ['kendaraan' => [['jenis' => 'motor', 'nomor_polisi' => 'B 9876 QWE']]]);
    app(AkunPenghuniService::class)->buat($t, pengurus());
    app(TenancyService::class)->keluar($t, ['tanggal' => '2026-02-01', 'reason_id' => alasan('Lulus')], [], pengurus());
    app(RetentionService::class)->hapusPermanen($t, pengurus());

    $jejak = Activity::query()->get()->toJson();
    expect(Vehicle::query()->count())->toBe(0)->and($t->akun()->exists())->toBeFalse()
        ->and($jejak)->not->toContain('9876')->not->toContain('6281234567890');
});

it('hanya menerima nomor token 11 atau 12 digit', function () {
    kamar('A1')->update(['nomor_token_listrik' => '14012345678']);
    expect(kamar('A1')->nomor_token_listrik)->toBe('14012345678');
    Unit::query()->where('nomor', 'A2')->update(['nomor_token_listrik' => '123']);
})->throws(QueryException::class);
