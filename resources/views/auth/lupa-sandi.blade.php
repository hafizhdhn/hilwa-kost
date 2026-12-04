@extends('layouts.tamu')
@section('judul', 'Lupa kata sandi')
@section('isi')
<a href="{{ route('login') }}" class="mb-8 inline-flex items-center gap-2 text-sm font-semibold text-emas-700 hover:underline">
    <svg class="size-4" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 19.5 8.25 12l7.5-7.5"/></svg>
    Kembali ke halaman Masuk
</a>
<h1 class="font-serif text-4xl font-semibold">Lupa kata sandi</h1>
<p class="mt-3 text-redup">Masukkan email akun kamu. Kami kirim tautan untuk mengatur ulang kata sandi.</p>

<div class="mt-8">@include('auth._pesan')</div>

<form method="POST" action="{{ route('password.email') }}" class="space-y-6" novalidate>
    @csrf
    <div>
        <label for="email" class="label">Email</label>
        <input id="email" name="email" type="email" inputmode="email" autocomplete="email" required autofocus value="{{ old('email') }}" placeholder="contoh: nama@email.com" class="isian">
    </div>
    <button type="submit" class="tombol-utama w-full">Kirim tautan</button>
</form>
@endsection
