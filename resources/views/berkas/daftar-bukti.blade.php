<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.kepala')
    <title>Bukti {{ $kode }} | Hilwa Kost</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-krem px-6 py-12">
<main class="mx-auto max-w-lg">
    <x-logo class="mb-10" />
    <h1 class="font-serif text-3xl font-semibold">Bukti {{ $kode }}</h1>
    <p class="mt-2 text-redup">Ketuk untuk membuka. Tautan berlaku 5 menit.</p>
    <ul class="mt-6 grid gap-3">
        @foreach ($lampiran as $i => $l)
            <li><a href="{{ \App\Http\Controllers\BerkasController::tautanLampiran($l) }}" class="kartu flex min-h-14 items-center justify-between gap-4 font-semibold hover:ring-emas-300">
                {{ $l->nama_asli ?: 'Bukti '.($i + 1) }}<span class="text-emas-700">Buka</span></a></li>
        @endforeach
    </ul>
</main>
</body>
</html>
