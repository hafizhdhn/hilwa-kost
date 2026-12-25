<?php

use App\Exceptions\KonflikException;
use App\Models\AccountLink;
use App\Models\BillPopupView;
use App\Models\Category;
use App\Models\Deposit;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AkunPenghuniService;
use App\Services\BillingService;
use App\Services\ParameterService;
use App\Services\PaymentService;
use App\Services\PenghuniService;
use App\Services\PopupService;
use App\Services\TenancyService;
use Database\Seeders\DataAwalSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(hari('2026-12-01')->setTime(9, 0));
    dataAwal();
    $this->akun = app(AkunPenghuniService::class);
    $this->data = app(PenghuniService::class);
});

/** @return array{tenant: Tenant, user: User, bills: array} */
function penghuniBerakun(string $kamar, string $nik, string $nama, string $hp): array
{
    $h = penghuniMasuk($kamar, $nik, '2026-12-01', ['nama' => $nama, 'no_hp' => $hp]);
    ['user' => $u, 'tautan' => $t] = app(AkunPenghuniService::class)->buat($h['tenant'], pengurus());
    app(AkunPenghuniService::class)->pakaiTautan(basename($t), SANDI_TES);

    return $h + ['user' => $u->fresh()];
}

function masuk(string $identitas, string $sandi = SANDI_TES)
{
    return test()->from('/login')->post('/login', ['email' => $identitas, 'password' => $sandi]);
}

it('membuat akun satu kali per penghuni aktif dengan nomor HP tersimpan sebagai hash', function () {
    ['tenant' => $t] = penghuniMasuk('A3');
    ['user' => $u, 'tautan' => $tautan] = $this->akun->buat($t, pengurus());
    expect($u->peran)->toBe('penghuni')->and($u->statusAkun())->toBe('menunggu')
        ->and($u->no_hp_hash)->toHaveLength(64)->not->toContain('81234567890')
        ->and(AccountLink::query()->value('token_hash'))->not->toBe(basename($tautan))
        ->and(fn () => $this->akun->buat($t, pengurus()))->toThrow(KonflikException::class);

    ['tenant' => $lain] = penghuniMasuk('A4', '3171000000000002');
    expect(fn () => $this->akun->buat($lain, pengurus()))->toThrow(ValidationException::class);
});

it('UK-11 dan UK-12: undangan sekali pakai, mati setelah 24 jam atau dikirim ulang', function () {
    ['tenant' => $t] = penghuniMasuk('A3');
    ['user' => $u, 'tautan' => $a] = $this->akun->buat($t, pengurus());
    expect($this->akun->cariTautan(basename($a)))->not->toBeNull()->and($this->akun->cariTautan(basename($a)))->not->toBeNull();

    $b = $this->akun->kirimUlang($u, pengurus());
    expect($this->akun->pakaiTautan(basename($a), SANDI_TES))->toBeNull();
    $this->travel(25)->hours();
    expect($this->akun->pakaiTautan(basename($b), SANDI_TES))->toBeNull();

    $c = $this->akun->kirimUlang($u, pengurus());
    expect($this->akun->pakaiTautan(basename($c), SANDI_TES)?->id)->toBe($u->id)
        ->and($this->akun->pakaiTautan(basename($c), 'SandiLain12345'))->toBeNull()
        ->and($u->fresh()->statusAkun())->toBe('aktif')
        ->and($this->akun->pakaiTautan('token-asal', SANDI_TES))->toBeNull();
});

it('masuk dengan nomor HP dalam berbagai penulisan dan mengarah ke Mode Penghuni', function (string $isian) {
    ['user' => $u] = penghuniBerakun('A3', '3171000000000001', 'Siti', '081234567890');
    masuk($isian)->assertRedirect('/penghuni');
    $this->assertAuthenticatedAs($u);
})->with(['081234567890', '6281234567890', '+62 812-3456-7890']);

it('UK-13: terkunci setelah 5 kali salah walau penulisan nomor diganti', function () {
    penghuniBerakun('A3', '3171000000000001', 'Siti', '081234567890');
    foreach (['081234567890', '6281234567890', '+6281234567890', '0812 3456 7890', '0812-3456-7890'] as $n) {
        masuk($n, 'salah-banget-1');
    }
    masuk('081234567890')->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->postJson('/login', ['email' => '081234567890', 'password' => SANDI_TES])->assertStatus(429);
    expect(pengurus()->notifications()->count())->toBe(1);
});

it('hanya memberi tahu akun nonaktif bila kata sandinya benar', function () {
    ['user' => $u] = penghuniBerakun('A3', '3171000000000001', 'Siti', '081234567890');
    $this->akun->nonaktifkan($u, 'Nomor diganti', pengurus());
    masuk('081234567890', 'salah-banget-1')->assertSessionHasErrors(['email' => 'Email, nomor HP, atau kata sandi salah.']);
    masuk('081234567890')->assertSessionHasErrors(['email' => 'Akun kamu dinonaktifkan. Hubungi Pengurus.']);
    $this->assertGuest();
});

it('UK-03 sampai UK-06: menolak rute Pengurus, Pemilik, berkas, dan laporan', function () {
    ['user' => $u, 'tenant' => $t, 'bills' => [$b]] = penghuniBerakun('A3', '3171000000000001', 'Siti', '081234567890');
    $this->actingAs($u);
    foreach (['/pengurus', '/pengurus/kamar', '/pengurus/tagihan', '/pengurus/pengaturan/akun', '/pemilik', '/pemilik/laporan', '/pemilik/penghuni/'.$t->id,
        '/berkas/logo-usaha', '/berkas/foto-penghuni/'.$t->id, '/bukti/pemasukan/1', '/laporan/jadi', '/laporan/kustom', '/data-penghuni/'.$t->id.'/ekspor', '/formulir-persetujuan', '/tagihan/'.$b->kode.'/wa'] as $url) {
        expect($this->get($url)->status())->toBe(403, $url);
    }
    $this->put('/pemilik/akun/sandi', [])->assertForbidden();
    $dok = $t->documents()->first();
    $this->get(URL::temporarySignedRoute('berkas.dokumen', now()->addMinutes(5), ['dokumen' => $dok->id, 'aksi' => 'lihat']))->assertForbidden();

    foreach (['viewAny', 'create'] as $aksi) {
        expect(Gate::forUser($u)->allows($aksi, Tenant::class))->toBeFalse()->and(Gate::forUser($u)->allows($aksi, Deposit::class))->toBeFalse();
    }
    foreach (['view', 'update', 'delete'] as $aksi) {
        expect(Gate::forUser($u)->allows($aksi, $t))->toBeFalse()->and(Gate::forUser($u)->allows($aksi, $b))->toBeFalse();
    }
});

it('UK-02: tagihan orang lain sama dengan tidak ada, dan 10 percobaan memberi tahu Pengurus', function () {
    ['user' => $siti] = penghuniBerakun('A1', '3171000000000001', 'Siti', '081234567890');
    ['bills' => [$rizky]] = penghuniBerakun('A3', '3171000000000002', 'Rizky', '081234567891');
    foreach (range(1, 10) as $i) {
        expect($this->data->detail($siti, $rizky->kode))->toBeNull();
    }
    expect($this->data->detail($siti, 'TIDAK-ADA'))->toBeNull()->and(pengurus()->notifications()->count())->toBe(1);
});

it('UK-08 dan UK-09: data hanya milik sendiri, penghuni bersama tidak melihat jumlah dan nama', function () {
    ['user' => $dina, 'tenant' => $tDina, 'bills' => [$b]] = penghuniBerakun('A2', '3171000000000001', 'Dina', '081234567890');
    ['user' => $nur] = penghuniBerakun('A2', '3171000000000002', 'Nur', '081234567891');
    Vehicle::query()->create(['tenant_id' => $tDina->id, 'jenis' => 'motor', 'nomor_polisi' => 'B 1111 AAA']);
    kamar('A2')->update(['nomor_token_listrik' => '14012345678']);
    $tDina->update(['catatan' => 'catatan rahasia']);

    $isiDina = json_encode([$this->data->beranda($dina), $this->data->tagihan($dina), $this->data->detail($dina, $b->kode)]);
    $isiNur = json_encode([$this->data->beranda($nur), $this->data->tagihan($nur)]);
    foreach (['14012345678', '1111', 'catatan rahasia', '3171', 'Nur', 'tenant_id'] as $x) {
        expect($isiDina)->not->toContain($x);
    }
    expect($this->data->beranda($dina)['penanggung_jawab'])->toBeTrue()
        ->and($this->data->beranda($nur)['penanggung_jawab'])->toBeFalse()
        ->and($this->data->beranda($nur)['tagihan'])->toBe([])
        ->and($isiNur)->not->toContain('Dina')->not->toContain('1300000')
        ->and($this->data->detail($nur, $b->kode))->toBeNull();
});

it('UK-10: penanggung jawab baru hanya menerima tagihan yang belum lunas', function () {
    ['user' => $dina, 'bills' => [$lunas], 'lease' => $l] = penghuniBerakun('A2', '3171000000000001', 'Dina', '081234567890');
    ['user' => $nur, 'tenant' => $tNur] = penghuniBerakun('A2', '3171000000000002', 'Nur', '081234567891');
    app(PaymentService::class)->catat($lunas, 1_300_000, hari('2026-12-01'), 'tunai', null, [], pengurus());
    app(BillingService::class)->buatTagihanBerikutnya(hari('2026-12-20'));
    app(TenancyService::class)->gantiPenanggungJawab($l->fresh(), $tNur, pengurus());

    expect($this->data->detail($nur, $lunas->kode))->toBeNull()
        ->and($this->data->beranda($nur)['tagihan'])->toHaveCount(1)
        ->and($this->data->beranda($dina)['tagihan'])->toHaveCount(0)
        ->and($this->data->detail($dina, $lunas->kode)['status'])->toBe('lunas');
});

it('UK-14: menonaktifkan akun mengakhiri semua sesi', function () {
    ['user' => $u] = penghuniBerakun('A3', '3171000000000001', 'Siti', '081234567890');
    DB::table('sessions')->insert(['id' => 'sesi-siti', 'user_id' => $u->id, 'payload' => '', 'last_activity' => time()]);
    $ingat = $u->remember_token;
    $this->actingAs($u);
    $this->akun->nonaktifkan($u, 'Permintaan penghuni', pengurus());
    expect(DB::table('sessions')->where('user_id', $u->id)->count())->toBe(0)->and($u->fresh()->remember_token)->not->toBe($ingat)
        ->and(fn () => $this->akun->nonaktifkan($u, ' ', pengurus()))->toThrow(ValidationException::class);
    $this->get('/pemilik')->assertRedirect('/login');
    $this->assertGuest();
});

it('UK-15: akun masih aktif di hari keluar dan mati besoknya', function () {
    ['user' => $u, 'tenant' => $t] = penghuniBerakun('A3', '3171000000000001', 'Siti', '081234567890');
    $this->travelTo(hari('2026-12-10')->setTime(10, 0));
    app(TenancyService::class)->keluar($t, ['tanggal' => '2026-12-10', 'reason_id' => alasan('Lulus')], [], pengurus());
    masuk('081234567890')->assertRedirect('/penghuni');
    auth()->logout();

    $this->travelTo(hari('2026-12-11')->setTime(0, 1));
    masuk('081234567890')->assertSessionHasErrors('email');
    expect($u->fresh()->aktif)->toBeFalse();
});

it('menonaktifkan akun lewat proses harian sesuai parameter', function () {
    ['user' => $u, 'tenant' => $t] = penghuniBerakun('A3', '3171000000000001', 'Siti', '081234567890');
    ['user' => $tetap] = penghuniBerakun('A4', '3171000000000002', 'Rizky', '081234567891');
    app(ParameterService::class)->ubah(ParameterService::AKUN_NONAKTIF, 0, null, pengurus());
    app(TenancyService::class)->keluar($t, ['tanggal' => '2026-12-01', 'reason_id' => alasan('Lulus')], [], pengurus());
    expect($this->akun->nonaktifkanYangKeluar(hari('2026-12-01')))->toBe(1)
        ->and($u->fresh()->aktif)->toBeFalse()->and($tetap->fresh()->aktif)->toBeTrue()
        ->and(fn () => $this->akun->aktifkan($u->fresh(), pengurus()))->toThrow(KonflikException::class);
});

it('mengikuti nomor HP di data penghuni untuk masuk', function () {
    ['tenant' => $t] = penghuniBerakun('A3', '3171000000000001', 'Siti', '081234567890');
    $t->update(['no_hp' => '085711112222']);
    masuk('081234567890')->assertSessionHasErrors('email');
    masuk('085711112222')->assertRedirect('/penghuni');
});

it('menampilkan popup mulai H-5, sekali sehari, dan tidak lagi setelah lunas', function () {
    ['user' => $u, 'bills' => [$b]] = penghuniBerakun('A3', '3171000000000001', 'Siti', '081234567890');
    $b->update(['jatuh_tempo' => '2026-12-15']);
    $popup = app(PopupService::class);
    expect($popup->untuk($u, hari('2026-12-09')))->toBeNull()
        ->and($popup->untuk($u, hari('2026-12-10'))['sisa_hari'])->toBe('5 hari lagi');
    $popup->tutup($u, $b, hari('2026-12-10'));
    $popup->tutup($u, $b, hari('2026-12-10'));
    expect($popup->untuk($u, hari('2026-12-10')))->toBeNull()
        ->and(BillPopupView::query()->count())->toBe(1)
        ->and($popup->untuk($u, hari('2026-12-11')))->not->toBeNull()
        ->and($popup->untuk($u, hari('2026-12-17'))['sisa_hari'])->toBe('terlambat 2 hari');
    app(PaymentService::class)->catat($b->fresh(), 1_300_000, hari('2026-12-01'), 'tunai', null, [], pengurus());
    expect($popup->untuk($u, hari('2026-12-12')))->toBeNull();
});

it('menjaga akun awal tidak dibuat ulang saat server menyala lagi', function () {
    pengurus()->update(['email' => 'baru@hilwakost.test']);
    Property::query()->where('jenis', 'kost')->update(['nama' => 'Nama Baru']);
    $sebelum = [User::query()->count(), Unit::query()->count(), Category::query()->count()];
    (new DataAwalSeeder)->run();
    expect([User::query()->count(), Unit::query()->count(), Category::query()->count()])->toBe($sebelum);
});
