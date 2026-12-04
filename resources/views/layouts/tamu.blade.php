<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.kepala')
    <title>@yield('judul', 'Masuk') | Hilwa Kost</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
<div class="grid min-h-screen lg:grid-cols-[minmax(0,4fr)_minmax(0,5fr)]">
    <aside class="relative hidden flex-col justify-between bg-teal-950 px-14 py-12 text-white lg:flex">
        <x-logo terang :ukuran="44" />
        <div class="max-w-md">
            <p class="mb-5 text-xs font-semibold tracking-[0.18em] text-emas-300">PANEL HILWA KOST</p>
            <h2 class="font-serif text-5xl leading-tight text-white">Kelola kost lebih<br><em class="font-normal italic text-emas-300">tenang &amp; rapi</em></h2>
            <p class="mt-6 text-lg leading-relaxed text-white/80">Penghuni, tagihan, pemasukan, dan laporan dalam satu tempat. Pengingat jatuh tempo terkirim otomatis.</p>
        </div>
        <p class="text-sm text-white/60">Jl. Percetakan Negara, Cempaka Putih, Jakarta Pusat</p>
    </aside>
    <main class="flex flex-col justify-center px-6 py-12 sm:px-12">
        <div class="mx-auto w-full max-w-md">
            <x-logo class="mb-12 lg:hidden" />
            @yield('isi')
            @php($kontak = \App\Models\Setting::ambil('kontak_usaha'))
            @if ($kontak)
                <p class="mt-10 text-sm text-redup">Butuh bantuan? Hubungi pengurus Hilwa Kost di {{ \App\Support\Format::hpLokal($kontak) }}.</p>
            @endif
        </div>
    </main>
</div>
</body>
</html>
