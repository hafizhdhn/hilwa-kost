<?php

use App\Exceptions\KonflikException;
use App\Models\Bill;
use App\Models\Income;
use App\Models\Unit;
use App\Services\BillingService;
use App\Services\PaymentService;
use App\Services\TenancyService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => dataAwal());

it('membuat tagihan awal saat penghuni masuk', function () {
    ['bills' => $bills, 'lease' => $lease] = penghuniMasuk('A3');

    expect($bills)->toHaveCount(1)
        ->and($bills[0]->jumlah)->toBe(1_100_000)
        ->and($bills[0]->status)->toBe('belum_bayar')
        ->and($lease->penanggung_jawab_id)->not->toBeNull();
});

it('menolak penghuni tanpa KTP dan tanpa persetujuan data', function () {
    $unit = Unit::query()->where('nomor', 'A4')->first();
    expect(fn () => app(TenancyService::class)->tambahPenghuni([
        'nama' => 'Tanpa KTP', 'nik' => '3171000000000009', 'unit_id' => $unit->id, 'tanggal_masuk' => '2026-12-01', 'persetujuan_at' => '2026-12-01',
    ], [], pengurus()))->toThrow(ValidationException::class);

    expect(fn () => app(TenancyService::class)->tambahPenghuni([
        'nama' => 'Tanpa Persetujuan', 'nik' => '3171000000000010', 'unit_id' => $unit->id, 'tanggal_masuk' => '2026-12-01',
    ], [], pengurus()))->toThrow(ValidationException::class);
});

it('menolak NIK yang sama untuk penghuni berbeda', function () {
    penghuniMasuk('A3', '3171000000000001');
    expect(fn () => penghuniMasuk('A4', '3171000000000001'))->toThrow(ValidationException::class);
});

it('menyimpan NIK terenkripsi dan mencatat audit tanpa NIK', function () {
    ['tenant' => $t] = penghuniMasuk('A3', '3171000000000002', tambahan: ['nama' => 'Budi Contoh']);
    $mentah = DB::table('tenants')->where('id', $t->id)->value('nik');
    expect($mentah)->not->toContain('3171000000000002')
        ->and($t->fresh()->nik)->toBe('3171000000000002');

    $log = Activity::query()->where('subject_type', 'tenant')->where('event', 'created')->first();
    expect(json_encode($log->attribute_changes))->not->toContain('3171000000000002')->toContain('(disamarkan)');
});

it('mengubah status tagihan saat dibayar sebagian lalu lunas', function () {
    ['bills' => [$bill]] = penghuniMasuk('A3');
    $bayar = app(PaymentService::class);

    $bayar->catat($bill, 400_000, hari('2026-12-02'), 'tunai', null, [], pengurus());
    expect($bill->fresh()->status)->toBe('sebagian')->and($bill->fresh()->terbayar)->toBe(400_000);

    $bayar->catat($bill, 700_000, hari('2026-12-03'), 'transfer', null, [berkasPng()], pengurus());
    expect($bill->fresh()->status)->toBe('lunas')
        ->and((int) Income::query()->where('sumber', 'pembayaran')->sum('jumlah'))->toBe(1_100_000);
});

it('menolak bayar melebihi sisa, bayar tagihan lunas, dan metode tidak dikenal', function () {
    ['bills' => [$bill]] = penghuniMasuk('A3');
    $bayar = app(PaymentService::class);

    expect(fn () => $bayar->catat($bill, 5_000_000, hari('2026-12-02'), 'tunai', null, [], pengurus()))->toThrow(ValidationException::class)
        ->and(fn () => $bayar->catat($bill, 1000, hari('2026-12-02'), 'kripto', null, [], pengurus()))->toThrow(ValidationException::class);

    $bayar->catat($bill, 1_100_000, hari('2026-12-02'), 'tunai', null, [], pengurus());
    expect(fn () => $bayar->catat($bill, 1000, hari('2026-12-02'), 'tunai', null, [], pengurus()))->toThrow(KonflikException::class);
});

it('membatalkan pembayaran dan mengembalikan status tagihan', function () {
    ['bills' => [$bill]] = penghuniMasuk('A3');
    [$p] = app(PaymentService::class)->catat($bill, 1_100_000, hari('2026-12-02'), 'tunai', null, [], pengurus());
    app(PaymentService::class)->batalkan($p, 'Salah catat', pengurus());

    expect($bill->fresh()->status)->toBe('belum_bayar')->and($bill->fresh()->terbayar)->toBe(0);
});

it('membuat tagihan bulan berikutnya sekali saja (idempoten)', function () {
    penghuniMasuk('A3', '3171000000000003', '2026-11-01');
    $billing = app(BillingService::class);
    $pertama = $billing->buatTagihanBerikutnya(hari('2026-12-25'));
    $kedua = $billing->buatTagihanBerikutnya(hari('2026-12-25'));

    expect($pertama)->toBeGreaterThan(0)->and($kedua)->toBe(0)
        ->and(Bill::query()->count())->toBe(1 + $pertama);
});
