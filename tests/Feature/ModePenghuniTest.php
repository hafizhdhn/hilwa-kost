<?php

use App\Models\AccountLink;
use App\Models\BillPopupView;
use App\Models\Payment;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AkunPenghuniService;
use App\Services\BillingService;
use App\Services\PaymentService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->travelTo(hari('2026-12-01')->setTime(9, 0));
    dataAwal();
});

/** Penghuni dengan akun aktif; jatuh tempo tagihan pertama diatur supaya popup dan status bisa diuji. */
function akunPenghuni(string $kamar, string $nik, string $nama, string $hp, array $tambahan = []): array
{
    $h = penghuniMasuk($kamar, $nik, '2026-12-01', ['nama' => $nama, 'no_hp' => $hp] + $tambahan);
    ['user' => $u, 'tautan' => $t] = app(AkunPenghuniService::class)->buat($h['tenant'], pengurus());
    app(AkunPenghuniService::class)->pakaiTautan(basename($t), SANDI_TES);

    return $h + ['user' => $u->fresh()];
}

it('UK-01: mengarahkan tamu ke halaman masuk', function (string $url) {
    $this->get($url)->assertRedirect('/login');
})->with(['/penghuni', '/penghuni/tagihan', '/penghuni/tagihan/TG-2612-0001', '/penghuni/akun']);

it('menampilkan Beranda belum bayar beserta popup, lalu menutupnya sekali sehari', function () {
    ['user' => $u, 'bills' => [$b]] = akunPenghuni('A1', '3171000000000001', 'Siti Rahmawati', '081234567890');
    $b->update(['jatuh_tempo' => '2026-12-06']);
    $this->actingAs($u);
    $this->get('/penghuni')->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertSeeInOrder(['Selasa, 1 Desember 2026', 'Halo, Siti', 'Tagihan Desember 2026', 'Belum Bayar', 'Rp1.300.000', 'Dibayar paling lambat 6 Desember 2026', 'Minggu, 6 Des 2026', '5 hari lagi', 'Lihat rincian', 'Ada yang kurang jelas?', 'Tagihan jatuh tempo 5 hari lagi', 'Nanti saja']);
    $this->post("/penghuni/popup/{$b->kode}/tutup")->assertRedirect('/penghuni');
    $this->post("/penghuni/popup/{$b->kode}/tutup", ['lihat' => 1])->assertRedirect("/penghuni/tagihan/{$b->kode}");
    expect(BillPopupView::query()->count())->toBe(1);
    $this->get('/penghuni')->assertDontSee('Nanti saja');
    $this->travelTo(hari('2026-12-09')->setTime(9, 0));
    $this->get('/penghuni')->assertSee('Tagihan terlambat 3 hari')->assertSee('Sudah lewat jatuh tempo 3 hari')->assertSee('Segera lakukan pembayaran atau hubungi Pengurus.');
});

it('menampilkan sebagian, lunas, dan jatuh tempo berikutnya', function () {
    ['user' => $u, 'bills' => [$b]] = akunPenghuni('A1', '3171000000000001', 'Siti', '081234567890');
    $this->actingAs($u);
    app(PaymentService::class)->catat($b, 300_000, hari('2026-12-01'), 'qris', null, [], pengurus());
    $this->get('/penghuni')->assertSee('Sebagian')->assertSee('Rp1.000.000')->assertSee('Sisa dari Rp1.300.000');
    app(PaymentService::class)->catat($b->fresh(), 1_000_000, hari('2026-12-01'), 'transfer', null, [], pengurus());
    $this->get('/penghuni')->assertSeeInOrder(['Lunas', 'Terima kasih, pembayaran sudah diterima', 'Tanggal bayar', 'Selasa, 1 Des 2026', 'Transfer', 'Jatuh tempo berikutnya', 'Jumat, 1 Jan 2027'])->assertDontSee('Nanti saja');
    $this->get("/penghuni/tagihan/{$b->kode}")->assertSee('Sudah dibayar penuh')->assertSeeInOrder(['QRIS', 'Rp300.000', 'Transfer', 'Rp1.000.000']);
    $this->get('/penghuni/tagihan')->assertSee('Semua sudah lunas')->assertSee('1 Des 2026');
    Payment::query()->where('metode', 'qris')->firstOrFail()->update(['status' => 'dibatalkan', 'alasan_batal' => 'salah catat']);
    $this->get("/penghuni/tagihan/{$b->kode}")->assertDontSee('QRIS')->assertDontSee('salah catat');
});

it('menyaring tagihan per tahun, 12 per halaman, dan mengabaikan tahun yang tidak ada', function () {
    ['user' => $u, 'lease' => $l] = akunPenghuni('A1', '3171000000000001', 'Siti', '081234567890');
    app(BillingService::class)->lengkapiTagihan($l, hari('2027-12-20'));
    $this->actingAs($u);
    $this->get('/penghuni/tagihan')->assertSee('Menampilkan 12 dari 14 tagihan');
    $this->get('/penghuni/tagihan?page=2')->assertSee('Menampilkan 2 dari 14 tagihan')->assertSee('Desember 2026');
    $this->get('/penghuni/tagihan?tahun=2026')->assertSee('Menampilkan 1 dari 1 tagihan')->assertDontSee('Maret 2027');
    foreach (['tahun=1999', 'tahun=abc', 'tahun[]=2026', 'tahun=9999999999'] as $q) {
        $this->get('/penghuni/tagihan?'.$q)->assertOk()->assertSee('dari 14 tagihan');
    }
});

it('menjelaskan rincian AC di tagihan pertama', function () {
    ['user' => $u, 'bills' => [$b]] = akunPenghuni('A4', '3171000000000001', 'Ayu Kartika', '081234567890', ['ac' => 'sewa']);
    $this->actingAs($u)->get("/penghuni/tagihan/{$b->kode}")
        ->assertSeeInOrder(['Rincian biaya', 'Sewa kamar', 'Sewa AC', 'Pemasangan AC', 'Deposit AC', 'Total tagihan', 'Rp1.800.000', 'Deposit AC dikembalikan saat kamu keluar. Mulai Januari 2027 tagihannya Rp1.500.000 per bulan.']);
});

it('UK-02: tagihan orang lain dan kode yang tidak ada mendapat halaman 404 yang sama', function () {
    ['user' => $siti] = akunPenghuni('A1', '3171000000000001', 'Siti', '081234567890');
    ['bills' => [$rizky]] = akunPenghuni('A3', '3171000000000002', 'Rizky Pratama', '081234567891');
    $this->actingAs($siti);
    $a = $this->get('/penghuni/tagihan/'.$rizky->kode)->assertNotFound()->assertSee('Tagihan tidak ditemukan')->assertDontSee('Rizky');
    $b = $this->get('/penghuni/tagihan/TG-0000-0000')->assertNotFound();
    $bersih = fn (string $s) => preg_replace('/(csrf-token" content="|_token" value=")[^"]+/', '', $s);
    expect($bersih($a->getContent()))->toBe($bersih($b->getContent()));
    $this->post('/penghuni/popup/'.$rizky->kode.'/tutup')->assertNotFound();
    expect(BillPopupView::query()->count())->toBe(0);
});

it('UK-03: halaman tanpa akses tampil di Mode Penghuni tanpa isi panel', function () {
    ['user' => $u] = akunPenghuni('A1', '3171000000000001', 'Siti', '081234567890');
    $this->actingAs($u);
    $this->get('/pengurus/tagihan')->assertForbidden()->assertSee('Kamu tidak punya akses')->assertSee('khusus untuk Pengurus')->assertSee('Kembali ke Beranda')->assertDontSee('GALAT');
    $this->get('/pemilik')->assertForbidden()->assertSee('khusus untuk Pemilik');
    auth()->logout();
    $this->actingAs(pemilik())->get('/penghuni')->assertForbidden();
    $this->actingAs(pengurus())->get('/penghuni')->assertRedirect('/pengurus');
});

it('UK-06: semua aksi ubah lain ditolak dan data tidak berubah', function () {
    ['user' => $u, 'tenant' => $t, 'bills' => [$b]] = akunPenghuni('A1', '3171000000000001', 'Siti', '081234567890');
    $this->actingAs($u);
    foreach ([['post', '/penghuni'], ['put', '/penghuni/tagihan/'.$b->kode], ['patch', '/penghuni/tagihan/'.$b->kode], ['delete', '/penghuni/tagihan/'.$b->kode], ['post', '/penghuni/tagihan'], ['put', '/penghuni/akun'], ['patch', '/penghuni/profil'], ['post', '/penghuni/akun/sandi']] as [$cara, $url]) {
        expect($this->{$cara}($url, ['jumlah' => 1, 'status' => 'lunas', 'nama' => 'X'])->status())->toBe(403, $cara.' '.$url);
    }
    $this->get('/penghuni/tidak-ada')->assertNotFound();
    expect($b->fresh()->only('jumlah', 'status'))->toBe(['jumlah' => 1300000, 'status' => 'belum_bayar'])->and($t->fresh()->nama)->toBe('Siti');
});

it('UK-07: ganti kata sandi hanya mengubah kata sandi dan mengeluarkan perangkat lain', function () {
    ['user' => $u] = akunPenghuni('A1', '3171000000000001', 'Siti', '081234567890');
    DB::table('sessions')->insert(['id' => 'hp-lain', 'user_id' => $u->id, 'payload' => '', 'last_activity' => time()]);
    $this->actingAs($u);
    $isi = ['password' => 'SandiBaru2026', 'password_confirmation' => 'SandiBaru2026', 'peran' => 'pengurus', 'tenant_id' => null, 'aktif' => false, 'nama' => 'X'];
    $this->put('/penghuni/akun/sandi', $isi + ['sandi_lama' => 'salah12345'])->assertSessionHasErrors('sandi_lama');
    $this->put('/penghuni/akun/sandi', $isi + ['sandi_lama' => SANDI_TES])->assertRedirect('/penghuni/akun')->assertSessionHasNoErrors();
    $baru = $u->fresh();
    expect(Hash::check('SandiBaru2026', $baru->password))->toBeTrue()
        ->and($baru->only('peran', 'tenant_id', 'aktif', 'nama'))->toBe($u->only('peran', 'tenant_id', 'aktif', 'nama'))
        ->and(DB::table('sessions')->where('id', 'hp-lain')->exists())->toBeFalse();
    $this->get('/penghuni/akun')->assertOk()->assertSee('0812 •••• 7890')->assertDontSee('081234567890');
});

it('UK-08 dan UK-09: respons halaman tidak memuat data orang lain atau data yang disembunyikan', function () {
    ['user' => $dina, 'tenant' => $tDina, 'bills' => [$b]] = akunPenghuni('A2', '3171000000000001', 'Dina Lestari', '081234567890');
    ['user' => $nur] = akunPenghuni('A2', '3171000000000002', 'Nur Aisyah', '081234567891');
    Vehicle::query()->create(['tenant_id' => $tDina->id, 'jenis' => 'motor', 'nomor_polisi' => 'B 1111 AAA']);
    kamar('A2')->update(['nomor_token_listrik' => '14012345678']);
    $tDina->update(['catatan' => 'catatan rahasia']);
    foreach ([[$dina, ['Nur'], ['/penghuni', '/penghuni/tagihan', '/penghuni/akun', '/penghuni/tagihan/'.$b->kode]], [$nur, ['Dina', 'Lestari', '1.300.000', $b->kode], ['/penghuni', '/penghuni/tagihan', '/penghuni/akun']]] as [$user, $larang, $urls]) {
        foreach ($urls as $url) {
            $isi = $this->actingAs($user)->get($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->getContent();
            foreach ([...$larang, '14012345678', '1111 AAA', 'catatan rahasia', '31710000'] as $x) {
                expect($isi)->not->toContain($x);
            }
        }
    }
    $this->get('/penghuni')->assertSee('Tagihan Kamar A2 dibayar oleh penanggung jawab kamar');
    $this->get('/penghuni/tagihan')->assertSee('Tagihan kamar diurus penanggung jawab');
});

it('UK-16: setelah keluar tagihan tidak bisa dibuka dan tidak tersimpan di perangkat', function () {
    ['user' => $u, 'bills' => [$b]] = akunPenghuni('A1', '3171000000000001', 'Siti', '081234567890');
    $this->actingAs($u)->get('/penghuni/tagihan/'.$b->kode)->assertHeader('Cache-Control', 'no-store, private');
    $this->post('/keluar')->assertRedirect('/login');
    $this->get('/penghuni/tagihan/'.$b->kode)->assertRedirect('/login');
    expect(file_get_contents(public_path('sw.js')))->not->toContain("'/penghuni");
});

it('membuat kata sandi lewat undangan lalu langsung masuk', function () {
    ['tenant' => $t] = penghuniMasuk('A3', tambahan: ['nama' => 'Siti Rahmawati']);
    ['user' => $u, 'tautan' => $tautan] = app(AkunPenghuniService::class)->buat($t, pengurus());
    $url = '/undangan/'.basename($tautan);
    $this->get($url)->assertOk()->assertSee('Halo Siti, akun Kamar A3 sudah siap.')->assertSee('0812 •••• 7890')
        ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('Cache-Control', 'no-store, private');
    $this->from($url)->post($url, ['password' => 'pendek', 'password_confirmation' => 'pendek'])->assertRedirect($url)->assertSessionHasErrors('password');
    $this->post($url, ['password' => SANDI_TES, 'password_confirmation' => SANDI_TES, 'peran' => 'pengurus'])->assertRedirect('/penghuni');
    $this->assertAuthenticatedAs($u);
    expect($u->fresh()->peran)->toBe(User::PENGHUNI);
    auth()->logout();
    $this->get($url)->assertStatus(410)->assertSee('Tautan ini sudah dipakai atau sudah lewat 24 jam.')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->post($url, ['password' => 'SandiLain12345', 'password_confirmation' => 'SandiLain12345'])->assertStatus(410);

    $reset = basename(app(AkunPenghuniService::class)->aturUlang($u->fresh(), pengurus()));
    $this->get('/undangan/'.$reset)->assertOk()->assertSee('Atur ulang kata sandi');
    $this->travel(61)->minutes();
    $this->get('/undangan/'.$reset)->assertStatus(410)->assertSee('60 menit');
    expect(AccountLink::query()->where('jenis', 'reset')->count())->toBe(1);
});

it('mengeluarkan akun lain di perangkat yang sama saat undangan dipakai', function () {
    ['tenant' => $t] = penghuniMasuk('A3');
    ['user' => $u, 'tautan' => $tautan] = app(AkunPenghuniService::class)->buat($t, pengurus());
    $this->actingAs(pengurus())->post('/undangan/'.basename($tautan), ['password' => SANDI_TES, 'password_confirmation' => SANDI_TES])->assertRedirect('/penghuni');
    $this->assertAuthenticatedAs($u);
});

it('tidak mengembalikan Penghuni ke alamat panel yang dibuka sebelum masuk', function () {
    akunPenghuni('A1', '3171000000000001', 'Siti', '081234567890');
    $this->get('/pengurus/tagihan')->assertRedirect('/login');
    $this->post('/login', ['email' => '081234567890', 'password' => SANDI_TES])->assertRedirect('/penghuni');
    auth()->logout();
    $this->get('/penghuni/tagihan')->assertRedirect('/login');
    $this->post('/login', ['email' => '081234567890', 'password' => SANDI_TES])->assertRedirect('/penghuni/tagihan');
});

it('mengizinkan Penghuni menyimpan langganan push miliknya', function () {
    ['user' => $u] = akunPenghuni('A1', '3171000000000001', 'Siti', '081234567890');
    $this->actingAs($u)->postJson('/push/langganan', ['endpoint' => 'https://push.contoh.test/abc', 'keys' => ['p256dh' => 'kunci', 'auth' => 'auth']])->assertOk();
    expect($u->pushSubscriptions()->count())->toBe(1);
    $this->get('/penghuni/akun')->assertSee(hash('sha256', 'https://push.contoh.test/abc'));
    $this->deleteJson('/push/langganan', ['endpoint' => 'https://push.contoh.test/abc'])->assertOk();
    expect($u->pushSubscriptions()->count())->toBe(0);
});
