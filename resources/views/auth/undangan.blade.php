@extends('layouts.tamu')
@section('judul', $undangan ? 'Buat kata sandi' : 'Atur ulang kata sandi')
@include('auth._panel-penghuni')
@section('isi')
<h1 class="font-serif text-4xl font-semibold">{{ $undangan ? 'Buat kata sandi' : 'Atur ulang kata sandi' }}</h1>
<p class="mt-3 text-redup">Halo {{ $depan }}, {{ $undangan ? 'akun '.($kamar ?? 'kamu').' sudah siap. Buat kata sandi' : 'buat kata sandi baru' }} minimal 10 karakter, huruf dan angka.</p>

<form method="POST" action="{{ route('undangan.simpan', $token) }}" class="mt-8 space-y-6">
    @csrf
    <div>
        <label for="hp" class="label">Nomor HP</label>
        <div class="relative">
            <x-heroicon-o-user class="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-redup" aria-hidden="true" />
            <input id="hp" type="text" value="{{ $hp }}" readonly autocomplete="off" class="isian pl-12" aria-describedby="hp-bantuan">
        </div>
        <p id="hp-bantuan" class="mt-2 text-sm text-redup">Pakai nomor HP ini setiap kali masuk</p>
    </div>
    <div>
        @include('penghuni._isian-sandi', ['id' => 'password', 'label' => 'Kata sandi', 'auto' => 'new-password'])
        <div class="mt-3 grid grid-cols-4 gap-2" aria-hidden="true">
            @for ($i = 0; $i < 4; $i++)<span data-batang class="h-1.5 rounded-full bg-garis"></span>@endfor
        </div>
        <p id="kekuatan-teks" class="mt-2 text-sm text-redup" aria-live="polite">Kekuatan kata sandi: -</p>
    </div>
    @include('penghuni._isian-sandi', ['id' => 'password_confirmation', 'label' => 'Ulangi kata sandi', 'auto' => 'new-password', 'bantuan' => 'Ketik ulang kata sandi yang sama'])
    <button type="submit" class="tombol-utama w-full">Simpan dan masuk</button>
</form>
@include('penghuni._skrip-sandi')
@include('auth._kekuatan-sandi')
@endsection
