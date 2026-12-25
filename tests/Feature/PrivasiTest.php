<?php

use App\Exceptions\KonflikException;
use App\Models\Tenant;
use App\Services\RetentionService;
use App\Services\TenancyService;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => dataAwal());

function keluarkan(Tenant $t, string $tanggal): void
{
    app(TenancyService::class)->keluar($t, ['tanggal' => $tanggal, 'reason_id' => alasan('Pindah kota/kerja')], [], pengurus());
}

it('mengatur masa simpan 2 tahun setelah keluar', function () {
    ['tenant' => $t] = penghuniMasuk('A3', '3171000000000004', '2026-01-01');
    keluarkan($t, '2026-11-30');
    expect($t->fresh()->simpan_sampai->toDateString())->toBe('2028-11-30');
});

it('menghapus dokumen dan NIK otomatis saat masa simpan habis, nama tetap', function () {
    ['tenant' => $t] = penghuniMasuk('A3', '3171000000000005', '2026-01-01');
    keluarkan($t, '2026-02-01');
    $hasil = app(RetentionService::class)->jalankan(hari('2028-02-01'));

    $t->refresh();
    expect($hasil['dihapus'])->toBe(1)
        ->and($t->nik)->toBeNull()
        ->and($t->nama)->toBe('Penghuni Uji 3171000000000005')
        ->and($t->documents()->where('status', '!=', 'dihapus')->count())->toBe(0);
});

it('tidak menghapus data yang masa simpannya diperpanjang', function () {
    ['tenant' => $t] = penghuniMasuk('A3', '3171000000000006', '2026-01-01');
    keluarkan($t, '2026-02-01');
    app(RetentionService::class)->perpanjang($t, hari('2029-02-01'), 'Masih ada tunggakan', pengurus());
    app(RetentionService::class)->jalankan(hari('2028-02-01'));

    expect($t->fresh()->nik)->toBe('3171000000000006');
});

it('menolak hapus permanen penghuni yang masih tinggal', function () {
    ['tenant' => $t] = penghuniMasuk('A3', '3171000000000007');
    expect(fn () => app(RetentionService::class)->hapusPermanen($t, pengurus()))->toThrow(KonflikException::class);
});

it('menghapus permanen data pribadi termasuk dari jejak audit', function () {
    ['tenant' => $t] = penghuniMasuk('A3', '3171000000000008', '2026-01-01');
    keluarkan($t, '2026-02-01');
    app(RetentionService::class)->hapusPermanen($t, pengurus());

    $t->refresh();
    $jejak = Activity::query()->where('subject_type', 'tenant')->where('subject_id', $t->id)->get();
    expect($t->nama)->toStartWith('Data dihapus')
        ->and($t->no_hp)->toBeNull()
        ->and($jejak->pluck('attribute_changes')->toJson())->not->toContain('Penghuni Uji 3171000000000008')
        ->and($jejak->pluck('description'))->toContain('Data pribadi penghuni dihapus permanen');
});

it('mengekspor data satu penghuni dalam ZIP hanya untuk Pengurus', function () {
    ['tenant' => $t] = penghuniMasuk('A3', '3171000000000011');
    $this->actingAs(pemilik())->get(route('penghuni.ekspor', $t))->assertForbidden();

    $r = $this->actingAs(pengurus())->get(route('penghuni.ekspor', $t));
    $r->assertOk()->assertDownload('Data-'.$t->kode.'.zip');
});
