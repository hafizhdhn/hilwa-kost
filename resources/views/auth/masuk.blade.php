@extends('layouts.tamu')
@section('judul', 'Masuk')
@section('isi')
<h1 class="font-serif text-4xl font-semibold">Masuk</h1>
<p class="mt-3 text-redup">Selamat datang kembali. Masuk untuk mengelola Hilwa Kost.</p>

<div class="mt-8">@include('auth._pesan')</div>

<form method="POST" action="{{ route('login') }}" class="space-y-6" novalidate>
    @csrf
    <div>
        <label for="email" class="label">Email</label>
        <input id="email" name="email" type="email" inputmode="email" autocomplete="username" required autofocus
               value="{{ old('email') }}" placeholder="contoh: nama@email.com" class="isian" @error('email') aria-invalid="true" @enderror>
    </div>
    <div>
        <label for="password" class="label">Kata sandi</label>
        <div class="relative">
            <input id="password" name="password" type="password" autocomplete="current-password" required
                   placeholder="Masukkan kata sandi" class="isian pr-14">
            <button type="button" data-lihat-sandi="password" class="absolute inset-y-0 right-0 grid w-12 place-items-center rounded-r-xl text-redup hover:text-judul" aria-label="Tampilkan kata sandi" aria-pressed="false">
                <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"/></svg>
            </button>
        </div>
    </div>
    <div class="flex items-center justify-between gap-4">
        <label class="inline-flex cursor-pointer items-center gap-3 text-sm">
            <input type="checkbox" name="ingat" value="1" @checked(old('ingat')) class="size-5 rounded border-[#D6CFC3] accent-emas-600">
            Ingat perangkat ini (30 hari)
        </label>
        <a href="{{ route('password.request') }}" class="text-sm font-semibold text-emas-700 hover:underline">Lupa kata sandi?</a>
    </div>
    <button type="submit" class="tombol-utama w-full">Masuk
        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
    </button>
</form>

@if (config('hilwa.demo'))
    <div class="mt-10 rounded-2xl border border-dashed border-emas-300 bg-emas-100/60 p-5 text-sm">
        <p class="font-semibold text-judul">Mode demo (data CONTOH, bukan data asli)</p>
        <p class="mt-2 text-redup">Akun demo tercantum di README repositori. Data direset berkala.</p>
    </div>
@endif
<script>
document.querySelectorAll('[data-lihat-sandi]').forEach(function (b) {
    b.addEventListener('click', function () {
        var i = document.getElementById(b.dataset.lihatSandi), lihat = i.type === 'password';
        i.type = lihat ? 'text' : 'password';
        b.setAttribute('aria-pressed', lihat ? 'true' : 'false');
        b.setAttribute('aria-label', lihat ? 'Sembunyikan kata sandi' : 'Tampilkan kata sandi');
    });
});
</script>
@endsection
