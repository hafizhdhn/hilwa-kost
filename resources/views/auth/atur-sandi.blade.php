@extends('layouts.tamu')
@section('judul', 'Atur ulang kata sandi')
@section('isi')
<h1 class="font-serif text-4xl font-semibold">Atur ulang kata sandi</h1>
<p class="mt-3 text-redup">Buat kata sandi baru minimal 10 karakter, campur huruf dan angka.</p>

<div class="mt-8">@include('auth._pesan')</div>

<form method="POST" action="{{ route('password.update') }}" class="space-y-6" novalidate>
    @csrf
    <input type="hidden" name="token" value="{{ $token }}">
    <div>
        <label for="email" class="label">Email</label>
        <input id="email" name="email" type="email" autocomplete="username" required value="{{ old('email', $email) }}" class="isian">
    </div>
    <div>
        <label for="password" class="label">Kata sandi baru</label>
        <input id="password" name="password" type="password" autocomplete="new-password" required minlength="10" class="isian" aria-describedby="kekuatan-teks">
        <div class="mt-3 grid grid-cols-4 gap-2" aria-hidden="true">
            @for ($i = 0; $i < 4; $i++)<span data-batang class="h-1.5 rounded-full bg-garis"></span>@endfor
        </div>
        <p id="kekuatan-teks" class="mt-2 text-sm text-redup" aria-live="polite">Kekuatan kata sandi: -</p>
    </div>
    <div>
        <label for="password_confirmation" class="label">Ulangi kata sandi baru</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required class="isian">
    </div>
    <button type="submit" class="tombol-utama w-full">Simpan kata sandi</button>
</form>
<script>
(function () {
    var i = document.getElementById('password'), t = document.getElementById('kekuatan-teks'), b = document.querySelectorAll('[data-batang]');
    var label = ['Sangat lemah', 'Lemah', 'Cukup', 'Kuat', 'Sangat kuat'], warna = ['#C9302C', '#C9302C', '#8F4508', '#1F5E33', '#1F5E33'];
    i.addEventListener('input', function () {
        var v = i.value, s = 0;
        if (v.length >= 10) s++;
        if (/[a-z]/.test(v) && /[A-Z]/.test(v)) s++;
        if (/\d/.test(v)) s++;
        if (/[^A-Za-z0-9]/.test(v) || v.length >= 14) s++;
        b.forEach(function (el, n) { el.style.background = v && n < s ? warna[s] : ''; });
        t.textContent = 'Kekuatan kata sandi: ' + (v ? label[s] : '-');
    });
})();
</script>
@endsection
