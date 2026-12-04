@extends('layouts.tamu')
@section('judul', 'Verifikasi 2 langkah')
@section('isi')
<h1 class="font-serif text-4xl font-semibold">Verifikasi 2 langkah</h1>
@if ($cadangan)
    <p class="mt-3 text-redup">Masukkan salah satu kode cadangan yang kamu simpan saat mengaktifkan 2FA. Setiap kode hanya bisa dipakai sekali.</p>
@else
    <p class="mt-3 text-redup">Buka aplikasi autentikator di HP kamu, lalu masukkan 6 digit kode yang tampil.</p>
@endif

<div class="mt-8">@include('auth._pesan')</div>

<form method="POST" action="{{ route('login.2fa') }}" class="space-y-6" novalidate>
    @csrf
    <input type="hidden" name="cadangan" value="{{ $cadangan ? 1 : 0 }}">
    <div>
        <label for="kode" class="label">{{ $cadangan ? 'Kode cadangan' : 'Kode verifikasi' }}</label>
        @if ($cadangan)
            <input id="kode" name="kode" type="text" autocomplete="off" autocapitalize="off" spellcheck="false" required autofocus class="isian font-mono tracking-wider">
        @else
            <input id="kode" name="kode" type="text" inputmode="numeric" pattern="[0-9 ]*" maxlength="7" autocomplete="one-time-code" required autofocus
                   placeholder="000000" class="isian text-center font-mono text-2xl tracking-[0.5em]">
            <p class="mt-2 text-sm text-redup">Kode berganti tiap 30 detik.</p>
        @endif
    </div>
    <button type="submit" class="tombol-utama w-full">Verifikasi</button>
</form>
<div class="mt-6 flex flex-wrap items-center justify-between gap-4 text-sm">
    @if ($cadangan)
        <a href="{{ route('login.2fa') }}" class="font-semibold text-emas-700 hover:underline">Pakai kode dari aplikasi</a>
    @else
        <a href="{{ route('login.2fa', ['cadangan' => 1]) }}" class="font-semibold text-emas-700 hover:underline">Pakai kode cadangan</a>
    @endif
    <a href="{{ route('login') }}" class="text-redup hover:underline">Kembali ke halaman Masuk</a>
</div>
@endsection
