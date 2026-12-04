@extends('layouts.pemilik')
@section('judul', 'Akun')
@section('isi')
<h1 class="font-serif text-3xl font-semibold lg:text-4xl">Akun</h1>
<p class="mt-1 text-redup">{{ $user->nama }}, Pemilik</p>
<div class="mt-6 grid gap-6 lg:mt-8 lg:grid-cols-2 lg:items-start">
<div>
<div class="kartu flex items-center gap-4">
    <span class="grid size-16 place-items-center rounded-full bg-teal-900 text-xl font-bold text-emas-300" aria-hidden="true">{{ \App\Support\Format::inisial($user->nama) }}</span>
    <div><p class="text-xl font-bold">{{ $user->nama }}</p><p class="text-redup">{{ $user->email }}</p></div>
</div>

<details class="kartu mt-4" @if ($errors->any()) open @endif>
    <summary class="flex min-h-[3.25rem] cursor-pointer items-center text-lg font-semibold">Ganti Kata Sandi</summary>
    <form method="POST" action="{{ route('pemilik.akun.sandi') }}" class="mt-4 space-y-5">
        @csrf @method('PUT')
        @if ($errors->any())<p role="alert" class="rounded-xl bg-merah-muda px-4 py-3 text-merah">{{ $errors->first() }}</p>@endif
        <div><label for="sandi_lama" class="label">Kata sandi lama</label><input id="sandi_lama" name="sandi_lama" type="password" autocomplete="current-password" required class="isian"></div>
        <div><label for="password" class="label">Kata sandi baru (minimal 10 karakter, huruf dan angka)</label><input id="password" name="password" type="password" autocomplete="new-password" required minlength="10" class="isian"></div>
        <div><label for="password_confirmation" class="label">Ulangi kata sandi baru</label><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="isian"></div>
        <button class="tombol-utama min-h-[3.25rem] w-full">Simpan kata sandi</button>
    </form>
</details>

<div class="kartu mt-4">
    <p class="text-lg font-semibold">Notifikasi di HP ini</p>
    <p id="status-push" class="mt-1 text-redup" aria-live="polite">Memeriksa...</p>
    <button type="button" id="tombol-push" class="tombol-garis mt-4 hidden min-h-[3.25rem] w-full">Aktifkan notifikasi</button>
</div>

<form method="POST" action="{{ route('logout') }}" class="mt-6">
    @csrf
    <button class="tombol min-h-[3.25rem] w-full bg-merah text-white hover:bg-merah/90">Keluar</button>
</form>
</div>
<div>
@if ($pengurus)
    <div class="rounded-2xl bg-[#FAF6EF] p-6 ring-1 ring-emas-100">
        <p class="text-lg font-semibold">Butuh bantuan?</p>
        <p class="mt-1 text-redup">Hubungi Pengurus, {{ $pengurus->nama }}.</p>
        <a href="{{ \App\Support\NomorWa::tautan($pengurus->no_wa, 'Halo, saya butuh bantuan aplikasi Hilwa Kost.') }}" target="_blank" rel="noopener" class="tombol-wa mt-4 min-h-[3.25rem] w-full">Hubungi Pengurus via WhatsApp</a>
    </div>
@endif

<p class="mt-6 text-sm text-redup lg:text-base">Pasang di HP: buka menu browser, pilih Tambahkan ke Layar Utama.</p>
</div>
</div>

<script>
(function () {
    var s = document.getElementById('status-push'), b = document.getElementById('tombol-push');
    var teks = { aktif: 'Aktif di HP ini.', belum: 'Belum aktif di HP ini.', ditolak: 'Diblokir. Izinkan notifikasi dari pengaturan browser.', 'tidak-didukung': 'Browser ini belum mendukung notifikasi. Pasang aplikasi ke Layar Utama dulu.' };
    function cek() {
        if (!window.hilwaPush) return setTimeout(cek, 200);
        window.hilwaPush.status().then(function (st) { s.textContent = teks[st]; b.classList.toggle('hidden', st !== 'belum'); });
    }
    cek();
    b.addEventListener('click', function () {
        b.disabled = true;
        window.hilwaPush.aktifkan().then(cek).catch(function (e) { s.textContent = e.message; }).finally(function () { b.disabled = false; });
    });
})();
</script>
@endsection
