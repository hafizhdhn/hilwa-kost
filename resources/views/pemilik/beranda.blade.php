@extends('layouts.pemilik')
@section('judul', 'Beranda')
@section('isi')
@php($F = \App\Support\Format::class)
<h1 class="font-serif text-3xl font-semibold lg:text-4xl">Selamat {{ now('Asia/Jakarta')->hour < 11 ? 'pagi' : (now('Asia/Jakarta')->hour < 15 ? 'siang' : (now('Asia/Jakarta')->hour < 18 ? 'sore' : 'malam')) }}, {{ explode(' ', auth()->user()->nama)[0] }}</h1>
<p class="mt-1 text-redup">{{ $F::tanggalHari(now('Asia/Jakarta')) }}</p>

<div id="banner-push" class="mt-6 hidden rounded-2xl border border-emas-300 bg-emas-100 p-5 lg:max-w-2xl">
    <p class="font-semibold text-judul">Aktifkan notifikasi di HP ini</p>
    <p class="mt-1 text-redup">Supaya pengingat jatuh tempo langsung muncul di HP.</p>
    <button type="button" id="tombol-push" class="tombol-utama mt-4 min-h-[3.25rem] w-full sm:w-auto">Aktifkan notifikasi</button>
    <p id="pesan-push" class="mt-3 text-sm text-redup" aria-live="polite"></p>
</div>

<p class="mt-8 mb-3 text-sm font-semibold tracking-wider text-redup">BULAN {{ mb_strtoupper($F::BULAN_PANJANG[now('Asia/Jakarta')->month]) }}</p>
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 lg:gap-6">
    <a href="{{ route('pemilik.laporan') }}" class="kartu block hover:ring-emas-300">
        <p class="text-redup">Uang Masuk</p>
        <p class="mt-1 text-[2rem] font-bold tabular-nums text-hijau">{{ $F::rupiah($r['masuk']) }}</p>
    </a>
    <a href="{{ route('pemilik.laporan') }}" class="kartu block hover:ring-emas-300">
        <p class="text-redup">Uang Keluar</p>
        <p class="mt-1 text-[2rem] font-bold tabular-nums text-merah">{{ $F::rupiah($r['keluar']) }}</p>
    </a>
    <a href="{{ route('pemilik.laporan') }}" class="block rounded-2xl bg-teal-900 p-6 text-white sm:col-span-2 lg:col-span-1">
        <p class="text-emas-300">Sisa Uang bulan ini</p>
        <p class="mt-1 text-[2.25rem] font-bold tabular-nums">{{ $F::rupiah($r['saldo']) }}</p>
    </a>
</div>

<div class="mt-4 grid gap-4 sm:grid-cols-2 lg:mt-6 lg:grid-cols-3 lg:gap-6">
    @foreach (['kost' => 'Kost', 'kontrakan' => 'Kontrakan'] as $k => $label)
        <a href="{{ route('pemilik.kamar', ['jenis' => $k]) }}" class="kartu block hover:ring-emas-300">
            <p class="text-redup">Kamar terisi {{ $label }}</p>
            <p class="mt-1 text-[2rem] font-bold tabular-nums text-judul">{{ $r[$k]['terisi'] }} <span class="text-xl font-semibold text-redup">dari {{ $r[$k]['total'] }}</span></p>
            <div class="mt-3 h-2.5 overflow-hidden rounded-full bg-garis"><span class="block h-full rounded-full bg-emas-600" style="width: {{ $r[$k]['total'] ? round($r[$k]['terisi'] / $r[$k]['total'] * 100) : 0 }}%"></span></div>
        </a>
    @endforeach

<a href="{{ route('pemilik.tagihan') }}" class="block rounded-2xl p-6 sm:col-span-2 lg:col-span-1 {{ $telatJumlah ? 'bg-merah-muda' : 'bg-hijau-muda' }}">
    @if ($telatJumlah)
        <p class="font-semibold text-merah">Belum bayar, sudah lewat jatuh tempo</p>
        <p class="mt-1 text-[2rem] font-bold text-merah">{{ $telatJumlah }} kamar</p>
        <p class="text-lg text-judul">Total {{ $F::rupiah($telatTotal) }}</p>
    @else
        <p class="text-lg font-semibold text-hijau">Semua tagihan yang jatuh tempo sudah dibayar.</p>
    @endif
</a>
</div>

<div class="mt-10 mb-4 flex flex-wrap items-center justify-between gap-4 lg:mt-12">
    <h2 class="font-serif text-2xl font-semibold">Segera jatuh tempo</h2>
    @if ($segera->isNotEmpty())
        <a href="{{ route('pemilik.tagihan') }}" class="tombol-garis hidden min-h-[3.25rem] lg:inline-flex">Lihat semua tagihan</a>
    @endif
</div>
<div class="grid gap-4 lg:grid-cols-3 lg:gap-6">
    @forelse ($segera as $b)
        @include('pemilik._tagihan-kartu', ['b' => $b, 'tombol' => false])
    @empty
        <p class="kartu text-redup lg:col-span-3">Tidak ada tagihan yang jatuh tempo dalam 35 hari ke depan.</p>
    @endforelse
</div>
@if ($segera->isNotEmpty())
    <a href="{{ route('pemilik.tagihan') }}" class="tombol-garis mt-5 w-full min-h-[3.25rem] lg:hidden">Lihat semua tagihan</a>
@endif

<script>
(function () {
    var banner = document.getElementById('banner-push'), tombol = document.getElementById('tombol-push'), pesan = document.getElementById('pesan-push');
    function cek() {
        if (!window.hilwaPush) return setTimeout(cek, 200);
        window.hilwaPush.status().then(function (s) { if (s === 'belum') banner.classList.remove('hidden'); });
    }
    cek();
    tombol.addEventListener('click', function () {
        tombol.disabled = true;
        window.hilwaPush.aktifkan().then(function () { pesan.textContent = 'Notifikasi aktif di HP ini.'; setTimeout(function () { banner.classList.add('hidden'); }, 1500); })
            .catch(function (e) { pesan.textContent = e.message; tombol.disabled = false; });
    });
})();
</script>
@endsection
