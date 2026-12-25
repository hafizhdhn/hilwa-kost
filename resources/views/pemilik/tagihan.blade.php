@extends('layouts.pemilik')
@section('judul', 'Tagihan')
@section('isi')
<h1 class="font-serif text-3xl font-semibold lg:text-4xl">Tagihan</h1>
<p class="mt-1 text-redup">Tombol WhatsApp dan Telepon tidak mengubah data tagihan.</p>

<h2 id="judul-terlambat" class="mt-8 mb-4 scroll-mt-28 flex items-center gap-3 text-xl font-bold text-merah">
    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/></svg>
    Belum bayar ({{ $terlambat->total() }})
</h2>
<div class="grid gap-4 lg:grid-cols-2 lg:gap-6">
    @forelse ($terlambat as $b)
        @include('pemilik._tagihan-kartu', ['b' => $b])
    @empty
        <p class="kartu text-lg text-hijau lg:col-span-2">Tidak ada yang telat bayar.</p>
    @endforelse
</div>
@if ($terlambat->hasPages())@include('partials.halaman', ['h' => $terlambat, 'satuan' => 'tagihan', 'jangkar' => 'judul-terlambat'])@endif

<h2 id="judul-segera" class="mt-10 mb-4 scroll-mt-28 flex items-center gap-3 text-xl font-bold text-kuning">
    <svg class="size-6" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg>
    Akan jatuh tempo ({{ $segera->total() }})
</h2>
<div class="grid gap-4 lg:grid-cols-3 lg:gap-6">
    @forelse ($segera as $b)
        @include('pemilik._tagihan-kartu', ['b' => $b, 'rapat' => true])
    @empty
        <p class="kartu text-redup lg:col-span-3">Tidak ada tagihan dalam 35 hari ke depan.</p>
    @endforelse
</div>
@if ($segera->hasPages())@include('partials.halaman', ['h' => $segera, 'satuan' => 'tagihan', 'jangkar' => 'judul-segera'])@endif
@endsection
