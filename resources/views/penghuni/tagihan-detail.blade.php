@extends('layouts.penghuni')
@section('judul', 'Tagihan '.$t['periode'])
@section('judul_hp', 'Detail Tagihan')
@section('kembali', route('penghuni.tagihan'))
@section('isi')
@php
    $F = \App\Support\Format::class;
    $lunas = $t['status'] === 'lunas';
    $nomor = preg_replace('/^(Kamar|Unit) /', '', $t['kamar']);
@endphp
@include('penghuni._kembali')
<h1 class="font-serif text-3xl font-semibold lg:text-4xl">Tagihan {{ $t['periode'] }}</h1>
<p class="mt-2 text-redup">{{ $t['kode'] }}, {{ $t['kamar'] }}, {{ $t['properti'] }}</p>

<div class="mt-6 grid gap-6 lg:mt-8 lg:grid-cols-[minmax(0,1fr)_23rem] lg:items-start lg:gap-8">
    <div class="contents lg:block lg:space-y-6">
        <div class="order-1">
            @include('penghuni._kartu-tagihan', [
                'judul' => 'Jumlah tagihan', 'angka' => $t['jumlah'], 't' => $t,
                'keterangan' => $lunas ? 'Sudah dibayar penuh' : (($t['terbayar'] > 0 ? 'Sudah dibayar '.$F::rupiah($t['terbayar']).'. ' : '').($t['telat'] > 0 ? 'Sudah lewat jatuh tempo '.$t['telat'].' hari' : 'Dibayar paling lambat '.$F::tanggalBulan($t['jatuh_tempo']))),
                'kolom' => [
                    ['Jatuh tempo', $F::hariTanggal($t['jatuh_tempo'])],
                    $lunas ? ['Tanggal bayar', $t['tanggal_bayar'] ? $F::hariTanggal($t['tanggal_bayar']) : '-'] : ($t['telat'] > 0 ? ['Terlambat', $t['telat'].' hari'] : ['Sisa waktu', ucfirst($t['sisa_hari'])]),
                    ['Sisa', $F::rupiah($t['sisa'])],
                ],
            ])
        </div>
        <section class="order-3">
            <h2 class="mb-3 text-xl font-semibold">Pembayaran</h2>
            @if ($t['pembayaran'])
                <ul class="divide-y divide-garis rounded-2xl bg-white shadow-sm ring-1 ring-black/5">
                    @foreach ($t['pembayaran'] as $p)
                        @include('penghuni._pembayaran', ['atas' => $F::tanggal($p['tanggal']), 'bawah' => $p['metode'], 'jumlah' => $p['jumlah']])
                    @endforeach
                </ul>
            @else
                <div class="kartu"><p class="font-semibold text-judul">Belum ada pembayaran</p><p class="mt-1 text-sm text-redup">Tanggal bayar akan tampil di sini setelah Pengurus mencatat pembayaran kamu.</p></div>
            @endif
        </section>
    </div>
    <div class="contents lg:block lg:space-y-6">
        @if ($t['rincian'])
            <section class="kartu order-2">
                <h2 class="text-lg font-semibold">Rincian biaya</h2>
                <dl class="mt-4 space-y-3.5 text-sm">
                    @foreach ($t['rincian'] as $r)
                        <div class="flex justify-between gap-4"><dt class="text-redup">{{ $r['nama'] }}</dt><dd class="font-semibold tabular-nums text-judul">{{ $F::rupiah($r['jumlah']) }}</dd></div>
                    @endforeach
                    <div class="flex items-baseline justify-between gap-4 border-t border-garis pt-4"><dt class="font-semibold text-judul">Total tagihan</dt><dd class="text-xl font-bold tabular-nums text-judul">{{ $F::rupiah($t['jumlah']) }}</dd></div>
                </dl>
                @if ($t['catatan_rincian'])<p class="mt-4 text-sm leading-relaxed text-redup">{{ $t['catatan_rincian'] }}</p>@endif
            </section>
        @endif
        <section class="kartu order-4">
            <h2 class="text-lg font-semibold">Rincian</h2>
            <dl class="mt-4 space-y-3.5 text-sm">
                @foreach (['Kode' => $t['kode'], 'Periode' => $t['periode'], 'Kamar' => $nomor.', '.$t['properti'], 'Jumlah' => $F::rupiah($t['jumlah']), 'Terbayar' => $F::rupiah($t['terbayar'])] as $label => $nilai)
                    <div class="flex justify-between gap-4"><dt class="text-redup">{{ $label }}</dt><dd class="text-right font-semibold text-judul">{{ $nilai }}</dd></div>
                @endforeach
            </dl>
        </section>
        <div class="order-5">@include('penghuni._bantuan')</div>
    </div>
</div>
@endsection
