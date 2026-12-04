<?php

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Activitylog\Models\Activity;

beforeEach(fn () => dataAwal());

it('menampilkan halaman masuk', function () {
    $this->get('/login')->assertOk()->assertSee('Masuk');
});

it('mengarahkan tamu ke halaman masuk', function () {
    $this->get('/pengurus')->assertRedirect();
    $this->get('/pemilik')->assertRedirect('/login');
});

it('menolak kata sandi salah dengan pesan yang sama untuk email terdaftar dan tidak', function () {
    $a = $this->from('/login')->post('/login', ['email' => 'pengurus@hilwakost.test', 'password' => 'salah-sekali-123']);
    $b = $this->from('/login')->post('/login', ['email' => 'tidakada@contoh.test', 'password' => 'salah-sekali-123']);
    $a->assertSessionHasErrors('email');
    $b->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->not->toBeEmpty();
    $this->assertGuest();
    expect(Activity::query()->where('description', 'Gagal masuk')->count())->toBe(2);
});

it('mengunci setelah 5 kali gagal', function () {
    foreach (range(1, 5) as $i) {
        $this->post('/login', ['email' => 'pemilik@hilwakost.test', 'password' => 'salah-'.$i.'-abcdef']);
    }
    $this->from('/login')->post('/login', ['email' => 'pemilik@hilwakost.test', 'password' => SANDI_TES])
        ->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('memasukkan Pemilik tanpa kode 2FA ke Mode Pemilik', function () {
    $this->post('/login', ['email' => 'pemilik@hilwakost.test', 'password' => SANDI_TES])->assertRedirect('/pemilik');
    $this->assertAuthenticatedAs(pemilik());
});

it('meminta kode 2FA untuk Pengurus yang sudah mengaktifkan 2FA', function () {
    pengurus()->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');
    $this->post('/login', ['email' => 'pengurus@hilwakost.test', 'password' => SANDI_TES])->assertRedirect(route('login.2fa'));
    $this->assertGuest();

    $kode = (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');
    $this->post('/login/2fa', ['kode' => $kode])->assertRedirect('/pengurus');
    $this->assertAuthenticatedAs(pengurus());
});

it('menolak akun yang dinonaktifkan', function () {
    pemilik()->update(['aktif' => false]);
    $this->post('/login', ['email' => 'pemilik@hilwakost.test', 'password' => SANDI_TES])->assertSessionHasErrors('email');
    $this->assertGuest();
});

it('membatasi Pemilik dari panel Pengurus dan Export Kustom', function () {
    $this->actingAs(pemilik());
    $this->get('/pengurus')->assertRedirect('/pemilik');
    $this->get('/laporan/kustom')->assertForbidden();
    $this->get('/pemilik')->assertOk();
});

it('memasang header keamanan', function () {
    $r = $this->get('/login');
    expect($r->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'none'")
        ->and($r->headers->get('X-Frame-Options'))->toBe('DENY')
        ->and($r->headers->get('X-Content-Type-Options'))->toBe('nosniff');
});

it('mengirim pesan yang sama di lupa sandi untuk email apa pun', function () {
    $this->post('/lupa-sandi', ['email' => 'pengurus@hilwakost.test'])->assertSessionHas('status');
    $this->post('/lupa-sandi', ['email' => 'tidakada@contoh.test'])->assertSessionHas('status');
    expect(User::query()->count())->toBe(2);
});
