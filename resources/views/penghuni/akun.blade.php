@extends('layouts.penghuni')
@section('judul', 'Akun Saya')
@section('judul_hp', 'Akun Saya')
@section('isi')
@php($a = app(\App\Services\PenghuniService::class)->profil(auth()->user()))
<h1 class="font-serif text-3xl font-semibold lg:text-4xl">Akun Saya</h1>
<p class="mt-2 text-redup">Data dasar, kata sandi, dan notifikasi.</p>

<div class="mt-6 grid gap-6 lg:mt-8 lg:grid-cols-[minmax(0,1fr)_23rem] lg:items-start lg:gap-8">
    <div class="space-y-6">
        <section class="kartu">
            <div class="flex items-center gap-4 border-b border-garis pb-5">
                <span class="grid size-14 shrink-0 place-items-center rounded-full bg-emas-100 text-lg font-bold text-emas-700" aria-hidden="true">{{ \App\Support\Format::inisial($a['nama']) }}</span>
                <div class="min-w-0"><h2 class="text-lg font-semibold break-words">{{ $a['nama'] }}</h2><p class="text-sm text-redup">Penghuni</p></div>
            </div>
            <dl class="mt-5 space-y-3.5 text-sm">
                @if ($a['kamar'])<div class="flex justify-between gap-4"><dt class="text-redup">Kamar</dt><dd class="text-right font-semibold text-judul">{{ preg_replace('/^(Kamar|Unit) /', '', $a['kamar']['nama']) }}, {{ $a['kamar']['properti'] }}</dd></div>@endif
                <div class="flex justify-between gap-4"><dt class="text-redup">Nomor HP untuk masuk</dt><dd class="whitespace-nowrap text-right font-semibold text-judul">{{ $a['no_hp'] }}</dd></div>
            </dl>
            <p class="mt-4 text-sm text-redup">Ada data yang salah? Hubungi Pengurus untuk memperbaikinya.</p>
        </section>

        <section class="kartu">
            <h2 class="text-lg font-semibold">Kata sandi</h2>
            <p class="mt-3 text-sm text-redup">Pakai kata sandi yang tidak kamu pakai di tempat lain.</p>
            <button type="button" data-buka="ganti-sandi" class="tombol mt-4 w-full border border-[#8B857B] bg-white text-judul hover:bg-krem sm:w-auto"><x-heroicon-o-lock-closed class="size-5" aria-hidden="true" />Ganti kata sandi</button>
        </section>

        <section class="kartu">
            <h2 class="text-lg font-semibold">Notifikasi</h2>
            <p id="push-label" class="mt-3 font-semibold text-judul">Ingatkan {{ $hari }} hari sebelum jatuh tempo</p>
            <p class="mt-1 text-sm text-redup">Pengingat dikirim ke perangkat ini.</p>
            <div class="mt-3 flex min-h-11 items-center gap-3">
                <button type="button" id="push" role="switch" aria-checked="false" aria-labelledby="push-label" disabled class="group relative h-7 w-12 shrink-0 rounded-full bg-[#8B857B] transition-colors before:absolute before:-inset-2.5 aria-checked:bg-emas-600 disabled:opacity-50"><span class="absolute left-1 top-1 size-5 rounded-full bg-white transition-transform group-aria-checked:translate-x-5"></span></button>
                <span id="push-status" class="text-sm" aria-live="polite">Memeriksa</span>
            </div>
        </section>
    </div>
    <div class="space-y-6">
        <section class="kartu">
            <h2 class="text-lg font-semibold">Cara pakai</h2>
            <ol class="mt-4 space-y-4 text-sm leading-relaxed">
                @foreach (['Beranda menampilkan tagihan yang harus dibayar.', 'Tagihan Saya menampilkan semua tagihan dan tanggal bayarnya.', 'Setelah membayar, kabari Pengurus agar dicatat.'] as $i => $langkah)
                    <li class="flex gap-3"><span class="grid size-6 shrink-0 place-items-center rounded-full bg-[#FAF4EA] text-xs font-bold text-emas-700" aria-hidden="true">{{ $i + 1 }}</span>{{ $langkah }}</li>
                @endforeach
            </ol>
        </section>
        @include('penghuni._bantuan')
        <button type="button" data-buka="keluar" class="tombol w-full text-emas-700 hover:bg-white"><x-heroicon-o-arrow-right-start-on-rectangle class="size-5" aria-hidden="true" />Keluar dari akun</button>
    </div>
</div>

<dialog id="ganti-sandi" class="jendela jendela-lembar sm:max-w-[30rem]" aria-labelledby="ganti-judul" aria-describedby="ganti-teks">
    <form method="POST" action="{{ route('penghuni.akun.sandi') }}">
        @csrf @method('PUT')
        <div class="flex items-start justify-between gap-4 border-b border-garis px-6 py-5 sm:px-8">
            <div><h2 id="ganti-judul" class="font-serif text-2xl font-semibold">Ganti Kata Sandi</h2><p id="ganti-teks" class="mt-1 text-sm text-redup">Perangkat lain akan keluar otomatis setelah kata sandi diganti.</p></div>
            <button type="button" data-tutup class="-mr-3 grid size-11 shrink-0 place-items-center rounded-full text-judul hover:bg-krem" aria-label="Tutup"><x-heroicon-o-x-mark class="size-5" aria-hidden="true" /></button>
        </div>
        <div class="space-y-5 px-6 py-6 sm:px-8">
            @include('penghuni._isian-sandi', ['id' => 'sandi_lama', 'label' => 'Kata sandi lama', 'auto' => 'current-password'])
            @include('penghuni._isian-sandi', ['id' => 'password', 'label' => 'Kata sandi baru', 'auto' => 'new-password', 'bantuan' => 'Minimal 10 karakter, huruf dan angka'])
            @include('penghuni._isian-sandi', ['id' => 'password_confirmation', 'label' => 'Ulangi kata sandi baru', 'auto' => 'new-password', 'bantuan' => 'Ketik ulang kata sandi yang sama'])
        </div>
        <div class="flex justify-end gap-3 bg-krem px-6 py-4 sm:px-8">
            <button type="button" data-tutup class="tombol text-emas-700 hover:bg-white">Batal</button>
            <button class="tombol-utama">Simpan kata sandi</button>
        </div>
    </form>
</dialog>

<dialog id="keluar" class="jendela max-w-[26rem]" aria-labelledby="keluar-judul" aria-describedby="keluar-teks">
    <form method="POST" action="{{ route('logout') }}" class="p-6 text-center sm:p-8">
        @csrf
        <span class="mx-auto grid size-15 place-items-center rounded-full bg-[#FAF4EA] text-emas-700"><x-heroicon-o-arrow-right-start-on-rectangle class="size-7" aria-hidden="true" /></span>
        <h2 id="keluar-judul" class="mt-5 font-serif text-2xl font-semibold sm:text-[1.75rem]">Keluar dari akun?</h2>
        <p id="keluar-teks" class="mt-2 text-redup">Kamu perlu memasukkan nomor HP dan kata sandi lagi untuk masuk.</p>
        <button class="tombol-utama mt-6 w-full">Keluar</button>
        <button type="button" data-tutup class="tombol mt-3 w-full text-emas-700 hover:bg-krem">Batal</button>
    </form>
</dialog>
@include('penghuni._skrip-sandi')
<script>
document.querySelectorAll('[data-buka]').forEach(function (b) { b.addEventListener('click', function () { document.getElementById(b.dataset.buka).showModal(); }); });
document.querySelectorAll('[data-tutup]').forEach(function (b) { b.addEventListener('click', function () { b.closest('dialog').close(); }); });
@if ($errors->any()) document.getElementById('ganti-sandi').showModal(); @endif
(function () {
    var b = document.getElementById('push'), s = document.getElementById('push-status');
    var teks = { aktif: 'Aktif', belum: 'Tidak aktif', ditolak: 'Diblokir. Izinkan notifikasi dari pengaturan browser.', 'tidak-didukung': 'Browser ini belum mendukung notifikasi. Di iPhone, tambahkan dulu ke Layar Utama.' };
    function tampil(st) { b.setAttribute('aria-checked', st === 'aktif' ? 'true' : 'false'); b.disabled = st !== 'aktif' && st !== 'belum'; s.textContent = teks[st]; }
    (function cek() { window.hilwaPush ? window.hilwaPush.status().then(tampil) : setTimeout(cek, 200); })();
    b.addEventListener('click', function () {
        var nyala = b.getAttribute('aria-checked') === 'true';
        b.disabled = true;
        (nyala ? window.hilwaPush.matikan() : window.hilwaPush.aktifkan()).then(tampil).catch(function (e) { b.disabled = false; s.textContent = e.message; });
    });
})();
</script>
@endsection
