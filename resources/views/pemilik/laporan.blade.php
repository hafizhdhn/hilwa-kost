@extends('layouts.pemilik')
@section('judul', 'Laporan')
@section('isi')
@php($F = \App\Support\Format::class)
<h1 class="font-serif text-3xl font-semibold lg:text-4xl">Laporan</h1>
<p class="mt-1 text-redup">Pilih periode, lalu lihat atau unduh.</p>

<div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:flex lg:flex-wrap">
    @foreach (\App\Support\Periode::LABEL as $k => $label)
        <a href="{{ route('pemilik.laporan', ['cepat' => $k]) }}" @if ($cepat === $k) aria-current="true" @endif
           class="grid min-h-[3.25rem] place-items-center rounded-full text-lg font-semibold lg:px-8 {{ $cepat === $k ? 'bg-teal-900 text-white' : 'bg-white text-judul ring-1 ring-garis' }}">{{ $label }}</a>
    @endforeach
</div>
<details class="mt-3 rounded-2xl bg-white ring-1 ring-garis lg:max-w-3xl" @if ($cepat === 'bebas') open @endif>
    <summary class="flex min-h-[3.25rem] cursor-pointer items-center px-5 text-lg font-semibold">Pilih Tanggal Sendiri</summary>
    <form method="GET" action="{{ route('pemilik.laporan') }}" class="grid gap-4 px-5 pb-5 sm:grid-cols-3 sm:items-end">
        <div><label for="dari" class="label">Dari</label><input id="dari" type="date" name="dari" required value="{{ $p->dari->toDateString() }}" class="isian"></div>
        <div><label for="sampai" class="label">Sampai</label><input id="sampai" type="date" name="sampai" required value="{{ $p->sampai->toDateString() }}" class="isian"></div>
        <button class="tombol-utama min-h-[3.25rem]">Tampilkan</button>
    </form>
</details>
@error('dari')<p class="mt-3 text-merah">{{ $message }}</p>@enderror

<p class="mt-6 text-redup">{{ $p->label() }}</p>
<div class="mt-3 grid gap-4 sm:grid-cols-2 lg:grid-cols-3 lg:gap-6">
    <div class="kartu"><p class="text-redup">Uang Masuk</p><p class="mt-1 text-[2rem] font-bold tabular-nums text-hijau">{{ $F::rupiah($r['masuk']) }}</p></div>
    <div class="kartu"><p class="text-redup">Uang Keluar</p><p class="mt-1 text-[2rem] font-bold tabular-nums text-merah">{{ $F::rupiah($r['keluar']) }}</p></div>
    <div class="rounded-2xl bg-teal-900 p-6 text-white sm:col-span-2 lg:col-span-1"><p class="text-emas-300">Sisa Uang</p><p class="mt-1 text-[2.25rem] font-bold tabular-nums">{{ $F::rupiah($r['saldo']) }}</p></div>
</div>

<div class="mt-10 grid gap-6 lg:grid-cols-2">
<section>
<h2 class="mb-4 font-serif text-2xl font-semibold">Rincian Kost dan Kontrakan</h2>
<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-1">
    @foreach ($r['per_properti'] as $pp)
        <div class="kartu">
            <p class="text-xl font-bold">{{ $pp['nama'] }}</p>
            <dl class="mt-3 space-y-2 text-lg">
                <div class="flex justify-between gap-3"><dt class="text-redup">Masuk</dt><dd class="font-semibold tabular-nums">{{ $F::rupiah($pp['masuk']) }}</dd></div>
                <div class="flex justify-between gap-3"><dt class="text-redup">Keluar</dt><dd class="font-semibold tabular-nums">{{ $F::rupiah($pp['keluar']) }}</dd></div>
                <div class="flex justify-between gap-3 border-t border-garis pt-2"><dt class="font-semibold">Sisa</dt><dd class="font-bold tabular-nums">{{ $F::rupiah($pp['saldo']) }}</dd></div>
            </dl>
        </div>
    @endforeach
</div>

</section>
<section>
<h2 class="mb-4 font-serif text-2xl font-semibold">5 pengeluaran terbesar</h2>
<ol class="kartu space-y-4">
    @forelse ($kategori as $i => $k)
        <li>
            <div class="flex justify-between gap-3 text-lg"><span>{{ $i + 1 }}. {{ $k['nama'] }}</span><span class="font-bold tabular-nums">{{ $F::rupiah($k['total']) }}</span></div>
            <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-garis" aria-hidden="true"><span class="block h-full rounded-full bg-[#00918C]" style="width: {{ $k['persen'] }}%"></span></div>
        </li>
    @empty
        <li class="text-redup">Belum ada pengeluaran pada periode ini.</li>
    @endforelse
</ol>
</section>
</div>

@if (count($r['per_bulan']) > 1)
    <div class="kartu mt-6"><x-grafik-batang :data="$r['per_bulan']" besar /></div>
@endif

<a href="{{ route('laporan.jadi', $cepat === 'bebas' ? ['dari' => $p->dari->toDateString(), 'sampai' => $p->sampai->toDateString()] : ['cepat' => $cepat]) }}" class="tombol-utama mt-8 min-h-[3.5rem] w-full text-lg">
    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3"/></svg>
    Unduh Laporan Excel
</a>
@endsection
