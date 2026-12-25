<?php

use App\Http\Controllers\Auth\DuaLangkahController;
use App\Http\Controllers\Auth\MasukController;
use App\Http\Controllers\Auth\SandiController;
use App\Http\Controllers\BerkasController;
use App\Http\Controllers\CronController;
use App\Http\Controllers\LaporanController;
use App\Http\Controllers\PemilikController;
use App\Http\Controllers\PenghuniController;
use App\Http\Controllers\PushController;
use App\Http\Controllers\UndanganController;
use App\Http\Controllers\WaController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => auth()->check()
    ? redirect(MasukController::beranda(auth()->user()))
    : redirect()->route('login'));

// U01 sampai U03
Route::middleware('guest')->group(function () {
    Route::get('/login', [MasukController::class, 'create'])->name('login');
    Route::post('/login', [MasukController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/login/2fa', [DuaLangkahController::class, 'create'])->name('login.2fa');
    Route::post('/login/2fa', [DuaLangkahController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/lupa-sandi', [SandiController::class, 'lupa'])->name('password.request');
    Route::post('/lupa-sandi', [SandiController::class, 'kirim'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/atur-sandi/{token}', [SandiController::class, 'atur'])->name('password.reset');
    Route::post('/atur-sandi', [SandiController::class, 'simpan'])->middleware('throttle:10,1')->name('password.update');
});

Route::post('/keluar', [MasukController::class, 'destroy'])->middleware('auth')->name('logout');

// U05: undangan dan atur ulang kata sandi Penghuni (FR-58, SEC-17).
Route::middleware('throttle:undangan')->group(function () {
    Route::get('/undangan/{token}', [UndanganController::class, 'tampil'])->where('token', '[A-Za-z0-9]+')->name('undangan');
    Route::post('/undangan/{token}', [UndanganController::class, 'simpan'])->where('token', '[A-Za-z0-9]+')->name('undangan.simpan');
});

// FR-26, FR-53, FR-63: langganan push per perangkat untuk semua peran.
Route::middleware(['auth', 'peran:pengurus,pemilik,penghuni', 'throttle:10,1'])->group(function () {
    Route::post('/push/langganan', [PushController::class, 'simpan'])->name('push.simpan');
    Route::delete('/push/langganan', [PushController::class, 'hapus'])->name('push.hapus');
});

// Rute bersama Pengurus dan Pemilik (hak dicek di Policy/Gate).
Route::middleware(['auth', 'peran:pengurus,pemilik'])->group(function () {
    // FR-15, SEC-07: berkas lewat tautan bertanda tangan 5 menit, dicatat di log akses.
    Route::get('/berkas/dokumen/{dokumen}/{aksi}', [BerkasController::class, 'dokumen'])
        ->whereIn('aksi', ['lihat', 'unduh'])->middleware(['signed', 'throttle:berkas'])->name('berkas.dokumen');
    Route::get('/berkas/lampiran/{lampiran}/{aksi}', [BerkasController::class, 'lampiran'])
        ->whereIn('aksi', ['lihat', 'unduh'])->middleware(['signed', 'throttle:berkas'])->name('berkas.lampiran');
    Route::get('/berkas/foto-kamar', [BerkasController::class, 'fotoKamar'])->middleware(['signed', 'throttle:berkas'])->name('berkas.foto-kamar');
    Route::get('/bukti/{jenis}/{id}', [BerkasController::class, 'buktiTransaksi'])
        ->whereIn('jenis', ['pemasukan', 'pengeluaran'])->whereNumber('id')->middleware('throttle:berkas')->name('bukti.transaksi');
    Route::get('/berkas/logo-usaha', [BerkasController::class, 'logo'])->middleware('throttle:berkas')->name('logo.usaha');
    Route::get('/berkas/foto-penghuni/{tenant}', [BerkasController::class, 'fotoPenghuni'])->middleware('throttle:berkas')->name('berkas.foto-penghuni');

    // FR-29: Ingatkan via WA (mencatat klik lalu membuka wa.me).
    Route::get('/tagihan/{bill:kode}/wa', [WaController::class, 'buka'])->middleware('throttle:30,1')->name('tagihan.wa');

    // FR-43: Laporan Jadi untuk Pengurus dan Pemilik.
    Route::get('/laporan/jadi', [LaporanController::class, 'jadi'])->middleware('throttle:export')->name('laporan.jadi');
});

// FR-44 sampai FR-46: Export Kustom hanya Pengurus.
Route::middleware(['auth', 'peran:pengurus'])->group(function () {
    Route::get('/laporan/kustom', [LaporanController::class, 'kustom'])->middleware('throttle:export')->name('laporan.kustom');
    Route::get('/laporan/zip/{token}', [LaporanController::class, 'zipBukti'])->middleware(['signed', 'throttle:export'])->name('laporan.zip');
    Route::get('/data-penghuni/{tenant}/ekspor', [LaporanController::class, 'eksporPenghuni'])->middleware('throttle:export')->name('penghuni.ekspor');
    Route::get('/formulir-persetujuan', [LaporanController::class, 'formulir'])->name('formulir.persetujuan');
});

// O01 sampai O07: Mode Pemilik (baca saja).
Route::prefix('pemilik')->name('pemilik.')->middleware(['auth', 'peran:pemilik'])->group(function () {
    Route::get('/', [PemilikController::class, 'beranda'])->name('beranda');
    Route::get('/kamar', [PemilikController::class, 'kamar'])->name('kamar');
    Route::get('/kamar/{unit}', [PemilikController::class, 'detailKamar'])->name('kamar.detail');
    Route::get('/penghuni/{tenant}', [PemilikController::class, 'penghuni'])->name('penghuni');
    Route::get('/tagihan', [PemilikController::class, 'tagihan'])->name('tagihan');
    Route::get('/laporan', [PemilikController::class, 'laporan'])->name('laporan');
    Route::get('/akun', [PemilikController::class, 'akun'])->name('akun');
    Route::put('/akun/sandi', [PemilikController::class, 'gantiSandi'])->middleware('throttle:10,1')->name('akun.sandi');
});

// H01 sampai H04: Mode Penghuni, hanya data sendiri (FR-60 sampai FR-65, SEC-16).
Route::prefix('penghuni')->name('penghuni.')->middleware(['auth', 'peran:penghuni', 'throttle:penghuni'])->group(function () {
    Route::get('/', [PenghuniController::class, 'beranda'])->name('beranda');
    Route::get('/tagihan', [PenghuniController::class, 'tagihan'])->name('tagihan');
    Route::get('/tagihan/{kode}', [PenghuniController::class, 'detail'])->name('tagihan.detail');
    Route::get('/akun', [PenghuniController::class, 'akun'])->name('akun');
    Route::post('/popup/{kode}/tutup', [PenghuniController::class, 'tutupPopup'])->name('popup.tutup');
    Route::put('/akun/sandi', [PenghuniController::class, 'gantiSandi'])->middleware('throttle:10,1')->name('akun.sandi');
    // BR-37: aksi ubah lain ditolak.
    Route::any('/{apa?}', [PenghuniController::class, 'tolak'])->where('apa', '.*')->name('tolak');
});

// FR-25: tugas terjadwal dipanggil Vercel Cron atau GitHub Actions dengan Bearer CRON_SECRET.
Route::match(['get', 'post'], '/api/cron/{tugas}', CronController::class)
    ->whereIn('tugas', ['tagihan', 'pengingat', 'pembersihan'])->middleware('throttle:30,1')->name('cron');
