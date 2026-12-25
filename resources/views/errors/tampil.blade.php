@php
    $kode = $exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface ? $exception->getStatusCode() : 500;
    $judul = [
        401 => 'Perlu masuk dulu', 403 => 'Tidak punya akses', 404 => 'Halaman tidak ditemukan', 410 => 'Tautan sudah tidak berlaku',
        419 => 'Sesi berakhir', 429 => 'Terlalu banyak permintaan', 500 => 'Terjadi kesalahan', 503 => 'Sedang perawatan',
    ][$kode] ?? ($kode >= 500 ? 'Terjadi kesalahan' : 'Permintaan tidak bisa diproses');
    $bawaan = [
        401 => 'Silakan masuk lagi untuk melanjutkan.', 403 => 'Akun kamu tidak punya izin untuk membuka halaman ini.',
        404 => 'Alamatnya mungkin salah atau datanya sudah dihapus.', 410 => 'Tautan ini kedaluwarsa atau sudah dipakai. Buat tautan baru dari aplikasi.',
        419 => 'Halaman terlalu lama terbuka. Muat ulang lalu coba lagi.', 429 => 'Tunggu sebentar, lalu coba lagi.',
        503 => 'Aplikasi sedang diperbarui. Coba lagi beberapa menit lagi.',
    ][$kode] ?? 'Coba lagi beberapa saat lagi. Bila masih terjadi, hubungi pengurus.';
    $pesan = $kode < 500 && filled($exception->getMessage()) && preg_match('/[a-z]/', $exception->getMessage()) && ! preg_match('/^(Not Found|Forbidden|Unauthorized|Gone|Too Many|Page Expired|This action is unauthorized|Invalid signature)/i', $exception->getMessage())
        ? $exception->getMessage() : $bawaan;
    if ($kode === 403 && str_contains((string) $exception->getMessage(), 'signature')) { $pesan = $bawaan; }
    $diPenghuni = request()->is('penghuni', 'penghuni/*');
    if ($kode >= 500 && $kode !== 503 && $diPenghuni) {
        $judul = 'Tagihan belum bisa dimuat';
        $pesan = 'Periksa koneksi internet kamu, lalu coba lagi.';
    }
@endphp
{{-- Penghuni yang membuka halaman peran lain mendapat halaman di Mode Penghuni, tanpa isi panel (UK-03). --}}
@if ($kode === 403 && auth()->user()?->isPenghuni())
@include('penghuni.tanpa-akses')
@else
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $judul }} | Hilwa Kost</title>
    @vite(['resources/css/app.css'])
</head>
<body class="grid min-h-screen place-items-center bg-krem px-6 py-12">
<main class="w-full max-w-md text-center">
    <x-logo class="mx-auto mb-10 justify-center" />
    <p class="text-sm font-semibold tracking-[0.18em] text-emas-700">GALAT {{ $kode }}</p>
    <h1 class="mt-3 font-serif text-4xl font-semibold">{{ $judul }}</h1>
    <p class="mt-4 text-lg text-redup">{{ $pesan }}</p>
    <div class="mt-8 flex flex-wrap justify-center gap-3">
        <a href="{{ url('/') }}" class="tombol-utama min-h-[3.25rem] px-6">Ke halaman awal</a>
        @if ($kode >= 500 && $diPenghuni)<a href="{{ request()->isMethodSafe() ? request()->fullUrl() : route('penghuni.beranda') }}" class="tombol-garis min-h-[3.25rem] px-6">Coba lagi</a>@else
        <button type="button" onclick="history.back()" class="tombol-garis min-h-[3.25rem] px-6">Kembali</button>
        @endif
    </div>
</main>
</body>
</html>
@endif
