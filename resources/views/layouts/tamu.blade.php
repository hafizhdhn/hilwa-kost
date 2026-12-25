<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.kepala')
    <title>@yield('judul', 'Masuk') | Hilwa Kost</title>
    @hasSection('onboarding')
    {{-- U00: pembuka diputar sekali per sesi browser, dilewati bila pengguna memilih gerak dikurangi. --}}
    <script>try{if(!sessionStorage.getItem('hk-pembuka')&&!matchMedia('(prefers-reduced-motion: reduce)').matches)document.documentElement.classList.add('onb')}catch(e){}</script>
    @endif
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen">
<div class="grid min-h-screen grid-rows-[auto_1fr] lg:grid-cols-[minmax(0,4fr)_minmax(0,5fr)] lg:grid-rows-1">
    <aside class="relative flex flex-col gap-6 bg-teal-950 px-6 pt-6 pb-8 text-white sm:px-12 lg:justify-between lg:gap-0 lg:px-14 lg:py-12">
        <x-logo terang :ukuran="44" data-onb="logo" />
        <div class="max-w-md">
            <p class="mb-5 hidden text-xs font-semibold tracking-[0.18em] text-emas-300 lg:block" data-onb="j1">@yield('panel_label', 'PANEL HILWA KOST')</p>
            <h2 class="font-serif text-3xl leading-tight text-white lg:text-5xl"><span class="block" data-onb="j1">@yield('panel_judul', 'Kelola kost lebih')</span><em class="mt-2 block font-normal italic text-emas-300 lg:mt-0" data-onb="j2">@yield('panel_judul_2', 'tenang & rapi')</em></h2>
            <p class="mt-6 hidden text-lg leading-relaxed text-white/80 lg:block" data-onb="j2">@yield('panel_teks', 'Penghuni, tagihan, pemasukan, dan laporan dalam satu tempat. Pengingat jatuh tempo terkirim otomatis.')</p>
        </div>
        <p class="hidden text-sm text-white/60 lg:block" data-onb="j2">Jl. Percetakan Negara, Cempaka Putih, Jakarta Pusat</p>
    </aside>
    <main class="flex flex-col px-6 py-10 sm:px-12 lg:justify-center lg:py-12" data-onb="form">
        <div class="mx-auto w-full max-w-md">
            @yield('isi')
            @php($kontak = \App\Models\Setting::ambil('kontak_usaha'))
            @if ($kontak)
                <p class="mt-10 text-sm text-redup">Butuh bantuan? Hubungi pengurus Hilwa Kost di {{ \App\Support\Format::hpLokal($kontak) }}.</p>
            @endif
        </div>
    </main>
</div>
@yield('onboarding')
</body>
</html>
