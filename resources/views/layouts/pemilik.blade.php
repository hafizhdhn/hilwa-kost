<!DOCTYPE html>
<html lang="id" class="text-[18px]">
<head>
    @include('partials.kepala')
    <title>@yield('judul', 'Beranda') | Hilwa Kost</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen pb-28 lg:pb-16">
@php($menu = [
    ['pemilik.beranda', 'Beranda', 'M2.25 12l8.954-8.955c.44-.439 1.152-.439 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25', ['pemilik.beranda']],
    ['pemilik.kamar', 'Kamar', 'M2.25 21h19.5m-18-18v18m10.5-18v18m6-13.5V21M6.75 6.75h.75m-.75 3h.75m-.75 3h.75m3-6h.75m-.75 3h.75m-.75 3h.75M6.75 21v-3.375c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21M3 3h12m-.75 4.5H21m-3.75 3.75h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Zm0 3h.008v.008h-.008v-.008Z', ['pemilik.kamar', 'pemilik.kamar.detail', 'pemilik.penghuni']],
    ['pemilik.tagihan', 'Tagihan', 'M9 12h3.75M9 15h3.75M9 18h3.75m3 .75H18a2.25 2.25 0 0 0 2.25-2.25V6.108c0-1.135-.845-2.098-1.976-2.192a48.424 48.424 0 0 0-1.123-.08m-5.801 0c-.065.21-.1.433-.1.664 0 .414.336.75.75.75h4.5a.75.75 0 0 0 .75-.75 2.25 2.25 0 0 0-.1-.664m-5.8 0A2.251 2.251 0 0 1 13.5 2.25H15c1.012 0 1.867.668 2.15 1.586m-5.8 0c-.376.023-.75.05-1.124.08C9.095 4.01 8.25 4.973 8.25 6.108V8.25m0 0H4.875c-.621 0-1.125.504-1.125 1.125v11.25c0 .621.504 1.125 1.125 1.125h9.75c.621 0 1.125-.504 1.125-1.125V9.375c0-.621-.504-1.125-1.125-1.125H8.25ZM6.75 12h.008v.008H6.75V12Zm0 3h.008v.008H6.75V15Zm0 3h.008v.008H6.75V18Z', ['pemilik.tagihan']],
    ['pemilik.laporan', 'Laporan', 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z', ['pemilik.laporan']],
])
<a href="#isi" class="sr-only focus:not-sr-only focus:fixed focus:left-4 focus:top-4 focus:z-50 focus:rounded-lg focus:bg-white focus:px-4 focus:py-2">Lewati ke isi</a>
<header class="sticky top-0 z-30 border-b border-garis bg-white/95 backdrop-blur">
    <div class="mx-auto flex max-w-3xl items-center justify-between gap-4 px-5 py-3 lg:max-w-6xl lg:px-10 lg:py-4">
        <a href="{{ route('pemilik.beranda') }}" aria-label="Beranda"><x-logo :ukuran="40" /></a>
        <nav class="hidden items-center gap-2 lg:flex" aria-label="Menu utama">
            @foreach ($menu as [$rute, $label, $ikon, $aktif])
                @php($sini = request()->routeIs(...$aktif))
                <a href="{{ route($rute) }}" @if ($sini) aria-current="page" @endif
                   class="inline-flex min-h-12 items-center gap-2 rounded-full px-4 text-[0.95rem] xl:px-5 font-semibold {{ $sini ? 'bg-emas-100 text-emas-700' : 'text-redup hover:bg-krem hover:text-judul' }}">
                    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $ikon }}"/></svg>
                    {{ $label }}
                </a>
            @endforeach
        </nav>
        <div class="flex items-center gap-2 lg:gap-4">
            <a href="{{ route('pemilik.tagihan') }}" class="relative grid size-12 place-items-center rounded-full text-judul hover:bg-krem" aria-label="Tagihan yang perlu perhatian">
                <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/></svg>
                @if (($jumlahTelat ?? 0) > 0)
                    <span class="absolute right-1 top-1 grid min-w-5 place-items-center rounded-full bg-merah px-1 text-xs font-bold text-white">{{ $jumlahTelat }}</span>
                @endif
            </a>
            <a href="{{ route('pemilik.akun') }}" class="flex items-center gap-3 rounded-full xl:pr-2 {{ request()->routeIs('pemilik.akun') ? 'xl:bg-emas-100' : 'xl:hover:bg-krem' }}" aria-label="Akun saya">
                <span class="grid size-12 place-items-center rounded-full bg-teal-900 text-base font-bold text-emas-300" aria-hidden="true">{{ \App\Support\Format::inisial(auth()->user()->nama) }}</span>
                <span class="hidden text-left leading-tight xl:block"><span class="block font-semibold text-judul">{{ auth()->user()->nama }}</span><span class="block text-sm text-redup">Pemilik</span></span>
            </a>
        </div>
    </div>
</header>

<main id="isi" class="mx-auto max-w-3xl px-5 pt-6 lg:max-w-6xl lg:px-10 lg:pt-12">
    @if (session('status'))
        <div role="status" class="mb-6 rounded-2xl bg-hijau-muda px-5 py-4 text-hijau">{{ session('status') }}</div>
    @endif
    @if (session('galat'))
        <div role="alert" class="mb-6 rounded-2xl bg-merah-muda px-5 py-4 text-merah">{{ session('galat') }}</div>
    @endif
    @yield('isi')
</main>

<nav class="fixed inset-x-0 bottom-0 z-30 border-t border-garis bg-white pb-[env(safe-area-inset-bottom)] lg:hidden" aria-label="Menu bawah">
    <ul class="mx-auto grid max-w-3xl grid-cols-4">
        @foreach ($menu as [$rute, $label, $ikon, $aktif])
            @php($sini = request()->routeIs(...$aktif))
            <li>
                <a href="{{ route($rute) }}" @if ($sini) aria-current="page" @endif
                   class="flex min-h-[4.25rem] flex-col items-center justify-center gap-1 text-[0.95rem] font-semibold {{ $sini ? 'text-emas-700' : 'text-redup hover:text-judul' }}">
                    <svg class="size-7" fill="none" viewBox="0 0 24 24" stroke-width="1.6" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $ikon }}"/></svg>
                    {{ $label }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
</body>
</html>
