<!DOCTYPE html>
<html lang="id">
<head>
    @include('partials.kepala')
    @isset($langganan)<meta name="hilwa-langganan" content="{{ $langganan }}">@endisset
    <title>@yield('judul', 'Beranda') | Hilwa Kost</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    {{-- SEC-18: halaman yang dipulihkan tombol kembali dimuat ulang, sehingga setelah keluar tagihan tidak tampil. --}}
    <script>addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });</script>
</head>
<body class="min-h-screen pb-28 lg:pb-20">
@php
    $profil = app(\App\Services\PenghuniService::class)->profil(auth()->user());
    $menu = [
        ['penghuni.beranda', 'Beranda', 'heroicon-o-home', ['penghuni.beranda']],
        ['penghuni.tagihan', 'Tagihan', 'heroicon-o-receipt-percent', ['penghuni.tagihan', 'penghuni.tagihan.*', 'penghuni.popup.*']],
    ];
    $diAkun = request()->routeIs('penghuni.akun');
@endphp
<a href="#isi" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2">Lewati ke isi</a>
<header class="sticky top-0 z-30 border-b border-garis bg-white">
    <div class="mx-auto flex min-h-16 max-w-3xl items-center justify-between gap-4 px-5 py-2 lg:grid lg:min-h-[5.5rem] lg:max-w-[80rem] lg:grid-cols-[1fr_auto_1fr] lg:px-10">
        <a href="{{ route('penghuni.beranda') }}" aria-label="Hilwa Kost, ke Beranda" class="justify-self-start @hasSection('judul_hp') hidden lg:block @endif"><x-logo :ukuran="44" /></a>
        @hasSection('judul_hp')
            <div class="flex min-w-0 items-center gap-2 lg:hidden">
                <a href="@yield('kembali', route('penghuni.beranda'))" class="-ml-3 grid size-12 shrink-0 place-items-center rounded-full text-judul hover:bg-krem" aria-label="Kembali"><x-heroicon-o-chevron-left class="size-5" aria-hidden="true" /></a>
                <p class="truncate font-semibold text-judul">@yield('judul_hp')</p>
            </div>
        @endif
        <nav class="hidden items-center gap-2 lg:flex" aria-label="Menu utama">
            @foreach ($menu as [$rute, $label, $ikon, $aktif])
                @php($sini = request()->routeIs(...$aktif))
                <a href="{{ route($rute) }}" @if ($sini) aria-current="page" @endif
                   class="inline-flex min-h-12 items-center gap-2.5 rounded-full px-5 font-semibold {{ $sini ? 'bg-[#FAF4EA] text-emas-700' : 'text-redup hover:bg-krem hover:text-judul' }}">
                    <x-dynamic-component :component="$ikon" class="size-5" aria-hidden="true" />{{ $label }}
                </a>
            @endforeach
        </nav>
        <a href="{{ route('penghuni.akun') }}" @if ($diAkun) aria-current="page" @endif aria-label="Akun Saya"
           class="flex min-h-12 shrink-0 items-center gap-3 justify-self-end rounded-full lg:py-1.5 lg:pl-1.5 lg:pr-4 {{ $diAkun ? 'lg:bg-[#FAF4EA]' : 'lg:hover:bg-krem' }}">
            <span class="grid size-10 place-items-center rounded-full bg-emas-100 text-sm font-bold text-emas-700" aria-hidden="true">{{ \App\Support\Format::inisial($profil['nama']) }}</span>
            <span class="hidden max-w-48 leading-tight lg:block"><span class="block truncate text-sm font-semibold text-judul">{{ $profil['nama'] }}</span><span class="block text-xs text-redup">{{ $profil['kamar']['nama'] ?? 'Penghuni' }}</span></span>
        </a>
    </div>
</header>

<main id="isi" class="mx-auto max-w-3xl px-5 pt-6 lg:max-w-[80rem] lg:px-10 lg:pt-12">
    @if (session('status'))
        <div role="status" class="mb-6 rounded-2xl bg-hijau-muda px-5 py-4 text-hijau">{{ session('status') }}</div>
    @endif
    @yield('isi')
</main>

<nav class="fixed inset-x-0 bottom-0 z-30 border-t border-garis bg-white pb-[env(safe-area-inset-bottom)] lg:hidden" aria-label="Menu bawah">
    <ul class="mx-auto grid max-w-3xl grid-cols-3">
        @foreach ([...$menu, ['penghuni.akun', 'Akun', 'heroicon-o-user', ['penghuni.akun']]] as [$rute, $label, $ikon, $aktif])
            @php($sini = request()->routeIs(...$aktif))
            <li>
                <a href="{{ route($rute) }}" @if ($sini) aria-current="page" @endif
                   class="flex min-h-[4.5rem] flex-col items-center justify-center gap-1 text-sm font-semibold {{ $sini ? 'text-emas-700' : 'text-redup hover:text-judul' }}">
                    <span class="grid h-8 w-14 place-items-center rounded-full {{ $sini ? 'bg-[#FAF4EA]' : '' }}"><x-dynamic-component :component="$ikon" class="size-6" aria-hidden="true" /></span>
                    {{ $label }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
</body>
</html>
